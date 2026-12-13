<?php
/**
 * Automatic 301s when a published URL changes, and the 404 fallback.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Redirects;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * When the slug (or parent) of published content or a term changes, the old
 * URL gets an exact 301 to the new one, so links and rankings are not lost.
 */
final class AutoRedirects {

	/**
	 * Term links captured before an edit.
	 *
	 * @var array<int,string>
	 */
	private array $term_before = array();

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'post_updated', array( $this, 'post_updated' ), 10, 3 );
		add_action( 'edit_terms', array( $this, 'term_before' ), 10, 2 );
		add_action( 'edited_term', array( $this, 'term_after' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'fallback' ), 1000 );
	}

	/**
	 * Whether automatic redirects are on.
	 */
	private static function on(): bool {
		return Modules::enabled( 'redirections' ) && (bool) Options::get( 'redirections.auto_post_redirect', true );
	}

	/**
	 * Post permalink changed?
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $after   After.
	 * @param \WP_Post $before  Before.
	 */
	public function post_updated( $post_id, $after, $before ): void {
		if ( ! self::on() || ! $after instanceof \WP_Post || ! $before instanceof \WP_Post ) {
			return;
		}
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status || wp_is_post_revision( $after ) ) {
			return;
		}
		$type = get_post_type_object( $after->post_type );
		if ( ! $type || ! $type->public || 'attachment' === $after->post_type ) {
			return;
		}
		if ( $before->post_name === $after->post_name && (int) $before->post_parent === (int) $after->post_parent ) {
			return;
		}
		// get_permalink() with the "before" object builds the old URL from its slug and parent.
		$old = (string) get_permalink( $before );
		$new = (string) get_permalink( $after );
		$this->create( $old, $new, sprintf( 'Auto: %s #%d URL changed', $after->post_type, (int) $post_id ) );
	}

	/**
	 * Remember a term's link before it is saved.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function term_before( $term_id, $taxonomy ): void {
		if ( ! self::on() ) {
			return;
		}
		$link = get_term_link( (int) $term_id, (string) $taxonomy );
		if ( is_string( $link ) ) {
			$this->term_before[ (int) $term_id ] = $link;
		}
	}

	/**
	 * Compare a term's link after saving.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function term_after( $term_id, $tt_id, $taxonomy ): void {
		if ( ! isset( $this->term_before[ (int) $term_id ] ) ) {
			return;
		}
		$tax = get_taxonomy( (string) $taxonomy );
		if ( ! $tax || ! $tax->public ) {
			return;
		}
		clean_term_cache( (int) $term_id, (string) $taxonomy );
		$new = get_term_link( (int) $term_id, (string) $taxonomy );
		if ( is_string( $new ) ) {
			$this->create( $this->term_before[ (int) $term_id ], $new, sprintf( 'Auto: %s #%d URL changed', $taxonomy, (int) $term_id ) );
		}
		unset( $this->term_before[ (int) $term_id ] );
	}

	/**
	 * Create the redirect (exact 301), skipping duplicates, loops and no-ops.
	 *
	 * @param string $old   Old URL.
	 * @param string $new   New URL.
	 * @param string $notes Notes.
	 */
	private function create( string $old, string $new, string $notes ): void {
		$old_path = (string) wp_parse_url( $old, PHP_URL_PATH );
		$new_path = (string) wp_parse_url( $new, PHP_URL_PATH );
		if ( '' === $old_path || Repository::normalize( $old_path ) === Repository::normalize( $new_path ) || '/' === Repository::normalize( $old_path ) ) {
			return;
		}
		// A rule that redirected the new URL away would now loop: switch it off.
		$blocking = Repository::find_exact( Repository::normalize( $new_path ) );
		if ( $blocking && 'active' === $blocking['status'] ) {
			Repository::set_status( array( (int) $blocking['id'] ), 'inactive' );
		}
		$row = Repository::create(
			array(
				'source'     => $old_path,
				'match_type' => 'exact',
				'target'     => $new_path,
				'code'       => 301,
				'notes'      => $notes,
			)
		);
		if ( ! is_wp_error( $row ) ) {
			/* translators: 1: old path, 2: new path */
			ActivityLog::add( 'redirect', sprintf( __( 'Automatic redirect %1$s → %2$s', 'rankcraft-seo' ), $old_path, $new_path ) );
		}
	}

	/**
	 * 404 fallback: redirect unmatched 404s to the home page or a chosen URL.
	 */
	public function fallback(): void {
		if ( ! is_404() || is_admin() || ! Modules::enabled( 'redirections' ) || 404 !== http_response_code() ) {
			return;
		}
		$mode = (string) Options::get( 'redirections.fallback', 'none' );
		if ( 'home' === $mode ) {
			wp_safe_redirect( home_url( '/' ), 301, 'RankCraft SEO' );
			exit;
		}
		if ( 'custom' === $mode ) {
			$url = (string) Options::get( 'redirections.fallback_url', '' );
			if ( '' !== $url ) {
				// Admin-chosen destination; may be another host on purpose.
				wp_redirect( 0 === strpos( $url, '/' ) ? home_url( $url ) : $url, 301, 'RankCraft SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit;
			}
		}
	}
}
