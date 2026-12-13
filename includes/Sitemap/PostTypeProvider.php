<?php
/**
 * Post type sitemap provider.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Sitemap;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Posts, pages, products and any public CPT.
 */
class PostTypeProvider implements ProviderInterface {

	/**
	 * Post type.
	 *
	 * @var string
	 */
	protected string $post_type;

	/**
	 * Constructor.
	 *
	 * @param string $post_type Post type.
	 */
	public function __construct( string $post_type ) {
		$this->post_type = $post_type;
	}

	/** {@inheritDoc} */
	public function name(): string {
		return str_replace( '_', '-', sanitize_key( $this->post_type ) );
	}

	/** {@inheritDoc} */
	public function label(): string {
		$obj = get_post_type_object( $this->post_type );
		return $obj ? (string) $obj->labels->name : $this->post_type;
	}

	/** {@inheritDoc} */
	public function namespaces(): array {
		return array();
	}

	/**
	 * Base query args.
	 */
	protected function args(): array {
		$exclude = Sitemap::ids( (string) Options::get( 'sitemap.exclude_posts', '' ) );
		if ( 'page' === $this->post_type ) {
			// The static front page is listed as the homepage URL, avoid duplicates.
			$front = (int) get_option( 'page_on_front' );
			$posts = (int) get_option( 'page_for_posts' );
			if ( $front ) {
				$exclude[] = $front;
			}
			unset( $posts );
		}
		return array(
			'post_type'              => $this->post_type,
			'post_status'            => 'publish',
			'has_password'           => false,
			'post__not_in'           => $exclude,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'suppress_filters'       => false,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array(
					'relation' => 'OR',
					array( 'key' => PostMeta::PREFIX . 'noindex', 'compare' => 'NOT EXISTS' ),
					array( 'key' => PostMeta::PREFIX . 'noindex', 'value' => '1', 'compare' => '!=' ),
				),
				array(
					'relation' => 'OR',
					array( 'key' => PostMeta::PREFIX . 'sitemap_exclude', 'compare' => 'NOT EXISTS' ),
					array( 'key' => PostMeta::PREFIX . 'sitemap_exclude', 'value' => '1', 'compare' => '!=' ),
				),
			),
		);
	}

	/** {@inheritDoc} */
	public function count(): int {
		$q = new \WP_Query( array_merge( $this->args(), array( 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => false, 'update_post_meta_cache' => false ) ) );
		$count = (int) $q->found_posts;
		if ( 'page' === $this->post_type && 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) {
			++$count; // Homepage entry.
		}
		return $count;
	}

	/** {@inheritDoc} */
	public function entries( int $page, int $per_page ): array {
		$out = array();
		if ( 1 === $page && 'page' === $this->post_type && 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) {
			$front = get_post( (int) get_option( 'page_on_front' ) );
			$out[] = array(
				'loc'     => home_url( '/' ),
				'lastmod' => $front ? get_post_modified_time( 'c', true, $front ) : '',
				'images'  => $front ? $this->images( $front ) : array(),
			);
		}
		$q = new \WP_Query( array_merge( $this->args(), array( 'posts_per_page' => $per_page, 'paged' => $page, 'no_found_rows' => true ) ) );
		foreach ( $q->posts as $post ) {
			$out[] = array(
				'loc'     => (string) get_permalink( $post ),
				'lastmod' => get_post_modified_time( 'c', true, $post ),
				'images'  => $this->images( $post ),
			);
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function lastmod( int $page, int $per_page ): string {
		$q = new \WP_Query( array_merge( $this->args(), array( 'posts_per_page' => 1, 'paged' => 1, 'no_found_rows' => true, 'update_post_meta_cache' => false ) ) );
		return $q->posts ? get_post_modified_time( 'c', true, $q->posts[0] ) : '';
	}

	/**
	 * Image URLs: featured image + same-site images in content.
	 *
	 * @param \WP_Post $post Post.
	 * @return string[]
	 */
	protected function images( \WP_Post $post ): array {
		if ( ! Options::get( 'sitemap.include_images' ) ) {
			return array();
		}
		$urls  = array();
		$thumb = get_post_thumbnail_id( $post );
		if ( $thumb ) {
			$src = wp_get_attachment_image_url( (int) $thumb, 'full' );
			if ( $src ) {
				$urls[] = $src;
			}
		}
		if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $m ) ) {
			$host = wp_parse_url( home_url(), PHP_URL_HOST );
			foreach ( $m[1] as $src ) {
				$src_host = wp_parse_url( $src, PHP_URL_HOST );
				if ( ! $src_host || $src_host === $host ) {
					$urls[] = $src_host ? $src : home_url( $src );
				}
			}
		}
		return array_slice( array_values( array_unique( $urls ) ), 0, 1000 );
	}
}
