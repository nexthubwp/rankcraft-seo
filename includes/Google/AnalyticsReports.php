<?php
/**
 * Google Analytics 4 reporting through the official Analytics Admin and Data APIs (read-only),
 * with the site's shared Google connection. Search Console and GA4 use separate APIs and separate
 * property identifiers ("sc-domain:…"/URL vs "properties/123").
 *
 * The GA4 tag itself (gtag.js) stays in Google\Analytics and keeps using the Measurement ID setting.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * GA4 reports.
 */
final class AnalyticsReports {

	public const ADMIN = 'https://analyticsadmin.googleapis.com/v1beta/';
	public const DATA  = 'https://analyticsdata.googleapis.com/v1beta/';

	/** Dimensions offered in the report table. */
	public const DIMENSIONS = array( 'pagePath', 'pageTitle', 'landingPage', 'sessionDefaultChannelGroup', 'sessionSource', 'country', 'deviceCategory' );

	/** Metrics of the report. */
	public const METRICS = array( 'activeUsers', 'newUsers', 'sessions', 'screenPageViews', 'engagedSessions', 'engagementRate', 'averageSessionDuration' );

	/**
	 * Google Analytics permission granted?
	 */
	public static function granted(): bool {
		return OAuth::has( OAuth::SCOPE_GA );
	}

	/**
	 * Selected property ("properties/123").
	 */
	public static function property(): string {
		$p = (string) Options::get( 'analytics.ga4_property' );
		return preg_match( '/^properties\/\d+$/', $p ) ? $p : '';
	}

	/**
	 * Error when the permission is missing.
	 */
	private static function scope_error(): \WP_Error {
		return new \WP_Error( 'nxseo_ga4_scope', __( 'Google Analytics access was not granted. Reconnect your Google account and allow Google Analytics.', 'rankcraft-seo' ), array( 'status' => 403 ) );
	}

	/**
	 * Cache generation (bumped by SearchConsole::clear_cache()).
	 */
	private static function gen(): int {
		return (int) get_option( 'nexpress_seo_gsc_cache_gen', 0 );
	}

