<?php
/**
 * Google Analytics 4 tag.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the GA4 gtag snippet when a Measurement ID (G-XXXX) is set in
 * Analytics settings. Off by default; nothing is sent unless the site owner
 * enters an ID. Administrators can be excluded from tracking.
 */
final class Analytics {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue gtag.js and its configuration.
	 */
	public function enqueue(): void {
		$id = (string) Options::get( 'analytics.ga4_id', '' );
		if ( ! Modules::enabled( 'analytics' ) || '' === $id || is_admin() ) {
			return;
		}
		if ( Options::get( 'analytics.ga4_exclude_admins' ) && current_user_can( 'manage_options' ) ) {
			return;
		}
		/**
		 * Whether to print the GA4 tag on this request (e.g. for a consent plugin).
		 *
		 * @param bool   $print Print.
		 * @param string $id    Measurement ID.
		 */
		if ( ! apply_filters( 'rankcraft_seo_ga4_print', true, $id ) ) {
			return;
		}
		wp_enqueue_script( 'rankcraft-seo-gtag', 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $id ), array(), null, array( 'strategy' => 'async', 'in_footer' => false ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google serves the current version.
		wp_add_inline_script( 'rankcraft-seo-gtag', 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config",' . wp_json_encode( $id ) . ');' );
	}
}
