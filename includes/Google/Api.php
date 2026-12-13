<?php
/**
 * Authorized server-side requests to Google APIs with the site's Google connection.
 * Used by Search Console, Google Analytics and RankCraft SEO Pro (URL Inspection, GA4 sync).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Google API requests.
 */
final class Api {

	/**
	 * A 403 that is not about the property: the API is switched off in the OAuth client's Google Cloud project, or the
	 * token lacks a scope. Null for an ordinary "no access to this property".
	 *
	 * @param mixed  $body Decoded body.
	 * @param string $why  Google's message.
	 */
	public static function special_403( $body, string $why ): ?\WP_Error {
		$reasons = array();
		foreach ( (array) ( is_array( $body ) ? ( $body['error']['errors'] ?? array() ) : array() ) as $e ) {
			$reasons[] = (string) ( $e['reason'] ?? '' );
		}
		foreach ( (array) ( is_array( $body ) ? ( $body['error']['details'] ?? array() ) : array() ) as $d ) {
			$reasons[] = (string) ( $d['reason'] ?? '' );
		}
		if ( array_intersect( $reasons, array( 'accessNotConfigured', 'SERVICE_DISABLED' ) ) || false !== stripos( $why, 'has not been used in project' ) || false !== stripos( $why, 'is disabled' ) ) {
			$msg = 'direct' === OAuth::mode()
				? __( 'This Google API is not enabled in your Google Cloud project. Enable the Search Console API, Google Analytics Admin API and Google Analytics Data API, then try again.', 'rankcraft-seo' )
				: __( 'This Google API is not enabled for the RankCraft Google connection. RankCraft has to fix this; please contact RankCraft support. Your connection is kept.', 'rankcraft-seo' );
			return new \WP_Error( 'nxseo_google_api_disabled', $msg, array( 'status' => 503 ) );
		}
		if ( in_array( 'ACCESS_TOKEN_SCOPE_INSUFFICIENT', $reasons, true ) || false !== stripos( $why, 'insufficient authentication scopes' ) ) {
			return new \WP_Error( 'nxseo_gsc_scope', __( 'The permission for this data was not granted. Reconnect your Google account and allow it on Google’s screen.', 'rankcraft-seo' ), array( 'status' => 403 ) );
		}
		return null;
	}

	/**
	 * Request a Google API (only *.googleapis.com over HTTPS). Retries once with a fresh
	 * token after a 401. A 2xx answer without a body (e.g. sitemap submission) returns [].
	 *
	 * @param string     $method Method.
	 * @param string     $url    Full API URL.
	 * @param array|null $json   JSON body.
	 * @return array|\WP_Error Decoded body.
	 */
	public static function request( string $method, string $url, ?array $json = null ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! preg_match( '/(^|\.)googleapis\.com$/', $host ) ) {
			return new \WP_Error( 'nxseo_google_host', __( 'Only Google APIs can be called with the Google connection.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		if ( 'hub' === OAuth::mode() ) {
			return HubLink::api( $method, $url, $json ); // Read through the NextPress Hub; it holds the tokens.
		}
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$token = TokenManager::access_token( $attempt > 0 );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$args = array( 'method' => $method, 'timeout' => 30, 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ) );
			if ( null !== $json ) {
				$args['headers']['Content-Type'] = 'application/json';
				$args['body']                    = wp_json_encode( $json );
			}
			$res = wp_remote_request( $url, $args );
			if ( is_wp_error( $res ) ) {
				return new \WP_Error( 'nxseo_google_unavailable', __( 'Google could not be reached. Your connection is kept; try again in a few minutes.', 'rankcraft-seo' ), array( 'status' => 503 ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 401 === $code && 0 === $attempt ) {
				continue; // Access token revoked or expired early: refresh once.
			}
			break;
		}
		$raw  = (string) wp_remote_retrieve_body( $res );
		$body = json_decode( $raw, true );
		$why  = is_array( $body ) ? mb_substr( sanitize_text_field( (string) ( $body['error']['message'] ?? '' ) ), 0, 200 ) : '';
		if ( 401 === $code ) {
			return new \WP_Error( 'nxseo_google_unauthorized', __( 'Google did not accept the connection. Disconnect and connect your Google account again.', 'rankcraft-seo' ), array( 'status' => 401 ) );
		}
		if ( 403 === $code ) {
			$e = self::special_403( $body, $why );
			if ( $e ) {
				return $e;
			}
			return new \WP_Error( 'nxseo_gsc_forbidden', __( 'The connected Google account has no access to this property, or the permission was not granted. Reconnect and allow access, or choose another property.', 'rankcraft-seo' ) . ( '' !== $why ? ' (' . $why . ')' : '' ), array( 'status' => 403 ) );
		}
		if ( 404 === $code ) {
			return new \WP_Error( 'nxseo_google_not_found', __( 'Google could not find this property. It may have been removed, or the account lost access.', 'rankcraft-seo' ), array( 'status' => 404 ) );
		}
		if ( 429 === $code ) {
			return new \WP_Error( 'nxseo_google_quota', __( 'Google API quota exceeded. Try again later.', 'rankcraft-seo' ), array( 'status' => 429 ) );
		}
		if ( $code >= 500 ) {
			return new \WP_Error( 'nxseo_google_unavailable', __( 'Google is temporarily unavailable. Your connection is kept; try again in a few minutes.', 'rankcraft-seo' ), array( 'status' => 503 ) );
		}
		if ( $code >= 200 && $code < 300 && '' === trim( $raw ) ) {
			return array();
		}
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			return new \WP_Error( 'nxseo_gsc_api', sprintf( /* translators: %d: status */ __( 'Google returned an error (%d).', 'rankcraft-seo' ), $code ) . ( '' !== $why ? ' ' . $why : '' ), array( 'status' => 502 ) );
		}
		return $body;
	}
}
