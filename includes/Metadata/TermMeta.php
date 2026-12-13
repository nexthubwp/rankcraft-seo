<?php
/**
 * Term-level SEO metadata.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Metadata;

use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Category, tag and custom taxonomy SEO fields.
 */
final class TermMeta {

	/**
	 * Fields used on terms.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array( 'title', 'description', 'focus_keyword', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_description', 'og_image', 'breadcrumb_title', 'sitemap_exclude' );
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ), 20 );
	}

	/**
	 * Register term meta.
	 */
	public function register_meta(): void {
		$fields = PostMeta::fields();
		foreach ( Options::public_taxonomies() as $taxonomy ) {
			foreach ( self::keys() as $key ) {
				[ $type, $default ] = $fields[ $key ];
				register_term_meta(
					$taxonomy,
					PostMeta::PREFIX . $key,
					array(
						'type'              => $type,
						'single'            => true,
						'default'           => $default,
						'show_in_rest'      => false,
						'sanitize_callback' => static fn( $value ) => PostMeta::sanitize( $key, $value ),
						'auth_callback'     => static fn( $allowed, $meta_key, $term_id ) => current_user_can( 'edit_term', (int) $term_id ),
					)
				);
			}
		}
	}

	/**
	 * Get a field.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $key     Key.
	 * @return mixed
	 */
	public static function get( int $term_id, string $key ) {
		return get_term_meta( $term_id, PostMeta::PREFIX . $key, true );
	}

	/**
	 * Set a field.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $key     Key.
	 * @param mixed  $value   Value.
	 */
	public static function set( int $term_id, string $key, $value ): void {
		$value = PostMeta::sanitize( $key, $value );
		if ( '' === $value || false === $value ) {
			delete_term_meta( $term_id, PostMeta::PREFIX . $key );
			return;
		}
		update_term_meta( $term_id, PostMeta::PREFIX . $key, $value );
	}
}
