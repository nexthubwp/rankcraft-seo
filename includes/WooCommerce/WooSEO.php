<?php
/**
 * WooCommerce SEO: Product schema (price, SKU, GTIN, brand, availability, images, ratings),
 * duplicate-schema prevention, cart/checkout noindex, variation canonicals.
 * Loads only when WooCommerce is active.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\WooCommerce;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce SEO.
 */
final class WooSEO {

	/**
	 * Hooks (deferred until WooCommerce is known to be loaded).
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'setup' ), 20 );
	}

	/**
	 * Attach when WooCommerce is present.
	 */
	public function setup(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		add_filter( 'rankcraft_seo_schema_graph', array( $this, 'graph' ), 18, 2 );
		add_filter( 'woocommerce_structured_data_product', array( $this, 'maybe_remove_wc' ), 99 );
		add_filter( 'rankcraft_seo_context', array( $this, 'context' ) );
	}

	/**
	 * Active for this request?
	 */
	private function on(): bool {
		return Modules::enabled( 'woocommerce' );
	}

	/**
	 * Prevent duplicate Product markup from WooCommerce itself.
	 *
	 * @param mixed $markup Markup.
	 * @return mixed
	 */
	public function maybe_remove_wc( $markup ) {
		return $this->on() && Options::get( 'woocommerce.remove_wc_schema' ) && Options::get( 'woocommerce.product_schema' ) ? array() : $markup;
	}

