<?php
/**
 * Detects other SEO plugins to avoid duplicate output.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Integrations;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Conflict detection. Never deactivates other plugins.
 */
final class Conflicts {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'wp_ajax_nexpress_seo_dismiss_notice', array( $this, 'dismiss' ) );
	}

	/**
	 * Active conflicting plugins.
	 *
	 * @return array<string,string> slug => name
	 */
	public static function active(): array {
		$found = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$found['yoast'] = 'Yoast SEO';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$found['rankmath'] = 'Rank Math SEO';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			$found['aioseo'] = 'All in One SEO';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			$found['seopress'] = 'SEOPress';
		}
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			$found['tsf'] = 'The SEO Framework';
		}
		if ( defined( 'SQ_VERSION' ) ) {
			$found['squirrly'] = 'Squirrly SEO';
		}
		/**
		 * Filter detected SEO plugin conflicts.
		 *
		 * @param array $found Found.
		 */
		return apply_filters( 'rankcraft_seo_conflicts', $found );
	}

	/**
	 * Should RankCraft print frontend SEO tags?
	 */
	public static function should_output(): bool {
		return empty( self::active() ) || (bool) Options::get( 'general.output_on_conflict' );
	}

	/**
	 * Dismissible admin notice.
	 */
	public function notice(): void {
		if ( ! Capabilities::can_manage() ) {
			return;
		}
		$active = self::active();
		if ( ! $active ) {
			return;
		}
		$key = 'conflict_' . md5( implode( ',', array_keys( $active ) ) );
		$dismissed = (array) get_user_meta( get_current_user_id(), 'nexpress_seo_dismissed', true );
		if ( in_array( $key, $dismissed, true ) ) {
			return;
		}
		$msg = Options::get( 'general.output_on_conflict' )
			/* translators: %s: plugin names */
			? __( 'RankCraft SEO detected %s. Both plugins are printing SEO tags, which can create duplicate titles, descriptions and schema. Deactivate one of them, or turn off "Output tags when another SEO plugin is active" in RankCraft SEO → Settings.', 'rankcraft-seo' )
			/* translators: %s: plugin names */
			: __( 'RankCraft SEO detected %s. To prevent duplicate metadata, RankCraft SEO is not printing frontend SEO tags. Import your data from RankCraft SEO → Import & Export, then deactivate the other plugin.', 'rankcraft-seo' );
		$nonce = wp_create_nonce( 'nexpress_seo_dismiss' );
		printf(
			'<div class="notice notice-warning is-dismissible rankcraft-seo-notice" data-key="%1$s" data-nonce="%2$s"><p>%3$s</p></div>',
			esc_attr( $key ),
			esc_attr( $nonce ),
			esc_html( sprintf( $msg, implode( ', ', $active ) ) )
		);
		// Inline persistence for the dismiss button (no external script needed).
		wp_print_inline_script_tag(
			"document.addEventListener('click',function(e){var b=e.target.closest('.rankcraft-seo-notice .notice-dismiss');if(!b)return;var n=b.closest('.rankcraft-seo-notice');var d=new FormData();d.append('action','nexpress_seo_dismiss_notice');d.append('key',n.dataset.key);d.append('_ajax_nonce',n.dataset.nonce);fetch(ajaxurl,{method:'POST',body:d,credentials:'same-origin'});});"
		);
	}

	/**
	 * Persist a dismissed notice per user.
	 */
	public function dismiss(): void {
		check_ajax_referer( 'nexpress_seo_dismiss' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( null, 403 );
		}
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			wp_send_json_error( null, 400 );
		}
		$dismissed   = (array) get_user_meta( get_current_user_id(), 'nexpress_seo_dismissed', true );
		$dismissed[] = $key;
		update_user_meta( get_current_user_id(), 'nexpress_seo_dismissed', array_values( array_unique( array_filter( $dismissed ) ) ) );
		wp_send_json_success();
	}
}
