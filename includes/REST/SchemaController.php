<?php
/**
 * Schema preview endpoint.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Breadcrumbs\Breadcrumbs;
use RankCraftSEO\Schema\SchemaGenerator;
use RankCraftSEO\Security\Capabilities;
use RankCraftSEO\SEO\Context;

defined( 'ABSPATH' ) || exit;

/**
 * GET /schema/preview?post_id= (0 = homepage).
 */
final class SchemaController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route(
			'/schema/preview',
			\WP_REST_Server::READABLE,
			array( $this, 'preview' ),
			array( $this, 'can_preview' ),
			array(
				'post_id'     => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
				'schema_type' => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
			)
		);
	}

	/**
	 * Permission.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_preview( \WP_REST_Request $request ): bool {
		$id = (int) $request['post_id'];
		return $id ? Capabilities::can_edit_post( $id ) : $this->can_manage();
	}

	/**
	 * Build graph + validation.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( \WP_REST_Request $request ) {
		$id = (int) $request['post_id'];
		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				return $this->error( 'not_found', __( 'Content not found.', 'rankcraft-seo' ), 404 );
			}
			$type = (string) $request['schema_type'];
			$filter = null;
			if ( '' !== $type ) {
				$filter = static fn( $v, $object_id, $key ) => ( (int) $object_id === $id && '_nxseo_schema_type' === $key ) ? array( $type ) : $v;
				add_filter( 'get_post_metadata', $filter, 10, 3 );
			}
			$ctx   = Context::for_post( $id );
			$home  = array( 'name' => __( 'Home', 'rankcraft-seo' ), 'url' => home_url( '/' ) );
			$trail = array_merge( array( $home ), Breadcrumbs::instance()->for_post( $post ) );
			$graph = SchemaGenerator::graph( $ctx, $trail );
			if ( $filter ) {
				remove_filter( 'get_post_metadata', $filter, 10 );
			}
		} else {
			$ctx   = 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ? Context::for_post( (int) get_option( 'page_on_front' ) ) : Context::for_home();
			$ctx['canonical'] = home_url( '/' );
			$graph = SchemaGenerator::graph( $ctx, array() );
		}
		$doc = SchemaGenerator::document( $graph );
		return rest_ensure_response(
			array(
				'jsonld'     => $doc,
				'types'      => array_values( array_unique( array_merge( ...array_map( static fn( $p ) => (array) ( $p['@type'] ?? array() ), $graph ) ) ) ),
				'validation' => SchemaGenerator::validate( $graph ),
				'test_url'   => 'https://validator.schema.org/',
			)
		);
	}
}
