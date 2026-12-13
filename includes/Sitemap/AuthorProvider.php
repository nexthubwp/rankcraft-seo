<?php
/**
 * Author sitemap provider.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Authors with at least one published post.
 */
class AuthorProvider implements ProviderInterface {

	/** {@inheritDoc} */
	public function name(): string {
		return 'author';
	}

	/** {@inheritDoc} */
	public function label(): string {
		return __( 'Authors', 'rankcraft-seo' );
	}

	/** {@inheritDoc} */
	public function namespaces(): array {
		return array();
	}

	/**
	 * Query args.
	 */
	private function args(): array {
		return array(
			'has_published_posts' => array( 'post' ),
			'fields'              => array( 'ID' ),
			'orderby'             => 'ID',
		);
	}

	/** {@inheritDoc} */
	public function count(): int {
		$q = new \WP_User_Query( array_merge( $this->args(), array( 'number' => 1, 'count_total' => true ) ) );
		return (int) $q->get_total();
	}

	/** {@inheritDoc} */
	public function entries( int $page, int $per_page ): array {
		$q   = new \WP_User_Query( array_merge( $this->args(), array( 'number' => $per_page, 'paged' => $page ) ) );
		$out = array();
		foreach ( $q->get_results() as $u ) {
			$out[] = array( 'loc' => get_author_posts_url( (int) $u->ID ) );
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function lastmod( int $page, int $per_page ): string {
		return '';
	}
}
