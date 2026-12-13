<?php
/**
 * Google OAuth client configuration, read only from the server.
 *
 * The Client ID, Client Secret and (optional) Redirect URI are never entered in,
 * stored by, or sent to the WordPress admin. They are read, in this order, from:
 *
 *  1. Environment variables:  RANKCRAFT_SEO_GOOGLE_CLIENT_ID, RANKCRAFT_SEO_GOOGLE_CLIENT_SECRET,
 *                             RANKCRAFT_SEO_GOOGLE_REDIRECT_URI (optional).
 *  2. PHP constants with the same names, e.g. in wp-config.php.
 *  3. A PHP configuration file that returns an array (see config-sample/rankcraft-seo-config.sample.php):
 *     the path in the RANKCRAFT_SEO_CONFIG_FILE constant/environment variable, otherwise
 *     rankcraft-seo-config.php one directory above the WordPress root (outside the web root
 *     on most hosts), otherwise wp-content/rankcraft-seo-config.php.
 *
 * Each source must provide both the ID and the secret; sources are not mixed.
 *
 * Since 1.5.0 customer sites do not need any of this: they connect through the central
 * RankCraft OAuth service (see Broker / BrokerClient). The configuration below is needed
 *  - on the RankCraft server that runs the central service (broker mode, RANKCRAFT_SEO_OAUTH_BROKER),
 *    where the Google client of the NextPress Hub is also accepted (source "hub"); and
 *  - optionally on a site that wants to use its own Google Cloud client instead ("direct" mode).
 *
 * Sites that saved credentials in the database with RankCraft SEO 1.0–1.3 keep working
 * ("legacy" source, read-only) until a server configuration exists; the database copy
 * is then deleted.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * OAuth client configuration.
 */
final class OAuthConfig {

	public const ENV_ID       = 'RANKCRAFT_SEO_GOOGLE_CLIENT_ID';
	public const ENV_SECRET   = 'RANKCRAFT_SEO_GOOGLE_CLIENT_SECRET';
	public const ENV_REDIRECT = 'RANKCRAFT_SEO_GOOGLE_REDIRECT_URI';
	public const ENV_FILE     = 'RANKCRAFT_SEO_CONFIG_FILE';
	public const FILE_NAME    = 'rankcraft-seo-config.php';
	public const LEGACY_FILE_NAME = 'nexpress-seo-config.php';
	public const ENV_BROKER   = 'RANKCRAFT_SEO_OAUTH_BROKER';
	public const ENV_BROKER_URL = 'RANKCRAFT_SEO_OAUTH_BROKER_URL';

	/** Central RankCraft OAuth service used by customer sites (REST base of the broker routes). */
	public const DEFAULT_BROKER_URL = 'https://nexthubwp.com/wp-json/nextpress/v1/seo-google';
	/** Path of the one Google redirect URI on the RankCraft server (shared with the NextPress Hub). */
	public const CALLBACK_ROUTE = 'nextpress/v1/google/callback';

	/** Legacy (database) storage used by RankCraft SEO 1.0–1.3. */
	public const LEGACY_ID_OPTION     = 'nexpress_seo_gsc_client_id';
	public const LEGACY_SECRET_OPTION = 'nexpress_seo_gsc_secret';

	/** Problems reported to the admin (never the values themselves). */
	public const OK               = '';
	public const MISSING          = 'missing';
	public const INVALID_ID       = 'invalid_client_id';
	public const INVALID_SECRET   = 'invalid_client_secret';
	public const INVALID_REDIRECT = 'invalid_redirect_uri';
	public const UNREADABLE_FILE  = 'unreadable_file';

	/**
	 * Resolved configuration (per request).
	 *
	 * @var array|null
	 */
	private static $resolved = null;

	/**
	 * Parsed configuration file (false = not read yet, null = none/invalid).
	 *
	 * @var array|null|false
	 */
	private static $file = false;

	/**
	 * Forget the resolved configuration (tests, after migration).
	 */
	public static function reset(): void {
		self::$resolved = null;
		self::$file     = false;
	}

