<?php
/**
 * HTML sitemap shortcode.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Sitemap;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * [rankcraft_html_sitemap] lists the content that is in the XML sitemap:
 * included post types (newest first, or by title for pages) and taxonomies.
 * Attributes: post_types="post,page" taxonomies="category" limit="200".
 */
final class HtmlSitemap {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_shortcode( 'rankcraft_html_sitemap', array( $this, 'render' ) );
	}

	/**
	 * Render.
	 *
	 * @param array|string $atts Attributes.
	 */
	public function render( $atts ): string {
		if ( ! Modules::enabled( 'sitemap' ) ) {
			return '';
		}
		$atts  = shortcode_atts( array( 'post_types' => '', 'taxonomies' => '', 'limit' => 200 ), (array) $atts, 'nexpress_html_sitemap' );
		$limit = max( 1, min( 2000, (int) $atts['limit'] ) );
		$pts   = '' !== $atts['post_types'] ? array_map( 'sanitize_key', explode( ',', (string) $atts['post_types'] ) ) : array_keys( array_filter( (array) Options::get( 'post_types', array() ), static fn( $c ) => ! empty( $c['sitemap'] ) && empty( $c['noindex'] ) ) );
		$taxes = '' !== $atts['taxonomies'] ? array_map( 'sanitize_key', explode( ',', (string) $atts['taxonomies'] ) ) : array_keys( array_filter( (array) Options::get( 'taxonomies', array() ), static fn( $c ) => ! empty( $c['sitemap'] ) && empty( $c['noindex'] ) ) );
		$exclude = array_filter( array_map( 'intval', preg_split( '/[\s,]+/', (string) Options::get( 'sitemap.exclude_posts', '' ) ) ?: array() ) );

		$html = '<div class="nxseo-html-sitemap">';
		foreach ( $pts as $pt ) {
			$obj = get_post_type_object( $pt );
			if ( ! $obj || ! $obj->public ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'    => $pt,
					'post_status'  => 'publish',
					'numberposts'  => $limit,
					'orderby'      => $obj->hierarchical ? 'title' : 'date',
					'order'        => $obj->hierarchical ? 'ASC' : 'DESC',
					'post__not_in' => $exclude,
					'has_password' => false,
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$html .= '<h2>' . esc_html( $obj->labels->name ) . '</h2><ul>';
			foreach ( $posts as $p ) {
				$html .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $p ) ) ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		foreach ( $taxes as $tax ) {
			$t = get_taxonomy( $tax );
			if ( ! $t || ! $t->public ) {
				continue;
			}
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true, 'number' => $limit ) );
			if ( ! is_array( $terms ) || ! $terms ) {
				continue;
			}
			$html .= '<h2>' . esc_html( $t->labels->name ) . '</h2><ul>';
			foreach ( $terms as $term ) {
				$html .= '<li><a href="' . esc_url( (string) get_term_link( $term ) ) . '">' . esc_html( $term->name ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		return $html . '</div>';
	}
}
