<?php
/**
 * Per-post schema type (Free): one rich-result schema per post.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Schema;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Metadata\TemplateVars;

defined( 'ABSPATH' ) || exit;

/**
 * Stores `{type, data}` in `_nxseo_schema` (JSON, registered by PostMeta) and adds the node to the
 * graph. Incomplete schemas (missing required fields) are never printed.
 */
final class PostSchema {

	public const META = '_nxseo_schema';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'rankcraft_seo_schema_graph', array( $this, 'graph' ), 15, 2 );
	}

	/**
	 * Sanitize stored JSON: unknown or unavailable types are dropped.
	 *
	 * @param mixed $value Raw.
	 */
	public static function sanitize_meta( $value ): string {
		$d = is_string( $value ) ? json_decode( $value, true ) : $value;
		if ( ! is_array( $d ) || empty( $d['type'] ) || ! isset( Types::available()[ (string) $d['type'] ] ) ) {
			return '';
		}
		$clean = Types::clean( (string) $d['type'], (array) ( $d['data'] ?? array() ) );
		if ( is_wp_error( $clean ) ) {
			return '';
		}
		return (string) wp_json_encode( array( 'type' => (string) $d['type'], 'data' => $clean ) );
	}

	/**
	 * Read a post's schema.
	 *
	 * @param int $post_id Post.
	 * @return array{type:string,data:array}|null
	 */
	public static function get( int $post_id ): ?array {
		$d = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );
		if ( ! is_array( $d ) || empty( $d['type'] ) ) {
			return null;
		}
		return array(
			'type' => (string) $d['type'],
			'data' => (array) ( $d['data'] ?? array() ),
		);
	}

	/**
	 * Replace %%variables%% in string values.
	 *
	 * @param mixed    $v    Value.
	 * @param \WP_Post $post Post.
	 * @return mixed
	 */
	public static function resolve( $v, \WP_Post $post ) {
		if ( is_array( $v ) ) {
			return array_map( static fn( $x ) => self::resolve( $x, $post ), $v );
		}
		if ( ! is_string( $v ) || false === strpos( $v, '%%' ) ) {
			return $v;
		}
		$thumb = get_the_post_thumbnail_url( $post, 'full' );
		$v     = strtr(
			$v,
			array(
				'%%featured_image%%' => $thumb ? $thumb : '',
				'%%url%%'            => (string) get_permalink( $post ),
				'%%date%%'           => get_post_time( 'Y-m-d', true, $post ),
				'%%datetime%%'       => get_post_time( 'c', true, $post ),
			)
		);
		return TemplateVars::replace( $v, array( 'post' => $post ) );
	}

	/**
	 * Build the node for a post, or report missing fields.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $url     Canonical URL.
	 * @param string   $org_id  Organization/Person @id.
	 * @return array{node:?array,missing:string[],type:string}
	 */
	public static function node_for( \WP_Post $post, string $url, string $org_id = '' ): array {
		$s = self::get( $post->ID );
		if ( ! $s || ! isset( Types::available()[ $s['type'] ] ) ) {
			return array( 'node' => null, 'missing' => array(), 'type' => '' );
		}
		$data    = self::resolve( $s['data'], $post );
		$missing = Types::missing( $s['type'], $data );
		if ( $missing ) {
			return array( 'node' => null, 'missing' => $missing, 'type' => $s['type'] );
		}
		$node                     = Types::build( $s['type'], $data, array( 'url' => $url, 'page_id' => $url . '#webpage', 'org_id' => $org_id, 'author' => (string) get_the_author_meta( 'display_name', (int) $post->post_author ) ) );
		$node['@id']              = $url . '#schema-' . strtolower( $s['type'] );
		$node['mainEntityOfPage'] = array( '@id' => $url . '#webpage' );
		return array( 'node' => $node, 'missing' => array(), 'type' => $s['type'] );
	}

	/**
	 * Add the per-post node to the graph.
	 *
	 * @param array $graph Graph.
	 * @param array $ctx   Context.
	 */
	public function graph( $graph, $ctx ): array {
		$graph = (array) $graph;
		$post  = $ctx['object'] ?? null;
		if ( ! Modules::enabled( 'schema' ) || ! $post instanceof \WP_Post ) {
			return $graph;
		}
		$url = ( $ctx['canonical'] ?? '' ) ?: (string) get_permalink( $post );
		$org = '';
		foreach ( $graph as $n ) {
			$id = (string) ( $n['@id'] ?? '' );
			if ( str_ends_with( $id, '#organization' ) || str_ends_with( $id, '#person' ) ) {
				$org = $id;
			}
		}
		$r = self::node_for( $post, $url, $org );
		if ( ! $r['node'] ) {
			return $graph;
		}
		// The rich-result entity replaces the generic Article node (VideoObject can sit next to it).
		if ( 'VideoObject' !== $r['type'] ) {
			$graph = array_values( array_filter( $graph, static fn( $n ) => ( $n['@id'] ?? '' ) !== $url . '#article' ) );
		}
		// Avoid two Product nodes when WooCommerce already describes this product.
		foreach ( $graph as $n ) {
			if ( ( $n['@type'] ?? '' ) === $r['type'] && ( $n['@id'] ?? '' ) === $url . '#product' ) {
				return $graph;
			}
		}
		$graph[] = $r['node'];
		return $graph;
	}
}
