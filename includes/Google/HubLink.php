<?php
/**
 * OPTIONAL: the shared NextPress Google connection, for sites paired with a NextPress Hub through the NextPress Connector.
 *
 * Off by default since 1.7.0: RankCraft SEO connects Google on its own (central RankCraft sign-in service, no Hub account,
 * no Connector, no ownership check). A NextPress operator can switch this mode on per server with
 * define( 'RANKCRAFT_SEO_GOOGLE_VIA_HUB', true ) or the rankcraft_seo_google_via_hub filter.
 *
 * On such a site RankCraft SEO does not sign in to Google itself and stores no Google token. The customer's one Google
 * connection lives on the Hub (used by the Hub dashboard, the Connector and RankCraft SEO alike):
 *  - status, connect, property assignment and disconnect go to the Hub through the Connector's site-key signature
 *    (NPC_Google::shared());
 *  - Google data is read through the Hub's read-only relay, which only answers for the properties assigned to THIS site.
 *
 * Property choices live on the Hub; this site keeps a copy in its settings (analytics.gsc_property / ga4_property) so the
 * rest of RankCraft SEO and RankCraft SEO Pro keep working unchanged.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Hub link.
 */
final class HubLink {

	public const CACHE = 'nexpress_seo_hub_google';

	/**
	 * Is this site paired with a NextPress Hub through a Connector that shares the Google connection?
	 */
	public static function available(): bool {
		return self::enabled() && class_exists( '\NPC_Google' ) && is_callable( array( '\NPC_Google', 'shared' ) ) && \NPC_Google::available();
	}

	/**
	 * Has the operator chosen the Hub's shared connection for this server? (Default: no.)
	 */
	public static function enabled(): bool {
		$on = defined( 'RANKCRAFT_SEO_GOOGLE_VIA_HUB' ) && true === filter_var( constant( 'RANKCRAFT_SEO_GOOGLE_VIA_HUB' ), FILTER_VALIDATE_BOOLEAN );
		/**
		 * Use the NextPress Hub's shared Google connection on Hub-paired sites instead of RankCraft SEO's own.
		 *
		 * @param bool $on Default false.
		 */
		return (bool) apply_filters( 'rankcraft_seo_google_via_hub', $on );
	}

	/**
	 * One call through the Connector.
	 *
	 * @param string     $method  GET|POST.
	 * @param string     $name    Hub operation.
	 * @param array|null $payload Body.
	 * @return array|\WP_Error Hub answer.
	 */
	private static function call( string $method, string $name, ?array $payload = null ) {
		$r = \NPC_Google::shared( $method, $name, null === $payload && 'POST' === $method ? new \stdClass() : $payload );
		if ( empty( $r['ok'] ) ) {
			$why = (string) ( $r['message'] ?? '' );
			if ( 'rate_limited' === ( $r['hub_state'] ?? '' ) ) {
				return new \WP_Error( 'nxseo_google_rate_limited', __( 'Too many requests to the NextPress Hub. Try again in a minute.', 'rankcraft-seo' ), array( 'status' => 429 ) );
			}
			if ( 'unauthorized' === ( $r['hub_state'] ?? '' ) ) {
				return new \WP_Error( 'nxseo_hub_key', __( 'The NextPress Hub did not accept this site’s Connector key. Check the key in the NextPress Hub.', 'rankcraft-seo' ), array( 'status' => 502 ) );
			}
			return new \WP_Error( 'nxseo_google_unavailable', __( 'The NextPress Hub could not be reached. Your Google connection is kept; try again in a few minutes.', 'rankcraft-seo' ) . ( '' !== $why ? ' (' . $why . ')' : '' ), array( 'status' => 503 ) );
		}
		return (array) $r['data'];
	}

	/**
	 * The Hub's status for this site (cached for a minute; $fresh asks again).
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array|\WP_Error
	 */
	public static function status( bool $fresh = false ) {
		$hit = $fresh ? false : get_transient( self::CACHE );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$r = self::call( 'GET', 'status' );
		if ( is_wp_error( $r ) ) {
			$last = get_option( self::CACHE . '_last' );
			return is_array( $last ) ? array_merge( $last, array( 'stale' => true, 'stale_message' => $r->get_error_message() ) ) : $r;
		}
		$s = array(
			'state'         => (string) ( $r['state'] ?? 'error' ),
			'can_connect'   => ! empty( $r['can_connect'] ),
			'configured'    => ! empty( $r['configured'] ),
			'property_id'   => preg_replace( '/\D/', '', (string) ( $r['property_id'] ?? '' ) ),
			'property_name' => (string) ( $r['property_name'] ?? '' ),
			'gsc_property'  => (string) ( $r['gsc_property'] ?? '' ),
			'message'       => (string) ( $r['message'] ?? '' ),
			'connection'    => is_array( $r['connection'] ?? null ) ? $r['connection'] : null,
			'api'           => (int) ( $r['api'] ?? 1 ),
			'stale'         => false,
		);
		set_transient( self::CACHE, $s, MINUTE_IN_SECONDS );
		update_option( self::CACHE . '_last', $s, false );
		self::mirror( $s );
		return $s;
	}

