<?php
/**
 * Extra SEO tweaks: category base, replytocom, image links, RSS.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\SEO;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\TemplateVars;

defined( 'ABSPATH' ) || exit;

/**
 * Settings → Advanced:
 * - Strip the category base (/category/news/ → /news/) with 301s from old URLs.
 * - Remove ?replytocom from comment reply links and redirect such URLs.
 * - nofollow links that point directly to image files.
 * - Content before/after each item in RSS feeds (with %%variables%%).
 */
final class Tweaks {

	/**
	 * Hooks.
	 */
	public function register(): void {
		if ( Options::get( 'advanced.strip_category_base' ) ) {
			add_filter( 'category_link', array( $this, 'category_link' ), 10, 2 );
			add_filter( 'category_rewrite_rules', array( $this, 'category_rules' ) );
			add_filter( 'query_vars', static fn( $v ) => array_merge( (array) $v, array( 'nxseo_category_redirect' ) ) );
			add_filter( 'request', array( $this, 'old_category_request' ) );
			foreach ( array( 'created_category', 'edited_category', 'delete_category' ) as $hook ) {
				add_action( $hook, array( self::class, 'schedule_flush' ) );
			}
		}
		add_action( 'rankcraft_seo_settings_updated', array( $this, 'maybe_flush' ) );
		add_action( 'init', array( $this, 'flush_if_scheduled' ), 99 );

		if ( Options::get( 'advanced.remove_replytocom' ) ) {
			add_filter( 'comment_reply_link', array( $this, 'replytocom_link' ) );
			add_action( 'template_redirect', array( $this, 'replytocom_redirect' ), 1 );
		}
		if ( Options::get( 'advanced.nofollow_image_links' ) ) {
			add_filter( 'the_content', array( $this, 'nofollow_images' ), 98 );
		}
		if ( '' !== trim( (string) Options::get( 'advanced.rss_before', '' ) ) || '' !== trim( (string) Options::get( 'advanced.rss_after', '' ) ) ) {
			add_filter( 'the_content_feed', array( $this, 'rss' ) );
			add_filter( 'the_excerpt_rss', array( $this, 'rss' ) );
		}
	}

	/**
	 * Remove the category base from links.
	 *
	 * @param string $link   Link.
	 * @param int    $cat_id Term ID.
	 */
	public function category_link( $link, $cat_id ): string {
		$base = (string) get_option( 'category_base' );
		$base = '' !== $base ? trim( $base, '/' ) : 'category';
		return (string) preg_replace( '#/' . preg_quote( $base, '#' ) . '/#', '/', (string) $link, 1 );
	}

