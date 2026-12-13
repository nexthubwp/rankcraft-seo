<?php
/**
 * Link counter and internal link suggestions.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Links;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Database\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Stores every link in published content in {prefix}nexpress_seo_links
 * (post, target post, URL, internal/external) when a post is saved, so the
 * Content SEO list can show internal, external and incoming counts.
 */
final class Links {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'save_post', array( $this, 'on_save' ), 30, 2 );
		add_action( 'deleted_post', array( self::class, 'forget' ) );
	}

	/**
	 * Re-index a post's links on save.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public function on_save( $post_id, $post ): void {
		if ( ! Modules::enabled( 'link_counter' ) || wp_is_post_revision( $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}
		self::index( $post );
	}

	/**
	 * Extract and store links of one post.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{internal:int,external:int}
	 */
	public static function index( \WP_Post $post ): array {
		global $wpdb;
		$t = Migrator::table( 'links' );
		$wpdb->delete( $t, array( 'post_id' => $post->ID ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$counts = array(
			'internal' => 0,
			'external' => 0,
		);
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, \RankCraftSEO\Core\Options::public_post_types(), true ) ) {
			delete_post_meta( $post->ID, '_nxseo_link_counts' );
			return $counts;
		}
		$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( self::extract( \RankCraftSEO\Analyzer\Analyzer::render_content( $post ) ) as $href ) {
			$host = (string) wp_parse_url( $href, PHP_URL_HOST );
			if ( '' === $host && 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
				$href = home_url( $href );
				$host = $home;
			}
			if ( '' === $host ) {
				continue; // #anchors, mailto:, tel:, javascript:.
			}
			$internal = strtolower( $host ) === strtolower( $home );
			$target   = $internal ? (int) url_to_postid( $href ) : 0;
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'post_id'        => $post->ID,
					'target_post_id' => $target,
					'url'            => mb_substr( $href, 0, 2000 ),
					'type'           => $internal ? 'internal' : 'external',
				),
				array( '%d', '%d', '%s', '%s' )
			);
			++$counts[ $internal ? 'internal' : 'external' ];
		}
		update_post_meta( $post->ID, '_nxseo_link_counts', $counts );
		return $counts;
	}

	/**
	 * Absolute or root-relative hrefs from HTML.
	 *
	 * @param string $html Content.
	 * @return string[]
	 */
	public static function extract( string $html ): array {
		if ( ! preg_match_all( '/<a\s[^>]*href=("|\')([^"\']+)\1/i', $html, $m ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[2] as $href ) {
			$href = trim( html_entity_decode( $href ) );
			if ( preg_match( '#^(https?:)?//#i', $href ) || 0 === strpos( $href, '/' ) ) {
				$out[] = esc_url_raw( 0 === strpos( $href, '//' ) ? 'https:' . $href : $href );
			}
		}
		return array_values( array_filter( $out ) );
	}

	/**
	 * Counts for posts: internal, external, incoming.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int,array{internal:int,external:int,incoming:int}>
	 */
	public static function counts( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		$out = array();
		if ( ! $ids ) {
			return $out;
		}
		$t     = Migrator::table( 'links' );
		$place = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built to match $ids.
		$own = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, type, COUNT(*) AS n FROM {$t} WHERE post_id IN ({$place}) GROUP BY post_id, type", ...$ids ), ARRAY_A );
		$in  = $wpdb->get_results( $wpdb->prepare( "SELECT target_post_id, COUNT(DISTINCT post_id) AS n FROM {$t} WHERE target_post_id IN ({$place}) GROUP BY target_post_id", ...$ids ), ARRAY_A );
		// phpcs:enable
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				'internal' => 0,
				'external' => 0,
				'incoming' => 0,
			);
		}
		foreach ( (array) $own as $r ) {
			$out[ (int) $r['post_id'] ][ 'internal' === $r['type'] ? 'internal' : 'external' ] = (int) $r['n'];
		}
		foreach ( (array) $in as $r ) {
			$out[ (int) $r['target_post_id'] ]['incoming'] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Forget a deleted post's links.
	 *
	 * @param int $post_id Post.
	 */
	public static function forget( $post_id ): void {
		global $wpdb;
		$wpdb->delete( Migrator::table( 'links' ), array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Re-index a batch of published posts (Status & Tools).
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Batch size.
	 * @return array{done:int,total:int,next:int}
	 */
	public static function reindex_batch( int $offset, int $limit = 50 ): array {
		$q = new \WP_Query(
			array(
				'post_type'      => Options::public_post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => false,
			)
		);
		foreach ( $q->posts as $p ) {
			self::index( $p );
		}
		return array(
			'done'  => $offset + count( $q->posts ),
			'total' => (int) $q->found_posts,
			'next'  => count( $q->posts ) < $limit ? -1 : $offset + $limit,
		);
	}

	/**
	 * Internal link suggestions for a post: other published content whose focus
	 * keyword appears in this text, or whose title shares words with this
	 * post's focus keyword. Already-linked targets are excluded.
	 *
	 * @param int    $post_id Current post (0 for unsaved).
	 * @param string $content Current content (HTML).
	 * @param string $keyword Current focus keyword.
	 * @return array<int,array{id:int,title:string,url:string,keyword:string,reason:string}>
	 */
	public static function suggestions( int $post_id, string $content, string $keyword ): array {
		$limit  = max( 1, min( 20, (int) Options::get( 'links.suggestion_count', 8 ) ) );
		$text   = mb_strtolower( wp_strip_all_tags( $content ) );
		$linked = array_map( 'untrailingslashit', self::extract( $content ) );
		$words  = array_filter( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $keyword ) ) ?: array(), static fn( $w ) => mb_strlen( $w ) > 3 );

		$candidates = get_posts(
			array(
				'post_type'        => Options::public_post_types(),
				'post_status'      => 'publish',
				'numberposts'      => 300,
				'post__not_in'     => $post_id ? array( $post_id ) : array(),
				'orderby'          => 'modified',
				'suppress_filters' => false,
			)
		);
		$scored = array();
		foreach ( $candidates as $c ) {
			$url = (string) get_permalink( $c );
			if ( in_array( untrailingslashit( $url ), $linked, true ) ) {
				continue;
			}
			$kw    = trim( mb_strtolower( (string) get_post_meta( $c->ID, '_nxseo_focus_keyword', true ) ) );
			$title = mb_strtolower( wp_strip_all_tags( get_the_title( $c ) ) );
			$score = 0;
			$why   = '';
			if ( '' !== $kw && mb_strlen( $kw ) > 2 && false !== mb_strpos( $text, $kw ) ) {
				$score = 10 + substr_count( $text, $kw );
				$why   = 'keyword_in_content';
			} else {
				$hits = 0;
				foreach ( $words as $w ) {
					$hits += false !== mb_strpos( $title, $w ) ? 1 : 0;
				}
				if ( $hits ) {
					$score = $hits;
					$why   = 'title_match';
				}
			}
			if ( $score ) {
				$scored[] = array(
					'id'      => (int) $c->ID,
					'title'   => wp_strip_all_tags( get_the_title( $c ) ),
					'url'     => $url,
					'keyword' => $kw,
					'reason'  => $why,
					'score'   => $score,
				);
			}
		}
		usort( $scored, static fn( $a, $b ) => $b['score'] <=> $a['score'] );
		return array_map(
			static function ( $s ) {
				unset( $s['score'] );
				return $s;
			},
			array_slice( $scored, 0, $limit )
		);
	}
}
