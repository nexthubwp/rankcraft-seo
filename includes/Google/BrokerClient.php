<?php
/**
 * Customer-site client for the central RankCraft Google OAuth service (see Broker).
 *
 * - Registers this website once (home URL + admin-post URL) and keeps the returned site id and
 *   HMAC secret encrypted (Core\Crypto). Re-registers automatically if the service no longer knows
 *   the site or the site moved to another address.
 * - Signs every call: HMAC-SHA256 over version, time, random nonce, operation, site id and body hash.
 * - Server-to-server only (wp_safe_remote_post, TLS verified); nothing here reaches the browser.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Broker client.
 */
final class BrokerClient {

	public const OPTION = 'nexpress_seo_google_service';

	/** Transient with the reason the service could not be used (shown to the admin; cleared on the next success). */
	public const NOT_CONFIGURED_FLAG = 'nexpress_seo_google_service_unconfigured';

	/**
	 * Last reason the service could not be used ('' = none known).
	 */
	public static function problem(): string {
		$p = get_transient( self::NOT_CONFIGURED_FLAG );
		return is_string( $p ) ? $p : '';
	}

	/**
	 * Service base URL ('' = unusable).
	 */
	public static function base(): string {
		return OAuthConfig::broker_url();
	}

	/**
	 * Is the central service usable from this site (as far as we know without calling it)?
	 */
	public static function available(): bool {
		return '' !== self::base();
	}

	/**
	 * Stored registration for the current service and address.
	 */
	private static function registration(): ?array {
		$r = json_decode( Crypto::get( self::OPTION ), true );
		if ( ! is_array( $r ) || ( $r['base'] ?? '' ) !== self::base() || ( $r['home'] ?? '' ) !== self::home() || empty( $r['site'] ) || empty( $r['secret'] ) ) {
			return null;
		}
		return $r;
	}

	/**
	 * This site's address as registered.
	 */
	private static function home(): string {
		return untrailingslashit( home_url() );
	}

	/**
	 * Forget the registration (next call registers again).
	 */
	public static function forget(): void {
		delete_option( self::OPTION );
	}

