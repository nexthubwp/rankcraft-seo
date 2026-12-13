<?php
/**
 * Template variable replacement (%%title%%, %%sep%% ...).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Metadata;

use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces template variables against a post, term, user or request context.
 */
final class TemplateVars {

	/**
	 * Documented variables for the UI.
	 */
	public static function documented(): array {
		return array(
			'%%title%%'               => __( 'Post or page title', 'rankcraft-seo' ),
			'%%sitename%%'            => __( 'Site title', 'rankcraft-seo' ),
			'%%tagline%%'             => __( 'Site tagline', 'rankcraft-seo' ),
			'%%sep%%'                 => __( 'Separator', 'rankcraft-seo' ),
			'%%excerpt%%'             => __( 'Excerpt (auto-generated when empty)', 'rankcraft-seo' ),
			'%%category%%'            => __( 'Primary category', 'rankcraft-seo' ),
			'%%author%%'              => __( 'Author display name', 'rankcraft-seo' ),
			'%%date%%'                => __( 'Publish date / archive date', 'rankcraft-seo' ),
			'%%modified%%'            => __( 'Last modified date', 'rankcraft-seo' ),
			'%%focus_keyword%%'       => __( 'Focus keyword', 'rankcraft-seo' ),
			'%%page%%'                => __( 'Page number (e.g. "Page 2 of 4")', 'rankcraft-seo' ),
			'%%term%%'                => __( 'Term name', 'rankcraft-seo' ),
			'%%term_description%%'    => __( 'Term description', 'rankcraft-seo' ),
			'%%searchphrase%%'        => __( 'Search phrase', 'rankcraft-seo' ),
			'%%currentyear%%'         => __( 'Current year', 'rankcraft-seo' ),
			'%%pt_plural%%'           => __( 'Post type name (archive templates)', 'rankcraft-seo' ),
			'%%custom_field:name%%'   => __( 'Value of a custom field (replace "name")', 'rankcraft-seo' ),
		);
	}

	/**
	 * Replace.
	 *
	 * @param string $template Template.
	 * @param array  $ctx      Keys: post (WP_Post), term (WP_Term), user (WP_User), search (string), paged (int), max_pages (int), date (string).
	 */
	public static function replace( string $template, array $ctx = array() ): string {
		if ( false === strpos( $template, '%%' ) ) {
			return self::clean( $template );
		}
		$post = $ctx['post'] ?? null;
		$term = $ctx['term'] ?? null;
		$user = $ctx['user'] ?? null;
		$sep  = (string) Options::get( 'general.separator', '-' );

		$out = preg_replace_callback(
			'/%%([a-z_]+)(?::([A-Za-z0-9_\-]+))?%%/',
			static function ( $m ) use ( $post, $term, $user, $sep, $ctx ) {
				$var = $m[1];
				$arg = $m[2] ?? '';
				switch ( $var ) {
					case 'title':
						return $post ? wp_strip_all_tags( get_the_title( $post ) ) : ( $term ? $term->name : '' );
					case 'sitename':
						return wp_strip_all_tags( get_bloginfo( 'name' ) );
					case 'tagline':
						return wp_strip_all_tags( get_bloginfo( 'description' ) );
					case 'sep':
						return $sep;
					case 'excerpt':
						return $post ? self::excerpt( $post ) : '';
					case 'category':
						if ( $post ) {
							$cats = get_the_category( $post->ID );
							return $cats ? $cats[0]->name : '';
						}
						return $term ? $term->name : '';
					case 'author':
						if ( $user ) {
							return $user->display_name;
						}
						return $post ? (string) get_the_author_meta( 'display_name', (int) $post->post_author ) : '';
					case 'date':
						if ( ! empty( $ctx['date'] ) ) {
							return (string) $ctx['date'];
						}
						return $post ? get_the_date( '', $post ) : '';
					case 'modified':
						return $post ? get_the_modified_date( '', $post ) : '';
					case 'focus_keyword':
						if ( $post ) {
							return (string) PostMeta::get( $post->ID, 'focus_keyword' );
						}
						return $term ? (string) TermMeta::get( $term->term_id, 'focus_keyword' ) : '';
					case 'page':
						$paged = (int) ( $ctx['paged'] ?? 0 );
						$max   = (int) ( $ctx['max_pages'] ?? 0 );
						if ( $paged > 1 ) {
							/* translators: 1: current page, 2: total pages */
							return $max > 1 ? sprintf( __( 'Page %1$d of %2$d', 'rankcraft-seo' ), $paged, $max ) : sprintf( __( 'Page %d', 'rankcraft-seo' ), $paged );
						}
						return '';
					case 'term':
						return $term ? $term->name : '';
					case 'term_description':
						return $term ? wp_strip_all_tags( term_description( $term ) ) : '';
					case 'searchphrase':
						return (string) ( $ctx['search'] ?? get_search_query( false ) );
					case 'notfound':
						return __( 'Page not found', 'rankcraft-seo' );
					case 'currentyear':
						return wp_date( 'Y' );
					case 'pt_single':
						if ( $post ) {
							$obj = get_post_type_object( $post->post_type );
							return $obj ? $obj->labels->singular_name : '';
						}
						return '';
					case 'custom_field':
					case 'cf':
						if ( $post && '' !== $arg && ! is_protected_meta( $arg, 'post' ) ) {
							$v = get_post_meta( $post->ID, $arg, true );
							return is_scalar( $v ) ? (string) $v : '';
						}
						return '';
					default:
						/**
						 * Custom variable.
						 *
						 * @param string $value Replacement (default keeps the token).
						 * @param string $var   Variable name.
						 * @param array  $ctx   Context.
						 */
						return (string) apply_filters( 'rankcraft_seo_template_var', $m[0], $var, $ctx );
				}
			},
			$template
		);

		return self::clean( (string) $out );
	}

	/**
	 * Clean leftover separators and whitespace.
	 *
	 * @param string $text Text.
	 */
	public static function clean( string $text ): string {
		$sep  = preg_quote( (string) Options::get( 'general.separator', '-' ), '/' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		// Collapse repeated separators and trim separators at the edges.
		$text = preg_replace( '/(\s*' . $sep . '\s*){2,}/u', ' ' . stripslashes( $sep ) . ' ', $text );
		$text = preg_replace( '/^\s*' . $sep . '\s*|\s*' . $sep . '\s*$/u', '', $text );
		return trim( (string) $text );
	}

	/**
	 * Post excerpt, generated from content when empty.
	 *
	 * @param \WP_Post $post Post.
	 * @param int      $len  Max chars.
	 */
	public static function excerpt( \WP_Post $post, int $len = 156 ): string {
		if ( post_password_required( $post ) ) {
			return '';
		}
		$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
		$text = strip_shortcodes( $text );
		$text = excerpt_remove_blocks( $text );
		$text = preg_replace( '#</(p|h[1-6]|li|div|blockquote|figcaption|td|th)>|<br\s*/?>#i', ' ', $text );
		$text = wp_strip_all_tags( (string) $text, true );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( mb_strlen( $text ) > $len ) {
			$cut  = mb_substr( $text, 0, $len );
			$last = mb_strrpos( $cut, ' ' );
			$text = rtrim( false !== $last ? mb_substr( $cut, 0, $last ) : $cut, ' ,.;:' ) . '…';
		}
		return $text;
	}
}
