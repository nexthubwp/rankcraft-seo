<?php
/**
 * Image SEO endpoints (Free: reports and single-image edits).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\SEO\ImageSEO;

defined( 'ABSPATH' ) || exit;

/**
 * GET /images/stats, GET /images, POST /images/(?P<id>\d+).
 */
final class ImagesController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route( '/images/stats', \WP_REST_Server::READABLE, array( $this, 'stats' ), array( $this, 'can_manage' ) );
		$this->route(
			'/images',
			\WP_REST_Server::READABLE,
			array( $this, 'index' ),
			array( $this, 'can_manage' ),
			$this->paging_args() + array( 'filter' => array( 'type' => 'string', 'default' => 'missing_alt', 'enum' => array( 'all', 'missing_alt', 'missing_title' ) ) )
		);
		$this->route(
			'/images/(?P<id>\d+)',
			\WP_REST_Server::CREATABLE,
			array( $this, 'update' ),
			array( $this, 'can_edit_image' ),
			array(
				'id'    => array( 'type' => 'integer', 'required' => true ),
				'alt'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'title' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
			)
		);
	}

	/**
	 * Permission.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_edit_image( \WP_REST_Request $request ): bool {
		return current_user_can( 'edit_post', (int) $request['id'] );
	}

	/**
	 * Stats.
	 */
	public function stats(): \WP_REST_Response {
		return rest_ensure_response( ImageSEO::stats() );
	}

	/**
	 * List.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( ImageSEO::list( (string) $request['filter'], (int) $request['page'], (int) $request['per_page'], (string) $request['search'] ) );
	}

	/**
	 * Update one image's alt/title.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! wp_attachment_is_image( $id ) ) {
			return $this->error( 'not_image', __( 'Not an image attachment.', 'rankcraft-seo' ), 404 );
		}
		if ( null !== $request['alt'] ) {
			update_post_meta( $id, '_wp_attachment_image_alt', (string) $request['alt'] );
		}
		if ( null !== $request['title'] && '' !== (string) $request['title'] ) {
			wp_update_post( array( 'ID' => $id, 'post_title' => (string) $request['title'] ) );
		}
		return rest_ensure_response(
			array(
				'id'    => $id,
				'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'title' => get_the_title( $id ),
			)
		);
	}
}
