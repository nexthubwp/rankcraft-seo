<?php
/**
 * One-time move of data from RankCraft SEO Pro 1.0 to Free 1.1.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Database;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Crypto;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * RankCraft SEO 1.1 moved Redirections, the 404 Monitor, Local SEO, basic
 * WooCommerce SEO and the Search Console overview from Pro into Free.
 *
 * Tables: Pro 1.0 already stored redirects and the 404 log in
 * {prefix}nexpress_seo_redirects / _404_logs with the same columns Free 1.1
 * uses, so that data stays in place and is simply adopted by Free. Should a
 * site have them under the `nexpress_seo_pro_` prefix (pre-release builds),
 * rows are copied into the empty Free tables.
 *
 * Safety rules:
 * - Pro's options are only read, never changed or deleted, so the move can be undone.
 * - Nothing in Free is overwritten: a settings section is copied only if the
 *   site never saved it in Free; secrets only if Free has none.
 * - Every run is logged (Status & Tools → Migrations) with a snapshot for rollback.
 */
final class ProDataMigration {

	public const LOG_OPTION  = 'nexpress_seo_migration_log';
	public const DONE_OPTION = 'nexpress_seo_pro_data_migrated';

	/**
	 * Run once (idempotent).
	 *
	 * @param bool $force Run even if a previous run completed.
	 * @return array<string,mixed>|null Log entry, or null when there was nothing to do.
	 */
	public static function run( bool $force = false ): ?array {
		if ( ! $force && get_option( self::DONE_OPTION ) ) {
			return null;
		}
		$plan = self::preview();
		update_option( self::DONE_OPTION, RANKCRAFT_SEO_DB_VERSION, false );
		if ( ! $plan['has_pro_data'] ) {
			return null;
		}

		$entry = array(
			'id'       => 'pro-data-' . gmdate( 'YmdHis' ),
			'time'     => time(),
			'type'     => 'pro_to_free',
			'tables'   => array(),
			'settings' => array(),
			'secrets'  => array(),
			'snapshot' => array( 'settings' => get_option( Options::OPTION, array() ) ),
		);

		foreach ( array( 'redirects', '404_logs' ) as $t ) {
			if ( 'copy' === $plan['tables'][ $t ]['action'] ) {
				$entry['tables'][ $t ] = self::copy_table( $t );
			}
		}

		$incoming = array();
		foreach ( $plan['settings'] as $section => $info ) {
			if ( 'copy' === $info['action'] ) {
				$incoming = Options::merge( $incoming, $info['values'] );
				$entry['settings'][] = $section;
			}
		}
		if ( isset( $incoming['analytics']['gsc_client_id'] ) ) {
			// OAuth credentials are no longer settings; keep Pro's as the read-only legacy configuration.
			\RankCraftSEO\Google\OAuthConfig::store_legacy_client_id( (string) $incoming['analytics']['gsc_client_id'] );
			unset( $incoming['analytics']['gsc_client_id'] );
		}
		if ( $incoming ) {
			Options::update( $incoming );
		}

		foreach ( $plan['secrets'] as $free_option => $info ) {
			if ( 'copy' !== $info['action'] ) {
				continue;
			}
			$raw = (string) get_option( $info['from'], '' );
			if ( $info['encrypted'] ) {
				$plain = Crypto::decrypt_pro_v1( $raw );
				if ( '' === $plain ) {
					continue;
				}
				Crypto::put( $free_option, $plain );
			} else {
				update_option( $free_option, get_option( $info['from'] ), false );
			}
			$entry['secrets'][] = $free_option;
		}

		$log   = (array) get_option( self::LOG_OPTION, array() );
		$log[] = $entry;
		update_option( self::LOG_OPTION, array_slice( $log, -20 ), false );
		ActivityLog::add(
			'migration',
			__( 'Moved Redirections, 404 Monitor, Local SEO, WooCommerce and Search Console data from RankCraft SEO Pro into Free.', 'rankcraft-seo' ),
			array(
				'tables'   => $entry['tables'],
				'settings' => $entry['settings'],
			)
		);
		return $entry;
	}

