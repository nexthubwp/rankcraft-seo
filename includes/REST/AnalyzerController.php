<?php
/**
 * Analyzer endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Analyzer\Analyzer;
use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\Metadata\TemplateVars;
use RankCraftSEO\Security\Capabilities;
use RankCraftSEO\SEO\Context;

defined( 'ABSPATH' ) || exit;

/**
 * POST /analyze      — live editor analysis (unsaved content).
 * POST /analyze/url  — analyze a saved post/page or same-site URL.
 * GET  /analyze/recent
 */
final class AnalyzerController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route(
			'/analyze',
			\WP_REST_Server::CREATABLE,
			array( $this, 'analyze' ),
			array( $this, 'can_analyze' ),
			array(
				'post_id'     => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
				'title'       => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( \RankCraftSEO\Core\Text::class, 'line' ) ),
				'description' => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( \RankCraftSEO\Core\Text::class, 'area' ) ),
				'keyword'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( \RankCraftSEO\Core\Text::class, 'line' ) ),
				'content'     => array( 'type' => 'string', 'default' => '' ),
				'slug'        => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => static fn( $v ) => sanitize_title( (string) $v ) ),
				'post_title'  => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( \RankCraftSEO\Core\Text::class, 'line' ) ),
				'excerpt'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( \RankCraftSEO\Core\Text::class, 'area' ) ),
			)
		);
		$this->route(
			'/analyze/url',
			\WP_REST_Server::CREATABLE,
			array( $this, 'analyze_url' ),
			array( $this, 'can_manage' ),
			array(
				'url'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => static fn( $v ) => esc_url_raw( (string) $v ) ),
				'post_id' => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
				'keyword' => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => array( \RankCraftSEO\Core\Text::class, 'line' ) ),
			)
		);
		$this->route( '/analyze/recent', \WP_REST_Server::READABLE, array( $this, 'recent' ), array( $this, 'can_manage' ) );
	}

	/**
	 * Permission for live analysis.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_analyze( \WP_REST_Request $request ): bool {
		$post_id = (int) $request['post_id'];
		return $post_id ? Capabilities::can_edit_post( $post_id ) : $this->can_edit();
	}

	/**
	 * Live analysis from the editor. Templates in title/description are resolved
	 * against the post with the unsaved post title/excerpt applied.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function analyze( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id = (int) $request['post_id'];
		$post    = $post_id ? get_post( $post_id ) : null;
		$title   = (string) $request['title'];
		$desc    = (string) $request['description'];
		$content = wp_kses_post( (string) $request['content'] );

		$resolved       = self::resolve(
			$post,
			array(
				'title'       => $title,
				'description' => $desc,
				'keyword'     => (string) $request['keyword'],
				'post_title'  => (string) $request['post_title'],
				'excerpt'     => (string) $request['excerpt'],
				'content'     => $content,
				'slug'        => (string) $request['slug'],
			)
		);
		$title_resolved = $resolved['title'];
		$desc_resolved  = $resolved['description'];

		$slug   = '' !== $request['slug'] ? (string) $request['slug'] : ( $post ? $post->post_name : '' );
		$result = Analyzer::analyze(
			array(
				'title'       => $title_resolved,
				'description' => $desc_resolved,
				'keyword'     => (string) $request['keyword'],
				'content'     => $content,
				'slug'        => $slug,
				'url'         => $post ? (string) get_permalink( $post ) : '',
				'post_id'     => $post_id,
			)
		);
		$result['resolved'] = array(
			'title'       => $title_resolved,
			'description' => $desc_resolved,
			'url'         => $post ? (string) get_permalink( $post ) : home_url( '/' ),
		);
		return rest_ensure_response( $result );
	}

	/**
	 * Resolve the SEO title and meta description of a post as search engines will see them, with unsaved editor
	 * values applied (templates and %%variables%% included). Shared by the live analysis and the editor preview.
	 *
	 * @param \WP_Post|null $post  Post, or null for no post context.
	 * @param array         $edits title, description, keyword, post_title, excerpt, content, slug (all optional).
	 * @return array{title:string,description:string}
	 */
	public static function resolve( ?\WP_Post $post, array $edits ): array {
		$title = (string) ( $edits['title'] ?? '' );
		$desc  = (string) ( $edits['description'] ?? '' );
		if ( ! $post ) {
			return array(
				'title'       => TemplateVars::replace( $title ),
				'description' => TemplateVars::replace( $desc ),
			);
		}
		$clone = clone $post;
		if ( '' !== (string) ( $edits['post_title'] ?? '' ) ) {
			$clone->post_title = (string) $edits['post_title'];
		}
		if ( array_key_exists( 'excerpt', $edits ) ) {
			$clone->post_excerpt = (string) $edits['excerpt'];
		}
		if ( array_key_exists( 'content', $edits ) ) {
			$clone->post_content = (string) $edits['content'];
		}
		if ( '' !== (string) ( $edits['slug'] ?? '' ) ) {
			$clone->post_name = (string) $edits['slug'];
		}
		$pt             = (array) Options::get( 'post_types.' . $clone->post_type, array() );
		$vars           = array( 'post' => $clone );
		$title_resolved = TemplateVars::replace( '' !== $title ? $title : (string) ( $pt['title'] ?? '%%title%% %%sep%% %%sitename%%' ), $vars );
		// Focus keyword var resolves from the request, not saved meta.
		$title_resolved = str_replace( '%%focus_keyword%%', (string) ( $edits['keyword'] ?? '' ), $title_resolved );
		$desc_resolved  = TemplateVars::replace( '' !== $desc ? $desc : (string) ( $pt['description'] ?? '%%excerpt%%' ), $vars );
		$desc_resolved  = str_replace( '%%focus_keyword%%', (string) ( $edits['keyword'] ?? '' ), $desc_resolved );
		return array(
			'title'       => $title_resolved,
			'description' => $desc_resolved,
		);
	}

	/**
	 * Analyze a URL or post.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function analyze_url( \WP_REST_Request $request ) {
		$post_id = (int) $request['post_id'];
		$url     = (string) $request['url'];
		if ( ! $post_id && '' !== $url ) {
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( ! $host || strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				return $this->error( 'external_url', __( 'Only URLs on this website can be analyzed.', 'rankcraft-seo' ) );
			}
			$post_id = url_to_postid( $url );
			if ( ! $post_id && untrailingslashit( $url ) === untrailingslashit( home_url() ) && 'page' === get_option( 'show_on_front' ) ) {
				$post_id = (int) get_option( 'page_on_front' );
			}
		}

		if ( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				return $this->error( 'not_found', __( 'Content not found.', 'rankcraft-seo' ), 404 );
			}
			$keyword = '' !== $request['keyword'] ? (string) $request['keyword'] : (string) PostMeta::get( $post_id, 'focus_keyword' );
			$ctx     = Context::for_post( $post_id );
			$result  = Analyzer::analyze(
				array(
					'title'       => $ctx['title'],
					'description' => $ctx['description'],
					'keyword'     => $keyword,
					'content'     => Analyzer::render_content( $post ),
					'url'         => (string) get_permalink( $post ),
					'slug'        => $post->post_name,
					'post_id'     => $post_id,
				)
			);
			if ( '' === $request['keyword'] ) {
				update_post_meta( $post_id, PostMeta::PREFIX . 'score', $result['score'] );
			}
			$result['target'] = array(
				'type'    => 'post',
				'id'      => $post_id,
				'title'   => get_the_title( $post ),
				'url'     => (string) get_permalink( $post ),
				'edit'    => (string) get_edit_post_link( $post_id, 'raw' ),
				'keyword' => $keyword,
				'seo_title' => $ctx['title'],
				'seo_description' => $ctx['description'],
			);
		} else {
			// Same-site non-post URL (archive etc.): fetch rendered HTML.
			$response = wp_safe_remote_get( $url, array( 'timeout' => 15, 'redirection' => 3, 'user-agent' => 'RankCraft SEO Analyzer; ' . home_url() ) );
			if ( is_wp_error( $response ) ) {
				return $this->error( 'fetch_failed', $response->get_error_message(), 502 );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 400 ) {
				/* translators: %d: HTTP status */
				return $this->error( 'fetch_failed', sprintf( __( 'The page returned HTTP %d.', 'rankcraft-seo' ), $code ), 502 );
			}
			$result           = Analyzer::analyze_html( (string) wp_remote_retrieve_body( $response ), $url, (string) $request['keyword'] );
			$result['target'] = array( 'type' => 'url', 'url' => $url, 'title' => $url, 'keyword' => (string) $request['keyword'] );
		}

		$result['analyzed_at'] = gmdate( 'c' );
		$recent = (array) get_option( 'nexpress_seo_recent_analyses', array() );
		array_unshift(
			$recent,
			array(
				'title' => $result['target']['title'],
				'url'   => $result['target']['url'],
				'id'    => $result['target']['id'] ?? 0,
				'score' => $result['score'],
				'date'  => time(),
			)
		);
		update_option( 'nexpress_seo_recent_analyses', array_slice( $recent, 0, 10 ), false );
		ActivityLog::add( 'analysis', sprintf( /* translators: 1: title, 2: score */ __( 'Analyzed "%1$s" — score %2$d', 'rankcraft-seo' ), wp_strip_all_tags( (string) $result['target']['title'] ), $result['score'] ) );
		return rest_ensure_response( $result );
	}

	/**
	 * Recent analyses.
	 */
	public function recent(): \WP_REST_Response {
		return rest_ensure_response( array_values( (array) get_option( 'nexpress_seo_recent_analyses', array() ) ) );
	}
}
