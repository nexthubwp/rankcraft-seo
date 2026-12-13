<?php
/**
 * Public template functions.
 *
 * @package RankCraftSEO
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'rankcraft_seo_breadcrumbs' ) ) {
	/**
	 * Print (or return) the breadcrumb trail.
	 *
	 * @param bool $echo Whether to echo. Default true.
	 * @return string
	 */
	function rankcraft_seo_breadcrumbs( bool $echo = true ): string {
		$html = \RankCraftSEO\Breadcrumbs\Breadcrumbs::instance()->render();
		if ( $echo ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
		}
		return $html;
	}
}

if ( ! function_exists( 'rankcraft_seo' ) ) {
	/**
	 * Access the main plugin container.
	 *
	 * @return \RankCraftSEO\Core\Plugin|null
	 */
	function rankcraft_seo(): ?\RankCraftSEO\Core\Plugin {
		return \RankCraftSEO\Core\Plugin::instance();
	}
}

/*
 * Names used before RankCraft SEO 2.0 (NexPress SEO). Themes may still call them.
 */
if ( ! function_exists( 'nexpress_seo_breadcrumbs' ) ) {
	/**
	 * Deprecated alias of rankcraft_seo_breadcrumbs().
	 *
	 * @param bool $echo Whether to echo. Default true.
	 * @return string
	 */
	function nexpress_seo_breadcrumbs( bool $echo = true ): string {
		return rankcraft_seo_breadcrumbs( $echo );
	}
}

if ( ! function_exists( 'nexpress_seo' ) ) {
	/**
	 * Deprecated alias of rankcraft_seo().
	 *
	 * @return \RankCraftSEO\Core\Plugin|null
	 */
	function nexpress_seo(): ?\RankCraftSEO\Core\Plugin {
		return rankcraft_seo();
	}
}
