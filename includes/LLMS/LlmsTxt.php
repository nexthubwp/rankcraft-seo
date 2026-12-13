<?php
/**
 * llms.txt.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\LLMS;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Serves /llms.txt (https://llmstxt.org): a Markdown index of the site's most
 * important, indexable content for AI tools. Built on request and cached for
 * an hour; noindexed content is never listed.
 */
final class LlmsTxt {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'parse_request', array( $this, 'serve' ), 1 );
		add_action( 'save_post', static fn() => delete_transient( 'nxseo_llms_txt' ) );
		add_action( 'rankcraft_seo_settings_updated', static fn() => delete_transient( 'nxseo_llms_txt' ) );
	}

	/**
	 * Serve the file.
	 *
	 * @param \WP $wp WP.
	 */
	public function serve( $wp ): void {
		if ( ! Modules::enabled( 'llms_txt' ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compared against a fixed value only.
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( ( '' === $home ? 'llms.txt' : $home . '/llms.txt' ) !== $path ) {
			return;
		}
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo self::build(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text Markdown built from stripped titles/excerpts.
		exit;
	}

	/**
	 * Build the Markdown.
	 */
	public static function build(): string {
		$cached = get_transient( 'nxseo_llms_txt' );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$clean = static fn( $s ) => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( (string) $s, ENT_QUOTES ) ) ) );
		$out   = '# ' . $clean( get_bloginfo( 'name' ) ) . "\n\n";
		$desc  = $clean( get_bloginfo( 'description' ) );
		if ( '' !== $desc ) {
			$out .= '> ' . $desc . "\n\n";
		}
		$intro = trim( (string) Options::get( 'llms.intro', '' ) );
		if ( '' !== $intro ) {
			$out .= $clean( $intro ) . "\n\n";
		}
		$limit = max( 1, min( 500, (int) Options::get( 'llms.limit', 50 ) ) );
		foreach ( (array) Options::get( 'llms.post_types', array() ) as $pt ) {
			$obj = get_post_type_object( (string) $pt );
			if ( ! $obj || ! $obj->public || Options::get( 'post_types.' . $pt . '.noindex' ) ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'   => $obj->name,
					'post_status' => 'publish',
					'numberposts' => $limit,
					'orderby'     => 'page' === $obj->name ? 'menu_order' : 'date',
					'order'       => 'page' === $obj->name ? 'ASC' : 'DESC',
					'has_password' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small, cached once per hour.
					'meta_query'  => array(
						'relation' => 'OR',
						array( 'key' => '_nxseo_noindex', 'compare' => 'NOT EXISTS' ),
						array( 'key' => '_nxseo_noindex', 'value' => '1', 'compare' => '!=' ),
					),
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$out .= '## ' . $clean( $obj->labels->name ) . "\n\n";
			foreach ( $posts as $p ) {
				$line = '- [' . $clean( get_the_title( $p ) ) . '](' . get_permalink( $p ) . ')';
				$sum  = $clean( (string) get_post_meta( $p->ID, '_nxseo_description', true ) );
				if ( '' === $sum ) {
					$sum = $clean( wp_trim_words( has_excerpt( $p ) ? $p->post_excerpt : strip_shortcodes( $p->post_content ), 25, '…' ) );
				}
				$out .= $line . ( '' !== $sum ? ': ' . $sum : '' ) . "\n";
			}
			$out .= "\n";
		}
		if ( Modules::enabled( 'sitemap' ) ) {
			$out .= "## Optional\n\n- [XML sitemap](" . home_url( '/sitemap_index.xml' ) . ")\n";
		}
		set_transient( 'nxseo_llms_txt', $out, HOUR_IN_SECONDS );
		return $out;
	}
}
