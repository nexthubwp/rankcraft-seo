<?php
/**
 * Resolves SEO values for the current request or a given object.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\SEO;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\Metadata\TemplateVars;
use RankCraftSEO\Metadata\TermMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Value object + resolver.
 */
final class Context {

	/**
	 * Cached current context.
	 *
	 * @var array|null
	 */
	private static ?array $current = null;

	/**
	 * Resolve the current main query once per request.
	 */
	public static function current(): array {
		if ( null === self::$current ) {
			self::$current = self::resolve_request();
			/**
			 * Filter resolved SEO data for the current request.
			 *
			 * @param array $context Context.
			 */
			self::$current = apply_filters( 'rankcraft_seo_context', self::$current );
		}
		return self::$current;
	}

	/**
	 * Reset (tests).
	 */
	public static function reset(): void {
		self::$current = null;
	}

	/**
	 * Base shape.
	 */
	private static function blank(): array {
		return array(
			'type'        => 'other',
			'object'      => null,
			'title'       => '',
			'description' => '',
			'canonical'   => '',
			'noindex'     => false,
			'nofollow'    => false,
			'robots_extra' => array(),
			'og_type'     => 'website',
			'og_title'    => '',
			'og_description' => '',
			'image'       => array(),
			'twitter_title' => '',
			'twitter_description' => '',
			'twitter_image' => '',
		);
	}

	/**
	 * Resolve the main query.
	 */
	private static function resolve_request(): array {
		$paged     = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		$max_pages = (int) ( $GLOBALS['wp_query']->max_num_pages ?? 0 );
		$ctx       = self::blank();
		$vars_ctx  = array( 'paged' => $paged, 'max_pages' => $max_pages );

		if ( is_front_page() && is_home() ) {
			$ctx = self::for_home( $vars_ctx );
		} elseif ( is_front_page() ) {
			$ctx = self::for_post( (int) get_queried_object_id(), $vars_ctx );
			$home_title = (string) Options::get( 'general.home_title' );
			$meta_title = (string) PostMeta::get( (int) get_queried_object_id(), 'title' );
			if ( '' === $meta_title && '' !== $home_title ) {
				$ctx['title'] = TemplateVars::replace( $home_title, $vars_ctx + array( 'post' => get_queried_object() ) );
			}
			$home_desc = (string) Options::get( 'general.home_description' );
			if ( '' === (string) PostMeta::get( (int) get_queried_object_id(), 'description' ) && '' !== $home_desc ) {
				$ctx['description'] = TemplateVars::replace( $home_desc, $vars_ctx );
			}
			$ctx['canonical'] = home_url( '/' );
			$ctx['og_type']   = 'website';
		} elseif ( is_home() ) {
			$page_id = (int) get_option( 'page_for_posts' );
			$ctx     = $page_id ? self::for_post( $page_id, $vars_ctx ) : self::for_home( $vars_ctx );
			$ctx['og_type'] = 'website';
			if ( $page_id ) {
				$ctx['canonical'] = self::paginate( get_permalink( $page_id ), $paged );
			}
		} elseif ( is_singular() ) {
			$ctx = self::for_post( (int) get_queried_object_id(), $vars_ctx );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$ctx = self::for_term( $term, $vars_ctx );
			}
		} elseif ( is_author() ) {
			$user = get_queried_object();
			$ctx  = self::blank();
			$ctx['type'] = 'author';
			if ( $user instanceof \WP_User ) {
				$ctx['object']      = $user;
				$ctx['title']       = TemplateVars::replace( (string) Options::get( 'archives.author_title' ), $vars_ctx + array( 'user' => $user ) );
				$desc_tpl           = (string) Options::get( 'archives.author_description' );
				$ctx['description'] = '' !== $desc_tpl ? TemplateVars::replace( $desc_tpl, $vars_ctx + array( 'user' => $user ) ) : wp_strip_all_tags( get_the_author_meta( 'description', $user->ID ) );
				$ctx['canonical']   = self::paginate( get_author_posts_url( $user->ID ), $paged );
				$ctx['noindex']     = (bool) Options::get( 'archives.author_noindex' ) || 0 === (int) count_user_posts( $user->ID, 'post', true );
				$ctx['og_type']     = 'profile';
			}
		} elseif ( is_post_type_archive() ) {
			$pt_obj = get_queried_object();
			$ctx['type']      = 'archive';
			$pt_name          = $pt_obj instanceof \WP_Post_Type ? $pt_obj->name : '';
			$archive_cfg      = (array) Options::get( 'archives.pt_archives.' . $pt_name, array() );
			$plural           = wp_strip_all_tags( post_type_archive_title( '', false ) );
			$tpl              = '' !== (string) ( $archive_cfg['title'] ?? '' ) ? (string) $archive_cfg['title'] : '%%pt_plural%% %%page%% %%sep%% %%sitename%%';
			$ctx['title']     = TemplateVars::clean( TemplateVars::replace( str_replace( '%%pt_plural%%', $plural, $tpl ), $vars_ctx ) );
			$desc_tpl         = (string) ( $archive_cfg['description'] ?? '' );
			if ( '' !== $desc_tpl ) {
				$ctx['description'] = TemplateVars::replace( str_replace( '%%pt_plural%%', $plural, $desc_tpl ), $vars_ctx );
			}
			$ctx['noindex']   = ! empty( $archive_cfg['noindex'] );
			$ctx['canonical'] = '' !== $pt_name ? self::paginate( (string) get_post_type_archive_link( $pt_name ), $paged ) : '';
		} elseif ( is_date() ) {
			$ctx['type']      = 'date';
			$ctx['title']     = TemplateVars::replace( (string) Options::get( 'archives.date_title' ), $vars_ctx + array( 'date' => wp_strip_all_tags( get_the_archive_title() ) ) );
			$ctx['noindex']   = (bool) Options::get( 'archives.date_noindex' );
		} elseif ( is_search() ) {
			$ctx['type']    = 'search';
			$ctx['title']   = TemplateVars::replace( (string) Options::get( 'archives.search_title' ), $vars_ctx );
			$ctx['noindex'] = true;
		} elseif ( is_404() ) {
			$ctx['type']    = '404';
			$ctx['title']   = TemplateVars::replace( (string) Options::get( 'archives.notfound_title' ), $vars_ctx );
			$ctx['noindex'] = true;
		}

