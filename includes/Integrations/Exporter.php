<?php
/**
 * Export / import RankCraft SEO data as JSON.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Integrations;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\Metadata\TermMeta;

defined( 'ABSPATH' ) || exit;

/**
 * JSON backup format v1:
 * { format: "rankcraft-seo", version: 1, site, exported_at, settings?, posts?: [{id, type, slug, meta}], terms?: [{id, taxonomy, slug, meta}] }
 */
final class Exporter {

	/**
	 * Build export.
	 *
	 * @param bool $settings Include settings.
	 * @param bool $meta     Include post/term meta.
	 */
	public static function export( bool $settings, bool $meta ): array {
		global $wpdb;
		$data = array(
			'format'      => 'rankcraft-seo',
			'version'     => 1,
			'plugin'      => RANKCRAFT_SEO_VERSION,
			'site'        => home_url( '/' ),
			'exported_at' => gmdate( 'c' ),
		);
		if ( $settings ) {
			$data['settings'] = get_option( Options::OPTION, array() );
		}
		if ( $meta ) {
			$like = $wpdb->esc_like( PostMeta::PREFIX ) . '%';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key, m.meta_value, p.post_type, p.post_name FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key LIKE %s AND m.meta_key <> %s", $like, PostMeta::PREFIX . 'score' ) );
			$posts = array();
			foreach ( (array) $rows as $r ) {
				$id = (int) $r->post_id;
				if ( ! isset( $posts[ $id ] ) ) {
					$posts[ $id ] = array( 'id' => $id, 'type' => $r->post_type, 'slug' => $r->post_name, 'meta' => array() );
				}
				$posts[ $id ]['meta'][ substr( $r->meta_key, strlen( PostMeta::PREFIX ) ) ] = maybe_unserialize( $r->meta_value );
			}
			$data['posts'] = array_values( $posts );

			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT m.term_id, m.meta_key, m.meta_value, t.slug, tt.taxonomy FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->terms} t ON t.term_id = m.term_id INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE m.meta_key LIKE %s", $like ) );
			// phpcs:enable
			$terms = array();
			foreach ( (array) $rows as $r ) {
				$id = (int) $r->term_id;
				if ( ! isset( $terms[ $id ] ) ) {
					$terms[ $id ] = array( 'id' => $id, 'taxonomy' => $r->taxonomy, 'slug' => $r->slug, 'meta' => array() );
				}
				$terms[ $id ]['meta'][ substr( $r->meta_key, strlen( PostMeta::PREFIX ) ) ] = maybe_unserialize( $r->meta_value );
			}
			$data['terms'] = array_values( $terms );
		}
		ActivityLog::add( 'export', __( 'SEO data exported', 'rankcraft-seo' ) );
		return $data;
	}

	/**
	 * Restore from a decoded export. Matches objects by ID+slug, falling back to slug+type.
	 *
	 * @param array $data Decoded JSON.
	 * @return array|\WP_Error
	 */
	public static function import( array $data ) {
		if ( ( $data['format'] ?? '' ) !== 'rankcraft-seo' || (int) ( $data['version'] ?? 0 ) !== 1 ) {
			return new \WP_Error( 'nexpress_seo_bad_file', __( 'This is not a RankCraft SEO export file.', 'rankcraft-seo' ), array( 'status' => 400 ) );
		}
		$fields  = array_keys( PostMeta::fields() );
		$result  = array( 'settings' => false, 'posts' => 0, 'terms' => 0, 'unmatched' => 0 );

		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			Options::update( $data['settings'] );
			$result['settings'] = true;
		}
		foreach ( (array) ( $data['posts'] ?? array() ) as $p ) {
			if ( ! is_array( $p ) || empty( $p['meta'] ) || ! is_array( $p['meta'] ) ) {
				continue;
			}
			$post = get_post( (int) ( $p['id'] ?? 0 ) );
			if ( ! $post || $post->post_name !== (string) ( $p['slug'] ?? '' ) ) {
				$post = get_page_by_path( sanitize_title( (string) ( $p['slug'] ?? '' ) ), OBJECT, sanitize_key( (string) ( $p['type'] ?? 'post' ) ) );
			}
			if ( ! $post ) {
				++$result['unmatched'];
				continue;
			}
			foreach ( $p['meta'] as $key => $value ) {
				if ( in_array( $key, $fields, true ) && 'score' !== $key ) {
					PostMeta::set( $post->ID, $key, $value );
				}
			}
			++$result['posts'];
		}
		foreach ( (array) ( $data['terms'] ?? array() ) as $t ) {
			if ( ! is_array( $t ) || empty( $t['meta'] ) || ! is_array( $t['meta'] ) ) {
				continue;
			}
			$taxonomy = sanitize_key( (string) ( $t['taxonomy'] ?? '' ) );
			$term     = get_term( (int) ( $t['id'] ?? 0 ), $taxonomy );
			if ( ! $term instanceof \WP_Term || $term->slug !== (string) ( $t['slug'] ?? '' ) ) {
				$term = get_term_by( 'slug', sanitize_title( (string) ( $t['slug'] ?? '' ) ), $taxonomy );
			}
			if ( ! $term instanceof \WP_Term ) {
				++$result['unmatched'];
				continue;
			}
			foreach ( $t['meta'] as $key => $value ) {
				if ( in_array( $key, TermMeta::keys(), true ) ) {
					TermMeta::set( $term->term_id, $key, $value );
				}
			}
			++$result['terms'];
		}
		ActivityLog::add( 'import', __( 'RankCraft SEO backup restored', 'rankcraft-seo' ), $result );
		return $result;
	}
}
