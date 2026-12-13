<?php
/**
 * Sitemap provider contract.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * A sitemap provider produces one or more "{name}-sitemap{n}.xml" files.
 */
interface ProviderInterface {

	/**
	 * URL-safe name ([a-z0-9_-]).
	 */
	public function name(): string;

	/**
	 * Human label.
	 */
	public function label(): string;

	/**
	 * Total entries.
	 */
	public function count(): int;

	/**
	 * Entries for a page: list of [loc, lastmod?, images?, raw?].
	 *
	 * @param int $page     Page (1-based).
	 * @param int $per_page Per page.
	 */
	public function entries( int $page, int $per_page ): array;

	/**
	 * W3C datetime of the most recent change on a page, or ''.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Per page.
	 */
	public function lastmod( int $page, int $per_page ): string;

	/**
	 * Extra XML namespaces (prefix => URI).
	 */
	public function namespaces(): array;
}
