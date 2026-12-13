<?php
/**
 * Virtual robots.txt management.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\SEO;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Sitemap\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Robots.txt.
 */
final class Robots {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'robots_txt', array( $this, 'filter' ), 99, 2 );
	}

	/**
	 * Build robots.txt content.
	 *
	 * @param string $output Core output.
	 * @param bool   $public Site public.
	 */
	public function filter( $output, $public ): string {
		return self::build( (string) $output, (bool) $public );
	}

	/**
	 * Build (also used for the admin preview).
	 *
	 * @param string $core   WordPress core robots.txt output.
	 * @param bool   $public Whether the site is public.
	 */
	public static function build( string $core, bool $public ): string {
		$custom = trim( (string) Options::get( 'robots_txt.custom', '' ) );
		// Remove core sitemap references; we print our own.
		$core   = preg_replace( '/^Sitemap:.*$/mi', '', $core );
		$output = '' !== $custom && $public ? $custom : trim( (string) $core );
		if ( $public && Sitemap::enabled() && Options::get( 'robots_txt.include_sitemap' ) ) {
			$output .= "\n\nSitemap: " . Sitemap::url();
		}
		return trim( preg_replace( "/\n{3,}/", "\n\n", $output ) ) . "\n";
	}

	/**
	 * Whether a physical robots.txt overrides the virtual one.
	 */
	public static function physical_file_exists(): bool {
		return file_exists( ABSPATH . 'robots.txt' );
	}

	/**
	 * Preview text as WordPress would serve it.
	 */
	public static function preview(): string {
		$public = (bool) get_option( 'blog_public' );
		$core   = "User-agent: *\n";
		if ( ! $public ) {
			$core .= "Disallow: /\n";
		} else {
			$path  = (string) wp_parse_url( site_url(), PHP_URL_PATH );
			$core .= "Disallow: {$path}/wp-admin/\nAllow: {$path}/wp-admin/admin-ajax.php\n";
		}
		/** This filter is documented in wp-includes/functions.php */
		return (string) apply_filters( 'robots_txt', $core, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}
}
