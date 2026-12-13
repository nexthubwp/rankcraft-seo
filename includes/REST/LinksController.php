<?php
/**
 * Internal link suggestions.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Links\Links;

defined( 'ABSPATH' ) || exit;

/**
 * POST /links/suggest — used by the editor panel.
 */
final class LinksController extends BaseController {

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route(
			'/links/suggest',
			\WP_REST_Server::CREATABLE,
			array( $this, 'suggest' ),
			$this->perm_edit( 'link_counter' ),
			array(
				'post_id' => array( 'type' => 'integer', 'default' => 0 ),
				'content' => array( 'type' => 'string', 'default' => '' ),
				'keyword' => array( 'type' => 'string', 'default' => '' ),
			)
		);
	}

	/**
	 * Suggestions.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function suggest( \WP_REST_Request $r ) {
		$post_id = (int) $r['post_id'];
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'rankcraft-seo' ), 403 );
		}
		$content = (string) $r['content'];
		if ( '' === $content && $post_id ) {
			$post    = get_post( $post_id );
			$content = $post ? \RankCraftSEO\Analyzer\Analyzer::render_content( $post ) : '';
		}
		return rest_ensure_response( Links::suggestions( $post_id, wp_kses_post( $content ), sanitize_text_field( (string) $r['keyword'] ) ) );
	}
}
