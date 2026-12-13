<?php
/**
 * Content SEO list, quick edit and bulk actions.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Analyzer\Analyzer;
use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * GET  /content
 * POST /content/(?P<id>\d+)  — quick edit one item.
 * POST /content/bulk         — noindex/index/nofollow/follow/sitemap_exclude/sitemap_include/analyze.
 */
final class ContentController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route(
			'/content',
			\WP_REST_Server::READABLE,
			array( $this, 'index' ),
			array( $this, 'can_edit' ),
			$this->paging_args() + array(
				'post_type' => array( 'type' => 'string', 'default' => 'any', 'sanitize_callback' => 'sanitize_key' ),
				// Core filters plus any added through `rankcraft_seo_content_filters` (RankCraft SEO Pro).
				'status'    => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key', 'validate_callback' => array( self::class, 'valid_status' ) ),
				'orderby'   => array( 'type' => 'string', 'default' => 'date', 'enum' => array( 'date', 'title', 'score', 'modified' ) ),
				'order'     => array( 'type' => 'string', 'default' => 'desc', 'enum' => array( 'asc', 'desc' ) ),
			)
		);
		$this->route(
			'/content/(?P<id>\d+)',
			\WP_REST_Server::CREATABLE,
			array( $this, 'update' ),
			array( $this, 'can_edit_item' ),
			array(
				'id'   => array( 'type' => 'integer', 'required' => true ),
				'meta' => array( 'type' => 'object', 'required' => true ),
			)
		);
		$this->route(
			'/content/bulk',
			\WP_REST_Server::CREATABLE,
			array( $this, 'bulk' ),
			array( $this, 'can_edit' ),
			array(
				'ids'    => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'required' => true ),
				'action' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'noindex', 'index', 'default_index', 'nofollow', 'follow', 'sitemap_exclude', 'sitemap_include', 'analyze' ) ),
			)
		);
	}

	/**
	 * Permission for one item.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_edit_item( \WP_REST_Request $request ): bool {
		return Capabilities::can_edit_post( (int) $request['id'] );
	}

	/**
	 * List.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$types = Options::public_post_types();
		$pt    = (string) $request['post_type'];
		$args  = array(
			'post_type'      => in_array( $pt, $types, true ) ? $pt : $types,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => (int) $request['per_page'],
			'paged'          => (int) $request['page'],
			's'              => (string) $request['search'],
			'order'          => strtoupper( (string) $request['order'] ),
			'orderby'        => 'score' === $request['orderby'] ? 'meta_value_num' : (string) $request['orderby'],
		);
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			$args['author'] = get_current_user_id();
		}
		$meta_query = array();
		$score_key  = PostMeta::PREFIX . 'score';
		switch ( $request['status'] ) {
			case 'good':
				$meta_query[] = array( 'key' => $score_key, 'value' => 80, 'compare' => '>=', 'type' => 'NUMERIC' );
				break;
			case 'ok':
				$meta_query[] = array( 'key' => $score_key, 'value' => array( 50, 79 ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' );
				break;
			case 'poor':
				$meta_query[] = array( 'key' => $score_key, 'value' => array( 1, 49 ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' );
				break;
			case 'unscored':
				$meta_query[] = array(
					'relation' => 'OR',
					array( 'key' => $score_key, 'compare' => 'NOT EXISTS' ),
					array( 'key' => $score_key, 'value' => 0, 'type' => 'NUMERIC' ),
				);
				break;
			case 'no_keyword':
				$meta_query[] = array( 'key' => PostMeta::PREFIX . 'focus_keyword', 'compare' => 'NOT EXISTS' );
				break;
			case 'no_description':
				$meta_query[] = array( 'key' => PostMeta::PREFIX . 'description', 'compare' => 'NOT EXISTS' );
				break;
			case 'noindex':
				$meta_query[] = array( 'key' => PostMeta::PREFIX . 'noindex', 'value' => '1' );
				break;
			default:
				if ( '' !== (string) $request['status'] ) {
					/**
					 * Query args for a filter added through `rankcraft_seo_content_filters`.
					 *
					 * @param array  $args   WP_Query args.
					 * @param string $status Filter id.
					 */
					$args = (array) apply_filters( 'rankcraft_seo_content_query_args', $args, (string) $request['status'] );
				}
		}
		if ( 'score' === $request['orderby'] ) {
			$args['meta_key'] = $score_key; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		if ( $meta_query ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		$q    = new \WP_Query( $args );
		$rows = array();
		foreach ( $q->posts as $post ) {
			$meta   = PostMeta::all( $post->ID );
			$pt_obj = get_post_type_object( $post->post_type );
			$rows[] = array(
				'id'          => $post->ID,
				'title'       => wp_strip_all_tags( get_the_title( $post ) ),
				'type'        => $post->post_type,
				'type_label'  => $pt_obj ? $pt_obj->labels->singular_name : $post->post_type,
				'status'      => $post->post_status,
				'date'        => get_post_time( 'c', true, $post ),
				'url'         => (string) get_permalink( $post ),
				'edit'        => (string) get_edit_post_link( $post->ID, 'raw' ),
				'score'       => (int) $meta['score'],
				'keyword'     => (string) $meta['focus_keyword'],
				'seo_title'   => (string) $meta['title'],
				'description' => (string) $meta['description'],
				'noindex'     => (string) $meta['noindex'],
				'nofollow'    => (bool) $meta['nofollow'],
				'sitemap_exclude' => (bool) $meta['sitemap_exclude'],
				'can_edit'    => Capabilities::can_edit_post( $post->ID ),
			);
		}
		if ( \RankCraftSEO\Core\Modules::enabled( 'link_counter' ) && $rows ) {
			$counts = \RankCraftSEO\Links\Links::counts( wp_list_pluck( $rows, 'id' ) );
			foreach ( $rows as &$row ) {
				$row['links'] = $counts[ $row['id'] ] ?? null;
			}
			unset( $row );
		}
		/**
		 * Rows of the Content SEO list (RankCraft SEO Pro adds search performance).
		 *
		 * @param array $rows Rows.
		 */
		$rows     = (array) apply_filters( 'rankcraft_seo_content_rows', $rows );
		$response = rest_ensure_response(
			array(
				'items'      => $rows,
				'total'      => (int) $q->found_posts,
				'pages'      => (int) $q->max_num_pages,
				'post_types' => array_map(
					static fn( $t ) => array( 'value' => $t, 'label' => get_post_type_object( $t )->labels->name ),
					$types
				),
			)
		);
		return $response;
	}

	/**
	 * Quick edit (single item). Allowed keys: title, description, focus_keyword, noindex, nofollow, canonical.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post ) {
			return $this->error( 'not_found', __( 'Content not found.', 'rankcraft-seo' ), 404 );
		}
		$allowed = array( 'title', 'description', 'focus_keyword', 'noindex', 'nofollow', 'canonical', 'sitemap_exclude' );
		foreach ( (array) $request['meta'] as $key => $value ) {
			if ( in_array( $key, $allowed, true ) ) {
				PostMeta::set( $id, $key, $value );
			}
		}
		$analysis = Analyzer::analyze_post( $id );
		return rest_ensure_response(
			array(
				'id'    => $id,
				'meta'  => PostMeta::all( $id ),
				'score' => $analysis ? $analysis['score'] : 0,
			)
		);
	}

	/**
	 * Bulk action.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function bulk( \WP_REST_Request $request ): \WP_REST_Response {
		$ids    = array_slice( array_map( 'absint', (array) $request['ids'] ), 0, 100 );
		$action = (string) $request['action'];
		$done   = array();
		foreach ( $ids as $id ) {
			if ( ! Capabilities::can_edit_post( $id ) ) {
				continue;
			}
			switch ( $action ) {
				case 'noindex':
					PostMeta::set( $id, 'noindex', '1' );
					break;
				case 'index':
					PostMeta::set( $id, 'noindex', '0' );
					break;
				case 'default_index':
					PostMeta::set( $id, 'noindex', '' );
					break;
				case 'nofollow':
					PostMeta::set( $id, 'nofollow', true );
					break;
				case 'follow':
					PostMeta::set( $id, 'nofollow', false );
					break;
				case 'sitemap_exclude':
					PostMeta::set( $id, 'sitemap_exclude', true );
					break;
				case 'sitemap_include':
					PostMeta::set( $id, 'sitemap_exclude', false );
					break;
				case 'analyze':
					Analyzer::analyze_post( $id );
					break;
			}
			$done[] = $id;
		}
		if ( 'analyze' !== $action ) {
			\RankCraftSEO\Sitemap\Sitemap::invalidate();
		}
		/* translators: 1: action, 2: count */
		ActivityLog::add( 'bulk', sprintf( __( 'Bulk action "%1$s" applied to %2$d items', 'rankcraft-seo' ), $action, count( $done ) ) );
		return rest_ensure_response( array( 'updated' => $done ) );
	}

	/**
	 * Extra list filters: id => label.
	 *
	 * @return array<string,string>
	 */
	public static function extra_filters(): array {
		/**
		 * Add filters to the Content SEO list (id => label). Handle them with `rankcraft_seo_content_query_args`.
		 *
		 * @param array<string,string> $filters Filters.
		 */
		return array_map( 'strval', (array) apply_filters( 'rankcraft_seo_content_filters', array() ) );
	}

	/**
	 * Validate the status filter.
	 *
	 * @param mixed $value Value.
	 */
	public static function valid_status( $value ): bool {
		$value = sanitize_key( (string) $value );
		return in_array( $value, array( '', 'good', 'ok', 'poor', 'unscored', 'no_keyword', 'no_description', 'noindex' ), true ) || array_key_exists( $value, self::extra_filters() );
	}
}
