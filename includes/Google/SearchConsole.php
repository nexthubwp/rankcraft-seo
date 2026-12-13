<?php
/**
 * Google Search Console through the official Search Console API, with the site's shared
 * Google connection (OAuth / TokenManager).
 *
 * - Scope: webmasters.readonly; webmasters (write) only when sitemap submission is switched on.
 * - Data: sites.list for property selection, searchanalytics.query for clicks, impressions,
 *   CTR, position, top queries, pages and countries (date ranges and a country filter),
 *   sitemaps.list / sitemaps.submit. Responses are cached in transients; nothing is fabricated.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Search Console.
 */
final class SearchConsole {

	public const SCOPE         = OAuth::SCOPE_GSC;
	public const AUTH          = OAuth::AUTH;
	public const TOKEN         = OAuth::TOKEN;
	public const REVOKE        = OAuth::REVOKE;
	public const API           = 'https://www.googleapis.com/webmasters/v3/';
	public const SECRET_OPTION = OAuthConfig::LEGACY_SECRET_OPTION; // Legacy (1.0–1.3) database copy, read-only.
	public const TOKEN_OPTION  = TokenManager::OPTION;
	public const ACCOUNT       = OAuth::ACCOUNT;

	/**
	 * Hooks.
	 */
	public function register(): void {
		OAuth::register();
		add_filter( 'rankcraft_seo_dashboard_search_performance', array( $this, 'dashboard' ) );
		add_action( 'nexpress_seo_gsc_sync', array( self::class, 'sync' ) );
		// Only check the schedule in the admin and cron, not on every front-end request.
		if ( ( is_admin() || wp_doing_cron() ) && self::connected() && ! wp_next_scheduled( 'nexpress_seo_gsc_sync' ) ) {
			wp_schedule_event( time() + 600, 'daily', 'nexpress_seo_gsc_sync' );
		}
	}

	/**
	 * Redirect URI of this site's own Google client (direct mode only; the RankCraft service needs none).
	 */
	public static function redirect_uri(): string {
		return OAuthConfig::redirect_uri();
	}

	/**
	 * Can a Google connection be started?
	 */
	public static function configured(): bool {
		return OAuth::configured();
	}

	/**
	 * Direct connection issued for a different Google client than the one configured now.
	 */
	public static function client_changed(): bool {
		return TokenManager::client_changed();
	}

	/**
	 * Record which OAuth client issued direct tokens saved before fingerprints existed.
	 *
	 * @param string $fingerprint Client fingerprint.
	 */
	public static function stamp_tokens( string $fingerprint ): void {
		$t = TokenManager::tokens();
		if ( is_array( $t ) && 'direct' === TokenManager::via() && empty( $t['client'] ) && '' !== $fingerprint ) {
			$t['client'] = $fingerprint;
			TokenManager::store( $t );
		}
	}

	/**
	 * Google connected?
	 */
	public static function connected(): bool {
		return TokenManager::connected();
	}

	/**
	 * Save client credentials (removed).
	 *
	 * @param string      $client_id Client id.
	 * @param string|null $secret    Secret.
	 */
	public static function save_client( string $client_id, ?string $secret ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Kept for API compatibility.
		_doing_it_wrong( __METHOD__, esc_html__( 'Google OAuth credentials are not entered in WordPress. Sites connect through the RankCraft Google connection service.', 'rankcraft-seo' ), '1.4.0' );
	}

	/**
	 * Status for the UI (see OAuth::status()).
	 */
	public static function status(): array {
		return OAuth::status();
	}

	/**
	 * Start a connection.
	 *
	 * @param string $tab Tab to return to.
	 * @return string|\WP_Error
	 */
	public static function auth_url( string $tab = 'console' ) {
		return OAuth::auth_url( $tab );
	}

	/**
	 * Direct-mode callback (kept for code that called it on an instance).
	 */
	public function callback(): void {
		OAuth::direct_callback();
	}

