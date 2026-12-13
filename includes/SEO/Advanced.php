<?php
/**
 * Advanced frontend options.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\SEO;

use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Attachment redirects, head cleanup, external link attributes, author archive disabling.
 */
final class Advanced {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'redirects' ), 2 );
		add_action( 'init', array( $this, 'cleanup' ) );
		if ( Options::get( 'advanced.nofollow_external' ) || Options::get( 'advanced.open_external_blank' ) ) {
			add_filter( 'the_content', array( $this, 'external_links' ), 99 );
		}
	}

	/**
	 * Head cleanup.
	 */
	public function cleanup(): void {
		if ( Options::get( 'advanced.remove_shortlink' ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( Options::get( 'advanced.remove_rsd' ) ) {
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( Options::get( 'advanced.remove_generator' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
		}
	}

	/**
	 * Attachment → parent redirect; disabled author archives → home.
	 */
	public function redirects(): void {
		if ( is_attachment() && Options::get( 'advanced.redirect_attachments' ) ) {
			$post   = get_queried_object();
			$target = ( $post instanceof \WP_Post && $post->post_parent && 'publish' === get_post_status( $post->post_parent ) )
				? get_permalink( $post->post_parent )
				: home_url( '/' );
			wp_safe_redirect( $target, 301, 'RankCraft SEO' );
			exit;
		}
		if ( is_author() && Options::get( 'archives.author_disabled' ) ) {
			wp_safe_redirect( home_url( '/' ), 301, 'RankCraft SEO' );
			exit;
		}
	}

	/**
	 * Add rel/target to external links in content.
	 *
	 * @param string $content Content.
	 */
	public function external_links( $content ): string {
		$content = (string) $content;
		if ( false === stripos( $content, '<a ' ) || ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $content;
		}
		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$nofollow = (bool) Options::get( 'advanced.nofollow_external' );
		$blank    = (bool) Options::get( 'advanced.open_external_blank' );
		$p        = new \WP_HTML_Tag_Processor( $content );
		while ( $p->next_tag( 'a' ) ) {
			$href = (string) $p->get_attribute( 'href' );
			$link_host = wp_parse_url( $href, PHP_URL_HOST );
			if ( ! $link_host || $link_host === $host || ! preg_match( '#^https?://#i', $href ) ) {
				continue;
			}
			$rel = array_filter( explode( ' ', (string) $p->get_attribute( 'rel' ) ) );
			if ( $nofollow && ! in_array( 'nofollow', $rel, true ) && ! in_array( 'dofollow', $rel, true ) ) {
				$rel[] = 'nofollow';
			}
			if ( $blank && ! $p->get_attribute( 'target' ) ) {
				$p->set_attribute( 'target', '_blank' );
				$rel[] = 'noopener';
			}
			$rel = array_diff( array_unique( $rel ), array( 'dofollow' ) );
			if ( $rel ) {
				$p->set_attribute( 'rel', implode( ' ', $rel ) );
			}
		}
		return $p->get_updated_html();
	}
}
