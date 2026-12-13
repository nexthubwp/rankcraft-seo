<?php
/**
 * Executes redirects and records 404s.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Redirects;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Database\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend handler.
 */
final class Handler {

	/**
	 * Set when this request was answered by a 410/451 rule (not a real 404).
	 *
	 * @var bool
	 */
	private bool $handled = false;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'redirect' ), 0 );
		add_action( 'template_redirect', array( $this, 'log_404' ), 999 );
		add_action( 'nexpress_seo_404_cleanup', array( self::class, 'cleanup' ) );
		if ( ! wp_next_scheduled( 'nexpress_seo_404_cleanup' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'nexpress_seo_404_cleanup' );
		}
	}

	/**
	 * Current request URI (path + query), unslashed.
	 */
	private function request_uri(): string {
		return isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized and only compared.
	}

	/**
	 * Redirect when a rule matches.
	 */
	public function redirect(): void {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! Modules::enabled( 'redirections' ) ) {
			return;
		}
		$match = Repository::match( $this->request_uri() );
		if ( ! $match ) {
			return;
		}
		[ $id, $target, $code ] = $match;
		/**
		 * Short-circuit a matched redirect (RankCraft SEO Pro: redirect debugging for admins).
		 * Return false to stop RankCraft SEO from redirecting.
		 *
		 * @param bool   $continue Continue.
		 * @param int    $id       Rule ID.
		 * @param string $target   Target.
		 * @param int    $code     Status code.
		 */
		if ( ! apply_filters( 'rankcraft_seo_redirect_before', true, (int) $id, (string) $target, (int) $code ) ) {
			return;
		}
		Repository::hit( (int) $id );
		if ( in_array( (int) $code, array( 410, 451 ), true ) ) {
			global $wp_query;
			$this->handled = true;
			status_header( (int) $code );
			nocache_headers();
			if ( $wp_query ) {
				$wp_query->set_404();
			}
			add_filter( 'wp_robots', static fn( $r ) => array( 'noindex' => true ) + $r );
			return; // Let the theme render its 404 template with the 410/451 status.
		}
		if ( 0 === strpos( $target, '/' ) && 0 !== strpos( $target, '//' ) ) {
			$target = home_url( $target );
		}
		// Admin-defined destinations may be external; they were validated as http(s) URLs on save.
		wp_redirect( $target, (int) $code, 'RankCraft SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Aggregate 404s by URL (no IP addresses are stored).
	 */
	public function log_404(): void {
		if ( $this->handled || ! is_404() || ! Modules::enabled( 'monitor_404' ) ) {
			return;
		}
		$uri = mb_substr( $this->request_uri(), 0, 2000 );
		foreach ( preg_split( '/\R/', (string) Options::get( 'redirections.ignore_404', '' ) ) ?: array() as $needle ) {
			$needle = trim( $needle );
			if ( '' !== $needle && false !== stripos( $uri, $needle ) ) {
				return;
			}
		}
		global $wpdb;
		$t   = Migrator::table( '404_logs' );
		$now = current_time( 'mysql', true );
		$ref = Options::get( 'redirections.log_referrer' ) ? mb_substr( esc_url_raw( (string) wp_get_referer() ), 0, 2000 ) : '';
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
		$hash = md5( $uri );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET hits = hits + 1, last_seen = %s, referrer = CASE WHEN %s = '' THEN referrer ELSE %s END, user_agent = %s WHERE url_hash = %s", $now, $ref, $ref, $ua, $hash ) );
		if ( ! $updated ) {
			$wpdb->insert( $t, array( 'url' => $uri, 'url_hash' => $hash, 'referrer' => $ref, 'user_agent' => $ua, 'hits' => 1, 'first_seen' => $now, 'last_seen' => $now ) );
		}
		// phpcs:enable
	}

	/**
	 * Keep the 404 table bounded (oldest rows first).
	 */
	public static function cleanup(): void {
		global $wpdb;
		$t   = Migrator::table( '404_logs' );
		$max = (int) Options::get( 'redirections.max_404_rows', 5000 );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
		if ( $count > $max ) {
			$cut = $wpdb->get_var( $wpdb->prepare( "SELECT last_seen FROM {$t} ORDER BY last_seen DESC LIMIT 1 OFFSET %d", $max ) );
			if ( $cut ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE last_seen <= %s", $cut ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * 404 list.
	 *
	 * @param array $q search, page, per_page, orderby.
	 */
	public static function list_404( array $q ): array {
		global $wpdb;
		$t      = Migrator::table( '404_logs' );
		$per    = max( 1, min( 200, (int) ( $q['per_page'] ?? 20 ) ) );
		$page   = max( 1, (int) ( $q['page'] ?? 1 ) );
		$order  = 'hits' === ( $q['orderby'] ?? '' ) ? 'hits DESC' : 'last_seen DESC';
		$where  = '1=1';
		$params = array();
		if ( ! empty( $q['search'] ) ) {
			$where    = 'url LIKE %s';
			$params[] = '%' . $wpdb->esc_like( (string) $q['search'] ) . '%';
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- WHERE is built from fixed column clauses with placeholders only.
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$where}", ...$params ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d", ...array_merge( $params, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		$items = array();
		foreach ( (array) $rows as $r ) {
			$items[] = array(
				'id'         => (int) $r['id'],
				'url'        => (string) $r['url'],
				'referrer'   => (string) $r['referrer'],
				'user_agent' => (string) $r['user_agent'],
				'hits'       => (int) $r['hits'],
				'first_seen' => gmdate( 'c', (int) strtotime( $r['first_seen'] . ' UTC' ) ),
				'last_seen'  => gmdate( 'c', (int) strtotime( $r['last_seen'] . ' UTC' ) ),
				'redirected' => null !== Repository::find_exact( Repository::normalize( (string) $r['url'] ) ),
			);
		}
		return array( 'items' => $items, 'total' => $total, 'pages' => (int) ceil( $total / $per ) );
	}

	/**
	 * Delete 404 rows (ids, or all when $all).
	 *
	 * @param int[] $ids Ids.
	 * @param bool  $all All.
	 */
	public static function delete_404( array $ids, bool $all = false ): int {
		global $wpdb;
		$t = Migrator::table( '404_logs' );
		if ( $all ) {
			return (int) $wpdb->query( "DELETE FROM {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		}
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id IN ($in)", ...$ids ) );
	}
}
