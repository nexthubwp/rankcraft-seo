<?php
/**
 * 1.1.0 repair: restore %%variables%% damaged by the 1.0.x sanitizer.
 *
 * RankCraft SEO 1.0.x saved templates through sanitize_text_field(), which
 * removes "%XX" sequences, so %%date%% was stored as "%te%%" and %%category%%
 * as "%tegory%%". This runs once, changes only those exact damaged forms,
 * logs every change and can be rolled back from Status & Tools.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Database;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Core\Text;
use RankCraftSEO\Metadata\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Template repair.
 */
final class TemplateRepair {

	public const DONE_OPTION = 'nexpress_seo_template_repair_done';

	/** Most changes recorded for rollback. */
	private const MAX_CHANGES = 5000;

	/**
	 * Run once.
	 *
	 * @param bool $force Run again even if already done.
	 * @return array<string,int>|null Counts, or null when skipped.
	 */
	public static function run( bool $force = false ): ?array {
		if ( ! $force && get_option( self::DONE_OPTION ) ) {
			return null;
		}
		update_option( self::DONE_OPTION, time(), false );

		$changes  = array();
		$settings = get_option( Options::OPTION );
		$counts   = array(
			'settings' => 0,
			'post'     => 0,
			'term'     => 0,
		);
		if ( is_array( $settings ) ) {
			$paths = array();
			$fixed = self::walk( $settings, $counts['settings'], $paths );
			if ( $counts['settings'] > 0 ) {
				foreach ( $paths as $path => $old ) {
					$changes[] = array( 'settings', 0, (string) $path, $old );
				}
				update_option( Options::OPTION, $fixed, true );
				Options::flush();
			}
		}

		global $wpdb;
		$like = $wpdb->esc_like( PostMeta::PREFIX ) . '%';
		$pct  = '%' . $wpdb->esc_like( '%' ) . '%';
		foreach ( array(
			'post' => array( $wpdb->postmeta, 'post_id' ),
			'term' => array( $wpdb->termmeta, 'term_id' ),
		) as $type => [ $table, $col ] ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$col} AS object_id, meta_key, meta_value FROM {$table} WHERE meta_key LIKE %s AND meta_value LIKE %s", $like, $pct ) );
			foreach ( $rows as $r ) {
				$old = (string) $r->meta_value;
				if ( is_serialized( $old ) ) {
					continue;
				}
				$new = Text::repair( $old );
				if ( $new === $old ) {
					continue;
				}
				'post' === $type ? update_post_meta( (int) $r->object_id, $r->meta_key, wp_slash( $new ) ) : update_term_meta( (int) $r->object_id, $r->meta_key, wp_slash( $new ) );
				++$counts[ $type ];
				if ( count( $changes ) < self::MAX_CHANGES ) {
					$changes[] = array( $type, (int) $r->object_id, (string) $r->meta_key, $old );
				}
			}
		}

		if ( array_sum( $counts ) > 0 ) {
			$log   = (array) get_option( ProDataMigration::LOG_OPTION, array() );
			$log[] = array(
				'id'      => 'templates-' . gmdate( 'YmdHis' ),
				'type'    => 'template_repair',
				'time'    => time(),
				'counts'  => $counts,
				'changes' => $changes,
			);
			update_option( ProDataMigration::LOG_OPTION, array_slice( $log, -20 ), false );
			/* translators: 1: settings, 2: posts, 3: terms */
			ActivityLog::add( 'migration', sprintf( __( 'Repaired damaged title/description variables (%1$d settings, %2$d post fields, %3$d term fields).', 'rankcraft-seo' ), $counts['settings'], $counts['post'], $counts['term'] ) );
		}
		return $counts;
	}

	/**
	 * Roll back a repair.
	 *
	 * @param string $id Log entry id.
	 */
	public static function rollback( string $id ): bool {
		$log = (array) get_option( ProDataMigration::LOG_OPTION, array() );
		foreach ( $log as $i => $entry ) {
			if ( ( $entry['id'] ?? '' ) !== $id || 'template_repair' !== ( $entry['type'] ?? '' ) || ! empty( $entry['rolled_back'] ) ) {
				continue;
			}
			foreach ( (array) ( $entry['changes'] ?? array() ) as [ $type, $object_id, $key, $old ] ) {
				if ( 'settings' === $type ) {
					// Restore only the repaired field, and only if it was not edited since.
					$all  = (array) get_option( Options::OPTION, array() );
					$keys = explode( '.', (string) $key );
					$ref  = &$all;
					foreach ( $keys as $part ) {
						if ( ! is_array( $ref ) || ! array_key_exists( $part, $ref ) ) {
							unset( $ref );
							continue 2;
						}
						$ref = &$ref[ $part ];
					}
					if ( is_string( $ref ) && Text::repair( (string) $old ) === $ref ) {
						$ref = (string) $old;
						update_option( Options::OPTION, $all, true );
						Options::flush();
					}
					unset( $ref );
				} elseif ( 'post' === $type ) {
					update_post_meta( (int) $object_id, (string) $key, wp_slash( (string) $old ) );
				} else {
					update_term_meta( (int) $object_id, (string) $key, wp_slash( (string) $old ) );
				}
			}
			$log[ $i ]['rolled_back'] = time();
			unset( $log[ $i ]['changes'] );
			update_option( ProDataMigration::LOG_OPTION, $log, false );
			ActivityLog::add( 'migration', __( 'Rolled back the variable repair.', 'rankcraft-seo' ) );
			return true;
		}
		return false;
	}

	/**
	 * Repair every string in a nested array.
	 *
	 * @param array  $data   Data.
	 * @param int    $count  Number of changed strings (by reference).
	 * @param array  $paths  Dotted path => old value (by reference).
	 * @param string $prefix Current path.
	 */
	private static function walk( array $data, int &$count, array &$paths, string $prefix = '' ): array {
		foreach ( $data as $k => $v ) {
			$path = '' === $prefix ? (string) $k : $prefix . '.' . $k;
			if ( is_array( $v ) ) {
				$data[ $k ] = self::walk( $v, $count, $paths, $path );
			} elseif ( is_string( $v ) ) {
				$fixed = Text::repair( $v );
				if ( $fixed !== $v ) {
					++$count;
					$paths[ $path ] = $v;
					$data[ $k ]     = $fixed;
				}
			}
		}
		return $data;
	}
}