	/**
	 * Cart/checkout/account noindex; variation URLs canonical to the parent.
	 *
	 * @param array $ctx Context.
	 */
	public function context( $ctx ): array {
		$ctx = (array) $ctx;
		if ( ! $this->on() ) {
			return $ctx;
		}
		if ( Options::get( 'woocommerce.noindex_cart' ) && ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) ) {
			$ctx['noindex'] = true;
		}
		$obj = $ctx['object'] ?? null;
		if ( Options::get( 'woocommerce.noindex_hidden' ) && $obj instanceof \WP_Post && 'product' === $obj->post_type ) {
			$product = wc_get_product( $obj->ID );
			if ( $product && 'hidden' === $product->get_catalog_visibility() ) {
				$ctx['noindex'] = true;
			}
		}
		return $ctx;
	}

	/**
	 * Product node for a product id.
	 *
	 * @param int    $product_id Product.
	 * @param string $url        URL.
	 * @param string $page_id    WebPage @id.
	 */
	public static function product_node( int $product_id, string $url, string $page_id ): ?array {
		$p = wc_get_product( $product_id );
		if ( ! $p ) {
			return null;
		}
		$images = array();
		$ids    = array_filter( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) );
		foreach ( array_slice( $ids, 0, 10 ) as $img ) {
			$src = wp_get_attachment_image_url( (int) $img, 'full' );
			if ( $src ) {
				$images[] = $src;
			}
		}
		$desc = wp_strip_all_tags( do_shortcode( $p->get_short_description() ?: $p->get_description() ) );
		$node = array(
			'@type'            => 'Product',
			'@id'              => $url . '#product',
			'name'             => $p->get_name(),
			'url'              => $url,
			'description'      => mb_substr( trim( preg_replace( '/\s+/', ' ', $desc ) ), 0, 5000 ),
			'sku'              => $p->get_sku(),
			'image'            => $images,
			'mainEntityOfPage' => array( '@id' => $page_id ),
		);
		$gtin = method_exists( $p, 'get_global_unique_id' ) ? (string) $p->get_global_unique_id() : '';
		if ( '' !== $gtin && preg_match( '/^\d{8,14}$/', $gtin ) ) {
			$node['gtin'] = $gtin;
		}
		$brand = '';
		if ( taxonomy_exists( 'product_brand' ) ) {
			$terms = get_the_terms( $product_id, 'product_brand' );
			$brand = $terms && ! is_wp_error( $terms ) ? $terms[0]->name : '';
		}
		if ( '' !== $brand ) {
			$node['brand'] = array( '@type' => 'Brand', 'name' => $brand );
		}
		$currency = get_woocommerce_currency();
		$avail    = static function ( $product ) {
			$map = array( 'instock' => 'InStock', 'outofstock' => 'OutOfStock', 'onbackorder' => 'BackOrder' );
			return 'https://schema.org/' . ( $map[ $product->get_stock_status() ] ?? 'InStock' );
		};
		$valid_until = gmdate( 'Y-12-31', strtotime( '+1 year' ) );
		if ( $p->is_type( 'variable' ) ) {
			$prices = $p->get_variation_prices( true );
			$vals   = array_map( 'floatval', (array) ( $prices['price'] ?? array() ) );
			if ( $vals ) {
				$node['offers'] = array(
					'@type'         => 'AggregateOffer',
					'lowPrice'      => wc_format_decimal( min( $vals ), wc_get_price_decimals() ),
					'highPrice'     => wc_format_decimal( max( $vals ), wc_get_price_decimals() ),
					'offerCount'    => count( $vals ),
					'priceCurrency' => $currency,
					'availability'  => $avail( $p ),
					'url'           => $url,
				);
			}
		} elseif ( '' !== (string) $p->get_price() ) {
			$offer = array(
				'@type'         => 'Offer',
				'price'         => wc_format_decimal( wc_get_price_to_display( $p ), wc_get_price_decimals() ),
				'priceCurrency' => $currency,
				'availability'  => $avail( $p ),
				'url'           => $url,
				'itemCondition' => 'https://schema.org/NewCondition',
				'priceValidUntil' => $p->is_on_sale() && $p->get_date_on_sale_to() ? $p->get_date_on_sale_to()->date( 'Y-m-d' ) : $valid_until,
			);
			$seller = home_url( '/' ) . '#organization';
			$offer['seller'] = array( '@id' => $seller );
			$node['offers']  = $offer;
		}
		if ( $p->get_review_count() > 0 && (float) $p->get_average_rating() > 0 ) {
			$node['aggregateRating'] = array( '@type' => 'AggregateRating', 'ratingValue' => (float) $p->get_average_rating(), 'reviewCount' => (int) $p->get_review_count(), 'bestRating' => 5, 'worstRating' => 1 );
			$reviews = get_comments( array( 'post_id' => $product_id, 'status' => 'approve', 'type' => 'review', 'number' => 5 ) );
			foreach ( $reviews as $c ) {
				$rating = (int) get_comment_meta( $c->comment_ID, 'rating', true );
				if ( $rating ) {
					$node['review'][] = array(
						'@type'         => 'Review',
						'reviewRating'  => array( '@type' => 'Rating', 'ratingValue' => $rating, 'bestRating' => 5 ),
						'author'        => array( '@type' => 'Person', 'name' => $c->comment_author ),
						'datePublished' => mysql2date( 'Y-m-d', $c->comment_date_gmt ),
						'reviewBody'    => wp_strip_all_tags( $c->comment_content ),
					);
				}
			}
		}
		/**
		 * Filter the Product schema node (RankCraft SEO Pro adds brand/GTIN mapping).
		 *
		 * @param array       $node    Product node.
		 * @param \WC_Product $product Product.
		 */
		$node = (array) apply_filters( 'rankcraft_seo_product_schema', $node, $p );
		return array_filter( $node, static fn( $v ) => ! ( '' === $v || null === $v || array() === $v ) );
	}

	/**
	 * Add Product to product pages.
	 *
	 * @param array $graph Graph.
	 * @param array $ctx   Context.
	 */
	public function graph( $graph, $ctx ): array {
		$graph = (array) $graph;
		$obj   = $ctx['object'] ?? null;
		if ( ! $this->on() || ! Options::get( 'woocommerce.product_schema' ) || ! $obj instanceof \WP_Post || 'product' !== $obj->post_type ) {
			return $graph;
		}
		$url  = ( $ctx['canonical'] ?? '' ) ?: (string) get_permalink( $obj );
		$node = self::product_node( $obj->ID, $url, $url . '#webpage' );
		if ( $node ) {
			// The product page is an ItemPage about the product.
			foreach ( $graph as &$p ) {
				if ( ( $p['@id'] ?? '' ) === $url . '#webpage' ) {
					$p['@type'] = 'ItemPage';
				}
			}
			unset( $p );
			$graph   = array_values( array_filter( $graph, static fn( $p ) => ( $p['@id'] ?? '' ) !== $url . '#article' ) );
			$graph[] = $node;
		}
		return $graph;
	}
}