	/**
	 * What a run would do, without changing anything.
	 *
	 * @return array<string,mixed>
	 */
	public static function preview(): array {
		$plan = array(
			'has_pro_data' => false,
			'tables'       => array(),
			'settings'     => array(),
			'secrets'      => array(),
		);

		foreach ( array( 'redirects', '404_logs' ) as $t ) {
			$pro    = self::pro_table( $t );
			$exists = self::table_exists( $pro );
			$rows   = $exists ? self::count( $pro ) : 0;
			$free   = self::table_exists( Migrator::table( $t ) ) ? self::count( Migrator::table( $t ) ) : 0;
			$plan['tables'][ $t ] = array(
				'pro_rows'  => $rows,
				'free_rows' => $free,
				'action'    => ( $rows > 0 && 0 === $free ) ? 'copy' : ( $rows > 0 ? 'skip_free_not_empty' : ( $free > 0 ? 'in_place' : 'none' ) ),
			);
			$plan['has_pro_data'] = $plan['has_pro_data'] || $rows > 0;
		}

		$pro_settings = get_option( 'nexpress_seo_pro_settings', array() );
		$free_stored  = get_option( Options::OPTION, array() );
		$free_stored  = is_array( $free_stored ) ? $free_stored : array();
		if ( is_array( $pro_settings ) && $pro_settings ) {
			$plan['has_pro_data'] = true;
			foreach ( self::map_settings( $pro_settings ) as $section => $values ) {
				$already = array_key_exists( $section, $free_stored );
				$plan['settings'][ $section ] = array(
					'action' => $already ? 'skip_free_saved' : 'copy',
					'values' => $values,
				);
			}
		}

		$secrets = array(
			'nexpress_seo_gsc_secret'  => array( 'from' => 'nexpress_seo_pro_gsc_secret', 'encrypted' => true ),
			'nexpress_seo_gsc_tokens'  => array( 'from' => 'nexpress_seo_pro_gsc_tokens', 'encrypted' => true ),
			'nexpress_seo_gsc_account' => array( 'from' => 'nexpress_seo_pro_gsc_account', 'encrypted' => false ),
		);
		foreach ( $secrets as $free_option => $info ) {
			$has_pro  = (bool) get_option( $info['from'] );
			$has_free = (bool) get_option( $free_option );
			$plan['secrets'][ $free_option ] = $info + array( 'action' => $has_pro && ! $has_free ? 'copy' : ( $has_pro ? 'skip_free_set' : 'none' ) );
			$plan['has_pro_data'] = $plan['has_pro_data'] || $has_pro;
		}
		return $plan;
	}