	/**
	 * API call.
	 *
	 * @param string     $method Method.
	 * @param string     $path   Path after API base.
	 * @param array|null $json   Body.
	 * @return array|\WP_Error
	 */
	private static function api( string $method, string $path, ?array $json = null ) {
		return Api::request( $method, self::API . $path, $json );
	}

	/**
	 * OAuth scopes requested when connecting.
	 *
	 * @return string[]
	 */
	public static function scopes(): array {
		return OAuth::scopes();
	}

	/**
	 * Scopes the connected account granted.
	 *
	 * @return string[]
	 */
	public static function granted_scopes(): array {
		return OAuth::granted_scopes();
	}

	/**
	 * Authorized request to a Google API (see Api::request()). Used by RankCraft SEO Pro.
	 *
	 * @param string     $method Method.
	 * @param string     $url    Full API URL.
	 * @param array|null $json   JSON body.
	 * @return array|\WP_Error Decoded body.
	 */
	public static function request( string $method, string $url, ?array $json = null ) {
		return Api::request( $method, $url, $json );
	}

	/**
	 * Uncached Search Analytics query for background sync (up to 25,000 rows per call).
	 *
	 * @param array $req Request body (startDate, endDate, dimensions, rowLimit, startRow, type, dataState, …).
	 * @return array|\WP_Error Rows.
	 */
	public static function search_analytics( array $req ) {
		$property = (string) Options::get( 'analytics.gsc_property' );
		if ( '' === $property ) {
			return new \WP_Error( 'nxseo_gsc_no_property', __( 'Select a Search Console property first.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$req['rowLimit'] = max( 1, min( 25000, (int) ( $req['rowLimit'] ?? 1000 ) ) );
		$r               = self::api( 'POST', 'sites/' . rawurlencode( $property ) . '/searchAnalytics/query', $req );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return (array) ( $r['rows'] ?? array() );
	}

	/**
	 * Verified properties of the connected account.
	 *
	 * @return array|\WP_Error
	 */
	public static function properties() {
		$r = self::api( 'GET', 'sites' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out  = array();
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( (array) ( $r['siteEntry'] ?? array() ) as $s ) {
			if ( 'siteUnverifiedUser' === ( $s['permissionLevel'] ?? '' ) ) {
				continue;
			}
			$url   = (string) $s['siteUrl'];
			$out[] = array(
				'url'        => $url,
				'permission' => (string) ( $s['permissionLevel'] ?? '' ),
				'matches'    => false !== stripos( $url, $host ) || 'sc-domain:' . preg_replace( '/^www\./', '', $host ) === $url,
			);
		}
		usort( $out, static fn( $a, $b ) => (int) $b['matches'] <=> (int) $a['matches'] );
		return $out;
	}

	/**
	 * Select a property (must be in the account's list).
	 *
	 * @param string $property Property.
	 * @return true|\WP_Error
	 */
	public static function select( string $property ) {
		if ( 'hub' === OAuth::mode() ) {
			$r = HubLink::select_gsc( $property ); // Assigned centrally on the Hub (validated there), mirrored here.
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			Options::update( array( 'analytics' => array( 'gsc_property' => $property ) ) );
			self::clear_cache();
			return true;
		}
		$props = self::properties();
		if ( is_wp_error( $props ) ) {
			return $props;
		}
		if ( ! in_array( $property, array_column( $props, 'url' ), true ) ) {
			return new \WP_Error( 'nxseo_gsc_property', __( 'That property is not available in the connected Google account.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		Options::update( array( 'analytics' => array( 'gsc_property' => $property ) ) );
		self::clear_cache();
		return true;
	}

	/**
	 * Disconnect and revoke.
	 *
	 * @param bool $revoke Revoke.
	 */
	public static function disconnect( bool $revoke = true ): void {
		OAuth::disconnect( $revoke );
	}

	/**
	 * Clear cached reports.
	 */
	public static function clear_cache(): void {
		update_option( 'nexpress_seo_gsc_cache_gen', (int) get_option( 'nexpress_seo_gsc_cache_gen', 0 ) + 1, false );
	}

	/**
	 * Search analytics query, cached (Search Console data lags ~2 days; cache 6 h).
	 *
	 * @param string $start      Y-m-d.
	 * @param string $end        Y-m-d.
	 * @param array  $dimensions Dimensions.
	 * @param int    $limit      Row limit.
	 * @param array  $filters    dimensionFilterGroups filters.
	 * @return array|\WP_Error
	 */
	public static function query( string $start, string $end, array $dimensions, int $limit = 25, array $filters = array() ) {
		$property = (string) Options::get( 'analytics.gsc_property' );
		if ( '' === $property ) {
			return new \WP_Error( 'nxseo_gsc_no_property', __( 'Select a Search Console property first.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$req = array( 'startDate' => $start, 'endDate' => $end, 'dimensions' => array_values( $dimensions ), 'rowLimit' => max( 1, min( 1000, $limit ) ), 'dataState' => 'final' );
		if ( $filters ) {
			$req['dimensionFilterGroups'] = array( array( 'filters' => $filters ) );
		}
		// Cached in transients; bumping the generation number invalidates all of them.
		$key = 'nxseo_gsc_' . substr( sha1( (int) get_option( 'nexpress_seo_gsc_cache_gen', 0 ) . $property . wp_json_encode( $req ) ), 0, 32 );
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$r = self::api( 'POST', 'sites/' . rawurlencode( $property ) . '/searchAnalytics/query', $req );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$rows = array();
		foreach ( (array) ( $r['rows'] ?? array() ) as $row ) {
			$rows[] = array(
				'keys'        => array_map( 'strval', (array) ( $row['keys'] ?? array() ) ),
				'clicks'      => (int) ( $row['clicks'] ?? 0 ),
				'impressions' => (int) ( $row['impressions'] ?? 0 ),
				'ctr'         => (float) ( $row['ctr'] ?? 0 ),
				'position'    => (float) ( $row['position'] ?? 0 ),
			);
		}
		set_transient( $key, $rows, 6 * HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Report for a date range: totals, previous-period totals, daily chart, top queries, top pages, tracked keywords.
	 *
	 * @param int    $days    Days (7–480).
	 * @param string $country Country filter (ISO 3166-1 alpha-3, lowercase, as Search Console uses) or ''.
	 * @param string $device  Device filter (desktop, mobile, tablet) or ''.
	 * @return array|\WP_Error
	 */
	public static function report( int $days = 28, string $country = '', string $device = '' ) {
		/**
		 * Longest report range in days (Free: 90; RankCraft SEO Pro raises it to 480).
		 *
		 * @param int $max Days.
		 */
		$max   = (int) apply_filters( 'rankcraft_seo_gsc_max_days', 90 );
		$days  = max( 7, min( $max, $days ) );
		$end   = gmdate( 'Y-m-d', strtotime( '-3 days' ) );
		$start = gmdate( 'Y-m-d', strtotime( $end . ' -' . ( $days - 1 ) . ' days' ) );
		$pend  = gmdate( 'Y-m-d', strtotime( $start . ' -1 day' ) );
		$pstart = gmdate( 'Y-m-d', strtotime( $pend . ' -' . ( $days - 1 ) . ' days' ) );
		$country = preg_match( '/^[a-z]{3}$/', $country ) ? $country : '';
		$device  = in_array( $device, array( 'desktop', 'mobile', 'tablet' ), true ) ? $device : '';
		$f       = '' !== $country ? array( array( 'dimension' => 'country', 'operator' => 'equals', 'expression' => $country ) ) : array();
		if ( '' !== $device ) {
			$f[] = array( 'dimension' => 'device', 'operator' => 'equals', 'expression' => strtoupper( $device ) );
		}
		$daily   = self::query( $start, $end, array( 'date' ), 1000, $f );
		if ( is_wp_error( $daily ) ) {
			return $daily;
		}
		$prev      = self::query( $pstart, $pend, array(), 1, $f );
		$totals    = self::query( $start, $end, array(), 1, $f );
		$queries   = self::query( $start, $end, array( 'query' ), 50, $f );
		$pages     = self::query( $start, $end, array( 'page' ), 50, $f );
		$countries = self::query( $start, $end, array( 'country' ), 50 );
		$devices   = self::query( $start, $end, array( 'device' ), 5, '' !== $country ? array( $f[0] ) : array() );
		$sum     = static fn( $rows ) => is_array( $rows ) && $rows ? $rows[0] : array( 'clicks' => 0, 'impressions' => 0, 'ctr' => 0, 'position' => 0 );
		update_option( 'nexpress_seo_gsc_last_sync', time(), false );
		delete_option( 'nexpress_seo_gsc_sync_error' );
		$report = array(
			'property' => (string) Options::get( 'analytics.gsc_property' ),
			'range'    => array( 'start' => $start, 'end' => $end, 'days' => $days ),
			'country'  => $country,
			'device'   => $device,
			'totals'   => $sum( $totals ),
			'previous' => $sum( $prev ),
			'daily'    => array_map( static fn( $r ) => array( 'date' => $r['keys'][0], 'clicks' => $r['clicks'], 'impressions' => $r['impressions'], 'ctr' => $r['ctr'], 'position' => $r['position'] ), $daily ),
			'queries'  => is_array( $queries ) ? $queries : array(),
			'pages'    => is_array( $pages ) ? $pages : array(),
			'countries' => is_array( $countries ) ? $countries : array(),
			'devices'   => is_array( $devices ) ? $devices : array(),
		);
		/**
		 * Filter the Search Console report (RankCraft SEO Pro adds tracked keywords).
		 *
		 * @param array $report Report.
		 * @param array $range  start, end, previous_start, previous_end.
		 */
		return (array) apply_filters( 'rankcraft_seo_gsc_report', $report, array( 'start' => $start, 'end' => $end, 'previous_start' => $pstart, 'previous_end' => $pend ) );
	}

	/**
	 * Daily background refresh of the 28-day report.
	 */
	public static function sync(): void {
		if ( Modules::enabled( 'analytics' ) && self::connected() && '' !== (string) Options::get( 'analytics.gsc_property' ) ) {
			$r = self::report( 28 );
			if ( is_wp_error( $r ) ) {
				// Recorded for the admin; a temporary failure never disconnects.
				update_option( 'nexpress_seo_gsc_sync_error', mb_substr( $r->get_error_message(), 0, 300 ), false );
			}
		}
		// GA4 too, so its report is ready and its problems are seen without opening the screen.
		if ( Modules::enabled( 'analytics' ) && self::connected() && '' !== AnalyticsReports::property() && AnalyticsReports::granted() ) {
			$g = AnalyticsReports::report( 28 );
			if ( is_wp_error( $g ) ) {
				update_option( 'nexpress_seo_ga4_sync_error', mb_substr( $g->get_error_message(), 0, 300 ), false );
			} else {
				update_option( 'nexpress_seo_ga4_last_sync', time(), false );
				delete_option( 'nexpress_seo_ga4_sync_error' );
			}
		}
	}

	/**
	 * Sitemaps of the selected property (cached for an hour).
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array|\WP_Error
	 */
	public static function sitemaps( bool $fresh = false ) {
		$property = (string) Options::get( 'analytics.gsc_property' );
		if ( '' === $property ) {
			return new \WP_Error( 'nxseo_gsc_no_property', __( 'Select a Search Console property first.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$key = 'nxseo_gsc_sm_' . substr( sha1( (int) get_option( 'nexpress_seo_gsc_cache_gen', 0 ) . $property ), 0, 32 );
		$hit = $fresh ? false : get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$r = self::api( 'GET', 'sites/' . rawurlencode( $property ) . '/sitemaps' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = array();
		foreach ( (array) ( $r['sitemap'] ?? array() ) as $m ) {
			$sub = 0;
			$idx = 0;
			foreach ( (array) ( $m['contents'] ?? array() ) as $c ) {
				$sub += (int) ( $c['submitted'] ?? 0 );
				$idx += (int) ( $c['indexed'] ?? 0 );
			}
			$out[] = array(
				'path'            => esc_url_raw( (string) ( $m['path'] ?? '' ) ),
				'last_submitted'  => (string) ( $m['lastSubmitted'] ?? '' ),
				'last_downloaded' => (string) ( $m['lastDownloaded'] ?? '' ),
				'pending'         => ! empty( $m['isPending'] ),
				'index'           => ! empty( $m['isSitemapsIndex'] ),
				'errors'          => (int) ( $m['errors'] ?? 0 ),
				'warnings'        => (int) ( $m['warnings'] ?? 0 ),
				'submitted'       => $sub,
				'indexed'         => $idx,
			);
		}
		set_transient( $key, $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Submit one of this site's sitemaps (needs the Search Console write permission).
	 *
	 * @param string $url Sitemap URL on this site.
	 * @return array|\WP_Error Updated list.
	 */
	public static function submit_sitemap( string $url ) {
		$property = (string) Options::get( 'analytics.gsc_property' );
		if ( '' === $property ) {
			return new \WP_Error( 'nxseo_gsc_no_property', __( 'Select a Search Console property first.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		if ( 'hub' === OAuth::mode() ) {
			return new \WP_Error( 'nxseo_gsc_scope', __( 'The shared NextPress Google connection is read-only, so sitemaps cannot be submitted from here. Submit them in Google Search Console.', 'rankcraft-seo' ), array( 'status' => 403 ) );
		}
		if ( ! in_array( OAuth::SCOPE_GSC_RW, OAuth::granted_scopes(), true ) ) {
			return new \WP_Error( 'nxseo_gsc_scope', __( 'Sitemap submission needs permission to manage Search Console. Turn on “Allow sitemap submission” and reconnect.', 'rankcraft-seo' ), array( 'status' => 403 ) );
		}
		$url  = esc_url_raw( trim( $url ) );
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
			return new \WP_Error( 'nxseo_gsc_sitemap', __( 'Only sitemaps of this website can be submitted.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		$r = self::api( 'PUT', 'sites/' . rawurlencode( $property ) . '/sitemaps/' . rawurlencode( $url ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		\RankCraftSEO\Core\ActivityLog::add( 'google', __( 'Sitemap submitted to Google Search Console', 'rankcraft-seo' ) );
		return self::sitemaps( true );
	}

	/**
	 * Free dashboard search cards (only real, connected data).
	 *
	 * @param mixed $data Data.
	 * @return mixed
	 */
	public function dashboard( $data ) {
		if ( ! Modules::enabled( 'analytics' ) || ! self::connected() || '' === (string) Options::get( 'analytics.gsc_property' ) ) {
			return $data;
		}
		$r = self::report( 28 );
		if ( is_wp_error( $r ) ) {
			return $data;
		}
		/* translators: 1: start date, 2: end date */
		$range = sprintf( __( '%1$s – %2$s (Search Console)', 'rankcraft-seo' ), $r['range']['start'], $r['range']['end'] );
		return array(
			'impressions' => (int) $r['totals']['impressions'],
			'clicks'      => (int) $r['totals']['clicks'],
			'ctr'         => (float) $r['totals']['ctr'],
			'position'    => (float) $r['totals']['position'],
			'range'       => $range,
			'chart'       => $r['daily'],
		);
	}
}