		if ( $paged > 1 && Options::get( 'archives.noindex_paginated' ) && ! is_singular() ) {
			$ctx['noindex'] = true;
		}

		return self::finalize( $ctx );
	}

	/**
	 * Homepage showing latest posts.
	 *
	 * @param array $vars_ctx Template context.
	 */
	public static function for_home( array $vars_ctx = array() ): array {
		$ctx                = self::blank();
		$ctx['type']        = 'home';
		$ctx['title']       = TemplateVars::replace( (string) Options::get( 'general.home_title' ), $vars_ctx );
		$ctx['description'] = TemplateVars::replace( (string) Options::get( 'general.home_description' ), $vars_ctx );
		if ( '' === $ctx['description'] ) {
			$ctx['description'] = wp_strip_all_tags( get_bloginfo( 'description' ) );
		}
		$ctx['canonical'] = self::paginate( home_url( '/' ), (int) ( $vars_ctx['paged'] ?? 0 ) );
		return self::finalize( $ctx );
	}

	/**
	 * Resolve values for a post.
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $vars_ctx Template context.
	 */
	public static function for_post( int $post_id, array $vars_ctx = array() ): array {
		$post = get_post( $post_id );
		$ctx  = self::blank();
		if ( ! $post ) {
			return $ctx;
		}
		$pt_settings = (array) Options::get( 'post_types.' . $post->post_type, array() );
		$meta        = PostMeta::all( $post_id );
		$vars_ctx   += array( 'post' => $post );

		$ctx['type']   = 'post';
		$ctx['object'] = $post;

		$title_tpl    = '' !== $meta['title'] ? $meta['title'] : (string) ( $pt_settings['title'] ?? '%%title%% %%sep%% %%sitename%%' );
		$ctx['title'] = TemplateVars::replace( $title_tpl, $vars_ctx );

		$desc_tpl           = '' !== $meta['description'] ? $meta['description'] : (string) ( $pt_settings['description'] ?? '%%excerpt%%' );
		$ctx['description'] = TemplateVars::replace( $desc_tpl, $vars_ctx );

		$paged            = (int) ( $vars_ctx['paged'] ?? 0 );
		$ctx['canonical'] = '' !== $meta['canonical'] ? $meta['canonical'] : self::paginate_post( $post, $paged );

		if ( '1' === $meta['noindex'] ) {
			$ctx['noindex'] = true;
		} elseif ( '0' === $meta['noindex'] ) {
			$ctx['noindex'] = false;
		} else {
			$ctx['noindex'] = ! empty( $pt_settings['noindex'] );
		}
		if ( 'publish' !== $post->post_status || post_password_required( $post ) ) {
			$ctx['noindex'] = true;
		}
		$ctx['nofollow'] = (bool) $meta['nofollow'];
		foreach ( array( 'noarchive', 'nosnippet', 'noimageindex' ) as $flag ) {
			if ( ! empty( $meta[ $flag ] ) ) {
				$ctx['robots_extra'][] = $flag;
			}
		}

		$ctx['og_type']             = 'page' === $post->post_type ? 'website' : 'article';
		$ctx['og_title']            = '' !== $meta['og_title'] ? TemplateVars::replace( $meta['og_title'], $vars_ctx ) : '';
		$ctx['og_description']      = '' !== $meta['og_description'] ? TemplateVars::replace( $meta['og_description'], $vars_ctx ) : '';
		$ctx['twitter_title']       = '' !== $meta['twitter_title'] ? TemplateVars::replace( $meta['twitter_title'], $vars_ctx ) : '';
		$ctx['twitter_description'] = '' !== $meta['twitter_description'] ? TemplateVars::replace( $meta['twitter_description'], $vars_ctx ) : '';
		$ctx['twitter_image']       = (string) $meta['twitter_image'];
		$ctx['image']               = self::post_image( $post, (string) $meta['og_image'] );

		return self::finalize( $ctx );
	}

	/**
	 * Resolve values for a term.
	 *
	 * @param \WP_Term $term     Term.
	 * @param array    $vars_ctx Template context.
	 */
	public static function for_term( \WP_Term $term, array $vars_ctx = array() ): array {
		$ctx         = self::blank();
		$settings    = (array) Options::get( 'taxonomies.' . $term->taxonomy, array() );
		$vars_ctx   += array( 'term' => $term );
		$ctx['type'] = 'term';
		$ctx['object'] = $term;

		$title = (string) TermMeta::get( $term->term_id, 'title' );
		$ctx['title'] = TemplateVars::replace( '' !== $title ? $title : (string) ( $settings['title'] ?? '%%term%% %%sep%% %%sitename%%' ), $vars_ctx );
		$desc  = (string) TermMeta::get( $term->term_id, 'description' );
		$ctx['description'] = TemplateVars::replace( '' !== $desc ? $desc : (string) ( $settings['description'] ?? '%%term_description%%' ), $vars_ctx );

		$canonical = (string) TermMeta::get( $term->term_id, 'canonical' );
		$link      = get_term_link( $term );
		$ctx['canonical'] = '' !== $canonical ? $canonical : ( is_wp_error( $link ) ? '' : self::paginate( $link, (int) ( $vars_ctx['paged'] ?? 0 ) ) );

		$noindex = (string) TermMeta::get( $term->term_id, 'noindex' );
		if ( '1' === $noindex ) {
			$ctx['noindex'] = true;
		} elseif ( '0' === $noindex ) {
			$ctx['noindex'] = false;
		} else {
			$ctx['noindex'] = ! empty( $settings['noindex'] ) || ( Options::get( 'archives.noindex_empty_terms' ) && 0 === (int) $term->count );
		}
		$ctx['nofollow'] = (bool) TermMeta::get( $term->term_id, 'nofollow' );
		$og_t = (string) TermMeta::get( $term->term_id, 'og_title' );
		$og_d = (string) TermMeta::get( $term->term_id, 'og_description' );
		$ctx['og_title']       = '' !== $og_t ? TemplateVars::replace( $og_t, $vars_ctx ) : '';
		$ctx['og_description'] = '' !== $og_d ? TemplateVars::replace( $og_d, $vars_ctx ) : '';
		$og_img = (string) TermMeta::get( $term->term_id, 'og_image' );
		if ( '' !== $og_img ) {
			$ctx['image'] = array( 'url' => $og_img );
		}
		return self::finalize( $ctx );
	}

	/**
	 * Fill fallbacks.
	 *
	 * @param array $ctx Context.
	 */
	private static function finalize( array $ctx ): array {
		if ( '' === $ctx['og_title'] ) {
			$ctx['og_title'] = $ctx['title'];
		}
		if ( '' === $ctx['og_description'] ) {
			$ctx['og_description'] = $ctx['description'];
		}
		if ( '' === $ctx['twitter_title'] ) {
			$ctx['twitter_title'] = $ctx['og_title'];
		}
		if ( '' === $ctx['twitter_description'] ) {
			$ctx['twitter_description'] = $ctx['og_description'];
		}
		if ( empty( $ctx['image'] ) ) {
			$default = (string) Options::get( 'general.default_og_image' );
			if ( '' !== $default ) {
				$ctx['image'] = array( 'url' => $default );
			}
		}
		if ( '' === $ctx['twitter_image'] && ! empty( $ctx['image']['url'] ) ) {
			$ctx['twitter_image'] = $ctx['image']['url'];
		}
		return $ctx;
	}

	/**
	 * Featured image, explicit OG image or first content image.
	 *
	 * @param \WP_Post $post     Post.
	 * @param string   $override Explicit URL.
	 */
	public static function post_image( \WP_Post $post, string $override = '' ): array {
		if ( '' !== $override ) {
			$id = attachment_url_to_postid( $override );
			return $id ? self::attachment_image( $id ) : array( 'url' => $override );
		}
		$thumb = get_post_thumbnail_id( $post );
		if ( $thumb ) {
			return self::attachment_image( (int) $thumb );
		}
		if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $m ) ) {
			$src = $m[1];
			if ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) {
				$src = home_url( $src );
			}
			return array( 'url' => esc_url_raw( $src ) );
		}
		return array();
	}

	/**
	 * Attachment image data.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function attachment_image( int $id ): array {
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( ! $src ) {
			return array();
		}
		return array(
			'id'     => $id,
			'url'    => $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'type'   => (string) get_post_mime_type( $id ),
		);
	}

	/**
	 * Paginated archive URL.
	 *
	 * @param string $url   Base URL.
	 * @param int    $paged Page.
	 */
	public static function paginate( string $url, int $paged ): string {
		if ( $paged < 2 || '' === $url ) {
			return $url;
		}
		global $wp_rewrite;
		if ( $wp_rewrite && $wp_rewrite->using_permalinks() ) {
			return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $paged );
		}
		return add_query_arg( 'paged', $paged, $url );
	}

	/**
	 * Paginated single post URL (<!--nextpage-->).
	 *
	 * @param \WP_Post $post  Post.
	 * @param int      $paged Page.
	 */
	private static function paginate_post( \WP_Post $post, int $paged ): string {
		$url = (string) get_permalink( $post );
		if ( $paged < 2 ) {
			return $url;
		}
		global $wp_rewrite;
		if ( $wp_rewrite && $wp_rewrite->using_permalinks() && ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			return user_trailingslashit( trailingslashit( $url ) . $paged );
		}
		return add_query_arg( 'page', $paged, $url );
	}
}
