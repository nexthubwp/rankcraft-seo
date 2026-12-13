<?php
/**
 * Instant Indexing through the IndexNow protocol.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Indexing;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * IndexNow (https://www.indexnow.org) lets a site tell participating search
 * engines (Bing, Yandex, Seznam, Naver, …) that a URL changed. No account is
 * needed: the site proves ownership by serving its key at /{key}.txt.
 */
final class IndexNow {

	public const KEY_OPTION = 'nexpress_seo_indexnow_key';
	public const LOG_OPTION = 'nexpress_seo_indexnow_log';
	public const ENDPOINT   = 'https://api.indexnow.org/indexnow';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'parse_request', array( $this, 'serve_key' ), 1 );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 20, 3 );
	}

	/**
	 * The site's key (created on first use).
	 */
	public static function key(): string {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( self::KEY_OPTION, $key, false );
		}
		return $key;
	}

	/**
	 * Regenerate the key.
	 */
	public static function regenerate(): string {
		delete_option( self::KEY_OPTION );
		return self::key();
	}

	/**
	 * Serve /{key}.txt.
	 *
	 * @param \WP $wp WP.
	 */
	public function serve_key( $wp ): void {
		if ( ! Modules::enabled( 'instant_indexing' ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compared against a fixed value only.
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		// Cheap shape check first, so ordinary requests never read the key option.
		if ( ! preg_match( '/^[a-f0-9]{32}\.txt$/', $path ) || $path !== self::key() . '.txt' ) {
			return;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( self::key() );
		exit;
	}

	/**
	 * Auto-submit when configured content is published, updated or unpublished.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public function on_status( $new, $old, $post ): void {
		if ( ! Modules::enabled( 'instant_indexing' ) || ! Options::get( 'indexnow.auto_submit' ) || ! $post instanceof \WP_Post ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ( 'publish' !== $new && 'publish' !== $old ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, (array) Options::get( 'indexnow.post_types', array() ), true ) ) {
			return;
		}
		$url = (string) get_permalink( $post );
		if ( self::is_dev_site() ) {
			return; // Search engines cannot reach local/dev sites; manual submission still works.
		}
		if ( '' !== $url ) {
			self::submit( array( $url ), 'auto' );
		}
	}

	/**
	 * Submit URLs (same host only).
	 *
	 * @param string[] $urls   URLs.
	 * @param string   $source auto|manual.
	 * @return array{ok:bool,status:int,count:int,message:string}
	 */
	public static function submit( array $urls, string $source = 'manual' ): array {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_values(
			array_unique(
				array_filter(
					array_map( 'esc_url_raw', $urls ),
					static fn( $u ) => '' !== $u && strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) === strtolower( $host )
				)
			)
		);
		if ( ! $urls ) {
			return array( 'ok' => false, 'status' => 0, 'count' => 0, 'message' => __( 'No URLs of this site to submit.', 'rankcraft-seo' ) );
		}
		/**
		 * Short-circuit submissions (e.g. on staging sites). Return an array to skip the request.
		 *
		 * @param array|null $result Result.
		 * @param string[]   $urls   URLs.
		 */
		$pre = apply_filters( 'rankcraft_seo_indexnow_pre_submit', null, $urls );
		if ( is_array( $pre ) ) {
			return $pre;
		}
		$res    = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => (string) wp_json_encode(
					array(
						'host'        => $host,
						'key'         => self::key(),
						'keyLocation' => home_url( '/' . self::key() . '.txt' ),
						'urlList'     => array_slice( $urls, 0, 10000 ),
					)
				),
			)
		);
		$status = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$ok     = in_array( $status, array( 200, 202 ), true );
		$msg    = is_wp_error( $res ) ? $res->get_error_message() : self::explain( $status );
		$log    = (array) get_option( self::LOG_OPTION, array() );
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'source'  => $source,
				'urls'    => array_slice( $urls, 0, 20 ),
				'count'   => count( $urls ),
				'status'  => $status,
				'message' => $msg,
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, 50 ), false );
		return array( 'ok' => $ok, 'status' => $status, 'count' => count( $urls ), 'message' => $msg );
	}

	/**
	 * Human-readable response code.
	 *
	 * @param int $status HTTP status.
	 */
	private static function explain( int $status ): string {
		$map = array(
			200 => __( 'Submitted.', 'rankcraft-seo' ),
			202 => __( 'Accepted; the key will be validated.', 'rankcraft-seo' ),
			400 => __( 'Bad request.', 'rankcraft-seo' ),
			403 => __( 'Key not valid (the key file could not be read).', 'rankcraft-seo' ),
			422 => __( 'URLs do not belong to this host or the key does not match.', 'rankcraft-seo' ),
			429 => __( 'Too many requests; try again later.', 'rankcraft-seo' ),
		);
		/* translators: %d: HTTP status */
		return $map[ $status ] ?? sprintf( __( 'Unexpected response (HTTP %d).', 'rankcraft-seo' ), $status );
	}

	/**
	 * Local or development site (auto-submission is skipped).
	 */
	public static function is_dev_site(): bool {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return in_array( wp_get_environment_type(), array( 'local', 'development' ), true )
			|| in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true )
			|| (bool) preg_match( '/\.(local|test|localhost|invalid|example)$/', $host );
	}
}
