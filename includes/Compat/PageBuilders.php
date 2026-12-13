<?php
/**
 * Elementor, Divi and ACF compatibility.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Compat;

use RankCraftSEO\Core\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * Page builders keep the real content outside `post_content` (Elementor) or
 * in shortcodes (Divi), and ACF stores text in custom fields. This feeds that
 * content to the SEO analysis, link counter and suggestions so scores reflect
 * what visitors see.
 */
final class PageBuilders {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'rankcraft_seo_analysis_content', array( $this, 'content' ), 10, 2 );
	}

	/**
	 * Builder/ACF content for a post.
	 *
	 * @param string   $content Content.
	 * @param \WP_Post $post    Post.
	 */
	public function content( $content, $post ): string {
		$content = (string) $content;
		if ( ! Modules::enabled( 'page_builders' ) || ! $post instanceof \WP_Post ) {
			return $content;
		}
		// Elementor: render the saved builder document.
		if ( self::is_elementor( $post->ID ) ) {
			$html = self::elementor_html( $post->ID );
			if ( '' !== $html ) {
				$content = $html;
			}
		}
		// Divi (and other shortcode builders): expand shortcodes.
		if ( self::is_divi( $post ) ) {
			$content = do_shortcode( $content );
		}
		// ACF: append text from text, textarea and WYSIWYG fields.
		if ( function_exists( 'get_field_objects' ) ) {
			$extra = array();
			foreach ( (array) get_field_objects( $post->ID ) as $field ) {
				if ( in_array( $field['type'] ?? '', array( 'text', 'textarea', 'wysiwyg' ), true ) && is_string( $field['value'] ?? null ) && '' !== trim( $field['value'] ) ) {
					$extra[] = 'wysiwyg' === $field['type'] ? $field['value'] : '<p>' . esc_html( $field['value'] ) . '</p>';
				}
			}
			if ( $extra ) {
				$content .= "\n" . implode( "\n", $extra );
			}
		}
		return $content;
	}

	/**
	 * Whether a post is built with Elementor.
	 *
	 * @param int $post_id Post.
	 */
	public static function is_elementor( int $post_id ): bool {
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Whether a post uses Divi's builder.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function is_divi( \WP_Post $post ): bool {
		return 'on' === get_post_meta( $post->ID, '_et_pb_use_builder', true ) || false !== strpos( $post->post_content, '[et_pb_section' );
	}

	/**
	 * Elementor document HTML (when Elementor is active), otherwise text from its data.
	 *
	 * @param int $post_id Post.
	 */
	private static function elementor_html( int $post_id ): string {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->frontend ) ) {
			return (string) \Elementor\Plugin::$instance->frontend->get_builder_content( $post_id, false );
		}
		$data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
		if ( ! is_array( $data ) ) {
			return '';
		}
		$out  = array();
		$walk = static function ( array $els ) use ( &$walk, &$out ): void {
			foreach ( $els as $el ) {
				$s = (array) ( $el['settings'] ?? array() );
				if ( 'heading' === ( $el['widgetType'] ?? '' ) && ! empty( $s['title'] ) ) {
					$tag   = in_array( $s['header_size'] ?? 'h2', array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $s['header_size'] : 'h2';
					$out[] = '<' . $tag . '>' . esc_html( wp_strip_all_tags( (string) $s['title'] ) ) . '</' . $tag . '>';
				} elseif ( ! empty( $s['editor'] ) ) {
					$out[] = wp_kses_post( (string) $s['editor'] );
				} elseif ( 'image' === ( $el['widgetType'] ?? '' ) && ! empty( $s['image']['url'] ) ) {
					$out[] = '<img src="' . esc_url( (string) $s['image']['url'] ) . '" alt="' . esc_attr( (string) ( $s['image']['alt'] ?? '' ) ) . '">';
				}
				if ( ! empty( $el['elements'] ) ) {
					$walk( (array) $el['elements'] );
				}
			}
		};
		$walk( $data );
		return implode( "\n", $out );
	}
}
