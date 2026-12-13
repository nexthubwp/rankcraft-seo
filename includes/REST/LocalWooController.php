<?php
/**
 * Local SEO and WooCommerce status endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Local\LocalSEO;
use RankCraftSEO\WooCommerce\WooSEO;

defined( 'ABSPATH' ) || exit;

/**
 * GET /local/status, GET /woo/status.
 */
final class LocalWooController extends BaseController {

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route( '/local/status', \WP_REST_Server::READABLE, array( $this, 'local_status' ), $this->perm_manage( '' ) );
		$this->route( '/woo/status', \WP_REST_Server::READABLE, array( $this, 'woo_status' ), $this->perm_manage( '' ) );
	}

	/**
	 * Local SEO: business types, missing required fields and the JSON-LD preview.
	 */
	public function local_status(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'types'   => LocalSEO::TYPES,
				'missing' => LocalSEO::missing(),
				'preview' => LocalSEO::node(),
				'pages'   => array_map(
					static fn( $p ) => array( 'id' => (int) $p->ID, 'title' => get_the_title( $p ) ),
					get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ) )
				),
			)
		);
	}

	/**
	 * WooCommerce: store facts and a product schema preview.
	 */
	public function woo_status(): \WP_REST_Response {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return rest_ensure_response( array( 'active' => false ) );
		}
		$ids     = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
		$preview = $ids ? WooSEO::product_node( (int) $ids[0], (string) get_permalink( (int) $ids[0] ), (string) get_permalink( (int) $ids[0] ) . '#webpage' ) : null;
		$attrs   = function_exists( 'wc_get_attribute_taxonomies' ) ? array_map( static fn( $a ) => array( 'value' => 'pa_' . $a->attribute_name, 'label' => $a->attribute_label ), wc_get_attribute_taxonomies() ) : array();
		return rest_ensure_response(
			array(
				'active'     => true,
				'products'   => (int) ( wp_count_posts( 'product' )->publish ?? 0 ),
				'currency'   => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
				'preview'    => $preview,
				'attributes' => array_values( $attrs ),
			)
		);
	}
}
