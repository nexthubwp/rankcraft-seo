<?php
/**
 * Basic Image SEO: reports and automatic ALT fallback.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\SEO;

use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Image SEO (Free).
 */
final class ImageSEO {

	/**
	 * Hooks.
	 */
	public function register(): void {
		if ( Options::get( 'images.auto_alt' ) ) {
			add_filter( 'wp_get_attachment_image_attributes', array( $this, 'attachment_attributes' ), 20, 2 );
			add_filter( 'wp_content_img_tag', array( $this, 'content_img' ), 20, 3 );
		}
		if ( Options::get( 'images.auto_title' ) ) {
			add_action( 'add_attachment', array( $this, 'title_from_filename' ) );
		}
	}

	/**
	 * Fill an empty alt for wp_get_attachment_image().
	 *
	 * @param array    $attr       Attributes.
	 * @param \WP_Post $attachment Attachment.
	 */
	public function attachment_attributes( $attr, $attachment ): array {
		if ( empty( $attr['alt'] ) && $attachment instanceof \WP_Post ) {
			$attr['alt'] = self::alt_for( $attachment->ID );
		}
		return (array) $attr;
	}

	/**
	 * Fill missing/empty alt on images in post content.
	 *
	 * @param string $tag           Img tag.
	 * @param string $context       Context.
	 * @param int    $attachment_id Attachment ID.
	 */
	public function content_img( $tag, $context, $attachment_id ): string {
		$tag = (string) $tag;
		if ( preg_match( '/\salt=(["\'])(.+?)\1/i', $tag ) ) {
			return $tag; // Non-empty alt present.
		}
		$alt = $attachment_id ? self::alt_for( (int) $attachment_id ) : '';
		if ( '' === $alt ) {
			$post = get_post();
			$alt  = $post ? wp_strip_all_tags( get_the_title( $post ) ) : '';
		}
		if ( '' === $alt ) {
			return $tag;
		}
		$tag = preg_replace( '/\salt=(["\'])\1/i', '', $tag );
		return preg_replace( '/^<img/i', '<img alt="' . esc_attr( $alt ) . '"', $tag, 1 );
	}

	/**
	 * Computed alt from the template.
	 *
	 * @param int $attachment_id Attachment.
	 */
	public static function alt_for( int $attachment_id ): string {
		$alt = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		if ( '' !== trim( $alt ) ) {
			return $alt;
		}
		$tpl      = (string) Options::get( 'images.alt_template', '%%filename%%' );
		$file     = (string) get_attached_file( $attachment_id );
		$filename = self::humanize( pathinfo( $file, PATHINFO_FILENAME ) );
		$parent   = (int) wp_get_post_parent_id( $attachment_id );
		$replace  = array(
			'%%filename%%'    => $filename,
			'%%image_title%%' => wp_strip_all_tags( get_the_title( $attachment_id ) ),
			'%%title%%'       => $parent ? wp_strip_all_tags( get_the_title( $parent ) ) : '',
			'%%sitename%%'    => wp_strip_all_tags( get_bloginfo( 'name' ) ),
		);
		return trim( preg_replace( '/\s+/', ' ', strtr( $tpl, $replace ) ) );
	}

	/**
	 * "my_photo-2024-final" → "My photo 2024 final".
	 *
	 * @param string $name Filename.
	 */
	public static function humanize( string $name ): string {
		$name = preg_replace( '/-\d+x\d+$|-scaled$|-e\d{10,}$/', '', $name );
		$name = trim( preg_replace( '/[\s_\-\.]+/', ' ', (string) $name ) );
		return ucfirst( $name );
	}

	/**
	 * Set the attachment title from the filename on upload.
	 *
	 * @param int $post_id Attachment.
	 */
	public function title_from_filename( $post_id ): void {
		if ( ! wp_attachment_is_image( $post_id ) ) {
			return;
		}
		$file = (string) get_attached_file( (int) $post_id );
		wp_update_post(
			array(
				'ID'         => (int) $post_id,
				'post_title' => self::humanize( pathinfo( $file, PATHINFO_FILENAME ) ),
			)
		);
	}

	/**
	 * Library statistics (one query each, no full scans in PHP).
	 */
	public static function stats(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'" );
		$missing_alt = (int) $wpdb->get_var(
			"SELECT COUNT(p.ID) FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
			WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR TRIM(m.meta_value) = '' )"
		);
		$missing_title = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%' AND TRIM(post_title) = ''" );
		// phpcs:enable
		$with_alt = max( 0, $total - $missing_alt );
		return array(
			'total'          => $total,
			'missing_alt'    => $missing_alt,
			'missing_title'  => $missing_title,
			'alt_coverage'   => $total ? (int) round( $with_alt / $total * 100 ) : 100,
			'auto_alt'       => (bool) Options::get( 'images.auto_alt' ),
		);
	}

	/**
	 * Paginated image list.
	 *
	 * @param string $filter   all|missing_alt|missing_title.
	 * @param int    $page     Page.
	 * @param int    $per_page Per page.
	 * @param string $search   Search.
	 */
	public static function list( string $filter, int $page, int $per_page, string $search = '' ): array {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			's'              => $search,
		);
		if ( 'missing_alt' === $filter ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_wp_attachment_image_alt', 'value' => '', 'compare' => '=' ),
			);
		}
		$q    = new \WP_Query( $args );
		$rows = array();
		foreach ( $q->posts as $p ) {
			$alt = (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true );
			if ( 'missing_title' === $filter && '' !== trim( $p->post_title ) ) {
				continue;
			}
			$parent = $p->post_parent ? get_post( $p->post_parent ) : null;
			$rows[] = array(
				'id'        => $p->ID,
				'title'     => $p->post_title,
				'alt'       => $alt,
				'thumb'     => (string) wp_get_attachment_image_url( $p->ID, 'thumbnail' ),
				'url'       => (string) wp_get_attachment_url( $p->ID ),
				'filename'  => wp_basename( (string) get_attached_file( $p->ID ) ),
				'parent'    => $parent ? array( 'id' => $parent->ID, 'title' => get_the_title( $parent ), 'edit' => get_edit_post_link( $parent->ID, 'raw' ) ) : null,
				'suggested' => self::alt_for( $p->ID ),
				'edit'      => get_edit_post_link( $p->ID, 'raw' ),
			);
		}
		return array(
			'items' => $rows,
			'total' => (int) $q->found_posts,
			'pages' => (int) $q->max_num_pages,
		);
	}
}
