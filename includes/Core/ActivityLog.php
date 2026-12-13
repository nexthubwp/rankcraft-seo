<?php
/**
 * Local activity log (never transmitted anywhere).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

use RankCraftSEO\Database\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Activity log.
 */
final class ActivityLog {

	/**
	 * Record an event.
	 *
	 * @param string $type    Type slug.
	 * @param string $message Message.
	 * @param array  $context Context.
	 */
	public static function add( string $type, string $message, array $context = array() ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Migrator::table( 'activity_logs' ),
			array(
				'created_at' => current_time( 'mysql', true ),
				'user_id'    => get_current_user_id(),
				'type'       => sanitize_key( $type ),
				'message'    => sanitize_text_field( $message ),
				'context'    => $context ? wp_json_encode( $context ) : null,
			),
			array( '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Recent entries.
	 *
	 * @param int         $limit Limit.
	 * @param string|null $type  Optional type filter.
	 */
	public static function recent( int $limit = 20, ?string $type = null ): array {
		global $wpdb;
		$table = Migrator::table( 'activity_logs' );
		$limit = max( 1, min( 200, $limit ) );
		if ( $type ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE type = %s ORDER BY id DESC LIMIT %d", $type, $limit ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		}
		return array_map(
			static function ( $r ) {
				$user = $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
				return array(
					'id'      => (int) $r['id'],
					'date'    => gmdate( 'c', (int) strtotime( $r['created_at'] . ' UTC' ) ),
					'type'    => $r['type'],
					'message' => $r['message'],
					'user'    => $user ? $user->display_name : '',
					'context' => $r['context'] ? json_decode( $r['context'], true ) : null,
				);
			},
			$rows ? $rows : array()
		);
	}
}
