<?php
/**
 * Block editor helpers for the "Edit SEO Details" dialog.
 *
 * Saving is done by the editor through the core REST API (/wp/v2/{type}/{id}: `slug` and the registered `_nxseo_*`
 * meta), so WordPress' own validation, hooks and capability checks apply. These two read-only routes only answer what
 * core does not: whether a slug is free, and how the title/description templates resolve with unsaved values.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Core\Text;
use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * GET  /editor/slug     — sanitize a slug and check it is free (same rules as WordPress on publish).
 * POST /editor/preview  — resolved SEO title and description for the live search preview.
 */
final class EditorController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route(
			'/editor/slug',
			\WP_REST_Server::READABLE,
			array( $this, 'slug' ),
			array( $this, 'can_edit_target' ),
			array(
				'post_id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
				'slug'    => array( 'type' => 'string', 'required' => true ),
			)
		);
		$this->route(
			'/editor/preview',
			\WP_REST_Server::CREATABLE,
			array( $this, 'preview' ),
			array( $this, 'can_edit_target' ),
			array(
				'post_id'     => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
				'title'       => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( Text::class, 'line' ) ),
				'description' => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( Text::class, 'area' ) ),
				'keyword'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( Text::class, 'line' ) ),
				'post_title'  => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( Text::class, 'line' ) ),
				'excerpt'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( Text::class, 'area' ) ),
				'content'     => array( 'type' => 'string', 'default' => '' ),
			)
		);
	}

	/**
	 * Only for a post the current user may edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_edit_target( \WP_REST_Request $request ): bool {
		$post_id = (int) $request['post_id'];
		return $post_id > 0 && get_post( $post_id ) instanceof \WP_Post && Capabilities::can_edit_post( $post_id );
	}

	/**
	 * Sanitize and check a slug.
	 *
	 * WordPress only makes slugs unique when a post is published (drafts may share one and get "-2" at publish), so the
	 * check is done as if the post were published: the editor can warn before WordPress silently renames it.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function slug( \WP_REST_Request $request ): \WP_REST_Response {
		$post  = get_post( (int) $request['post_id'] );
		$clean = sanitize_title( (string) $request['slug'] );
		$out   = array(
			'slug'      => $clean,
			'available' => false,
			'suggested' => '',
			'reason'    => '',
			'conflict'  => null,
		);
		if ( '' === $clean ) {
			$out['reason'] = 'empty';
			return rest_ensure_response( $out );
		}
		if ( strlen( rawurldecode( $clean ) ) > 200 ) {
			$out['reason'] = 'length';
			return rest_ensure_response( $out );
		}
		$unique = wp_unique_post_slug( $clean, $post->ID, 'publish', $post->post_type, (int) $post->post_parent );
		if ( $unique === $clean ) {
			$out['available'] = true;
			return rest_ensure_response( $out );
		}
		$out['suggested'] = $unique;
		$out['reason']    = 'reserved';

		global $wpdb;
		$other = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Same lookup as wp_unique_post_slug(), to name the conflicting post.
			$wpdb->prepare(
				"SELECT ID, post_type FROM {$wpdb->posts} WHERE post_name = %s AND ID <> %d AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ( post_type = %s OR post_type = 'attachment' ) ORDER BY ( post_type = %s ) DESC LIMIT 1",
				$clean,
				$post->ID,
				$post->post_type,
				$post->post_type
			)
		);
		if ( $other ) {
			$out['reason'] = 'taken';
			// Name the other post only to someone who may edit it.
			if ( current_user_can( 'edit_post', (int) $other->ID ) ) {
				$obj             = get_post_type_object( $other->post_type );
				$out['conflict'] = array(
					'id'    => (int) $other->ID,
					'title' => wp_strip_all_tags( get_the_title( (int) $other->ID ) ),
					'type'  => $obj ? (string) $obj->labels->singular_name : (string) $other->post_type,
				);
			}
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Resolved SEO title and description with unsaved editor values.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function preview( \WP_REST_Request $request ): \WP_REST_Response {
		$resolved = AnalyzerController::resolve(
			get_post( (int) $request['post_id'] ),
			array(
				'title'       => (string) $request['title'],
				'description' => (string) $request['description'],
				'keyword'     => (string) $request['keyword'],
				'post_title'  => (string) $request['post_title'],
				'excerpt'     => (string) $request['excerpt'],
				'content'     => wp_kses_post( (string) $request['content'] ),
			)
		);
		return rest_ensure_response( $resolved );
	}
}