	/**
	 * Undo a logged run: remove copied rows, restore the settings snapshot,
	 * delete copied secrets. Pro's data was never touched.
	 *
	 * @param string $id Log entry id.
	 */
	public static function rollback( string $id ): bool {
		global $wpdb;
		$log = (array) get_option( self::LOG_OPTION, array() );
		foreach ( $log as $i => $entry ) {
			if ( ( $entry['id'] ?? '' ) !== $id || ! empty( $entry['rolled_back'] ) ) {
				continue;
			}
			foreach ( (array) ( $entry['tables'] ?? array() ) as $t => $range ) {
				if ( empty( $range['max_id'] ) || ! in_array( $t, array( 'redirects', '404_logs' ), true ) ) {
					continue;
				}
				$table = Migrator::table( $t );
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id BETWEEN %d AND %d", (int) $range['min_id'], (int) $range['max_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			}
			if ( isset( $entry['snapshot']['settings'] ) ) {
				update_option( Options::OPTION, $entry['snapshot']['settings'], true );
				Options::flush();
			}
			foreach ( (array) ( $entry['secrets'] ?? array() ) as $opt ) {
				delete_option( (string) $opt );
			}
			$log[ $i ]['rolled_back'] = time();
			unset( $log[ $i ]['snapshot'] );
			update_option( self::LOG_OPTION, $log, false );
			ActivityLog::add( 'migration', __( 'Rolled back the Pro → Free data move.', 'rankcraft-seo' ) );
			return true;
		}
		return false;
	}

	/**
	 * Log for the admin UI (snapshots stripped).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function log(): array {
		$out = array();
		foreach ( (array) get_option( self::LOG_OPTION, array() ) as $entry ) {
			unset( $entry['snapshot'], $entry['changes'] );
			$out[] = $entry;
		}
		return array_reverse( $out );
	}

	/**
	 * Map Pro 1.0 settings to Free 1.1 sections.
	 *
	 * @param array $pro Pro settings.
	 * @return array<string,array>
	 */
	private static function map_settings( array $pro ): array {
		$out = array();
		if ( isset( $pro['redirects'] ) && is_array( $pro['redirects'] ) ) {
			$r                   = $pro['redirects'];
			$out['redirections'] = array( 'redirections' => array_intersect_key( $r, array_flip( array( 'log_referrer', 'max_404_rows', 'ignore_404' ) ) ) );
			$out['modules']      = array(
				'modules' => array(
					'redirections' => (bool) ( $r['enabled'] ?? true ),
					'monitor_404'  => (bool) ( $r['monitor_404'] ?? true ),
				),
			);
		}
		if ( isset( $pro['local'] ) && is_array( $pro['local'] ) ) {
			$l            = $pro['local'];
			$out['local'] = array( 'local' => array_diff_key( $l, array( 'enabled' => 1 ) ) );
			if ( ! empty( $l['enabled'] ) ) {
				$out['modules']['modules']['local_seo'] = true;
			}
		}
		if ( isset( $pro['woo'] ) && is_array( $pro['woo'] ) ) {
			$w                  = $pro['woo'];
			$out['woocommerce'] = array(
				'woocommerce' => array(
					'product_schema'   => (bool) ( $w['enabled'] ?? true ),
					'remove_wc_schema' => (bool) ( $w['remove_wc_schema'] ?? true ),
					'noindex_cart'     => (bool) ( $w['noindex_cart'] ?? true ),
				),
			);
		}
		if ( isset( $pro['gsc'] ) && is_array( $pro['gsc'] ) ) {
			$out['analytics'] = array(
				'analytics' => array(
					'gsc_client_id' => (string) ( $pro['gsc']['client_id'] ?? '' ),
					'gsc_property'  => (string) ( $pro['gsc']['property'] ?? '' ),
				),
			);
		}
		return $out;
	}

	/**
	 * Copy all rows from a Pro table into the (empty) Free table.
	 *
	 * @param string $t Table suffix.
	 * @return array{rows:int,min_id:int,max_id:int}
	 */
	private static function copy_table( string $t ): array {
		global $wpdb;
		$from = self::pro_table( $t );
		$to   = Migrator::table( $t );
		$cols = 'redirects' === $t
			? 'source, source_hash, match_type, target, code, status, hits, last_hit, notes, created_at, updated_at'
			: 'url, url_hash, referrer, user_agent, hits, first_seen, last_seen';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- Table/column names are constants.
		$wpdb->query( "INSERT INTO {$to} ({$cols}) SELECT {$cols} FROM {$from} ORDER BY id ASC" );
		$min = (int) $wpdb->get_var( "SELECT MIN(id) FROM {$to}" );
		$max = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$to}" );
		$n   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$to}" );
		// phpcs:enable
		return array(
			'rows'   => $n,
			'min_id' => $min,
			'max_id' => $max,
		);
	}

	/**
	 * Pro table name.
	 *
	 * @param string $t Suffix.
	 */
	private static function pro_table( string $t ): string {
		global $wpdb;
		return $wpdb->prefix . 'nexpress_seo_pro_' . $t;
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Row count.
	 *
	 * @param string $table Table.
	 */
	private static function count( string $table ): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}
}
