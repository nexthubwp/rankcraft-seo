<?php
/**
 * One Google connection per website, shared by Search Console and Google Analytics.
 *
 * Website owners click "Connect Google account" and sign in with their own Google account; they
 * never create a Google Cloud project, enter a Client ID/secret or register a redirect URI.
 * By default the sign-in runs through the central RankCraft OAuth service (Broker / BrokerClient):
 *
 *   admin clicks Connect ─▶ this site: single-use state bound to the user ─▶ service: ticket
 *   ─▶ browser: RankCraft confirmation page ─▶ Google consent ─▶ RankCraft callback (one redirect URI)
 *   ─▶ this site's admin-post "nexpress_seo_google_return" with a single-use handoff code
 *   ─▶ this site redeems it server-side (signed) and stores the access token encrypted.
 *
 * A site whose own server configuration holds a Google client (OAuthConfig::direct()) keeps using
 * it ("direct" mode, the 1.4 behaviour); existing direct connections keep working.
 *
 * The browser only ever sees: the service's confirmation page, Google, and result codes. Never a
 * secret, authorization code, refresh token or access token.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * OAuth service.
 */
final class OAuth {

	public const AUTH    = 'https://accounts.google.com/o/oauth2/v2/auth';
	public const TOKEN   = 'https://oauth2.googleapis.com/token';
	public const REVOKE  = 'https://oauth2.googleapis.com/revoke';
	public const ACCOUNT = 'nexpress_seo_gsc_account';
	public const ERROR   = 'nexpress_seo_google_error';
	public const STATE   = 'nxseo_gsc_state_';
	public const LABELS  = 'nexpress_seo_ga4_labels';

	public const SCOPE_GSC    = Broker::SCOPE_GSC;
	public const SCOPE_GSC_RW = Broker::SCOPE_GSC_RW;
	public const SCOPE_GA     = Broker::SCOPE_GA;
	public const IDENTITY     = array( Broker::SCOPE_OPENID, Broker::SCOPE_EMAIL );

	/**
	 * Hooks (registered once by the analytics module).
	 */
	public static function register(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		add_action( 'admin_post_nexpress_seo_gsc_callback', array( self::class, 'direct_callback' ) );
		add_action( 'admin_post_nexpress_seo_google_return', array( self::class, 'central_return' ) );
		add_action( 'admin_post_nopriv_nexpress_seo_google_return', array( self::class, 'login_first' ) );
		add_action( 'admin_init', array( self::class, 'maintain' ) );
	}

	/**
	 * Notice when no Google connection can be started.
	 */
	public static function not_configured_message(): string {
		return __( 'Google OAuth is not configured on the RankCraft server yet. Please try again later or contact RankCraft support.', 'rankcraft-seo' );
	}

	/**
	 * central (RankCraft service) or direct (this server's own Google client).
	 */
	public static function mode(): string {
		if ( HubLink::available() ) {
			return 'hub'; // Paired with a NextPress Hub: its shared Google connection is the only one (no tokens here).
		}
		return OAuthConfig::direct() ? 'direct' : 'central';
	}

	/**
	 * Can a connection be started?
	 */
	public static function configured(): bool {
		$mode = self::mode();
		if ( 'hub' === $mode ) {
			$s = HubLink::status();
			return ! is_array( $s ) || ! empty( $s['configured'] ) || 'not_configured' !== ( $s['state'] ?? '' );
		}
		return 'direct' === $mode ? true : BrokerClient::available();
	}

	/* ------------------------------------------------------------------ */
	/* Scopes                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Scopes requested when connecting: Search Console (read-only), Google Analytics (read-only),
	 * the account e-mail, and — only when sitemap submission is switched on — Search Console write.
	 *
	 * @return string[]
	 */
	public static function scopes(): array {
		if ( 'hub' === self::mode() ) {
			return array_merge( self::IDENTITY, array( self::SCOPE_GSC, self::SCOPE_GA ) ); // The Hub's read-only scopes.
		}
		$scopes = array_merge( self::IDENTITY, array( self::SCOPE_GSC, self::SCOPE_GA ) );
		if ( Options::get( 'analytics.gsc_sitemap_submit' ) ) {
			$scopes[] = self::SCOPE_GSC_RW;
		}
		/**
		 * Filter the Google OAuth scopes. Only Google API scopes are kept; Search Console (read-only) is always included.
		 *
		 * @param string[] $scopes Scopes.
		 */
		$scopes = (array) apply_filters( 'rankcraft_seo_google_scopes', $scopes );
		$scopes = array_values( array_unique( array_filter( array_map( 'strval', $scopes ), static fn( $x ) => 'openid' === $x || 0 === strpos( $x, 'https://www.googleapis.com/auth/' ) ) ) );
		return in_array( self::SCOPE_GSC, $scopes, true ) ? $scopes : array_merge( array( self::SCOPE_GSC ), $scopes );
	}

