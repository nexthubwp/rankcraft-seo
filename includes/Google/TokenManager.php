<?php
/**
 * Site-side Google token storage and refresh, shared by Search Console and Google Analytics.
 *
 * Two kinds of connection, both stored encrypted (Core\Crypto) in the same option:
 *  - central (default, since 1.5.0): {via:"central", access, expires}. Only a short-lived access token
 *    is kept here; the refresh token stays on the RankCraft OAuth service, which hands out fresh access
 *    tokens to this site only (BrokerClient "token").
 *  - direct (this site's own Google client, 1.0–1.4 connections): {access, refresh, expires, client}.
 *
 * A temporary outage never disconnects. Only Google's "invalid_grant" (revoked, expired) does.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Token manager.
 */
final class TokenManager {

	public const OPTION = 'nexpress_seo_gsc_tokens';

	/**
	 * Stored tokens.
	 */
	public static function tokens(): ?array {
		$t = json_decode( Crypto::get( self::OPTION ), true );
		return is_array( $t ) ? $t : null;
	}

	/**
	 * Store tokens encrypted.
	 *
	 * @param array $t Tokens.
	 */
	public static function store( array $t ): void {
		Crypto::put( self::OPTION, (string) wp_json_encode( $t ) );
	}

	/**
	 * Delete tokens.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Connected (tokens stored)?
	 */
	public static function connected(): bool {
		if ( OAuth::mode() === 'hub' ) {
			return HubLink::connected(); // Shared NextPress connection: no token on this site.
		}
		return '' !== Crypto::get( self::OPTION );
	}

	/**
	 * How the stored connection was made: central | direct | ''.
	 */
	public static function via(): string {
		$t = self::tokens();
		if ( ! $t ) {
			return '';
		}
		return 'central' === ( $t['via'] ?? '' ) ? 'central' : 'direct';
	}

	/**
	 * Direct connection whose tokens were issued for another client than the one configured now.
	 */
	public static function client_changed(): bool {
		$t = self::tokens();
		return is_array( $t ) && 'direct' === self::via() && ! empty( $t['client'] ) && OAuthConfig::configured() && ! hash_equals( (string) $t['client'], OAuthConfig::fingerprint() );
	}

	/**
	 * Current access token, refreshed when expired (or when $force).
	 *
	 * @param bool $force Ignore the cached access token (after a 401).
	 * @return string|\WP_Error
	 */
	public static function access_token( bool $force = false ) {
		$t = self::tokens();
		if ( ! $t ) {
			return new \WP_Error( 'nxseo_gsc_disconnected', __( 'Google is not connected.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		if ( ! $force && ! empty( $t['access'] ) && (int) ( $t['expires'] ?? 0 ) > time() ) {
			return (string) $t['access'];
		}
		return 'central' === self::via() ? self::refresh_central( $t, $force ) : self::refresh_direct( $t );
	}

	/**
	 * Fresh access token from the RankCraft OAuth service.
	 *
	 * @param array $t     Tokens.
	 * @param bool  $force Force.
	 * @return string|\WP_Error
	 */
	private static function refresh_central( array $t, bool $force ) {
		$r = BrokerClient::call( 'token', $force ? array( 'force' => true ) : array() );
		if ( is_wp_error( $r ) ) {
			if ( 'nxseo_google_revoked' === $r->get_error_code() ) {
				OAuth::mark_revoked();
			} else {
				OAuth::set_error( 'unavailable', $r->get_error_message() );
			}
			return $r;
		}
		if ( empty( $r['access_token'] ) ) {
			return new \WP_Error( 'nxseo_google_unavailable', __( 'The RankCraft Google connection service is temporarily unavailable. Try again in a few minutes.', 'rankcraft-seo' ), array( 'status' => 503 ) );
		}
		$t['access']  = (string) $r['access_token'];
		$t['expires'] = time() + max( 0, (int) ( $r['expires_in'] ?? 0 ) - 60 );
		self::store( $t );
		if ( ! empty( $r['scopes'] ) ) {
			OAuth::update_account( array( 'scopes' => array_values( array_map( 'strval', (array) $r['scopes'] ) ) ) );
		}
		OAuth::clear_error( 'unavailable' );
		return $t['access'];
	}

	/**
	 * Refresh with this site's own Google client (direct connections).
	 *
	 * @param array $t Tokens.
	 * @return string|\WP_Error
	 */
	private static function refresh_direct( array $t ) {
		if ( empty( $t['refresh'] ) ) {
			return new \WP_Error( 'nxseo_gsc_disconnected', __( 'Google is not connected.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		if ( ! OAuthConfig::configured() ) {
			return new \WP_Error( 'nxseo_gsc_not_configured', __( 'This connection used a Google OAuth client from this server\'s configuration, which is no longer available. Disconnect and connect again to use the RankCraft connection.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		if ( self::client_changed() ) {
			return new \WP_Error( 'nxseo_gsc_client_changed', __( 'The Google OAuth client in the server configuration changed. Connect your Google account again.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$res  = wp_remote_post( OAuth::TOKEN, array( 'timeout' => 20, 'body' => array( 'client_id' => OAuthConfig::client_id(), 'client_secret' => OAuthConfig::client_secret(), 'refresh_token' => $t['refresh'], 'grant_type' => 'refresh_token' ) ) );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$body = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( in_array( $code, array( 400, 401 ), true ) && in_array( $body['error'] ?? '', array( 'invalid_client', 'unauthorized_client' ), true ) ) {
			// Tokens are kept: fixing the server configuration restores access without reconnecting.
			return new \WP_Error( 'nxseo_gsc_client_rejected', __( 'Google rejected the OAuth client in the server configuration. Check the Client ID and Client Secret.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		if ( 400 === $code && 'invalid_grant' === ( $body['error'] ?? '' ) ) {
			OAuth::mark_revoked();
			return new \WP_Error( 'nxseo_gsc_revoked', __( 'Google access was revoked or has expired. Connect your Google account again.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		if ( ! is_array( $body ) || empty( $body['access_token'] ) ) {
			OAuth::set_error( 'unavailable', __( 'Google could not be reached. Try again later.', 'rankcraft-seo' ) );
			return new \WP_Error( 'nxseo_gsc_refresh', __( 'Google could not be reached. Try again later.', 'rankcraft-seo' ), array( 'status' => 502 ) );
		}
		$t['access']  = $body['access_token'];
		$t['expires'] = time() + (int) ( $body['expires_in'] ?? 3600 ) - 60;
		self::store( $t );
		OAuth::clear_error( 'unavailable' );
		return (string) $t['access'];
	}
}
