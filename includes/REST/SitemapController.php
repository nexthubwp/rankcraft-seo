<?php
/**
 * Sitemap endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Sitemap\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * GET /sitemap, POST /sitemap/regenerate.
 */
final class SitemapController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route( '/sitemap', \WP_REST_Server::READABLE, array( $this, 'status' ), array( $this, 'can_manage' ) );
		$this->route( '/sitemap/regenerate', \WP_REST_Server::CREATABLE, array( $this, 'regenerate' ), array( $this, 'can_manage' ) );
	}

	/**
	 * Status.
	 */
	public function status(): \WP_REST_Response {
		return rest_ensure_response( Sitemap::status() );
	}

	/**
	 * Regenerate.
	 */
	public function regenerate(): \WP_REST_Response {
		return rest_ensure_response( Sitemap::regenerate() );
	}
}