	/**
	 * HTTP POST to the service.
	 *
	 * @param string $op      Operation.
	 * @param string $body    JSON body.
	 * @param array  $headers Headers.
	 * @return array{status:int,body:mixed}|\WP_Error
	 */
	private static function post( string $op, string $body, array $headers ) {
		$url  = self::base() . '/' . $op;
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$args = array( 'timeout' => 20, 'redirection' => 0, 'headers' => array_merge( array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ), $headers ), 'body' => $body );
		// Local development services are on localhost, which wp_safe_remote_post refuses by design.
		$res = OAuthConfig::is_local_host( $host ) ? wp_remote_post( $url, $args ) : wp_safe_remote_post( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'nxseo_google_unavailable', __( 'The RankCraft Google connection service could not be reached. Try again in a few minutes.', 'rankcraft-seo' ), array( 'status' => 503 ) );
		}
		return array( 'status' => (int) wp_remote_retrieve_response_code( $res ), 'body' => json_decode( (string) wp_remote_retrieve_body( $res ), true ) );
	}

	/**
	 * Register this website.
	 *
	 * @return array|\WP_Error Registration.
	 */
	private static function register() {
		$res = self::post( 'sites', (string) wp_json_encode( array( 'home' => self::home(), 'return_url' => admin_url( 'admin-post.php' ), 'name' => mb_substr( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ), 0, 100 ) ) ), array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 201 !== $res['status'] || ! is_array( $res['body'] ) || empty( $res['body']['site'] ) || empty( $res['body']['secret'] ) ) {
			return self::error( $res );
		}
		$reg = array( 'base' => self::base(), 'home' => self::home(), 'site' => (string) $res['body']['site'], 'secret' => (string) $res['body']['secret'], 'at' => time() );
		Crypto::put( self::OPTION, (string) wp_json_encode( $reg ) );
		return $reg;
	}

	/**
	 * Map a service answer to an error the admin can act on.
	 *
	 * @param array $res Response.
	 */
	private static function error( array $res ): \WP_Error {
		$code = is_array( $res['body'] ) ? (string) ( $res['body']['code'] ?? '' ) : '';
		switch ( $code ) {
			case 'nxseo_broker_not_configured':
				$why = __( 'The RankCraft server has no valid Google OAuth Client ID and Client Secret yet (NextPress Hub → Google settings, or its server configuration).', 'rankcraft-seo' );
				set_transient( self::NOT_CONFIGURED_FLAG, $why, 10 * MINUTE_IN_SECONDS );
				return new \WP_Error( 'nxseo_google_not_configured', OAuth::not_configured_message() . ' ' . $why, array( 'status' => 503 ) );
			case 'nxseo_broker_revoked':
				return new \WP_Error( 'nxseo_google_revoked', __( 'Google access for this website was revoked or has expired. Connect your Google account again.', 'rankcraft-seo' ), array( 'status' => 409 ) );
			case 'nxseo_broker_rate_limited':
				return new \WP_Error( 'nxseo_google_rate_limited', __( 'Too many Google connection requests. Try again in a few minutes.', 'rankcraft-seo' ), array( 'status' => 429 ) );
			case 'nxseo_broker_handoff':
				return new \WP_Error( 'nxseo_google_handoff', __( 'The Google sign-in could not be completed. Try again.', 'rankcraft-seo' ), array( 'status' => 400 ) );
			case 'nxseo_broker_bad_site':
				return new \WP_Error( 'nxseo_google_site', __( 'The Google connection service only accepts websites with an https address.', 'rankcraft-seo' ), array( 'status' => 422 ) );
		}
		return self::diagnose( $res );
	}

	/**
	 * Explain an unexpected answer so the administrator can fix it (HTTP status and code only, no secrets).
	 *
	 * @param array $res Response.
	 */
	private static function diagnose( array $res ): \WP_Error {
		$http = (int) $res['status'];
		$code = is_array( $res['body'] ) ? sanitize_key( (string) ( $res['body']['code'] ?? '' ) ) : '';
		$tail = ' ' . sprintf( /* translators: 1: HTTP status, 2: error code */ __( '(RankCraft server answered HTTP %1$d%2$s.)', 'rankcraft-seo' ), $http, '' !== $code ? ', ' . $code : '' );
		if ( 404 === $http ) {
			// The service routes do not exist: RankCraft SEO 1.5+ is not active there, or broker mode is off.
			$why = __( 'The Google connection service is not running at the RankCraft server: RankCraft SEO 1.5 or later must be active there.', 'rankcraft-seo' ) . $tail;
			set_transient( self::NOT_CONFIGURED_FLAG, $why, 10 * MINUTE_IN_SECONDS );
			return new \WP_Error( 'nxseo_google_not_configured', OAuth::not_configured_message() . ' ' . $why, array( 'status' => 503 ) );
		}
		if ( in_array( $http, array( 401, 403 ), true ) ) {
			set_transient( self::NOT_CONFIGURED_FLAG, __( 'The RankCraft server refused the request (firewall, CDN or security plugin blocking /wp-json/).', 'rankcraft-seo' ) . $tail, 10 * MINUTE_IN_SECONDS );
			return new \WP_Error( 'nxseo_google_blocked', __( 'The RankCraft server refused the request. A firewall, CDN or security plugin on that server may be blocking its REST API (/wp-json/) for other websites.', 'rankcraft-seo' ) . $tail, array( 'status' => 503 ) );
		}
		if ( $http >= 200 && $http < 300 ) {
			return new \WP_Error( 'nxseo_google_blocked', __( 'The RankCraft server answered with a web page instead of the Google connection service (for example a firewall or bot check).', 'rankcraft-seo' ) . $tail, array( 'status' => 503 ) );
		}
		return new \WP_Error( 'nxseo_google_unavailable', __( 'The RankCraft Google connection service is temporarily unavailable. Try again in a few minutes.', 'rankcraft-seo' ) . $tail, array( 'status' => 503 ) );
	}

	/**
	 * Signed call. Registers first when needed and once more if the service forgot this site.
	 *
	 * @param string $op   authorize | exchange | token | revoke.
	 * @param array  $data Body.
	 * @return array|\WP_Error Decoded answer.
	 */
	public static function call( string $op, array $data ) {
		if ( '' === self::base() ) {
			return new \WP_Error( 'nxseo_google_not_configured', OAuth::not_configured_message(), array( 'status' => 503 ) );
		}
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$reg = self::registration();
			if ( null === $reg ) {
				if ( 'authorize' !== $op ) {
					// Tokens belong to a registration; without it there is nothing to refresh or revoke.
					return new \WP_Error( 'nxseo_google_revoked', __( 'Google access for this website was revoked or has expired. Connect your Google account again.', 'rankcraft-seo' ), array( 'status' => 409 ) );
				}
				$reg = self::register();
				if ( is_wp_error( $reg ) ) {
					return $reg;
				}
			}
			$body  = (string) wp_json_encode( $data );
			$ts    = (string) time();
			$nonce = wp_generate_password( 32, false, false );
			$sig   = hash_hmac( 'sha256', Broker::canonical( $ts, $nonce, $op, (string) $reg['site'], $body ), (string) $reg['secret'] );
			$res   = self::post( $op, $body, array( 'X-NexPress-Site' => $reg['site'], 'X-NexPress-Time' => $ts, 'X-NexPress-Nonce' => $nonce, 'X-NexPress-Signature' => $sig ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			if ( 404 === $res['status'] && 'nxseo_broker_unknown_site' === ( $res['body']['code'] ?? '' ) ) {
				self::forget();
				continue;
			}
			if ( $res['status'] >= 200 && $res['status'] < 300 && is_array( $res['body'] ) ) {
				delete_transient( self::NOT_CONFIGURED_FLAG );
				return $res['body'];
			}
			return self::error( $res );
		}
		return new \WP_Error( 'nxseo_google_unavailable', __( 'The RankCraft Google connection service is temporarily unavailable. Try again in a few minutes.', 'rankcraft-seo' ), array( 'status' => 503 ) );
	}
}