	/**
	 * Accounts with their GA4 properties (all pages; cached 10 minutes).
	 *
	 * @return array|\WP_Error list of {id, name, properties: list of {id, name}}
	 */
	public static function accounts() {
		if ( ! self::granted() ) {
			return self::scope_error();
		}
		$key = 'nxseo_ga4_acc_' . self::gen();
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$out   = array();
		$token = '';
		for ( $i = 0; $i < 20; $i++ ) {
			$r = Api::request( 'GET', self::ADMIN . 'accountSummaries?pageSize=200' . ( '' !== $token ? '&pageToken=' . rawurlencode( $token ) : '' ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			foreach ( (array) ( $r['accountSummaries'] ?? array() ) as $acc ) {
				$props = array();
				foreach ( (array) ( $acc['propertySummaries'] ?? array() ) as $p ) {
					if ( preg_match( '/^properties\/\d+$/', (string) ( $p['property'] ?? '' ) ) ) {
						$props[] = array( 'id' => (string) $p['property'], 'name' => sanitize_text_field( (string) ( $p['displayName'] ?? '' ) ) );
					}
				}
				$out[] = array( 'id' => (string) ( $acc['account'] ?? '' ), 'name' => sanitize_text_field( (string) ( $acc['displayName'] ?? '' ) ), 'properties' => $props );
			}
			$token = (string) ( $r['nextPageToken'] ?? '' );
			if ( '' === $token ) {
				break;
			}
		}
		set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Flat property list (RankCraft SEO Pro compatibility).
	 *
	 * @return array|\WP_Error list of {id, name, account}
	 */
	public static function properties() {
		$acc = self::accounts();
		if ( is_wp_error( $acc ) ) {
			return $acc;
		}
		$out = array();
		foreach ( $acc as $a ) {
			foreach ( $a['properties'] as $p ) {
				$out[] = array( 'id' => $p['id'], 'name' => $p['name'], 'account' => $a['name'] );
			}
		}
		return $out;
	}

	/**
	 * Web data streams of a property.
	 *
	 * @param string $property properties/123.
	 * @return array|\WP_Error list of {id, name, measurement_id, url}
	 */
	public static function streams( string $property ) {
		if ( ! self::granted() ) {
			return self::scope_error();
		}
		if ( ! preg_match( '/^properties\/\d+$/', $property ) ) {
			return new \WP_Error( 'nxseo_ga4_property', __( 'Select a Google Analytics 4 property.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$out   = array();
		$token = '';
		for ( $i = 0; $i < 5; $i++ ) {
			$r = Api::request( 'GET', self::ADMIN . $property . '/dataStreams?pageSize=200' . ( '' !== $token ? '&pageToken=' . rawurlencode( $token ) : '' ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			foreach ( (array) ( $r['dataStreams'] ?? array() ) as $d ) {
				if ( 'WEB_DATA_STREAM' !== ( $d['type'] ?? '' ) ) {
					continue;
				}
				$out[] = array(
					'id'             => (string) ( $d['name'] ?? '' ),
					'name'           => sanitize_text_field( (string) ( $d['displayName'] ?? '' ) ),
					'measurement_id' => sanitize_text_field( (string) ( $d['webStreamData']['measurementId'] ?? '' ) ),
					'url'            => esc_url_raw( (string) ( $d['webStreamData']['defaultUri'] ?? '' ) ),
				);
			}
			$token = (string) ( $r['nextPageToken'] ?? '' );
			if ( '' === $token ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Save the property and (optional) web stream; both must be visible to the connected account.
	 *
	 * @param string $property    properties/123 or '' to clear.
	 * @param string $stream      properties/123/dataStreams/456 or ''.
	 * @param bool   $use_tag     Also use the stream's Measurement ID for the GA4 tag.
	 * @return true|\WP_Error
	 */
	public static function select( string $property, string $stream = '', bool $use_tag = false ) {
		if ( '' === $property ) {
			Options::update( array( 'analytics' => array( 'ga4_property' => '', 'ga4_stream' => '' ) ) );
			delete_option( OAuth::LABELS );
			return true;
		}
		$acc = self::accounts();
		if ( is_wp_error( $acc ) ) {
			return $acc;
		}
		if ( 'hub' === OAuth::mode() ) {
			$r = HubLink::select_ga4( $property ); // Assigned centrally on the Hub (validated there).
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		$labels = null;
		foreach ( $acc as $a ) {
			foreach ( $a['properties'] as $p ) {
				if ( $p['id'] === $property ) {
					$labels = array( 'account' => $a['name'], 'property' => $p['name'], 'stream' => '', 'measurement_id' => '' );
				}
			}
		}
		if ( null === $labels ) {
			return new \WP_Error( 'nxseo_ga4_property', __( 'That property is not available in the connected Google account.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		if ( '' !== $stream ) {
			$streams = self::streams( $property );
			if ( is_wp_error( $streams ) ) {
				return $streams;
			}
			$found = null;
			foreach ( $streams as $st ) {
				if ( $st['id'] === $stream ) {
					$found = $st;
				}
			}
			if ( null === $found ) {
				return new \WP_Error( 'nxseo_ga4_stream', __( 'That data stream does not belong to the selected property.', 'rankcraft-seo' ), array( 'status' => 422 ) );
			}
			$labels['stream']         = $found['name'];
			$labels['measurement_id'] = $found['measurement_id'];
		}
		$update = array( 'ga4_property' => $property, 'ga4_stream' => $stream );
		if ( $use_tag && preg_match( '/^G-[A-Z0-9]{4,16}$/', $labels['measurement_id'] ) ) {
			$update['ga4_id'] = $labels['measurement_id'];
		}
		Options::update( array( 'analytics' => $update ) );
		update_option( OAuth::LABELS, $labels, false );
		SearchConsole::clear_cache();
		ActivityLog::add( 'google', __( 'Google Analytics 4 property selected', 'rankcraft-seo' ) );
		return true;
	}

	/**
	 * runReport with caching (1 hour).
	 *
	 * @param array $req Request body.
	 * @return array|\WP_Error
	 */
	private static function run( array $req ) {
		$prop = self::property();
		$key  = 'nxseo_ga4_' . substr( sha1( self::gen() . $prop . wp_json_encode( $req ) ), 0, 32 );
		$hit  = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$r = Api::request( 'POST', self::DATA . $prop . ':runReport', $req );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		set_transient( $key, $r, HOUR_IN_SECONDS );
		return $r;
	}

	/**
	 * Metric values of a row as named floats.
	 *
	 * @param array $row     Row.
	 * @param array $metrics Metric names.
	 */
	private static function values( array $row, array $metrics ): array {
		$out = array();
		foreach ( $metrics as $i => $m ) {
			$out[ $m ] = (float) ( $row['metricValues'][ $i ]['value'] ?? 0 );
		}
		return $out;
	}

	/**
	 * Report: totals (with previous period), daily series and a paginated table by one dimension.
	 *
	 * @param int    $days      7–365.
	 * @param string $dimension One of DIMENSIONS.
	 * @param int    $page      Page (1-based).
	 * @param int    $per_page  Rows per page (≤ 100).
	 * @return array|\WP_Error
	 */
	public static function report( int $days = 28, string $dimension = 'pagePath', int $page = 1, int $per_page = 25 ) {
		if ( ! self::granted() ) {
			return self::scope_error();
		}
		if ( '' === self::property() ) {
			return new \WP_Error( 'nxseo_ga4_property', __( 'Select a Google Analytics 4 property.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$days      = max( 7, min( 365, $days ) );
		$dimension = in_array( $dimension, self::DIMENSIONS, true ) ? $dimension : 'pagePath';
		$per_page  = max( 1, min( 100, $per_page ) );
		$page      = max( 1, $page );
		$end       = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start     = gmdate( 'Y-m-d', strtotime( $end . ' -' . ( $days - 1 ) . ' days' ) );
		$pend      = gmdate( 'Y-m-d', strtotime( $start . ' -1 day' ) );
		$pstart    = gmdate( 'Y-m-d', strtotime( $pend . ' -' . ( $days - 1 ) . ' days' ) );
		$metrics   = array_map( static fn( $m ) => array( 'name' => $m ), self::METRICS );

		$tot = self::run( array( 'dateRanges' => array( array( 'startDate' => $start, 'endDate' => $end, 'name' => 'current' ), array( 'startDate' => $pstart, 'endDate' => $pend, 'name' => 'previous' ) ), 'metrics' => $metrics ) );
		if ( is_wp_error( $tot ) ) {
			return $tot;
		}
		$totals   = array_fill_keys( self::METRICS, 0.0 );
		$previous = array_fill_keys( self::METRICS, 0.0 );
		foreach ( (array) ( $tot['rows'] ?? array() ) as $row ) {
			// With two date ranges and no dimensions, GA4 adds the "dateRange" dimension.
			$which = (string) ( $row['dimensionValues'][0]['value'] ?? 'current' );
			if ( 'previous' === $which ) {
				$previous = self::values( $row, self::METRICS );
			} else {
				$totals = self::values( $row, self::METRICS );
			}
		}
		$daily = self::run( array( 'dateRanges' => array( array( 'startDate' => $start, 'endDate' => $end ) ), 'dimensions' => array( array( 'name' => 'date' ) ), 'metrics' => array( array( 'name' => 'activeUsers' ), array( 'name' => 'sessions' ), array( 'name' => 'screenPageViews' ) ), 'orderBys' => array( array( 'dimension' => array( 'dimensionName' => 'date' ) ) ), 'limit' => 400 ) );
		if ( is_wp_error( $daily ) ) {
			return $daily;
		}
		$series = array();
		foreach ( (array) ( $daily['rows'] ?? array() ) as $row ) {
			$d        = (string) ( $row['dimensionValues'][0]['value'] ?? '' );
			$v        = self::values( $row, array( 'activeUsers', 'sessions', 'screenPageViews' ) );
			$series[] = array( 'date' => preg_match( '/^\d{8}$/', $d ) ? substr( $d, 0, 4 ) . '-' . substr( $d, 4, 2 ) . '-' . substr( $d, 6, 2 ) : $d, 'users' => (int) $v['activeUsers'], 'sessions' => (int) $v['sessions'], 'views' => (int) $v['screenPageViews'] );
		}
		$table = self::run( array( 'dateRanges' => array( array( 'startDate' => $start, 'endDate' => $end ) ), 'dimensions' => array( array( 'name' => $dimension ) ), 'metrics' => $metrics, 'orderBys' => array( array( 'metric' => array( 'metricName' => 'screenPageViews' ), 'desc' => true ) ), 'limit' => $per_page, 'offset' => ( $page - 1 ) * $per_page ) );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$rows = array();
		foreach ( (array) ( $table['rows'] ?? array() ) as $row ) {
			$rows[] = array( 'key' => mb_substr( (string) ( $row['dimensionValues'][0]['value'] ?? '' ), 0, 500 ) ) + self::values( $row, self::METRICS );
		}
		return array(
			'property'  => self::property(),
			'range'     => array( 'start' => $start, 'end' => $end, 'days' => $days ),
			'totals'    => $totals,
			'previous'  => $previous,
			'daily'     => $series,
			'dimension' => $dimension,
			'rows'      => $rows,
			'page'      => $page,
			'per_page'  => $per_page,
			'total'     => (int) ( $table['rowCount'] ?? count( $rows ) ),
		);
	}
}
