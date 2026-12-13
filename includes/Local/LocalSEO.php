<?php
/**
 * Local SEO: business details, opening hours, LocalBusiness schema, [rankcraft_local] shortcode.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Local;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Local SEO.
 */
final class LocalSEO {

	public const TYPES = array( 'LocalBusiness', 'Restaurant', 'Store', 'ProfessionalService', 'MedicalBusiness', 'Dentist', 'LegalService', 'Attorney', 'AutoRepair', 'BeautySalon', 'HairSalon', 'HomeAndConstructionBusiness', 'Plumber', 'Electrician', 'RealEstateAgent', 'FinancialService', 'AccountingService', 'LodgingBusiness', 'Hotel', 'FoodEstablishment', 'Bakery', 'CafeOrCoffeeShop', 'BarOrPub', 'HealthAndBeautyBusiness', 'SportsActivityLocation', 'EducationalOrganization', 'TravelAgency', 'Library', 'ChildCare' );

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'rankcraft_seo_schema_graph', array( $this, 'graph' ), 15, 2 );
		add_shortcode( 'rankcraft_local', array( $this, 'shortcode' ) );
	}

	/**
	 * Enabled and complete enough to print?
	 */
	public static function enabled(): bool {
		return Modules::enabled( 'local_seo' );
	}

	/**
	 * Build the LocalBusiness node.
	 */
	public static function node(): array {
		$l    = (array) Options::get( 'local' );
		$home = home_url( '/' );
		$node = array(
			'@type'       => in_array( $l['type'], self::TYPES, true ) ? $l['type'] : 'LocalBusiness',
			'@id'         => $home . '#localbusiness',
			'name'        => '' !== $l['name'] ? $l['name'] : wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'url'         => $home,
			'description' => $l['description'],
			'telephone'   => $l['phone'],
			'email'       => $l['email'],
			'priceRange'  => $l['price_range'],
			'image'       => $l['image'],
			'areaServed'  => $l['area_served'],
			'address'     => array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $l['street'],
					'addressLocality' => $l['city'],
					'addressRegion'   => $l['region'],
					'postalCode'      => $l['postal'],
					'addressCountry'  => $l['country'],
				)
			),
		);
		if ( '' !== $l['lat'] && '' !== $l['lng'] ) {
			$node['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $l['lat'], 'longitude' => (float) $l['lng'] );
		}
		$spec = array();
		foreach ( (array) $l['hours'] as $h ) {
			if ( empty( $h['closed'] ) && '' !== $h['opens'] && '' !== $h['closes'] ) {
				$spec[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . $h['day'], 'opens' => $h['opens'], 'closes' => $h['closes'] );
			}
		}
		if ( $spec ) {
			$node['openingHoursSpecification'] = $spec;
		}
		if ( $l['same_as'] ) {
			$node['sameAs'] = array_values( $l['same_as'] );
		}
		if ( in_array( $node['@type'], array( 'Restaurant', 'FoodEstablishment', 'Bakery', 'CafeOrCoffeeShop', 'BarOrPub' ), true ) ) {
			$node['servesCuisine'] = $l['cuisine'];
			$node['menu']          = $l['menu_url'];
		}
		return array_filter( $node, static fn( $v ) => ! ( '' === $v || null === $v || array() === $v ) );
	}

	/**
	 * Fields Google requires for LocalBusiness rich results that are missing.
	 */
	public static function missing(): array {
		$l   = (array) Options::get( 'local' );
		$out = array();
		foreach ( array( 'street' => __( 'Street address', 'rankcraft-seo' ), 'city' => __( 'City', 'rankcraft-seo' ), 'country' => __( 'Country', 'rankcraft-seo' ) ) as $k => $label ) {
			if ( '' === (string) $l[ $k ] ) {
				$out[] = $label;
			}
		}
		return $out;
	}

	/**
	 * Add to the graph on the homepage (and the chosen contact/about page, or a page with the slug contact/location).
	 *
	 * @param array $graph Graph.
	 * @param array $ctx   Context.
	 */
	public function graph( $graph, $ctx ): array {
		$graph = (array) $graph;
		if ( ! self::enabled() || self::missing() ) {
			return $graph;
		}
		$is_home = in_array( $ctx['type'] ?? '', array( 'home' ), true ) || ( ( $ctx['object'] ?? null ) instanceof \WP_Post && (int) get_option( 'page_on_front' ) === (int) $ctx['object']->ID );
		$obj     = $ctx['object'] ?? null;
		$chosen  = array_filter( array( (int) Options::get( 'local.contact_page', 0 ), (int) Options::get( 'local.about_page', 0 ) ) );
		$contact = $obj instanceof \WP_Post && ( in_array( $obj->ID, $chosen, true ) || ( ! $chosen && in_array( $obj->post_name, array( 'contact', 'contact-us', 'location', 'locations' ), true ) ) );
		if ( ! $is_home && ! $contact ) {
			return $graph;
		}
		$node = self::node();
		foreach ( $graph as &$piece ) {
			if ( isset( $piece['@id'] ) && str_ends_with( (string) $piece['@id'], '#organization' ) ) {
				$node['parentOrganization'] = array( '@id' => $piece['@id'] );
			}
			if ( isset( $piece['@type'] ) && 'WebSite' === $piece['@type'] ) {
				continue;
			}
		}
		unset( $piece );
		$graph[] = $node;
		return $graph;
	}

	/**
	 * [rankcraft_local show="address,phone,email,hours,map"].
	 *
	 * @param array|string $atts Attributes.
	 */
	public function shortcode( $atts ): string {
		if ( ! self::enabled() ) {
			return '';
		}
		$atts = shortcode_atts( array( 'show' => 'name,address,phone,email,hours' ), (array) $atts, 'nexpress_local' );
		$show = array_map( 'trim', explode( ',', (string) $atts['show'] ) );
		$l    = (array) Options::get( 'local' );
		$html = '<div class="rankcraft-local nexpress-local">';
		if ( in_array( 'name', $show, true ) ) {
			$html .= '<strong class="rankcraft-local__name nexpress-local__name">' . esc_html( '' !== $l['name'] ? $l['name'] : get_bloginfo( 'name' ) ) . '</strong>';
		}
		if ( in_array( 'address', $show, true ) ) {
			$parts = array_filter( array( $l['street'], trim( $l['postal'] . ' ' . $l['city'] ), $l['region'], $l['country'] ) );
			$html .= '<address class="rankcraft-local__address nexpress-local__address">' . implode( '<br>', array_map( 'esc_html', $parts ) ) . '</address>';
		}
		if ( in_array( 'phone', $show, true ) && '' !== $l['phone'] ) {
			$html .= '<div class="rankcraft-local__phone nexpress-local__phone"><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $l['phone'] ) ) . '">' . esc_html( $l['phone'] ) . '</a></div>';
		}
		if ( in_array( 'email', $show, true ) && '' !== $l['email'] ) {
			$html .= '<div class="rankcraft-local__email nexpress-local__email"><a href="mailto:' . esc_attr( antispambot( $l['email'] ) ) . '">' . esc_html( antispambot( $l['email'] ) ) . '</a></div>';
		}
		if ( in_array( 'hours', $show, true ) ) {
			$html .= '<table class="rankcraft-local__hours nexpress-local__hours"><tbody>';
			foreach ( (array) $l['hours'] as $h ) {
				$html .= '<tr><th>' . esc_html( $h['day'] ) . '</th><td>' . ( ! empty( $h['closed'] ) ? esc_html__( 'Closed', 'rankcraft-seo' ) : esc_html( $h['opens'] . ' – ' . $h['closes'] ) ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		if ( in_array( 'map', $show, true ) && '' !== $l['lat'] && '' !== $l['lng'] ) {
			$url   = 'https://www.openstreetmap.org/?mlat=' . rawurlencode( $l['lat'] ) . '&mlon=' . rawurlencode( $l['lng'] ) . '#map=16/' . rawurlencode( $l['lat'] ) . '/' . rawurlencode( $l['lng'] );
			$html .= '<a class="rankcraft-local__map nexpress-local__map" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'View on map', 'rankcraft-seo' ) . '</a>';
		}
		return $html . '</div>';
	}
}