	/**
	 * Forget the cached status (after a change).
	 */
	public static function refresh(): void {
		delete_transient( self::CACHE );
	}

	/**
	 * Copy the Hub's assignments into this site's settings, so reports and Pro use the same properties.
	 *
	 * @param array $s Status.
	 */
	private static function mirror( array $s ): void {
		$gsc = $s['gsc_property'];
		$ga4 = '' !== $s['property_id'] ? 'properties/' . $s['property_id'] : '';
		$cur = array( (string) Options::get( 'analytics.gsc_property' ), (string) Options::get( 'analytics.ga4_property' ) );
		if ( array( $gsc, $ga4 ) === $cur ) {
			return;
		}
		$update = array( 'gsc_property' => $gsc, 'ga4_property' => $ga4 );
		if ( $ga4 !== $cur[1] ) {
			$update['ga4_stream'] = '';
			update_option( OAuth::LABELS, array( 'account' => '', 'property' => $s['property_name'], 'stream' => '', 'measurement_id' => '' ), false );
		}
		Options::update( array( 'analytics' => $update ) );
		SearchConsole::clear_cache();
	}

	/**
	 * Connection usable for data?
	 */
	public static function connected(): bool {
		$s = self::status();
		return is_array( $s ) && in_array( $s['connection']['state'] ?? '', array( 'connected', 'permission_required', 'error' ), true );
	}

	/**
	 * Granted data scopes.
	 *
	 * @return string[]
	 */
	public static function granted_scopes(): array {
		$s = self::status();
		if ( ! is_array( $s ) || ! self::connected() ) {
			return array();
		}
		$p   = (array) ( $s['connection']['permissions'] ?? array() );
		$out = OAuth::IDENTITY;
		if ( ! empty( $p['search_console'] ) ) {
			$out[] = OAuth::SCOPE_GSC;
		}
		if ( ! empty( $p['analytics'] ) ) {
			$out[] = OAuth::SCOPE_GA;
		}
		return $out;
	}

