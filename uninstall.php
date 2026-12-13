<?php
/**
 * Uninstall RankCraft SEO.
 *
 * By default all SEO data is preserved. Data is removed only when the site
 * owner enabled Settings → Other → "Remove all data on uninstall".
 *
 * @package RankCraftSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove data for the current site if opted in.
 */
function nexpress_seo_uninstall_site(): void {
	global $wpdb;
	$settings = get_option( 'nexpress_seo_settings', array() );
	if ( empty( $settings['other']['remove_data_on_uninstall'] ) ) {
		return;
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_nxseo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_nxseo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", 'nexpress_seo_dismissed' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'nexpress_seo_' ) . '%', $wpdb->esc_like( '_transient_nxseo_' ) . '%', $wpdb->esc_like( '_transient_timeout_nxseo_' ) . '%' ) );
	foreach ( array( 'activity_logs', 'migration_backup' ) as $t ) {
		$table = $wpdb->prefix . 'nexpress_seo_' . $t;
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	// phpcs:enable
	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( 'nexpress_seo_manage' );
		$role->remove_cap( 'nexpress_seo_edit' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $nexpress_seo_site ) {
		switch_to_blog( (int) $nexpress_seo_site );
		nexpress_seo_uninstall_site();
		restore_current_blog();
	}
} else {
	nexpress_seo_uninstall_site();
}
