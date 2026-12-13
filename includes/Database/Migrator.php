<?php
/**
 * Versioned database migrations.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Free creates only the tables it needs: activity log and migration backups.
 * Pro owns its own tables (redirects, 404 logs, audits, analytics cache).
 */
final class Migrator {

	public const VERSION_OPTION = 'nexpress_seo_db_version';

	/**
	 * Table name helper.
	 *
	 * @param string $name Short name.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'nexpress_seo_' . $name;
	}

	/**
	 * Run upgrades when the stored version is behind.
	 */
	public static function maybe_upgrade(): void {
		$installed = get_option( self::VERSION_OPTION, '0' );
		if ( version_compare( (string) $installed, RANKCRAFT_SEO_DB_VERSION, '<' ) ) {
			self::install();
		}
	}

	/**
	 * Create/upgrade tables with dbDelta (idempotent).
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$activity  = self::table( 'activity_logs' );
		$backup    = self::table( 'migration_backup' );
		$redirects = self::table( 'redirects' );
		$logs      = self::table( '404_logs' );
		$links     = self::table( 'links' );

		$sql = "CREATE TABLE {$activity} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(40) NOT NULL DEFAULT '',
			message text NOT NULL,
			context longtext NULL,
			PRIMARY KEY  (id),
			KEY type (type),
			KEY created_at (created_at)
		) {$charset};
		CREATE TABLE {$backup} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			batch varchar(40) NOT NULL,
			object_type varchar(10) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			meta_key varchar(191) NOT NULL,
			had_value tinyint(1) NOT NULL DEFAULT 0,
			old_value longtext NULL,
			PRIMARY KEY  (id),
			KEY batch (batch),
			KEY object (object_type, object_id)
		) {$charset};
		CREATE TABLE {$redirects} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(2000) NOT NULL,
			source_hash char(32) NOT NULL,
			match_type varchar(10) NOT NULL DEFAULT 'exact',
			target varchar(2000) NOT NULL DEFAULT '',
			code smallint(3) unsigned NOT NULL DEFAULT 301,
			status varchar(10) NOT NULL DEFAULT 'active',
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime NULL,
			notes varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY source_hash (source_hash),
			KEY match_type (match_type, status)
		) {$charset};
		CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url varchar(2000) NOT NULL,
			url_hash char(32) NOT NULL,
			referrer varchar(2000) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY last_seen (last_seen)
		) {$charset};
		CREATE TABLE {$links} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			target_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			url varchar(2000) NOT NULL,
			type varchar(10) NOT NULL DEFAULT 'internal',
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY target_post_id (target_post_id)
		) {$charset};";

		dbDelta( $sql );
		update_option( self::VERSION_OPTION, RANKCRAFT_SEO_DB_VERSION, true ); // Read on every request: autoload.

		// 1.1.0: Redirections, 404 Monitor, Local SEO, WooCommerce and Search Console moved from Pro to Free.
		ProDataMigration::run();
		// 1.1.0: restore %%variables%% damaged by the 1.0.x sanitizer.
		TemplateRepair::run();
	}

	/**
	 * Drop Free tables (used only by opt-in complete removal).
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( array( 'activity_logs', 'migration_backup', 'redirects', '404_logs', 'links' ) as $t ) {
			$name = self::table( $t );
			$wpdb->query( "DROP TABLE IF EXISTS {$name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- Table name built from prefix + constant.
		}
	}
}
