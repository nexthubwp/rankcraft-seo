<?php
/**
 * Google Search Console + Google Analytics endpoints (one shared Google connection).
 *
 * No route accepts or returns OAuth client credentials, authorization codes or tokens.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Google\AnalyticsReports;
use RankCraftSEO\Google\OAuth;
use RankCraftSEO\Google\SearchConsole;

defined( 'ABSPATH' ) || exit;

/**
 * Google controller.
 */
final class GoogleController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$m = $this->perm_manage( 'analytics' );
		$this->route( '/google/status', \WP_REST_Server::READABLE, array( $this, 'status' ), $m );
		$this->route( '/google/connect', \WP_REST_Server::CREATABLE, array( $this, 'connect' ), $m, array( 'tab' => array( 'type' => 'string', 'default' => 'console', 'enum' => array( 'console', 'ga' ) ) ) );
		$this->route( '/google/properties', \WP_REST_Server::READABLE, array( $this, 'properties' ), $m );
		$this->route( '/google/property', \WP_REST_Server::CREATABLE, array( $this, 'property' ), $m, array( 'property' => array( 'type' => 'string', 'required' => true ) ) );
		$this->route( '/google/disconnect', \WP_REST_Server::CREATABLE, array( $this, 'disconnect' ), $m );
		$this->route( '/google/refresh', \WP_REST_Server::CREATABLE, array( $this, 'refresh_connection' ), $m );
		register_rest_route(
			Routes::NS,
			'/google/sitemaps',
			array(
				array( 'methods' => \WP_REST_Server::READABLE, 'callback' => array( $this, 'sitemaps' ), 'permission_callback' => $m, 'args' => array( 'fresh' => array( 'type' => 'boolean', 'default' => false ) ) ),
				array( 'methods' => \WP_REST_Server::CREATABLE, 'callback' => array( $this, 'submit_sitemap' ), 'permission_callback' => $m, 'args' => array( 'url' => array( 'type' => 'string', 'required' => true ) ) ),
			)
		);
		$this->route( '/google/ga4/accounts', \WP_REST_Server::READABLE, array( $this, 'ga4_accounts' ), $m );
		$this->route( '/google/ga4/streams', \WP_REST_Server::READABLE, array( $this, 'ga4_streams' ), $m, array( 'property' => array( 'type' => 'string', 'required' => true ) ) );
		$this->route(
			'/google/ga4/property',
			\WP_REST_Server::CREATABLE,
			array( $this, 'ga4_property' ),
			$m,
			array(
				'property' => array( 'type' => 'string', 'required' => true ),
				'stream'   => array( 'type' => 'string', 'default' => '' ),
				'use_tag'  => array( 'type' => 'boolean', 'default' => false ),
			)
		);
		$this->route(
			'/analytics/report',
			\WP_REST_Server::READABLE,
			array( $this, 'report' ),
			$m,
			array(
				'days'    => array( 'type' => 'integer', 'default' => 28, 'minimum' => 7, 'maximum' => 480 ),
				'country' => array( 'type' => 'string', 'default' => '', 'pattern' => '^([a-z]{3})?$' ),
				'device'  => array( 'type' => 'string', 'default' => '', 'enum' => array( '', 'desktop', 'mobile', 'tablet' ) ),
			)
		);
		$this->route(
			'/analytics/ga4/report',
			\WP_REST_Server::READABLE,
			array( $this, 'ga4_report' ),
			$m,
			array(
				'days'      => array( 'type' => 'integer', 'default' => 28, 'minimum' => 7, 'maximum' => 365 ),
				'dimension' => array( 'type' => 'string', 'default' => 'pagePath', 'enum' => AnalyticsReports::DIMENSIONS ),
				'page'      => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ),
				'per_page'  => array( 'type' => 'integer', 'default' => 25, 'minimum' => 1, 'maximum' => 100 ),
			)
		);
		$this->route( '/analytics/refresh', \WP_REST_Server::CREATABLE, array( $this, 'refresh' ), $m );
	}

	/**
	 * Wrap a result.
	 *
	 * @param mixed $r Result.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function out( $r ) {
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	/**
	 * Status.
	 */
	public function status(): \WP_REST_Response {
		return rest_ensure_response( SearchConsole::status() );
	}

	/**
	 * Address that starts the Google sign-in.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function connect( \WP_REST_Request $r ) {
		$url = OAuth::auth_url( (string) $r['tab'] );
		return is_wp_error( $url ) ? $url : rest_ensure_response( array( 'url' => $url ) );
	}

	/**
	 * Search Console properties.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function properties() {
		return $this->out( SearchConsole::properties() );
	}

	/**
	 * Select Search Console property.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function property( \WP_REST_Request $r ) {
		$res = SearchConsole::select( (string) $r['property'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( SearchConsole::status() );
	}

	/**
	 * Disconnect.
	 */
	public function disconnect(): \WP_REST_Response {
		SearchConsole::disconnect( true );
		return rest_ensure_response( SearchConsole::status() );
	}

	/**
	 * Refresh the connection now (fresh token, cached reports dropped).
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function refresh_connection() {
		$r = OAuth::refresh();
		return is_wp_error( $r ) ? $r : rest_ensure_response( SearchConsole::status() );
	}

	/**
	 * Sitemaps of the property.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function sitemaps( \WP_REST_Request $r ) {
		return $this->out( SearchConsole::sitemaps( (bool) $r['fresh'] ) );
	}

	/**
	 * Submit a sitemap.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submit_sitemap( \WP_REST_Request $r ) {
		return $this->out( SearchConsole::submit_sitemap( (string) $r['url'] ) );
	}

	/**
	 * GA4 accounts and properties.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function ga4_accounts() {
		return $this->out( AnalyticsReports::accounts() );
	}

	/**
	 * GA4 web streams.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function ga4_streams( \WP_REST_Request $r ) {
		return $this->out( AnalyticsReports::streams( (string) $r['property'] ) );
	}

	/**
	 * Select GA4 property and stream.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function ga4_property( \WP_REST_Request $r ) {
		$res = AnalyticsReports::select( (string) $r['property'], (string) $r['stream'], (bool) $r['use_tag'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( SearchConsole::status() );
	}

	/**
	 * Search Console report.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function report( \WP_REST_Request $r ) {
		return $this->out( SearchConsole::report( (int) $r['days'], (string) $r['country'], (string) $r['device'] ) );
	}

	/**
	 * GA4 report.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function ga4_report( \WP_REST_Request $r ) {
		return $this->out( AnalyticsReports::report( (int) $r['days'], (string) $r['dimension'], (int) $r['page'], (int) $r['per_page'] ) );
	}

	/**
	 * Clear cache.
	 */
	public function refresh(): \WP_REST_Response {
		SearchConsole::clear_cache();
		return rest_ensure_response( array( 'ok' => true ) );
	}
}
