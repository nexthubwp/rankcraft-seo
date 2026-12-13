<?php
/**
 * Post-level SEO metadata.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Metadata;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `_nxseo_*` post meta (REST-visible for the block editor).
 */
final class PostMeta {

	public const PREFIX = '_nxseo_';

	/**
	 * Field schema: key => [type, default].
	 *
	 * @return array<string,array{0:string,1:mixed}>
	 */
	public static function fields(): array {
		$fields = array(
			'title'               => array( 'string', '' ),
			'description'         => array( 'string', '' ),
			'focus_keyword'       => array( 'string', '' ),
			'canonical'           => array( 'string', '' ),
			'noindex'             => array( 'string', '' ), // '' = default, '1' = noindex, '0' = force index.
			'nofollow'            => array( 'boolean', false ),
			'noarchive'           => array( 'boolean', false ),
			'nosnippet'           => array( 'boolean', false ),
			'noimageindex'        => array( 'boolean', false ),
			'og_title'            => array( 'string', '' ),
			'og_description'      => array( 'string', '' ),
			'og_image'            => array( 'string', '' ),
			'twitter_title'       => array( 'string', '' ),
			'twitter_description' => array( 'string', '' ),
			'twitter_image'       => array( 'string', '' ),
			'schema_type'         => array( 'string', '' ),
			'schema'              => array( 'string', '' ), // JSON {type, data}: per-post rich-result schema (Schema\PostSchema).
			'breadcrumb_title'    => array( 'string', '' ),
			'sitemap_exclude'     => array( 'boolean', false ),
			'score'               => array( 'integer', 0 ),
		);
		/**
		 * Filter post meta fields (Pro adds e.g. secondary keywords).
		 *
		 * @param array $fields Fields.
		 */
		return apply_filters( 'rankcraft_seo_post_meta_fields', $fields );
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ), 20 );
		add_action( 'wp_after_insert_post', array( $this, 'update_score' ), 20, 2 );
	}

	/**
	 * Recompute the stored SEO score after a post (and its meta) is saved.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public function update_score( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		if ( ! in_array( $post->post_type, Options::public_post_types(), true ) || ! Options::get( 'post_types.' . $post->post_type . '.analysis', true ) ) {
			return;
		}
		\RankCraftSEO\Analyzer\Analyzer::analyze_post( (int) $post_id );
	}

	/**
	 * Register meta for every public post type.
	 */
	public function register_meta(): void {
		foreach ( Options::public_post_types() as $post_type ) {
			foreach ( self::fields() as $key => [ $type, $default ] ) {
				register_post_meta(
					$post_type,
					self::PREFIX . $key,
					array(
						'type'              => $type,
						'single'            => true,
						'default'           => $default,
						'show_in_rest'      => true,
						'sanitize_callback' => static fn( $value ) => self::sanitize( $key, $value ),
						'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => Capabilities::can_edit_post( (int) $post_id ),
					)
				);
			}
		}
	}

	/**
	 * Sanitize by field.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function sanitize( string $key, $value ) {
		$fields = self::fields();
		$type   = $fields[ $key ][0] ?? 'string';
		if ( 'boolean' === $type ) {
			return (bool) rest_sanitize_boolean( $value );
		}
		if ( 'integer' === $type ) {
			return max( 0, min( 100, (int) $value ) );
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		switch ( $key ) {
			case 'canonical':
			case 'og_image':
			case 'twitter_image':
				return esc_url_raw( $value );
			case 'description':
			case 'og_description':
			case 'twitter_description':
				return \RankCraftSEO\Core\Text::area( $value );
			case 'noindex':
				return in_array( $value, array( '', '0', '1' ), true ) ? $value : '';
			case 'schema_type':
				return preg_replace( '/[^A-Za-z]/', '', $value );
			case 'schema':
				return \RankCraftSEO\Schema\PostSchema::sanitize_meta( $value );
			default:
				$clean = \RankCraftSEO\Core\Text::line( $value );
				/**
				 * Sanitize a field added through `rankcraft_seo_post_meta_fields` (e.g. URLs).
				 *
				 * @param string $clean Text-sanitized value.
				 * @param string $key   Field key.
				 * @param string $value Raw value.
				 */
				return (string) apply_filters( 'rankcraft_seo_post_meta_sanitize', $clean, $key, $value );
		}
	}

	/** Field keys handled by RankCraft SEO itself (everything else comes from extensions). */
	public const CORE_KEYS = array( 'title', 'description', 'focus_keyword', 'canonical', 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex', 'og_title', 'og_description', 'og_image', 'twitter_title', 'twitter_description', 'twitter_image', 'schema_type', 'schema', 'breadcrumb_title', 'sitemap_exclude', 'score' );

	/**
	 * Get a field.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 * @return mixed
	 */
	public static function get( int $post_id, string $key ) {
		return get_post_meta( $post_id, self::PREFIX . $key, true );
	}

	/**
	 * Set a field (sanitized).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 * @param mixed  $value   Value.
	 */
	public static function set( int $post_id, string $key, $value ): void {
		$value = self::sanitize( $key, $value );
		if ( '' === $value || false === $value ) {
			delete_post_meta( $post_id, self::PREFIX . $key );
			return;
		}
		update_post_meta( $post_id, self::PREFIX . $key, $value );
	}

	/**
	 * All fields for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function all( int $post_id ): array {
		$out = array();
		foreach ( self::fields() as $key => [ $type, $default ] ) {
			$raw         = get_post_meta( $post_id, self::PREFIX . $key, true );
			$out[ $key ] = ( '' === $raw && 'string' !== $type ) ? $default : self::sanitize( $key, $raw );
		}
		return $out;
	}
}
