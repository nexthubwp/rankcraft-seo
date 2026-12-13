<?php
/**
 * Taxonomy sitemap provider.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Sitemap;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Categories, tags and custom taxonomies.
 */
class TaxonomyProvider implements ProviderInterface {

	/**
	 * Taxonomy.
	 *
	 * @var string
	 */
	protected string $taxonomy;

	/**
	 * Constructor.
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function __construct( string $taxonomy ) {
		$this->taxonomy = $taxonomy;
	}

	/** {@inheritDoc} */
	public function name(): string {
		return str_replace( '_', '-', sanitize_key( $this->taxonomy ) );
	}

	/** {@inheritDoc} */
	public function label(): string {
		$obj = get_taxonomy( $this->taxonomy );
		return $obj ? (string) $obj->labels->name : $this->taxonomy;
	}

	/** {@inheritDoc} */
	public function namespaces(): array {
		return array();
	}

	/**
	 * Base args.
	 */
	protected function args(): array {
		return array(
			'taxonomy'   => $this->taxonomy,
			'hide_empty' => true,
			'exclude'    => Sitemap::ids( (string) Options::get( 'sitemap.exclude_terms', '' ) ),
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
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
		$count = wp_count_terms( $this->args() );
		return is_wp_error( $count ) ? 0 : (int) $count;
	}

	/** {@inheritDoc} */
	public function entries( int $page, int $per_page ): array {
		$terms = get_terms(
			array_merge(
				$this->args(),
				array(
					'number'  => $per_page,
					'offset'  => ( $page - 1 ) * $per_page,
					'orderby' => 'term_id',
				)
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $term ) {
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$out[] = array(
				'loc'     => $link,
				'lastmod' => $this->term_lastmod( $term ),
			);
		}
		return $out;
	}

	/**
	 * Most recent modified date of a published post in the term.
	 *
	 * @param \WP_Term $term Term.
	 */
	private function term_lastmod( \WP_Term $term ): string {
		$q = new \WP_Query(
			array(
				'post_type'              => 'any',
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'orderby'                => 'modified',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => $term->taxonomy,
						'terms'    => $term->term_id,
					),
				),
			)
		);
		return $q->posts ? get_post_modified_time( 'c', true, $q->posts[0] ) : '';
	}

	/** {@inheritDoc} */
	public function lastmod( int $page, int $per_page ): string {
		return '';
	}
}
