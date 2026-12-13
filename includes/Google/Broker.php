<?php
/**
 * Central RankCraft Google OAuth service ("broker"), active only on the RankCraft server.
 *
 * Customer sites never hold a Google Client ID or secret and never register a redirect URI.
 * They talk to this service, which owns the one Google OAuth client of the platform:
 *
 *  1. POST seo-google/sites       A site registers (home URL, admin-post URL) and receives a site id
 *                                 and a random HMAC secret. Every later call is signed with it.
 *  2. POST seo-google/authorize   (signed) The site asks for a sign-in ticket for one admin, passing its
 *                                 own single-use state. Returns the address of 3.
 *  3. GET  seo-google/connect     The admin's browser lands here. A random value is bound to this browser
 *                                 with an HttpOnly, SameSite=Lax cookie and the admin is shown which
 *                                 website will receive access. "Continue" (POST, same page) sends the
 *                                 browser to Google with a single-use state and PKCE.
 *  4. GET  google/callback        The single registered redirect URI (shared with the NextPress Hub:
 *                                 requests whose state starts with "nxseo." are answered here, all others
 *                                 go to the Hub). State, browser binding and expiry are checked, the code
 *                                 is exchanged with Google server-side, the refresh token is stored
 *                                 encrypted for that site, and the browser is sent back to the site's
 *                                 registered admin-post URL with a single-use, 5-minute handoff code.
 *                                 No address supplied by the browser is ever used.
 *  5. POST seo-google/exchange    (signed) The site redeems the handoff code: it receives an access token,
 *                                 its expiry, the granted scopes and the Google account e-mail. Never the
 *                                 refresh token.
 *  6. POST seo-google/token       (signed) Fresh access token for that site only.
 *  7. POST seo-google/revoke      (signed) Revoke at Google and forget the tokens.
 *
 * Isolation: every signed route acts on the site the signature proves, never on one named in the request.
 * Storage: one encrypted option per site (Google\Encryption: GOOGLE_OAUTH_ENCRYPTION_KEY, rotation supported; AES-256-GCM), not autoloaded.
 * Abuse limits: per-IP registration and per-site call limits; unused registrations expire after 30 days.
 * Logs: events with site id and host only — never codes, tokens, secrets or e-mail addresses.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\ActivityLog;

defined( 'ABSPATH' ) || exit;

/**
 * Broker.
 */
final class Broker {

	public const NS           = 'nextpress/v1';
	public const BASE         = '/seo-google';
	public const STATE_PREFIX = 'nxseo.';
	public const COOKIE       = 'nxseo_google_auth';
	public const SITE_OPTION  = 'nexpress_seo_broker_site_';
	public const SIG_VERSION  = 'NXSEO1';

	public const SCOPE_GSC     = 'https://www.googleapis.com/auth/webmasters.readonly';
	public const SCOPE_GSC_RW  = 'https://www.googleapis.com/auth/webmasters';
	public const SCOPE_GA      = 'https://www.googleapis.com/auth/analytics.readonly';
	public const SCOPE_EMAIL   = 'https://www.googleapis.com/auth/userinfo.email';
	public const SCOPE_OPENID  = 'openid';

	/**
	 * Scopes a site may ask for (least privilege; anything else is dropped).
	 */
	public const ALLOWED_SCOPES = array( self::SCOPE_OPENID, self::SCOPE_EMAIL, self::SCOPE_GSC, self::SCOPE_GSC_RW, self::SCOPE_GA );

	/**
	 * Is the service switched on for this server?
	 */
	public static function enabled(): bool {
		return OAuthConfig::broker_enabled();
	}