	/**
	 * Resolve the configuration.
	 *
	 * @return array{client_id:string,client_secret:string,redirect_uri:string,source:string,problem:string}
	 */
	private static function resolve(): array {
		if ( null !== self::$resolved ) {
			return self::$resolved;
		}
		$found = self::from_environment() ?? self::from_constants() ?? self::from_file() ?? self::from_hub() ?? self::from_legacy();
		if ( null === $found ) {
			$found = array( 'client_id' => '', 'client_secret' => '', 'redirect_uri' => '', 'source' => 'none', 'problem' => self::MISSING );
		}
		if ( self::OK === $found['problem'] ) {
			$found['problem'] = self::validate( $found['client_id'], $found['client_secret'], $found['redirect_uri'] );
		}
		self::$resolved = $found;
		return $found;
	}

	/**
	 * Read one value from the environment ($_ENV, $_SERVER or getenv).
	 *
	 * @param string $name Name.
	 */
	private static function env( string $name ): string {
		$v = $_ENV[ $name ] ?? $_SERVER[ $name ] ?? getenv( $name ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Server configuration, validated in validate().
		$v = is_string( $v ) ? trim( $v ) : '';
		$old = \RankCraftSEO\Core\Legacy::old_name( $name );
		return '' === $v && '' !== $old ? self::env( $old ) : $v; // NEXPRESS_SEO_* (before 2.0) still works.
	}

	/**
	 * Environment variables.
	 */
	private static function from_environment(): ?array {
		$id     = self::env( self::ENV_ID );
		$secret = self::env( self::ENV_SECRET );
		if ( '' === $id && '' === $secret && self::broker_enabled() ) {
			// On the RankCraft server only, the generic names are accepted too. Customer servers may use them for other software.
			$id     = self::env( 'GOOGLE_CLIENT_ID' );
			$secret = self::env( 'GOOGLE_CLIENT_SECRET' );
			if ( '' !== $id || '' !== $secret ) {
				return self::found( $id, $secret, self::env( 'GOOGLE_REDIRECT_URI' ), 'environment' );
			}
		}
		if ( '' === $id && '' === $secret ) {
			return null;
		}
		return self::found( $id, $secret, self::env( self::ENV_REDIRECT ), 'environment' );
	}

	/**
	 * PHP constants (wp-config.php).
	 */
	private static function from_constants(): ?array {
		$names = array( self::ENV_ID, self::ENV_SECRET, self::ENV_REDIRECT );
		if ( ! defined( self::ENV_ID ) && ! defined( self::ENV_SECRET ) && self::broker_enabled() ) {
			$names = array( 'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'GOOGLE_REDIRECT_URI' ); // RankCraft server only, as above.
		}
		$id     = defined( $names[0] ) ? trim( (string) constant( $names[0] ) ) : '';
		$secret = defined( $names[1] ) ? trim( (string) constant( $names[1] ) ) : '';
		if ( '' === $id && '' === $secret ) {
			return null;
		}
		$redirect = defined( $names[2] ) ? trim( (string) constant( $names[2] ) ) : '';
		return self::found( $id, $secret, $redirect, 'constant' );
	}

	/**
	 * Candidate configuration file paths, most specific first.
	 *
	 * @return string[]
	 */
	public static function file_candidates(): array {
		$explicit = defined( self::ENV_FILE ) ? (string) constant( self::ENV_FILE ) : self::env( self::ENV_FILE );
		if ( '' !== $explicit ) {
			return array( $explicit );
		}
		$above = trailingslashit( dirname( untrailingslashit( ABSPATH ) ) );
		return array(
			$above . self::FILE_NAME, // Outside the web root on most hosts.
			trailingslashit( WP_CONTENT_DIR ) . self::FILE_NAME,
			$above . self::LEGACY_FILE_NAME, // Name used before 2.0.
			trailingslashit( WP_CONTENT_DIR ) . self::LEGACY_FILE_NAME,
		);
	}

	/**
	 * Read the configuration file once: array( 'google' => array( 'client_id' => …, 'client_secret' => …,
	 * 'redirect_uri' => … ), 'broker' => bool, 'broker_url' => string ).
	 *
	 * @return array{path_found:bool,readable:bool,config:?array}
	 */
	private static function read_file(): array {
		if ( false !== self::$file ) {
			return self::$file;
		}
		self::$file = array( 'path_found' => false, 'readable' => false, 'config' => null );
		foreach ( self::file_candidates() as $file ) {
			if ( ! self::exists( $file ) ) {
				continue;
			}
			self::$file['path_found'] = true;
			if ( ! is_readable( $file ) ) {
				break;
			}
			ob_start(); // The file must not print anything; discard output if it does.
			try {
				$config = ( static function ( string $path ) {
					return include $path;
				} )( $file );
			} catch ( \Throwable $e ) {
				$config = null;
			}
			ob_end_clean();
			self::$file['readable'] = true;
			self::$file['config']   = is_array( $config ) ? $config : null;
			break;
		}
		return self::$file;
	}

	/**
	 * Credentials from the configuration file.
	 */
	private static function from_file(): ?array {
		$f = self::read_file();
		if ( ! $f['path_found'] ) {
			return null;
		}
		$config = $f['config'];
		$g      = is_array( $config ) ? ( $config['google'] ?? $config ) : null;
		if ( ! is_array( $g ) ) {
			return array( 'client_id' => '', 'client_secret' => '', 'redirect_uri' => '', 'source' => 'file', 'problem' => self::UNREADABLE_FILE );
		}
		if ( '' === trim( (string) ( $g['client_id'] ?? '' ) ) && '' === trim( (string) ( $g['client_secret'] ?? '' ) ) ) {
			return null; // A file that only switches broker mode on or sets the broker URL.
		}
		return self::found( trim( (string) ( $g['client_id'] ?? '' ) ), trim( (string) ( $g['client_secret'] ?? '' ) ), trim( (string) ( $g['redirect_uri'] ?? '' ) ), 'file' );
	}

	/**
	 * On the RankCraft server: the Google OAuth client already configured for the NextPress Hub,
	 * so the platform keeps a single Client ID, secret and redirect URI.
	 */
	private static function from_hub(): ?array {
		if ( ! self::broker_enabled() || ! class_exists( '\NP_Google' ) || ! is_callable( array( '\NP_Google', 'client' ) ) ) {
			return null;
		}
		$c = \NP_Google::client();
		if ( ! is_array( $c ) || '' === (string) ( $c['id'] ?? '' ) || '' === (string) ( $c['secret'] ?? '' ) ) {
			return null;
		}
		return self::found( trim( (string) $c['id'] ), trim( (string) $c['secret'] ), '', 'hub' );
	}

	/**
	 * Truthy configuration flag.
	 *
	 * @param mixed $v Value.
	 */
	private static function truthy( $v ): bool {
		return true === $v || 1 === $v || ( is_string( $v ) && in_array( strtolower( trim( $v ) ), array( '1', 'true', 'yes', 'on' ), true ) );
	}

	/**
	 * Is this server the central RankCraft OAuth service?
	 *
	 * Explicit server configuration wins: RANKCRAFT_SEO_OAUTH_BROKER (constant or environment) or
	 * 'broker' => true|false in the configuration file. Without it, the service runs automatically
	 * where the NextPress Hub is active — the Hub only runs on the RankCraft server.
	 */
	public static function broker_enabled(): bool {
		if ( defined( self::ENV_BROKER ) ) {
			return self::truthy( constant( self::ENV_BROKER ) );
		}
		if ( '' !== self::env( self::ENV_BROKER ) ) {
			return self::truthy( self::env( self::ENV_BROKER ) );
		}
		$f = self::read_file();
		if ( is_array( $f['config'] ) && isset( $f['config']['broker'] ) ) {
			return self::truthy( $f['config']['broker'] );
		}
		return class_exists( '\NP_Google' );
	}

	/**
	 * REST base of the central RankCraft OAuth service this site connects through ('' when the
	 * configured address is unusable). Override with RANKCRAFT_SEO_OAUTH_BROKER_URL (staging, tests).
	 */
	public static function broker_url(): string {
		$url = defined( self::ENV_BROKER_URL ) ? (string) constant( self::ENV_BROKER_URL ) : self::env( self::ENV_BROKER_URL );
		if ( '' === $url ) {
			$f   = self::read_file();
			$url = is_array( $f['config'] ) ? (string) ( $f['config']['broker_url'] ?? '' ) : '';
		}
		if ( '' === $url && self::broker_enabled() ) {
			$url = rest_url( 'nextpress/v1/seo-google' ); // The RankCraft server connects through itself.
		}
		/**
		 * Filter the central RankCraft OAuth service address.
		 *
		 * @param string $url REST base, e.g. https://nexthubwp.com/wp-json/nextpress/v1/seo-google.
		 */
		$url = untrailingslashit( trim( (string) apply_filters( 'rankcraft_seo_oauth_broker_url', '' !== $url ? $url : self::DEFAULT_BROKER_URL ) ) );
		$p   = wp_parse_url( $url );
		if ( ! is_array( $p ) || empty( $p['host'] ) || ! empty( $p['user'] ) || ! empty( $p['pass'] ) || ! empty( $p['fragment'] ) ) {
			return '';
		}
		$scheme = strtolower( (string) ( $p['scheme'] ?? '' ) );
		if ( 'https' !== $scheme && ! ( 'http' === $scheme && self::is_local_host( (string) $p['host'] ) ) ) {
			return ''; // HTTPS only, except for local development.
		}
		return $url;
	}

	/**
	 * Local development host (http allowed)?
	 *
	 * @param string $host Host.
	 */
	public static function is_local_host( string $host ): bool {
		return in_array( strtolower( $host ), array( 'localhost', '127.0.0.1', '[::1]' ), true );
	}

	/**
	 * is_file() that stays quiet when open_basedir forbids looking outside the site.
	 *
	 * @param string $file Path.
	 */
	private static function exists( string $file ): bool {
		$base = (string) ini_get( 'open_basedir' );
		if ( '' !== $base ) {
			$real    = wp_normalize_path( $file );
			$allowed = false;
			foreach ( explode( PATH_SEPARATOR, $base ) as $dir ) {
				$dir = wp_normalize_path( trim( $dir ) );
				if ( '' !== $dir && 0 === strpos( $real, untrailingslashit( $dir ) ) ) {
					$allowed = true;
					break;
				}
			}
			if ( ! $allowed ) {
				return false;
			}
		}
		return is_file( $file );
	}

	/**
	 * Credentials saved in the database by RankCraft SEO 1.0–1.3 (read-only fallback).
	 */
	private static function from_legacy(): ?array {
		$id     = trim( (string) get_option( self::LEGACY_ID_OPTION, '' ) );
		$secret = Crypto::get( self::LEGACY_SECRET_OPTION );
		if ( '' === $id || '' === $secret ) {
			return null;
		}
		return self::found( $id, $secret, '', 'legacy' );
	}

	/**
	 * Build a result row.
	 *
	 * @param string $id       Client ID.
	 * @param string $secret   Client secret.
	 * @param string $redirect Redirect URI ('' = default).
	 * @param string $source   Source.
	 */
	private static function found( string $id, string $secret, string $redirect, string $source ): array {
		return array( 'client_id' => $id, 'client_secret' => $secret, 'redirect_uri' => $redirect, 'source' => $source, 'problem' => self::OK );
	}

	/**
	 * Validate the configuration (format only; Google checks the values on connect).
	 *
	 * @param string $id       Client ID.
	 * @param string $secret   Client secret.
	 * @param string $redirect Redirect URI.
	 */
	private static function validate( string $id, string $secret, string $redirect ): string {
		if ( '' === $id || '' === $secret ) {
			return self::MISSING;
		}
		if ( ! preg_match( '/^[0-9A-Za-z\-_.]{10,200}\.apps\.googleusercontent\.com$/', $id ) ) {
			return self::INVALID_ID;
		}
		if ( ! preg_match( '/^[A-Za-z0-9_\-]{10,200}$/', $secret ) ) {
			return self::INVALID_SECRET;
		}
		if ( '' !== $redirect ) {
			$p    = wp_parse_url( $redirect );
			$home = wp_parse_url( admin_url() );
			$local = self::is_local_host( (string) ( $p['host'] ?? '' ) );
			// Broker: any path on this server (e.g. /oauth/google/callback, served by Broker::serve_path()). Direct: the admin-post handler.
			$path  = self::broker_enabled() ? '' !== (string) ( $p['path'] ?? '' ) && empty( $p['query'] ) && empty( $p['fragment'] ) : false !== strpos( (string) ( $p['query'] ?? '' ), 'action=nexpress_seo_gsc_callback' );
			if ( ! is_array( $p ) || ! in_array( $p['scheme'] ?? '', $local ? array( 'https', 'http' ) : array( 'https' ), true ) || strtolower( (string) ( $p['host'] ?? '' ) ) !== strtolower( (string) ( $home['host'] ?? '' ) ) || ! $path ) {
				return self::INVALID_REDIRECT;
			}
		}
		return self::OK;
	}

	/**
	 * Usable configuration present?
	 */
	public static function configured(): bool {
		return self::OK === self::resolve()['problem'];
	}

	/**
	 * Client ID (server-side use only).
	 */
	public static function client_id(): string {
		return self::configured() ? self::resolve()['client_id'] : '';
	}

	/**
	 * Client secret (server-side use only — never return it from REST or print it).
	 */
	public static function client_secret(): string {
		return self::configured() ? self::resolve()['client_secret'] : '';
	}

	/**
	 * Redirect URI registered in Google Cloud.
	 */
	public static function redirect_uri(): string {
		$r = self::resolve();
		if ( self::OK === $r['problem'] && '' !== $r['redirect_uri'] ) {
			return $r['redirect_uri'];
		}
		// Broker: the one redirect URI of the platform (also used by the NextPress Hub). Direct: this site's admin-post handler.
		return self::broker_enabled() ? rest_url( self::CALLBACK_ROUTE ) : admin_url( 'admin-post.php?action=nexpress_seo_gsc_callback' );
	}

	/**
	 * Short fingerprint of the client ID, stored with tokens so a changed client is detected.
	 * Not reversible to the ID and not secret.
	 */
	public static function fingerprint(): string {
		return self::configured() ? substr( hash( 'sha256', self::resolve()['client_id'] ), 0, 16 ) : '';
	}

	/**
	 * Safe description for the admin UI: where the configuration comes from and what is wrong.
	 * Contains no values, paths or partial secrets.
	 *
	 * @return array{configured:bool,source:string,problem:string}
	 */
	public static function describe(): array {
		$r = self::resolve();
		return array( 'configured' => self::OK === $r['problem'], 'source' => $r['source'], 'problem' => $r['problem'] );
	}

	/**
	 * This site uses its own Google client ("direct") instead of the central RankCraft service:
	 * only when a valid client is set in this server's environment, constants or file and this
	 * server is not the broker itself. Legacy database credentials never start a new direct connection.
	 */
	public static function direct(): bool {
		$r = self::resolve();
		return ! self::broker_enabled() && self::OK === $r['problem'] && in_array( $r['source'], array( 'environment', 'constant', 'file' ), true );
	}

	/**
	 * Store a client ID found by the Pro → Free data migration in the legacy slot.
	 *
	 * @param string $id Client ID.
	 */
	public static function store_legacy_client_id( string $id ): void {
		$id = trim( $id );
		if ( '' !== $id && '' === (string) get_option( self::LEGACY_ID_OPTION, '' ) ) {
			update_option( self::LEGACY_ID_OPTION, $id, false );
		}
	}

	/**
	 * Upgrade and clean-up, run once per admin request (cheap):
	 *  - move a Client ID saved in the settings array (1.0–1.3) to the legacy option, so it is
	 *    no longer part of the settings returned to the browser or exported;
	 *  - once a server configuration is present, delete the legacy database copy.
	 */
	public static function maintain(): void {
		$settings = get_option( 'nexpress_seo_settings', array() );
		if ( is_array( $settings ) && isset( $settings['analytics']['gsc_client_id'] ) ) {
			self::store_legacy_client_id( (string) $settings['analytics']['gsc_client_id'] );
			unset( $settings['analytics']['gsc_client_id'] );
			update_option( 'nexpress_seo_settings', $settings );
			self::reset();
		}
		$r         = self::resolve();
		$legacy_id = trim( (string) get_option( self::LEGACY_ID_OPTION, '' ) );
		// Tokens from 1.0–1.3 don't record which client issued them; they came from the legacy credentials.
		if ( '' !== $legacy_id ) {
			SearchConsole::stamp_tokens( substr( hash( 'sha256', $legacy_id ), 0, 16 ) );
		}
		if ( in_array( $r['source'], array( 'environment', 'constant', 'file' ), true ) && self::OK === $r['problem'] && ( '' !== $legacy_id || get_option( self::LEGACY_SECRET_OPTION ) ) ) {
			delete_option( self::LEGACY_ID_OPTION );
			delete_option( self::LEGACY_SECRET_OPTION );
			ActivityLog::add( 'google', __( 'Google OAuth credentials are now read from the server configuration; the copy stored in the database was removed.', 'rankcraft-seo' ) );
		}
	}
}
