<?php
/**
 * Instant Indexing endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Indexing\IndexNow;

defined( 'ABSPATH' ) || exit;

/**
 * GET /indexnow, POST /indexnow/submit, POST /indexnow/key.
 */
final class IndexNowController extends BaseController {

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route( '/indexnow', \WP_REST_Server::READABLE, array( $this, 'status' ), $this->perm_manage( 'instant_indexing' ) );
		$this->route(
			'/indexnow/submit',
			\WP_REST_Server::CREATABLE,
			array( $this, 'submit' ),
			$this->perm_manage( 'instant_indexing' ),
			array(
				'urls' => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
					'required' => true,
				),
			)
		);
		$this->route( '/indexnow/key', \WP_REST_Server::CREATABLE, array( $this, 'regenerate' ), $this->perm_manage( 'instant_indexing' ) );
	}

	/**
	 * Key, key URL and recent submissions.
	 */
	public function status(): \WP_REST_Response {
		$key = IndexNow::key();
		return rest_ensure_response(
			array(
				'key'     => $key,
				'key_url' => home_url( '/' . $key . '.txt' ),
				'log'     => (array) get_option( IndexNow::LOG_OPTION, array() ),
			)
		);
	}

	/**
	 * Submit URLs.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function submit( \WP_REST_Request $r ): \WP_REST_Response {
		$urls = array_slice( array_map( 'strval', (array) $r['urls'] ), 0, 500 );
		return rest_ensure_response( IndexNow::submit( $urls, 'manual' ) + array( 'log' => (array) get_option( IndexNow::LOG_OPTION, array() ) ) );
	}

	/**
	 * New key.
	 */
	public function regenerate(): \WP_REST_Response {
		IndexNow::regenerate();
		return $this->status();
	}
}