	/**
	 * Rewrite rules for every category path, plus a catch-all for the old base.
	 *
	 * @param array $rules Default rules (replaced).
	 * @return array
	 */
	public function category_rules( $rules ): array {
		global $wp_rewrite;
		$out  = array();
		$cats = get_categories( array( 'hide_empty' => false ) );
		foreach ( $cats as $cat ) {
			$path = $cat->slug;
			if ( $cat->parent && $cat->parent !== $cat->cat_ID ) {
				$path = trim( (string) get_category_parents( $cat->parent, false, '/', true ), '/' ) . '/' . $cat->slug;
			}
			$q = 'index.php?category_name=' . $path;
			$out[ '(' . preg_quote( $path, '#' ) . ')/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
			$out[ '(' . preg_quote( $path, '#' ) . ')/' . $wp_rewrite->pagination_base . '/?([0-9]{1,})/?$' ] = 'index.php?category_name=$matches[1]&paged=$matches[2]';
			$out[ '(' . preg_quote( $path, '#' ) . ')/?$' ] = $q;
		}
		$base = (string) get_option( 'category_base' );
		$base = '' !== $base ? trim( $base, '/' ) : 'category';
		$out[ preg_quote( $base, '#' ) . '/(.+)$' ] = 'index.php?nxseo_category_redirect=$matches[1]';
		return $out;
	}

	/**
	 * 301 old /category/… URLs to the new ones.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function old_category_request( $vars ): array {
		$vars = (array) $vars;
		if ( ! empty( $vars['nxseo_category_redirect'] ) ) {
			$path = trim( (string) $vars['nxseo_category_redirect'], '/' );
			wp_safe_redirect( trailingslashit( home_url( user_trailingslashit( $path ) ) ), 301, 'RankCraft SEO' );
			exit;
		}
		return $vars;
	}

	/**
	 * Flush rewrite rules on the next request (category tree changed).
	 */
	public static function schedule_flush(): void {
		update_option( 'nexpress_seo_flush_rewrite', 1, true );
	}

	/**
	 * Flush when the category-base setting changed.
	 *
	 * @param array $settings Saved settings.
	 */
	public function maybe_flush( $settings ): void {
		$now  = ! empty( $settings['advanced']['strip_category_base'] );
		$prev = (bool) get_option( 'nexpress_seo_category_base_state', false );
		if ( $now !== $prev ) {
			update_option( 'nexpress_seo_category_base_state', $now, false );
			self::schedule_flush();
		}
	}

	/**
	 * Run a scheduled flush.
	 */
	public function flush_if_scheduled(): void {
		if ( get_option( 'nexpress_seo_flush_rewrite' ) ) {
			update_option( 'nexpress_seo_flush_rewrite', 0, true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Comment reply links without ?replytocom.
	 *
	 * @param string $link Link HTML.
	 */
	public function replytocom_link( $link ): string {
		return (string) preg_replace( '/href=([\'"])[^\'"]*?replytocom=\d+[^\'"]*?#([^\'"]+)\1/', 'href=$1#$2$1', (string) $link );
	}

	/**
	 * 301 ?replytocom=N URLs to the clean post URL.
	 */
	public function replytocom_redirect(): void {
		if ( isset( $_GET['replytocom'] ) && is_singular() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
			$url = remove_query_arg( 'replytocom' );
			wp_safe_redirect( $url, 301, 'RankCraft SEO' );
			exit;
		}
	}

	/**
	 * Add rel="nofollow" to links pointing at image files.
	 *
	 * @param string $content Content.
	 */
	public function nofollow_images( $content ): string {
		return (string) preg_replace_callback(
			'/<a\s([^>]*href=(["\'])[^"\']+\.(?:jpe?g|png|gif|webp|avif|svg)(?:\?[^"\']*)?\2[^>]*)>/i',
			static function ( $m ) {
				$attrs = $m[1];
				if ( preg_match( '/\brel=(["\'])([^"\']*)\1/i', $attrs, $r ) ) {
					if ( false !== stripos( $r[2], 'nofollow' ) ) {
						return $m[0];
					}
					$attrs = str_replace( $r[0], 'rel=' . $r[1] . trim( $r[2] . ' nofollow' ) . $r[1], $attrs );
				} else {
					$attrs .= ' rel="nofollow"';
				}
				return '<a ' . $attrs . '>';
			},
			(string) $content
		);
	}

	/**
	 * RSS content before/after.
	 *
	 * @param string $content Feed content.
	 */
	public function rss( $content ): string {
		$post = get_post();
		if ( ! $post ) {
			return (string) $content;
		}
		$vars = static function ( string $tpl ) use ( $post ): string {
			$tpl = strtr(
				$tpl,
				array(
					'%%postlink%%'  => '<a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>',
					'%%sitelink%%'  => '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>',
					'%%authorlink%%' => '<a href="' . esc_url( get_author_posts_url( (int) $post->post_author ) ) . '">' . esc_html( get_the_author_meta( 'display_name', (int) $post->post_author ) ) . '</a>',
				)
			);
			return wp_kses_post( TemplateVars::replace( $tpl, array( 'post' => $post ) ) );
		};
		$before = trim( (string) Options::get( 'advanced.rss_before', '' ) );
		$after  = trim( (string) Options::get( 'advanced.rss_after', '' ) );
		return ( '' !== $before ? '<p>' . $vars( $before ) . '</p>' : '' ) . $content . ( '' !== $after ? '<p>' . $vars( $after ) . '</p>' : '' );
	}
}
