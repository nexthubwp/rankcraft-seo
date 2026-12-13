<?php
/**
 * Import redirects from Rank Math and the Redirection plugin.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Redirects;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Database\Migrator;
use RankCraftSEO\Database\ProDataMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the other plugin's table directly (the plugin need not be active),
 * converts each rule, skips duplicates of existing RankCraft rules, and logs
 * the created IDs so the import can be rolled back.
 */
final class Importer {

	/**
	 * Sources with a detected table.
	 *
	 * @return array<string,array{label:string,table:string,rows:int}>
	 */
	public static function sources(): array {
		global $wpdb;
		$out = array();
		foreach ( array(
			'rankmath'    => array( 'Rank Math', $wpdb->prefix . 'rank_math_redirections' ),
			'redirection' => array( 'Redirection', $wpdb->prefix . 'redirection_items' ),
		) as $id => [ $label, $table ] ) {
			$exists = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$out[ $id ] = array(
				'label' => $label,
				'table' => $table,
				'rows'  => $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) : 0, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			);
		}
		return $out;
	}

	/**
	 * Convert source rows to RankCraft rule input.
	 *
	 * @param string $source rankmath|redirection.
	 * @return array{rules:array<int,array>,skipped:array<int,string>}
	 */
	private static function read( string $source ): array {
		global $wpdb;
		$src = self::sources()[ $source ] ?? null;
		if ( ! $src || ! $src['rows'] ) {
			return array( 'rules' => array(), 'skipped' => array() );
		}
		$t       = $src['table'];
		$rules   = array();
		$skipped = array();
		$allowed = Repository::allowed_matches();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( 'rankmath' === $source ) {
			$map = array( 'exact' => 'exact', 'contains' => 'contains', 'start' => 'starts', 'end' => 'ends', 'regex' => 'regex' );
			foreach ( (array) $wpdb->get_results( "SELECT sources, url_to, header_code, status FROM {$t} LIMIT 5000", ARRAY_A ) as $r ) {
				foreach ( self::unserialize_safe( $r['sources'] ) as $src_rule ) {
					if ( ! is_array( $src_rule ) ) {
						continue;
					}
					$cmp   = $map[ $src_rule['comparison'] ?? 'exact' ] ?? 'exact';
					$input = array(
						// Rank Math stores patterns relative to the site root ("old-page"); exact and starts-with need the leading slash here.
						'source'     => in_array( $cmp, array( 'exact', 'starts' ), true ) ? '/' . ltrim( (string) ( $src_rule['pattern'] ?? '' ), '/' ) : (string) ( $src_rule['pattern'] ?? '' ),
						'match_type' => $cmp,
						'target'     => (string) $r['url_to'],
						'code'       => (int) $r['header_code'],
						'status'     => 'active' === $r['status'] ? 'active' : 'inactive',
						'notes'      => 'Imported from Rank Math',
					);
					if ( ! in_array( $cmp, $allowed, true ) ) {
						$skipped[] = $input['source'] . ' (' . $cmp . ')';
						continue;
					}
					$rules[] = $input;
				}
			}
		} else {
			foreach ( (array) $wpdb->get_results( "SELECT url, action_data, action_code, action_type, regex, status FROM {$t} LIMIT 5000", ARRAY_A ) as $r ) {
				if ( 'url' !== $r['action_type'] && 'error' !== $r['action_type'] ) {
					$skipped[] = (string) $r['url'] . ' (' . $r['action_type'] . ')';
					continue;
				}
				$cmp    = $r['regex'] ? 'regex' : 'exact';
				$data   = self::unserialize_safe( $r['action_data'] );
				$target = is_serialized( (string) $r['action_data'] ) ? (string) ( $data['url'] ?? '' ) : (string) $r['action_data'];
				if ( ! in_array( $cmp, $allowed, true ) ) {
					$skipped[] = (string) $r['url'] . ' (regex)';
					continue;
				}
				$rules[] = array(
					'source'     => $cmp === 'regex' ? trim( (string) $r['url'], '^$' ) : (string) $r['url'],
					'match_type' => $cmp,
					'target'     => 'error' === $r['action_type'] ? '' : $target,
					'code'       => (int) $r['action_code'],
					'status'     => 'enabled' === $r['status'] ? 'active' : 'inactive',
					'notes'      => 'Imported from Redirection',
				);
			}
		}
		// phpcs:enable
		return array( 'rules' => $rules, 'skipped' => $skipped );
	}

	/**
	 * Preview: what would be created, duplicates and invalid rules.
	 *
	 * @param string $source Source.
	 */
	public static function preview( string $source ): array {
		$data = self::read( $source );
		$new  = 0;
		$dup  = 0;
		$bad  = array();
		foreach ( $data['rules'] as $in ) {
			$v = Repository::validate( $in );
			if ( is_wp_error( $v ) ) {
				if ( 'nxseo_redirect_dupe' === $v->get_error_code() ) {
					++$dup;
				} else {
					$bad[] = $in['source'] . ': ' . $v->get_error_message();
				}
				continue;
			}
			++$new;
		}
		return array(
			'source'      => $source,
			'found'       => count( $data['rules'] ) + count( $data['skipped'] ),
			'new'         => $new,
			'duplicates'  => $dup,
			'invalid'     => array_slice( $bad, 0, 50 ),
			'unsupported' => array_slice( $data['skipped'], 0, 50 ),
		);
	}

	/**
	 * Import (creates only new, valid rules).
	 *
	 * @param string $source Source.
	 */
	public static function import( string $source ): array {
		$data    = self::read( $source );
		$created = array();
		$failed  = 0;
		foreach ( $data['rules'] as $in ) {
			$res = Repository::create( $in );
			if ( is_wp_error( $res ) ) {
				++$failed;
				continue;
			}
			$created[] = (int) $res['id'];
		}
		$entry = array(
			'id'      => 'redirects-' . $source . '-' . gmdate( 'YmdHis' ),
			'time'    => time(),
			'type'    => 'redirects_import',
			'source'  => $source,
			'created' => $created,
			'failed'  => $failed,
			'skipped' => count( $data['skipped'] ),
		);
		$log   = (array) get_option( ProDataMigration::LOG_OPTION, array() );
		$log[] = $entry;
		update_option( ProDataMigration::LOG_OPTION, array_slice( $log, -20 ), false );
		/* translators: 1: count, 2: source */
		ActivityLog::add( 'redirect', sprintf( __( 'Imported %1$d redirects from %2$s', 'rankcraft-seo' ), count( $created ), self::sources()[ $source ]['label'] ?? $source ) );
		return $entry;
	}

	/**
	 * Roll back an import (deletes the rules it created).
	 *
	 * @param string $id Log id.
	 */
	public static function rollback( string $id ): bool {
		$log = (array) get_option( ProDataMigration::LOG_OPTION, array() );
		foreach ( $log as $i => $entry ) {
			if ( ( $entry['id'] ?? '' ) === $id && 'redirects_import' === ( $entry['type'] ?? '' ) && empty( $entry['rolled_back'] ) ) {
				Repository::delete( array_map( 'intval', (array) $entry['created'] ) );
				$log[ $i ]['rolled_back'] = time();
				update_option( ProDataMigration::LOG_OPTION, $log, false );
				ActivityLog::add( 'redirect', __( 'Rolled back a redirect import.', 'rankcraft-seo' ) );
				return true;
			}
		}
		return false;
	}

	/**
	 * Unserialize data from another plugin's table without instantiating objects.
	 *
	 * @param mixed $value Raw column value.
	 * @return array
	 */
	private static function unserialize_safe( $value ): array {
		if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
			return array();
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- allowed_classes=false prevents object injection.
		$data = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return is_array( $data ) ? $data : array();
	}
}