	/**
	 * Start the sign-in on the Hub; returns the Hub address the browser opens.
	 *
	 * @param string $tab Analytics tab to come back to.
	 * @return string|\WP_Error
	 */
	public static function connect( string $tab ) {
		$r = self::call( 'POST', 'connect', array( 'return' => admin_url( 'admin.php?page=rankcraft-seo-analytics&tab=' . ( 'ga' === $tab ? 'ga' : 'console' ) ) ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$msgs = array(
			'not_configured' => __( 'Google sign-in has not been set up on your NextPress Hub yet. Ask the Hub administrator to add the Google OAuth client.', 'rankcraft-seo' ),
			'unlinked'       => __( 'This website is not linked to a NextPress customer account yet. Add it to your account in the NextPress Hub.', 'rankcraft-seo' ),
			'bad_return'     => __( 'The NextPress Hub did not accept this site’s address.', 'rankcraft-seo' ),
		);
		if ( ! empty( $r['error'] ) ) {
			return new \WP_Error( 'not_configured' === $r['error'] ? 'nxseo_google_not_configured' : 'nxseo_hub_connect', $msgs[ $r['error'] ] ?? __( 'The Google connection could not be started.', 'rankcraft-seo' ), array( 'status' => 409 ) );
		}
		$url = (string) ( $r['url'] ?? '' );
		$hub = class_exists( '\NextPress_Connector' ) ? \NextPress_Connector::hub() : null;
		if ( ! $hub || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( $hub['url'], PHP_URL_HOST ) ) ) {
			return new \WP_Error( 'nxseo_google_unavailable', __( 'The NextPress Hub returned an unexpected address.', 'rankcraft-seo' ), array( 'status' => 502 ) );
		}
		self::refresh();
		return $url;
	}

	/**
	 * Address of the NextPress Hub (for a "manage" link), or ''.
	 */
	public static function hub_home(): string {
		$hub = class_exists( '\NextPress_Connector' ) ? \NextPress_Connector::hub() : null;
		if ( ! $hub ) {
			return '';
		}
		$url = (string) preg_replace( '#/wp-json/.*$|/\?rest_route=.*$#', '/', (string) $hub['url'] );
		return esc_url_raw( $url );
	}

	/**
	 * Read Google data through the Hub's relay.
	 *
	 * @param string     $method GET|POST.
	 * @param string     $url    Google API URL.
	 * @param array|null $json   Body.
	 * @return array|\WP_Error
	 */
	public static function api( string $method, string $url, ?array $json = null ) {
		$r = self::call( 'POST', 'api', array( 'method' => strtoupper( $method ), 'url' => $url, 'json' => $json ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$status = (int) ( $r['status'] ?? 502 );
		if ( 200 === $status && isset( $r['body'] ) && is_array( $r['body'] ) ) {
			return $r['body'];
		}
		$msg  = mb_substr( sanitize_text_field( (string) ( $r['message'] ?? '' ) ), 0, 300 );
		$code = (string) ( $r['code'] ?? '' );
		switch ( $code ) {
			case 'reauth':
				self::refresh();
				return new \WP_Error( 'nxseo_google_revoked', __( 'Google access for your NextPress account was revoked or has expired. Connect your Google account again.', 'rankcraft-seo' ), array( 'status' => 409 ) );
			case 'not_connected':
				return new \WP_Error( 'nxseo_gsc_disconnected', __( 'Google is not connected.', 'rankcraft-seo' ), array( 'status' => 400 ) );
			case 'permission':
				return new \WP_Error( 'nxseo_gsc_scope', $msg, array( 'status' => 403 ) );
			case 'denied':
				return new \WP_Error( 'nxseo_google_denied', $msg, array( 'status' => 403 ) );
			case 'unavailable':
				return new \WP_Error( 'nxseo_google_unavailable', __( 'Google is temporarily unavailable. Your connection is kept; try again in a few minutes.', 'rankcraft-seo' ), array( 'status' => 503 ) );
		}
		if ( 403 === $status ) {
			return new \WP_Error( 'nxseo_gsc_forbidden', __( 'The connected Google account has no access to this property, or the permission was not granted. Reconnect and allow access, or choose another property.', 'rankcraft-seo' ) . ( '' !== $msg ? ' (' . $msg . ')' : '' ), array( 'status' => 403 ) );
		}
		if ( 404 === $status ) {
			return new \WP_Error( 'nxseo_google_not_found', __( 'Google could not find this property. It may have been removed, or the account lost access.', 'rankcraft-seo' ), array( 'status' => 404 ) );
		}
		if ( 429 === $status ) {
			return new \WP_Error( 'nxseo_google_quota', __( 'Google API quota exceeded. Try again later.', 'rankcraft-seo' ), array( 'status' => 429 ) );
		}
		return new \WP_Error( 'nxseo_gsc_api', '' !== $msg ? $msg : __( 'Google returned an error.', 'rankcraft-seo' ), array( 'status' => $status >= 400 ? $status : 502 ) );
	}

	/**
	 * Assign the Search Console property on the Hub ('' clears).
	 *
	 * @param string $property Property.
	 * @return true|\WP_Error
	 */
	public static function select_gsc( string $property ) {
		$r = self::call( 'POST', 'gsc/property', array( 'property' => $property ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::refresh();
		if ( ! empty( $r['error'] ) ) {
			return new \WP_Error( 'nxseo_gsc_property', sanitize_text_field( (string) $r['error'] ), array( 'status' => 422 ) );
		}
		self::status( true );
		return true;
	}

	/**
	 * Assign the GA4 property on the Hub.
	 *
	 * @param string $property properties/123.
	 * @return true|\WP_Error
	 */
	public static function select_ga4( string $property ) {
		$r = self::call( 'POST', 'property', array( 'property' => preg_replace( '/\D/', '', $property ) ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::refresh();
		if ( ! empty( $r['error'] ) ) {
			return new \WP_Error( 'nxseo_ga4_property', sanitize_text_field( (string) $r['error'] ), array( 'status' => 422 ) );
		}
		self::status( true );
		return true;
	}

	/**
	 * Disconnect THIS website from the shared connection (its property assignments). When it was the customer's last
	 * website, the Hub also ends the Google connection itself.
	 *
	 * @return true|\WP_Error
	 */
	public static function disconnect() {
		$r = self::call( 'POST', 'disconnect' );
		self::refresh();
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::status( true );
		return true;
	}
}