	/**
	 * Hooks (called on every request; does nothing unless broker mode is on).
	 */
	public static function boot(): void {
		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'rest_pre_dispatch', array( self::class, 'shared_callback' ), 5, 3 );
		add_action( 'parse_request', array( self::class, 'serve_path' ), 0 );
		add_action( 'nexpress_seo_broker_cleanup', array( self::class, 'cleanup' ) );
		if ( ( is_admin() || wp_doing_cron() ) && ! wp_next_scheduled( 'nexpress_seo_broker_cleanup' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'nexpress_seo_broker_cleanup' );
		}
	}

	/**
	 * REST routes.
	 */
	public static function routes(): void {
		$signed = static function ( string $op ) {
			return static fn( \WP_REST_Request $r ) => self::verify( $r, $op );
		};
		register_rest_route( self::NS, self::BASE . '/sites', array( 'methods' => 'POST', 'callback' => array( self::class, 'register_site' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, self::BASE . '/authorize', array( 'methods' => 'POST', 'callback' => array( self::class, 'authorize' ), 'permission_callback' => $signed( 'authorize' ) ) );
		register_rest_route( self::NS, self::BASE . '/connect', array( 'methods' => 'GET, POST', 'callback' => array( self::class, 'connect' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, self::BASE . '/exchange', array( 'methods' => 'POST', 'callback' => array( self::class, 'exchange' ), 'permission_callback' => $signed( 'exchange' ) ) );
		register_rest_route( self::NS, self::BASE . '/token', array( 'methods' => 'POST', 'callback' => array( self::class, 'token' ), 'permission_callback' => $signed( 'token' ) ) );
		register_rest_route( self::NS, self::BASE . '/revoke', array( 'methods' => 'POST', 'callback' => array( self::class, 'revoke' ), 'permission_callback' => $signed( 'revoke' ) ) );
		// The redirect URI. When the NextPress Hub is active it owns this route and RankCraft SEO answers only its own
		// sign-ins through rest_pre_dispatch (see shared_callback); without the Hub, register it here.
		if ( ! class_exists( '\NP_Google' ) ) {
			register_rest_route( self::NS, '/google/callback', array( 'methods' => 'GET', 'callback' => array( self::class, 'callback' ), 'permission_callback' => '__return_true' ) );
		}
	}

	/**
	 * Answer callbacks for RankCraft SEO sign-ins on the shared redirect URI; leave everything else to its owner.
	 *
	 * @param mixed            $result  Result so far.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function shared_callback( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request || 'GET' !== $request->get_method() ) {
			return $result;
		}
		if ( '/' . OAuthConfig::CALLBACK_ROUTE !== untrailingslashit( $request->get_route() ) ) {
			return $result;
		}
		if ( 0 !== strpos( (string) $request->get_param( 'state' ), self::STATE_PREFIX ) ) {
			return $result; // Not ours (e.g. a NextPress Hub Google Analytics sign-in).
		}
		return self::callback( $request );
	}

	/**
	 * A redirect URI outside the REST API (e.g. GOOGLE_REDIRECT_URI=https://nexthubwp.com/oauth/google/callback): answer
	 * RankCraft SEO sign-ins at exactly that path, before WordPress looks for a page.
	 */
	public static function serve_path(): void {
		$uri  = OAuthConfig::redirect_uri();
		$want = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( '' === $want || false !== strpos( $uri, '/wp-json/' ) || false !== strpos( $uri, 'rest_route=' ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return;
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
		if ( untrailingslashit( $path ) !== untrailingslashit( $want ) ) {
			return;
		}
		$q = array();
		parse_str( isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '', $q );
		if ( 0 !== strpos( (string) ( $q['state'] ?? '' ), self::STATE_PREFIX ) ) {
			return; // not a RankCraft SEO sign-in
		}
		$req = new \WP_REST_Request( 'GET', '/' . OAuthConfig::CALLBACK_ROUTE );
		$req->set_query_params( array_map( 'strval', array_filter( $q, 'is_string' ) ) );
		$res = self::callback( $req ); // a page() answer exits by itself
		if ( $res instanceof \WP_REST_Response ) {
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
			wp_redirect( (string) ( $res->get_headers()['Location'] ?? home_url( '/' ) ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect -- the site's registered return address
			exit;
		}
	}

	/* ------------------------------------------------------------------ */
	/* Site records                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Load a site record.
	 *
	 * @param string $id Site id.
	 */
	public static function site( string $id ): ?array {
		if ( ! preg_match( '/^s_[a-f0-9]{24}$/', $id ) ) {
			return null;
		}
		$blob = (string) get_option( self::SITE_OPTION . $id, '' );
		$rec  = json_decode( Encryption::decrypt( $blob ), true );
		if ( ! is_array( $rec ) || ( $rec['id'] ?? '' ) !== $id ) {
			return null;
		}
		if ( Encryption::stale( $blob ) ) {
			self::save( $rec ); // written with a previous key: re-encrypt with the current one
		}
		return $rec;
	}

	/**
	 * Save a site record (encrypted, not autoloaded).
	 *
	 * @param array $rec Record.
	 */
	private static function save( array $rec ): void {
		update_option( self::SITE_OPTION . $rec['id'], Encryption::encrypt( (string) wp_json_encode( $rec ) ), false );
	}

	/**
	 * Count registered and connected sites (for the RankCraft admin; no identifying data).
	 *
	 * @return array{sites:int,connected:int}
	 */
	public static function stats(): array {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 100000", $wpdb->esc_like( self::SITE_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$connected = 0;
		foreach ( (array) $names as $name ) {
			$rec = self::site( substr( (string) $name, strlen( self::SITE_OPTION ) ) );
			if ( $rec && ! empty( $rec['google']['refresh'] ) ) {
				++$connected;
			}
		}
		return array( 'sites' => count( (array) $names ), 'connected' => $connected );
	}

	/**
	 * Daily clean-up: registrations that never connected and were not used for 30 days.
	 */
	public static function cleanup(): void {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 2000", $wpdb->esc_like( self::SITE_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $names as $name ) {
			$rec = self::site( substr( (string) $name, strlen( self::SITE_OPTION ) ) );
			if ( null === $rec ) {
				delete_option( (string) $name );
				continue;
			}
			if ( empty( $rec['google']['refresh'] ) && (int) ( $rec['seen'] ?? 0 ) < time() - 30 * DAY_IN_SECONDS ) {
				delete_option( (string) $name );
			}
			// (site() above already re-encrypted the record if it was written with a previous key.)
		}
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * JSON error.
	 *
	 * @param string $code   Code.
	 * @param string $msg    Message.
	 * @param int    $status HTTP status.
	 */
	private static function err( string $code, string $msg, int $status ): \WP_Error {
		return new \WP_Error( $code, $msg, array( 'status' => $status ) );
	}

	/**
	 * Fixed-window rate limit (per key).
	 *
	 * @param string $key    Key.
	 * @param int    $max    Allowed hits per window.
	 * @param int    $window Seconds.
	 */
	private static function limited( string $key, int $max, int $window ): bool {
		$k = 'nxseo_brl_' . substr( hash( 'sha256', $key . '|' . (int) floor( time() / $window ) ), 0, 32 );
		$n = (int) get_transient( $k );
		if ( $n >= $max ) {
			return true;
		}
		set_transient( $k, $n + 1, $window );
		return false;
	}

	/**
	 * Client IP for rate limiting only (REMOTE_ADDR; proxies can be handled with the filter).
	 */
	private static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the client IP used for broker rate limits (e.g. behind a trusted proxy).
		 *
		 * @param string $ip IP.
		 */
		return (string) apply_filters( 'rankcraft_seo_broker_client_ip', $ip );
	}

	/**
	 * Random URL-safe token.
	 *
	 * @param int $bytes Bytes.
	 */
	private static function random( int $bytes = 32 ): string {
		return rtrim( strtr( base64_encode( random_bytes( $bytes ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Audit log without secrets.
	 *
	 * @param string $event Event.
	 * @param array  $rec   Site record.
	 * @param string $extra Extra non-secret detail (an error code).
	 */
	private static function log( string $event, array $rec, string $extra = '' ): void {
		$host = (string) wp_parse_url( (string) ( $rec['home'] ?? '' ), PHP_URL_HOST );
		/* translators: 1: event, 2: site id, 3: host */
		ActivityLog::add( 'google', sprintf( __( 'Google OAuth service: %1$s (site %2$s, %3$s)', 'rankcraft-seo' ), $event . ( '' !== $extra ? ' [' . $extra . ']' : '' ), $rec['id'] ?? '?', $host ) );
	}

	/**
	 * Short, non-secret description of a Google error answer for the log.
	 *
	 * @param mixed $body Decoded body.
	 * @param int   $http HTTP status.
	 */
	private static function google_error( $body, int $http ): string {
		if ( 0 === $http ) {
			return 'unreachable';
		}
		$e = is_array( $body ) ? ( $body['error'] ?? '' ) : '';
		return is_string( $e ) && '' !== $e ? sanitize_key( $e ) : 'http_' . $http;
	}

	/**
	 * Canonical string a site signs.
	 *
	 * @param string $ts     Unix time.
	 * @param string $nonce  Nonce.
	 * @param string $op     Operation (authorize, exchange, token, revoke).
	 * @param string $site   Site id.
	 * @param string $body   Raw body.
	 */
	public static function canonical( string $ts, string $nonce, string $op, string $site, string $body ): string {
		return implode( "\n", array( self::SIG_VERSION, $ts, $nonce, 'POST', $op, $site, hash( 'sha256', $body ) ) );
	}

	/**
	 * Permission callback for signed routes: HMAC-SHA256 with the site's secret over time, nonce,
	 * operation, site and body hash; 5-minute window; each nonce once.
	 *
	 * @param \WP_REST_Request $r  Request.
	 * @param string           $op Operation.
	 * @return true|\WP_Error
	 */
	private static function verify( \WP_REST_Request $r, string $op ) {
		$site  = (string) $r->get_header( 'x-nexpress-site' );
		$ts    = (string) $r->get_header( 'x-nexpress-time' );
		$nonce = (string) $r->get_header( 'x-nexpress-nonce' );
		$sig   = (string) $r->get_header( 'x-nexpress-signature' );
		$fail  = self::err( 'nxseo_broker_signature', 'Invalid or missing request signature.', 401 );
		if ( ! ctype_digit( $ts ) || abs( time() - (int) $ts ) > 300 || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $nonce ) || ! preg_match( '/^[a-f0-9]{64}$/', $sig ) ) {
			return $fail;
		}
		$rec = self::site( $site );
		if ( null === $rec ) {
			return self::err( 'nxseo_broker_unknown_site', 'Unknown site. Register again.', 404 );
		}
		$expected = hash_hmac( 'sha256', self::canonical( $ts, $nonce, $op, $site, (string) $r->get_body() ), (string) $rec['secret'] );
		if ( ! hash_equals( $expected, $sig ) ) {
			return $fail;
		}
		$nk = 'nxseo_bn_' . substr( hash( 'sha256', $site . '|' . $nonce ), 0, 32 );
		if ( get_transient( $nk ) ) {
			return self::err( 'nxseo_broker_replay', 'Request already used.', 401 );
		}
		set_transient( $nk, 1, 600 );
		if ( self::limited( 'site|' . $site . '|' . $op, 'token' === $op ? 240 : 60, HOUR_IN_SECONDS ) ) {
			return self::err( 'nxseo_broker_rate_limited', 'Too many requests. Try again later.', 429 );
		}
		$r->set_param( '_nxseo_site', $site ); // The site is the one the signature proves.
		return true;
	}

	/**
	 * The verified site of a signed request.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	private static function signed_site( \WP_REST_Request $r ): array {
		$rec         = (array) self::site( (string) $r->get_param( '_nxseo_site' ) );
		$rec['seen'] = time();
		return $rec;
	}

	/**
	 * Validate a site address: https (http only for localhost), no credentials, no fragment.
	 *
	 * @param string $url URL.
	 */
	private static function valid_site_url( string $url ): bool {
		$p = wp_parse_url( $url );
		if ( ! is_array( $p ) || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['fragment'] ) || isset( $p['query'] ) || strlen( $url ) > 300 ) {
			return false;
		}
		$scheme = strtolower( (string) ( $p['scheme'] ?? '' ) );
		return 'https' === $scheme || ( 'http' === $scheme && OAuthConfig::is_local_host( (string) $p['host'] ) );
	}

	/* ------------------------------------------------------------------ */
	/* 1. Registration                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Register a website.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function register_site( \WP_REST_Request $r ) {
		if ( self::limited( 'reg|' . self::ip(), 20, HOUR_IN_SECONDS ) ) {
			return self::err( 'nxseo_broker_rate_limited', 'Too many registrations from this address. Try again later.', 429 );
		}
		if ( ! OAuthConfig::configured() ) {
			return self::err( 'nxseo_broker_not_configured', 'Google OAuth is not configured on the RankCraft server.', 503 );
		}
		$home   = untrailingslashit( (string) $r->get_param( 'home' ) );
		$return = (string) $r->get_param( 'return_url' );
		if ( ! self::valid_site_url( $home ) || ! self::valid_site_url( $return ) ) {
			return self::err( 'nxseo_broker_bad_site', 'The site address must be an https address.', 422 );
		}
		// The return address is fixed at registration: the site's own admin-post.php on the same host and scheme.
		$hp = wp_parse_url( $home );
		$rp = wp_parse_url( $return );
		if ( strtolower( (string) $hp['host'] ) !== strtolower( (string) $rp['host'] ) || ( $hp['port'] ?? null ) !== ( $rp['port'] ?? null ) || strtolower( (string) $hp['scheme'] ) !== strtolower( (string) $rp['scheme'] ) || '/admin-post.php' !== substr( (string) ( $rp['path'] ?? '' ), -15 ) ) {
			return self::err( 'nxseo_broker_bad_site', 'The return address must be the site\'s own wp-admin/admin-post.php.', 422 );
		}
		$rec = array(
			'v'       => 1,
			'id'      => 's_' . bin2hex( random_bytes( 12 ) ),
			'secret'  => self::random( 32 ),
			'home'    => $home,
			'return'  => $return,
			'name'    => mb_substr( sanitize_text_field( (string) $r->get_param( 'name' ) ), 0, 100 ),
			'created' => time(),
			'seen'    => time(),
			'google'  => null,
			'pending' => null,
		);
		self::save( $rec );
		self::log( 'site registered', $rec );
		return new \WP_REST_Response( array( 'site' => $rec['id'], 'secret' => $rec['secret'] ), 201 );
	}

	/* ------------------------------------------------------------------ */
	/* 2. Authorization ticket                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Create a sign-in ticket for this site.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function authorize( \WP_REST_Request $r ) {
		$rec = self::signed_site( $r );
		if ( ! OAuthConfig::configured() ) {
			return self::err( 'nxseo_broker_not_configured', 'Google OAuth is not configured on the RankCraft server.', 503 );
		}
		$site_state = (string) $r->get_param( 'site_state' );
		if ( ! preg_match( '/^[A-Za-z0-9]{32,64}$/', $site_state ) ) {
			return self::err( 'nxseo_broker_bad_state', 'Invalid site state.', 422 );
		}
		$scopes = array_values( array_intersect( self::ALLOWED_SCOPES, array_map( 'strval', (array) $r->get_param( 'scopes' ) ) ) );
		if ( ! in_array( self::SCOPE_GSC, $scopes, true ) && ! in_array( self::SCOPE_GA, $scopes, true ) ) {
			$scopes[] = self::SCOPE_GSC;
		}
		$scopes = array_values( array_unique( array_merge( array( self::SCOPE_OPENID, self::SCOPE_EMAIL ), $scopes ) ) );
		$ticket = self::random( 32 );
		set_transient(
			'nxseo_bt_' . hash( 'sha256', $ticket ),
			array(
				'site'       => $rec['id'],
				'site_state' => $site_state,
				'scopes'     => $scopes,
				'user'       => mb_substr( sanitize_text_field( (string) $r->get_param( 'user' ) ), 0, 60 ),
				'binding'    => '',
			),
			10 * MINUTE_IN_SECONDS
		);
		self::save( $rec );
		return array( 'url' => add_query_arg( 'ticket', $ticket, rest_url( self::NS . self::BASE . '/connect' ) ), 'expires_in' => 600 );
	}

	/* ------------------------------------------------------------------ */
	/* 3. Browser: confirmation page, then Google                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Confirmation page (GET) and redirect to Google (POST).
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public static function connect( \WP_REST_Request $r ) {
		$ticket = (string) $r->get_param( 'ticket' );
		$key    = 'nxseo_bt_' . hash( 'sha256', $ticket );
		$t      = preg_match( '/^[A-Za-z0-9_-]{43}$/', $ticket ) ? get_transient( $key ) : false;
		$rec    = is_array( $t ) ? self::site( (string) $t['site'] ) : null;
		if ( ! is_array( $t ) || null === $rec ) {
			return self::page( __( 'This sign-in link has expired', 'rankcraft-seo' ), '<p>' . esc_html__( 'Go back to RankCraft SEO in your WordPress dashboard and click “Connect Google account” again.', 'rankcraft-seo' ) . '</p>', 410 );
		}
		$cancel = self::back_url( $rec, $t['site_state'], array( 'error' => 'access_denied' ) );
		if ( 'POST' !== $r->get_method() ) {
			// Bind the ticket to this browser. Someone who forwards the link cannot complete it in another browser.
			$binding      = self::random( 32 );
			$t['binding'] = hash( 'sha256', $binding );
			set_transient( $key, $t, 10 * MINUTE_IN_SECONDS );
			self::cookie( $binding, 600 );
			$host  = (string) wp_parse_url( $rec['home'], PHP_URL_HOST );
			$perms = array();
			if ( in_array( self::SCOPE_GSC, $t['scopes'], true ) || in_array( self::SCOPE_GSC_RW, $t['scopes'], true ) ) {
				$perms[] = in_array( self::SCOPE_GSC_RW, $t['scopes'], true ) ? __( 'View Search Console data and submit sitemaps', 'rankcraft-seo' ) : __( 'View Search Console data (read-only)', 'rankcraft-seo' );
			}
			if ( in_array( self::SCOPE_GA, $t['scopes'], true ) ) {
				$perms[] = __( 'View Google Analytics data (read-only)', 'rankcraft-seo' );
			}
			$perms[] = __( 'See the e-mail address of the Google account', 'rankcraft-seo' );
			$body    = '<p>' . sprintf(
				/* translators: %s: website host */
				esc_html__( 'You are connecting a Google account to RankCraft SEO on %s.', 'rankcraft-seo' ),
				'<strong>' . esc_html( $host ) . '</strong>'
			) . '</p>';
			if ( '' !== $rec['name'] ) {
				$body .= '<p class="muted">' . esc_html( $rec['name'] ) . ( '' !== $t['user'] ? ' · ' . esc_html( $t['user'] ) : '' ) . '</p>';
			}
			$body .= '<p>' . esc_html__( 'Only continue if you started this from that website. Google will ask you to sign in and to allow:', 'rankcraft-seo' ) . '</p><ul>';
			foreach ( $perms as $p ) {
				$body .= '<li>' . esc_html( $p ) . '</li>';
			}
			$body .= '</ul><form method="post" action="' . esc_url( rest_url( self::NS . self::BASE . '/connect' ) ) . '"><input type="hidden" name="ticket" value="' . esc_attr( $ticket ) . '"><button type="submit">' . esc_html__( 'Continue to Google', 'rankcraft-seo' ) . '</button> <a href="' . esc_url( $cancel ) . '">' . esc_html__( 'Cancel', 'rankcraft-seo' ) . '</a></form>';
			return self::page( __( 'Connect Google account', 'rankcraft-seo' ), $body, 200 );
		}
		// POST: same browser (cookie) and same ticket; SameSite=Lax keeps the cookie out of cross-site form posts.
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( '' === $cookie || '' === $t['binding'] || ! hash_equals( $t['binding'], hash( 'sha256', $cookie ) ) ) {
			return self::page( __( 'This sign-in link has expired', 'rankcraft-seo' ), '<p>' . esc_html__( 'The sign-in was started in another browser or has expired. Go back to your WordPress dashboard and click “Connect Google account” again.', 'rankcraft-seo' ) . '</p>', 403 );
		}
		delete_transient( $key ); // Single use.
		if ( ! OAuthConfig::configured() ) {
			return self::redirect( self::back_url( $rec, $t['site_state'], array( 'error' => 'not_configured' ) ) );
		}
		$state    = self::STATE_PREFIX . self::random( 32 );
		$verifier = self::random( 48 );
		set_transient(
			'nxseo_bs_' . hash( 'sha256', $state ),
			array(
				'site'       => $rec['id'],
				'site_state' => $t['site_state'],
				'scopes'     => $t['scopes'],
				'binding'    => $t['binding'],
				'verifier'   => $verifier,
			),
			10 * MINUTE_IN_SECONDS
		);
		$url = OAuth::AUTH . '?' . http_build_query(
			array(
				'client_id'              => OAuthConfig::client_id(),
				'redirect_uri'           => OAuthConfig::redirect_uri(),
				'response_type'          => 'code',
				'scope'                  => implode( ' ', $t['scopes'] ),
				'access_type'            => 'offline',
				'prompt'                 => 'consent select_account',
				'include_granted_scopes' => 'false',
				'state'                  => $state,
				'code_challenge'         => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'code_challenge_method'  => 'S256',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		return self::redirect( $url );
	}

	/**
	 * Set or clear the browser-binding cookie.
	 *
	 * @param string $value Value ('' clears).
	 * @param int    $ttl   Seconds.
	 */
	private static function cookie( string $value, int $ttl ): void {
		$_COOKIE[ self::COOKIE ] = $value;
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $value, array( 'expires' => '' === $value ? time() - 3600 : time() + $ttl, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		}
	}

	/**
	 * Address on the customer site the browser returns to: always the registered admin-post URL.
	 *
	 * @param array  $rec        Site record.
	 * @param string $site_state The site's own state.
	 * @param array  $args       Result parameters.
	 */
	private static function back_url( array $rec, string $site_state, array $args ): string {
		return add_query_arg( array_merge( array( 'action' => 'nexpress_seo_google_return', 'state' => $site_state ), array_map( 'rawurlencode', $args ) ), $rec['return'] );
	}

	/**
	 * Redirect response (no caching, no referrer).
	 *
	 * @param string $url URL.
	 */
	private static function redirect( string $url ): \WP_REST_Response {
		$res = new \WP_REST_Response( null, 302 );
		$res->header( 'Location', $url );
		$res->header( 'Cache-Control', 'no-store' );
		$res->header( 'Referrer-Policy', 'no-referrer' );
		return $res;
	}

	/**
	 * Small HTML page on the RankCraft server (cannot be framed).
	 *
	 * @param string $title  Title.
	 * @param string $body   Escaped HTML.
	 * @param int    $status Status.
	 */
	private static function page( string $title, string $body, int $status ) {
		$html = '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title><style>body{margin:0;background:#fafafa;color:#0a0a0a;font:15px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}main{max-width:460px;margin:12vh auto;background:#fff;border:1px solid #e5e5e5;border-radius:12px;padding:28px}h1{font-size:19px;margin:0 0 12px}.muted{color:#737373;font-size:13px}ul{padding-left:20px}button{background:#0a0a0a;color:#fff;border:0;border-radius:8px;padding:10px 16px;font:inherit;font-weight:500;cursor:pointer}a{color:#0a0a0a;margin-left:12px}small{display:block;margin-top:20px;color:#a3a3a3}</style></head><body><main><h1>' . esc_html( $title ) . '</h1>' . $body . '<small>RankCraft SEO · ' . esc_html__( 'Google connection', 'rankcraft-seo' ) . '</small></main></body></html>';
		if ( defined( 'RANKCRAFT_SEO_BROKER_TEST' ) ) {
			return new \WP_REST_Response( array( 'html' => $html ), $status );
		}
		nocache_headers();
		status_header( $status );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: DENY' );
		// form-action also covers the redirect that follows the POST, so Google's sign-in page must be listed.
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self' https://accounts.google.com; frame-ancestors 'none'; base-uri 'none'" );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* 4. Callback                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Google redirect URI handler for RankCraft SEO sign-ins.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public static function callback( \WP_REST_Request $r ) {
		$state = (string) $r->get_param( 'state' );
		$key   = 'nxseo_bs_' . hash( 'sha256', $state );
		$s     = preg_match( '/^nxseo\.[A-Za-z0-9_-]{43}$/', $state ) ? get_transient( $key ) : false;
		delete_transient( $key ); // Single use, whatever happens next.
		$rec = is_array( $s ) ? self::site( (string) $s['site'] ) : null;
		if ( ! is_array( $s ) || null === $rec ) {
			// Unknown, expired or replayed: we cannot know which site started it, so we do not redirect anywhere.
			return self::page( __( 'This sign-in has expired', 'rankcraft-seo' ), '<p>' . esc_html__( 'Go back to RankCraft SEO in your WordPress dashboard and click “Connect Google account” again.', 'rankcraft-seo' ) . '</p>', 400 );
		}
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		self::cookie( '', 0 );
		if ( '' === $cookie || ! hash_equals( (string) $s['binding'], hash( 'sha256', $cookie ) ) ) {
			self::log( 'callback rejected', $rec, 'browser' );
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'state' ) ) );
		}
		$error = (string) $r->get_param( 'error' );
		if ( '' === $error && isset( $_SERVER['QUERY_STRING'] ) ) {
			// WordPress removes "error" from $_GET when a rewrite rule matches (pretty /wp-json/ URLs); read Google's answer directly.
			parse_str( sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ), $q );
			$error = is_string( $q['error'] ?? null ) ? sanitize_key( $q['error'] ) : '';
		}
		if ( '' !== $error ) {
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'access_denied' === $error ? 'access_denied' : 'failed' ) ) );
		}
		$code = (string) $r->get_param( 'code' );
		if ( '' === $code || strlen( $code ) > 1024 || ! preg_match( '#^[A-Za-z0-9/_\-.~]+$#', $code ) ) {
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'failed' ) ) );
		}
		$res  = wp_remote_post(
			OAuth::TOKEN,
			array(
				'timeout' => 20,
				'body'    => array(
					'code'          => $code,
					'client_id'     => OAuthConfig::client_id(),
					'client_secret' => OAuthConfig::client_secret(),
					'redirect_uri'  => OAuthConfig::redirect_uri(),
					'grant_type'    => 'authorization_code',
					'code_verifier' => $s['verifier'],
				),
			)
		);
		$http = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$body = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( is_array( $body ) && in_array( $body['error'] ?? '', array( 'invalid_client', 'unauthorized_client', 'redirect_uri_mismatch' ), true ) ) {
			// The platform's OAuth client is misconfigured (rotated secret, missing redirect URI): RankCraft must fix it.
			self::log( 'code exchange failed', $rec, self::google_error( $body, $http ) );
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'service' ) ) );
		}
		if ( 0 === $http || $http >= 500 ) {
			self::log( 'code exchange failed', $rec, self::google_error( $body, $http ) );
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'unavailable' ) ) );
		}
		if ( 400 === $http && 'invalid_grant' === ( $body['error'] ?? '' ) ) {
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'code' ) ) ); // code expired or already used
		}
		if ( ! is_array( $body ) || empty( $body['access_token'] ) || empty( $body['refresh_token'] ) ) {
			self::log( 'code exchange failed', $rec, self::google_error( $body, $http ) );
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'failed' ) ) );
		}
		$granted = array_values( array_filter( explode( ' ', (string) ( $body['scope'] ?? '' ) ) ) );
		if ( ! array_intersect( array( self::SCOPE_GSC, self::SCOPE_GSC_RW, self::SCOPE_GA ), $granted ) ) {
			// Every data permission was unticked on Google's screen: nothing useful to keep.
			return self::redirect( self::back_url( $rec, $s['site_state'], array( 'error' => 'scope' ) ) ); // The token is dropped, not stored.
		}
		$id      = OAuth::id_token_claims( (string) ( $body['id_token'] ?? '' ) );
		$handoff = self::random( 32 );
		$rec['pending'] = array(
			'hash'       => hash( 'sha256', $handoff ),
			'site_state' => $s['site_state'],
			'exp'        => time() + 5 * MINUTE_IN_SECONDS,
			'google'     => array(
				'refresh'      => (string) $body['refresh_token'],
				'access'       => (string) $body['access_token'],
				'expires'      => time() + (int) ( $body['expires_in'] ?? 3600 ) - 60,
				'scopes'       => $granted,
				'sub'          => (string) ( $id['sub'] ?? '' ),
				'email'        => (string) ( $id['email'] ?? '' ),
				'connected_at' => time(),
			),
		);
		$rec['seen'] = time();
		self::save( $rec );
		return self::redirect( self::back_url( $rec, $s['site_state'], array( 'handoff' => $handoff ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* 5–7. Signed site calls                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Public account data for the site.
	 *
	 * @param array $g Google part of the record.
	 */
	private static function account( array $g ): array {
		return array( 'email' => (string) $g['email'], 'id' => '' !== (string) $g['sub'] ? substr( hash( 'sha256', 'nxseo|' . $g['sub'] ), 0, 20 ) : '' );
	}

	/**
	 * Redeem the handoff code.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function exchange( \WP_REST_Request $r ) {
		$rec     = self::signed_site( $r );
		$handoff = (string) $r->get_param( 'handoff' );
		$p       = $rec['pending'] ?? null;
		if ( ! is_array( $p ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $handoff ) || ! hash_equals( (string) $p['hash'], hash( 'sha256', $handoff ) ) || ! hash_equals( (string) $p['site_state'], (string) $r->get_param( 'site_state' ) ) ) {
			return self::err( 'nxseo_broker_handoff', 'This sign-in cannot be completed. Start again.', 400 );
		}
		$rec['pending'] = null; // Single use.
		if ( (int) $p['exp'] < time() ) {
			self::save( $rec );
			return self::err( 'nxseo_broker_handoff', 'This sign-in expired. Start again.', 400 ); // Token dropped.
		}
		$rec['google']           = $p['google'];
		$rec['google']['status'] = 'active';
		self::save( $rec );
		self::log( 'Google account connected', $rec );
		$g = $rec['google'];
		return array( 'access_token' => $g['access'], 'expires_in' => max( 0, (int) $g['expires'] - time() ), 'scopes' => $g['scopes'], 'account' => self::account( $g ) );
	}

	/**
	 * Fresh access token (refreshed with Google when needed).
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array|\WP_Error
	 */
	public static function token( \WP_REST_Request $r ) {
		$rec = self::signed_site( $r );
		$g   = $rec['google'] ?? null;
		if ( ! is_array( $g ) || empty( $g['refresh'] ) ) {
			self::save( $rec );
			return self::err( 'nxseo_broker_revoked', 'Google access for this website was revoked or has expired. Connect again.', 409 );
		}
		if ( ! $r->get_param( 'force' ) && ! empty( $g['access'] ) && (int) $g['expires'] > time() + 120 ) {
			self::save( $rec );
			return array( 'access_token' => $g['access'], 'expires_in' => (int) $g['expires'] - time(), 'scopes' => $g['scopes'], 'account' => self::account( $g ) );
		}
		if ( ! OAuthConfig::configured() ) {
			return self::err( 'nxseo_broker_unavailable', 'The Google connection service is temporarily unavailable.', 503 );
		}
		$res  = wp_remote_post( OAuth::TOKEN, array( 'timeout' => 20, 'body' => array( 'client_id' => OAuthConfig::client_id(), 'client_secret' => OAuthConfig::client_secret(), 'refresh_token' => $g['refresh'], 'grant_type' => 'refresh_token' ) ) );
		$http = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$body = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 400 === $http && 'invalid_grant' === ( $body['error'] ?? '' ) ) {
			// Revoked in the Google account, password change, or unused for 6 months: permanent.
			$rec['google'] = array( 'status' => 'revoked', 'email' => $g['email'], 'sub' => $g['sub'], 'revoked_at' => time() );
			self::save( $rec );
			self::log( 'Google access revoked or expired', $rec );
			return self::err( 'nxseo_broker_revoked', 'Google access for this website was revoked or has expired. Connect again.', 409 );
		}
		if ( ! is_array( $body ) || empty( $body['access_token'] ) ) {
			// Network error, Google 5xx, or a platform client problem: temporary for the customer, tokens kept.
			self::save( $rec );
			self::log( 'token refresh failed', $rec, self::google_error( $body, $http ) );
			return self::err( 'nxseo_broker_unavailable', 'Google is temporarily unavailable. Try again later.', 503 );
		}
		$g['access']  = (string) $body['access_token'];
		$g['expires'] = time() + (int) ( $body['expires_in'] ?? 3600 ) - 60;
		if ( ! empty( $body['scope'] ) ) {
			$g['scopes'] = array_values( array_filter( explode( ' ', (string) $body['scope'] ) ) );
		}
		$rec['google'] = $g;
		self::save( $rec );
		return array( 'access_token' => $g['access'], 'expires_in' => (int) $g['expires'] - time(), 'scopes' => $g['scopes'], 'account' => self::account( $g ) );
	}

	/**
	 * Disconnect: revoke at Google and forget this site's tokens.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return array
	 */
	public static function revoke( \WP_REST_Request $r ): array {
		$rec = self::signed_site( $r );
		$g   = $rec['google'] ?? null;
		$revoked = false;
		if ( is_array( $g ) && ! empty( $g['refresh'] ) && self::may_revoke( (string) ( $g['sub'] ?? '' ), $rec['id'] ) ) {
			wp_remote_post( OAuth::REVOKE, array( 'timeout' => 10, 'body' => array( 'token' => $g['refresh'] ) ) );
			$revoked = true;
		}
		$rec['google']  = null;
		$rec['pending'] = null;
		self::save( $rec );
		self::log( 'Google account disconnected', $rec, $revoked ? 'revoked' : 'tokens deleted' );
		return array( 'ok' => true, 'revoked_at_google' => $revoked );
	}

	/**
	 * Is this Google account (OpenID "sub") still connected to a website through this service? Lets the NextPress Hub avoid
	 * revoking a grant that RankCraft SEO websites still use.
	 *
	 * @param string $sub Google account id.
	 */
	public static function account_in_use( string $sub ): bool {
		if ( '' === $sub || ! self::enabled() ) {
			return false;
		}
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::SITE_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $names as $name ) {
			$rec = self::site( substr( (string) $name, strlen( self::SITE_OPTION ) ) );
			if ( $rec && ! empty( $rec['google']['refresh'] ) && hash_equals( (string) ( $rec['google']['sub'] ?? '' ), $sub ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Revoking a token at Google withdraws the whole grant of that Google account to the platform's
	 * OAuth client, which would also cut off every other website (and the NextPress Hub) connected
	 * with the same Google account. So we revoke only when this website is the account's last
	 * connection here; otherwise the token is deleted and can never be used again.
	 *
	 * @param string $sub    Google account id.
	 * @param string $except Site being disconnected.
	 */
	private static function may_revoke( string $sub, string $except ): bool {
		if ( '' === $sub ) {
			return false;
		}
		$may = ! class_exists( '\NP_Google' ); // The Hub may hold tokens of the same account; it does not record which.
		if ( $may ) {
			global $wpdb;
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::SITE_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( (array) $names as $name ) {
				$other = self::site( substr( (string) $name, strlen( self::SITE_OPTION ) ) );
				if ( $other && $other['id'] !== $except && ! empty( $other['google']['refresh'] ) && hash_equals( (string) ( $other['google']['sub'] ?? '' ), $sub ) ) {
					$may = false;
					break;
				}
			}
		}
		/**
		 * Whether the broker revokes a disconnected website's token at Google.
		 *
		 * @param bool   $may    Revoke.
		 * @param string $except Site id.
		 */
		return (bool) apply_filters( 'rankcraft_seo_broker_revoke_at_google', $may, $except );
	}
}