	/**
	 * Scopes the connected account granted.
	 *
	 * @return string[]
	 */
	public static function granted_scopes(): array {
		if ( 'hub' === self::mode() ) {
			return HubLink::granted_scopes();
		}
		$a = get_option( self::ACCOUNT );
		if ( is_array( $a ) && isset( $a['scopes'] ) ) {
			return array_map( 'strval', (array) $a['scopes'] );
		}
		return TokenManager::connected() ? array( self::SCOPE_GSC ) : array(); // Connections made before 1.2.
	}

	/**
	 * Data permissions requested but not granted (identity scopes don't count).
	 *
	 * @return string[]
	 */
	public static function missing_scopes(): array {
		$granted = self::granted_scopes();
		$missing = array_values( array_diff( array_diff( self::scopes(), self::IDENTITY ), $granted ) );
		// webmasters (write) includes read-only access.
		if ( in_array( self::SCOPE_GSC_RW, $granted, true ) ) {
			$missing = array_values( array_diff( $missing, array( self::SCOPE_GSC ) ) );
		}
		return $missing;
	}

	/**
	 * Has a data scope been granted?
	 *
	 * @param string $scope Scope.
	 */
	public static function has( string $scope ): bool {
		$g = self::granted_scopes();
		return in_array( $scope, $g, true ) || ( self::SCOPE_GSC === $scope && in_array( self::SCOPE_GSC_RW, $g, true ) );
	}

	/* ------------------------------------------------------------------ */
	/* Errors and account                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Remember a connection problem for the admin (no secrets).
	 *
	 * @param string $code    revoked | unavailable | sync.
	 * @param string $message Message.
	 */
	public static function set_error( string $code, string $message ): void {
		update_option( self::ERROR, array( 'code' => $code, 'message' => mb_substr( $message, 0, 300 ), 'at' => time() ), false );
	}

	/**
	 * Clear the stored problem (only if it has this code, when given).
	 *
	 * @param string $code Code.
	 */
	public static function clear_error( string $code = '' ): void {
		$e = get_option( self::ERROR );
		if ( is_array( $e ) && ( '' === $code || $code === ( $e['code'] ?? '' ) ) ) {
			delete_option( self::ERROR );
		}
	}

	/**
	 * Merge into the account record.
	 *
	 * @param array $data Data.
	 */
	public static function update_account( array $data ): void {
		$a = get_option( self::ACCOUNT, array() );
		update_option( self::ACCOUNT, array_merge( is_array( $a ) ? $a : array(), $data ), false );
	}

	/**
	 * The refresh token is no longer valid (revoked in the Google account, or expired): keep the account
	 * details so the admin sees which account to reconnect, drop the tokens.
	 */
	public static function mark_revoked(): void {
		TokenManager::clear();
		self::update_account( array( 'revoked_at' => time() ) );
		self::set_error( 'revoked', __( 'Google access for this website was revoked or has expired. Connect your Google account again.', 'rankcraft-seo' ) );
		wp_clear_scheduled_hook( 'nexpress_seo_gsc_sync' );
		ActivityLog::add( 'google', __( 'Google access was revoked or expired', 'rankcraft-seo' ) );
	}

