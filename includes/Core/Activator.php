<?php
/**
 * Activation / deactivation.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

use RankCraftSEO\Database\Migrator;
use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Activation routines.
 */
final class Activator {

	/**
	 * Activation.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$sites = get_sites( array( 'fields' => 'ids', 'number' => 500 ) );
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}
		self::activate_site();
	}

	/**
	 * Per-site activation.
	 */
	public static function activate_site(): void {
		Migrator::install();
		if ( false === get_option( Options::OPTION, false ) ) {
			add_option( Options::OPTION, array(), '', true );
		}
		Capabilities::sync_roles();
		update_option( 'nexpress_seo_flush_rewrite', 1, true );
		if ( false === get_option( 'nexpress_seo_installed_at', false ) ) {
			add_option( 'nexpress_seo_installed_at', time(), '', false );
		}
	}

	/**
	 * Multisite: set up a newly created site when RankCraft SEO is network-active.
	 *
	 * @param \WP_Site $site New site.
	 */
	public static function new_site( $site ): void {
		if ( ! $site instanceof \WP_Site || ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! $site instanceof \WP_Site || ! is_plugin_active_for_network( RANKCRAFT_SEO_BASENAME ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::activate_site();
		restore_current_blog();
	}

	/**
	 * Deactivation — never deletes data.
	 *
	 * @param bool $network_wide Network deactivation.
	 */
	public static function deactivate( $network_wide = false ): void {
		$hooks = array( 'nexpress_seo_daily', 'nexpress_seo_404_cleanup', 'nexpress_seo_gsc_sync' );
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 500 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				array_map( 'wp_clear_scheduled_hook', $hooks );
				delete_option( 'rewrite_rules' );
				restore_current_blog();
			}
			return;
		}
		flush_rewrite_rules( false );
		array_map( 'wp_clear_scheduled_hook', $hooks );
	}
}