	/**
	 * Claims of an ID token received directly from Google's token endpoint over TLS
	 * (OpenID Connect allows skipping the signature check in that case).
	 *
	 * @param string $jwt ID token.
	 * @return array{sub?:string,email?:string}
	 */
	public static function id_token_claims( string $jwt ): array {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return array();
		}
		$json = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! is_array( $json ) || ! in_array( (string) ( $json['iss'] ?? '' ), array( 'https://accounts.google.com', 'accounts.google.com' ), true ) ) {
			return array();
		}
		$out = array( 'sub' => mb_substr( (string) ( $json['sub'] ?? '' ), 0, 64 ) );
		if ( ! empty( $json['email'] ) && ! empty( $json['email_verified'] ) && is_email( (string) $json['email'] ) ) {
			$out['email'] = (string) $json['email'];
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Connect                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Start a connection; returns the address the browser opens.
	 *
	 * @param string $tab Analytics tab to return to (console | ga).
	 * @return string|\WP_Error
	 */
	public static function auth_url( string $tab = 'console' ) {
		$uid = get_current_user_id();
		$rl  = 'nxseo_gconn_' . $uid;
		$n   = (int) get_transient( $rl );
		if ( $n >= 10 ) {
			return new \WP_Error( 'nxseo_google_rate_limited', __( 'Too many Google connection attempts. Wait a few minutes and try again.', 'rankcraft-seo' ), array( 'status' => 429 ) );
		}
		set_transient( $rl, $n + 1, 10 * MINUTE_IN_SECONDS );
		if ( 'hub' === self::mode() ) {
			return HubLink::connect( $tab ); // Signed in on the NextPress Hub; it brings the browser back here.
		}
		$state = wp_generate_password( 40, false, false );
		set_transient( self::STATE . $state, array( 'user' => $uid, 'tab' => 'ga' === $tab ? 'ga' : 'console' ), 10 * MINUTE_IN_SECONDS );

		if ( 'direct' === self::mode() ) {
			return add_query_arg(
				array(
					'client_id'              => rawurlencode( OAuthConfig::client_id() ),
					'redirect_uri'           => rawurlencode( OAuthConfig::redirect_uri() ),
					'response_type'          => 'code',
					'scope'                  => rawurlencode( implode( ' ', self::scopes() ) ),
					'access_type'            => 'offline',
					'prompt'                 => 'consent',
					'include_granted_scopes' => 'false',
					'state'                  => $state,
				),
				self::AUTH
			);
		}
		$r = BrokerClient::call( 'authorize', array( 'site_state' => $state, 'scopes' => self::scopes(), 'user' => wp_get_current_user()->display_name ) );
		if ( is_wp_error( $r ) ) {
			delete_transient( self::STATE . $state );
			return $r;
		}
		$url = (string) ( $r['url'] ?? '' );
		// Only send the browser to the service itself.
		if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( BrokerClient::base(), PHP_URL_HOST ) ) ) {
			delete_transient( self::STATE . $state );
			return new \WP_Error( 'nxseo_google_unavailable', __( 'The RankCraft Google connection service returned an unexpected answer. Try again later.', 'rankcraft-seo' ), array( 'status' => 502 ) );
		}
		return $url;
	}

	/**
	 * Consume the single-use state; it must belong to the current user.
	 *
	 * @param string $state State.
	 * @return array|null {user, tab}
	 */
	private static function take_state( string $state ): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9]{32,64}$/', $state ) ) {
			return null;
		}
		$rec = get_transient( self::STATE . $state );
		delete_transient( self::STATE . $state );
		if ( is_numeric( $rec ) ) {
			$rec = array( 'user' => (int) $rec, 'tab' => 'console' ); // Started before 1.5.
		}
		return is_array( $rec ) && (int) $rec['user'] === get_current_user_id() && get_current_user_id() > 0 ? $rec : null;
	}

	/**
	 * Admin address after a connection attempt.
	 *
	 * @param string $result Result code.
	 * @param string $tab    Tab.
	 */
	private static function done( string $result, string $tab = 'console' ): void {
		wp_safe_redirect( add_query_arg( array( 'tab' => $tab, 'gsc' => $result ), admin_url( 'admin.php?page=rankcraft-seo-analytics' ) ) );
		exit;
	}

	/**
	 * The return address was opened by a logged-out browser: log in first, then continue.
	 */
	public static function login_first(): void {
		$here = add_query_arg( array_map( 'rawurlencode', array_map( 'sanitize_text_field', wp_unslash( $_GET ) ) ), admin_url( 'admin-post.php' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only rebuilds this URL for the login redirect.
		wp_safe_redirect( wp_login_url( $here ) );
		exit;
	}

	/**
	 * Back from the RankCraft service.
	 */
	public static function central_return(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankcraft-seo' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The single-use state bound to this user is the CSRF check.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		$hand  = isset( $_GET['handoff'] ) ? sanitize_text_field( wp_unslash( $_GET['handoff'] ) ) : '';
		// phpcs:enable
		$rec = self::take_state( $state );
		if ( null === $rec ) {
			self::done( 'state' );
		}
		$tab = $rec['tab'];
		if ( '' !== $error ) {
			$map = array( 'access_denied' => 'denied', 'scope' => 'scope', 'not_configured' => 'config', 'unavailable' => 'unavailable', 'state' => 'state', 'service' => 'service', 'code' => 'code' );
			self::done( $map[ $error ] ?? 'token', $tab );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $hand ) ) {
			self::done( 'token', $tab );
		}
		$r = BrokerClient::call( 'exchange', array( 'handoff' => $hand, 'site_state' => $state ) );
		if ( is_wp_error( $r ) || empty( $r['access_token'] ) ) {
			$code = is_wp_error( $r ) ? $r->get_error_code() : '';
			self::done( 'nxseo_google_not_configured' === $code ? 'config' : ( 'nxseo_google_unavailable' === $code ? 'unavailable' : 'token' ), $tab );
		}
		self::connected(
			array( 'via' => 'central', 'access' => (string) $r['access_token'], 'expires' => time() + max( 0, (int) ( $r['expires_in'] ?? 0 ) - 60 ) ),
			array_values( array_map( 'strval', (array) ( $r['scopes'] ?? array() ) ) ),
			(array) ( $r['account'] ?? array() )
		);
		self::done( 'connected', $tab );
	}

	/**
	 * Google callback for direct mode (this site's own client).
	 */
	public static function direct_callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankcraft-seo' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth state is the CSRF token.
		$rec = self::take_state( isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '' );
		if ( null === $rec ) {
			self::done( 'state' );
		}
		$tab = $rec['tab'];
		if ( ! empty( $_GET['error'] ) || empty( $_GET['code'] ) ) {
			self::done( 'denied', $tab );
		}
		if ( ! OAuthConfig::configured() ) {
			self::done( 'config', $tab );
		}
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		// phpcs:enable
		if ( strlen( $code ) > 1024 || ! preg_match( '#^[A-Za-z0-9/_\-.~]+$#', $code ) ) {
			self::done( 'token', $tab );
		}
		$res  = wp_remote_post( self::TOKEN, array( 'timeout' => 20, 'body' => array( 'code' => $code, 'client_id' => OAuthConfig::client_id(), 'client_secret' => OAuthConfig::client_secret(), 'redirect_uri' => OAuthConfig::redirect_uri(), 'grant_type' => 'authorization_code' ) ) );
		$body = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( is_array( $body ) && in_array( $body['error'] ?? '', array( 'invalid_client', 'unauthorized_client' ), true ) ) {
			self::done( 'client', $tab );
		}
		if ( is_array( $body ) && 'redirect_uri_mismatch' === ( $body['error'] ?? '' ) ) {
			self::done( 'redirect', $tab );
		}
		if ( ! is_array( $body ) || empty( $body['access_token'] ) || empty( $body['refresh_token'] ) ) {
			self::done( 'token', $tab );
		}
		$granted = array_values( array_filter( explode( ' ', (string) ( $body['scope'] ?? '' ) ) ) );
		if ( ! array_intersect( array( self::SCOPE_GSC, self::SCOPE_GSC_RW, self::SCOPE_GA ), $granted ) ) {
			self::done( 'scope', $tab );
		}
		$id = self::id_token_claims( (string) ( $body['id_token'] ?? '' ) );
		self::connected(
			array( 'access' => $body['access_token'], 'refresh' => $body['refresh_token'], 'expires' => time() + (int) ( $body['expires_in'] ?? 3600 ) - 60, 'client' => OAuthConfig::fingerprint() ),
			$granted,
			array( 'email' => (string) ( $id['email'] ?? '' ), 'id' => '' !== (string) ( $id['sub'] ?? '' ) ? substr( hash( 'sha256', 'nxseo|' . $id['sub'] ), 0, 20 ) : '' )
		);
		self::done( 'connected', $tab );
	}

	/**
	 * Save a new connection.
	 *
	 * @param array $tokens  Tokens.
	 * @param array $scopes  Granted scopes.
	 * @param array $account {email, id}.
	 */
	private static function connected( array $tokens, array $scopes, array $account ): void {
		$old = get_option( self::ACCOUNT, array() );
		$new = (string) ( $account['id'] ?? '' );
		if ( is_array( $old ) && '' !== (string) ( $old['account_id'] ?? '' ) && '' !== $new && $old['account_id'] !== $new ) {
			// A different Google account: its properties differ, so the previous selections no longer apply.
			Options::update( array( 'analytics' => array( 'gsc_property' => '', 'ga4_property' => '', 'ga4_stream' => '' ) ) );
			delete_option( self::LABELS );
		}
		TokenManager::store( $tokens );
		$user = wp_get_current_user();
		update_option(
			self::ACCOUNT,
			array(
				'connected_at' => time(),
				'by'           => $user->display_name,
				'scopes'       => $scopes,
				'email'        => sanitize_email( (string) ( $account['email'] ?? '' ) ),
				'account_id'   => $new,
				'via'          => (string) ( $tokens['via'] ?? 'direct' ),
			),
			false
		);
		self::clear_error();
		SearchConsole::clear_cache();
		ActivityLog::add( 'google', __( 'Google account connected', 'rankcraft-seo' ) );
		if ( ! wp_next_scheduled( 'nexpress_seo_gsc_sync' ) ) {
			wp_schedule_event( time() + 600, 'daily', 'nexpress_seo_gsc_sync' );
		}
	}

	/**
	 * Disconnect: revoke (through the service, or at Google for direct connections) and forget.
	 *
	 * @param bool $revoke Revoke remotely.
	 */
	public static function disconnect( bool $revoke = true ): void {
		if ( 'hub' === self::mode() ) {
			HubLink::disconnect();
			Options::update( array( 'analytics' => array( 'ga4_stream' => '' ) ) );
			delete_option( 'nexpress_seo_gsc_sync_error' );
			SearchConsole::clear_cache();
			ActivityLog::add( 'google', __( 'Website disconnected from the shared Google connection', 'rankcraft-seo' ) );
			return;
		}
		$t = TokenManager::tokens();
		if ( $revoke && is_array( $t ) ) {
			if ( 'central' === TokenManager::via() ) {
				BrokerClient::call( 'revoke', array() ); // Failures are fine: the token is deleted here either way.
			} elseif ( ! empty( $t['refresh'] ) ) {
				wp_remote_post( self::REVOKE, array( 'timeout' => 10, 'body' => array( 'token' => $t['refresh'] ) ) );
			}
		}
		TokenManager::clear();
		delete_option( self::ACCOUNT );
		delete_option( self::ERROR );
		delete_option( self::LABELS );
		delete_option( 'nexpress_seo_gsc_sync_error' );
		delete_option( 'nexpress_seo_gsc_last_sync' );
		delete_option( 'nexpress_seo_ga4_sync_error' );
		delete_option( 'nexpress_seo_ga4_last_sync' );
		Options::update( array( 'analytics' => array( 'gsc_property' => '', 'ga4_property' => '', 'ga4_stream' => '' ) ) );
		wp_clear_scheduled_hook( 'nexpress_seo_gsc_sync' );
		SearchConsole::clear_cache();
		ActivityLog::add( 'google', __( 'Google account disconnected', 'rankcraft-seo' ) );
	}

	/**
	 * "Refresh connection": get a fresh access token now (proves the connection still works) and drop cached reports.
	 *
	 * @return true|\WP_Error
	 */
	public static function refresh() {
		SearchConsole::clear_cache();
		if ( 'hub' === self::mode() ) {
			$s = HubLink::status( true );
			return is_wp_error( $s ) ? $s : true;
		}
		if ( ! TokenManager::tokens() ) {
			return new \WP_Error( 'nxseo_gsc_disconnected', __( 'Google is not connected.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$t = TokenManager::access_token( true );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		self::clear_error();
		return true;
	}

	/**
	 * Admin-request maintenance: 1.4 credential migration, and removal of database credentials
	 * once this site connects through the RankCraft service.
	 */
	public static function maintain(): void {
		OAuthConfig::maintain();
		if ( 'hub' === self::mode() && TokenManager::tokens() ) {
			// Paired with a NextPress Hub now: the Hub's connection replaces this site's own. Retire it so there is one connection.
			if ( 'central' === TokenManager::via() ) {
				BrokerClient::call( 'revoke', array() );
			}
			TokenManager::clear();
			BrokerClient::forget();
			delete_option( self::ACCOUNT );
			delete_option( self::ERROR );
			ActivityLog::add( 'google', __( 'Own Google connection retired: this website now uses the shared NextPress connection', 'rankcraft-seo' ) );
		}
		if ( 'central' === TokenManager::via() && ( get_option( OAuthConfig::LEGACY_ID_OPTION ) || get_option( OAuthConfig::LEGACY_SECRET_OPTION ) ) ) {
			delete_option( OAuthConfig::LEGACY_ID_OPTION );
			delete_option( OAuthConfig::LEGACY_SECRET_OPTION );
			OAuthConfig::reset();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Status                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Connection status for the admin. Contains no Client ID, secret, token, code, path or redirect URI.
	 */
	public static function status(): array {
		if ( 'hub' === self::mode() ) {
			return self::hub_status();
		}
		$acct  = get_option( self::ACCOUNT, array() );
		$acct  = is_array( $acct ) ? $acct : array();
		$err   = get_option( self::ERROR );
		$cfg   = OAuthConfig::describe();
		$conn  = TokenManager::connected();
		$mode  = self::mode();
		$own   = in_array( $cfg['source'], array( 'environment', 'constant', 'file' ), true ) && ! $cfg['configured'] && ! OAuthConfig::broker_enabled() ? $cfg['problem'] : '';
		$state = $conn ? 'connected' : ( ! empty( $acct['revoked_at'] ) ? 'revoked' : 'disconnected' );
		$labels = get_option( self::LABELS, array() );
		$labels = is_array( $labels ) ? $labels : array();
		$out   = array(
			'mode'           => $mode,
			'via'            => TokenManager::via(),
			'configured'     => self::configured(),
			'config_problem' => $own,
			'service_problem' => 'central' === $mode ? BrokerClient::problem() : '',
			'connected'      => $conn,
			'state'          => $state,
			'account'        => $acct ? array( 'email' => (string) ( $acct['email'] ?? '' ), 'connected_by' => (string) ( $acct['by'] ?? '' ), 'connected_at' => (int) ( $acct['connected_at'] ?? 0 ) ) : null,
			'error'          => is_array( $err ) ? array( 'code' => (string) $err['code'], 'message' => (string) $err['message'], 'at' => (int) $err['at'] ) : null,
			'client_changed' => TokenManager::client_changed(),
			'property'       => (string) Options::get( 'analytics.gsc_property' ),
			'connected_at'   => (int) ( $acct['connected_at'] ?? 0 ),
			'connected_by'   => (string) ( $acct['by'] ?? '' ),
			'last_sync'      => (int) get_option( 'nexpress_seo_gsc_last_sync', 0 ),
			'sync_error'     => (string) get_option( 'nexpress_seo_gsc_sync_error', '' ),
			'scopes'         => self::scopes(),
			'granted'        => self::granted_scopes(),
			'missing'        => $conn ? self::missing_scopes() : array(),
			'sitemap_submit' => array( 'enabled' => (bool) Options::get( 'analytics.gsc_sitemap_submit' ), 'granted' => in_array( self::SCOPE_GSC_RW, self::granted_scopes(), true ) ),
			'ga4'            => array(
				'last_sync'      => (int) get_option( 'nexpress_seo_ga4_last_sync', 0 ),
				'sync_error'     => (string) get_option( 'nexpress_seo_ga4_sync_error', '' ),
				'granted'        => self::has( self::SCOPE_GA ),
				'property'       => (string) Options::get( 'analytics.ga4_property' ),
				'stream'         => (string) Options::get( 'analytics.ga4_stream' ),
				'property_name'  => (string) ( $labels['property'] ?? '' ),
				'account_name'   => (string) ( $labels['account'] ?? '' ),
				'stream_name'    => (string) ( $labels['stream'] ?? '' ),
				'measurement_id' => (string) ( $labels['measurement_id'] ?? '' ),
			),
			'broker'         => null,
		);
		if ( OAuthConfig::broker_enabled() && current_user_can( 'manage_options' ) ) {
			$out['broker'] = array_merge( array( 'configured' => $cfg['configured'], 'source' => $cfg['source'], 'problem' => $cfg['problem'] ), Broker::stats() );
		}
		return $out;
	}

	/**
	 * Status when the site uses the NextPress Hub's shared connection (same shape as status()).
	 */
	private static function hub_status(): array {
		$h      = HubLink::status( true );
		$err    = is_wp_error( $h ) ? $h : null;
		$h      = is_array( $h ) ? $h : array();
		$c      = is_array( $h['connection'] ?? null ) ? $h['connection'] : array();
		$cstate = (string) ( $c['state'] ?? '' );
		$conn   = in_array( $cstate, array( 'connected', 'permission_required', 'error' ), true );
		$perm   = (array) ( $c['permissions'] ?? array() );
		$labels = get_option( self::LABELS, array() );
		$labels = is_array( $labels ) ? $labels : array();
		$miss   = array();
		if ( $conn && empty( $perm['search_console'] ) ) {
			$miss[] = self::SCOPE_GSC;
		}
		if ( $conn && empty( $perm['analytics'] ) ) {
			$miss[] = self::SCOPE_GA;
		}
		$error = null;
		if ( 'error' === $cstate && '' !== (string) ( $c['error'] ?? '' ) ) {
			$error = array( 'code' => 'unavailable', 'message' => (string) $c['error'], 'at' => time() );
		}
		$granted = HubLink::granted_scopes();
		return array(
			'mode'            => 'hub',
			'via'             => 'hub',
			'configured'      => $err ? true : ! empty( $h['configured'] ),
			'config_problem'  => '',
			'service_problem' => $err ? $err->get_error_message() : ( ! empty( $h['stale'] ) ? (string) ( $h['stale_message'] ?? '' ) : '' ),
			'connected'       => $conn,
			'state'           => $conn ? 'connected' : ( 'expired' === $cstate ? 'revoked' : 'disconnected' ),
			'account'         => is_array( $c['account'] ?? null ) ? array( 'email' => (string) ( $c['account']['email'] ?? '' ), 'connected_by' => '', 'connected_at' => (int) ( $c['account']['connected_at'] ?? 0 ) ) : null,
			'error'           => $error,
			'client_changed'  => false,
			'property'        => (string) Options::get( 'analytics.gsc_property' ),
			'connected_at'    => (int) ( $c['account']['connected_at'] ?? 0 ),
			'connected_by'    => '',
			'last_sync'       => (int) get_option( 'nexpress_seo_gsc_last_sync', 0 ),
			'sync_error'      => (string) get_option( 'nexpress_seo_gsc_sync_error', '' ),
			'scopes'          => self::scopes(),
			'granted'         => $granted,
			'missing'         => $miss,
			'sitemap_submit'  => array( 'enabled' => false, 'granted' => false, 'available' => false ),
			'ga4'             => array(
				'last_sync'      => (int) get_option( 'nexpress_seo_ga4_last_sync', 0 ),
				'sync_error'     => (string) get_option( 'nexpress_seo_ga4_sync_error', '' ),
				'granted'        => in_array( self::SCOPE_GA, $granted, true ),
				'property'       => (string) Options::get( 'analytics.ga4_property' ),
				'stream'         => (string) Options::get( 'analytics.ga4_stream' ),
				'property_name'  => (string) ( $h['property_name'] ?? ( $labels['property'] ?? '' ) ),
				'account_name'   => (string) ( $labels['account'] ?? '' ),
				'stream_name'    => (string) ( $labels['stream'] ?? '' ),
				'measurement_id' => (string) ( $labels['measurement_id'] ?? '' ),
			),
			'hub'             => array(
				'state'       => $cstate ? $cstate : ( $err ? 'unavailable' : (string) ( $h['state'] ?? '' ) ),
				'linked'      => 'unlinked' !== ( $h['state'] ?? '' ),
				'can_connect' => ! empty( $h['can_connect'] ),
				'stale'       => ! empty( $h['stale'] ),
				'api'         => (int) ( $h['api'] ?? 0 ),
				'url'         => HubLink::hub_home(),
			),
			'broker'          => null,
		);
	}
}
