<?php
/**
 * Settings storage with defaults and sanitization.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one autoloaded option, `nexpress_seo_settings`.
 */
final class Options {

	public const OPTION = 'nexpress_seo_settings';

	/**
	 * Request-level cache.
	 *
	 * @var array|null
	 */
	private static ?array $cache = null;

	/**
	 * Default settings.
	 */
	public static function defaults(): array {
		$post_types = array();
		foreach ( self::public_post_types() as $pt ) {
			$post_types[ $pt ] = array(
				'title'       => '%%title%% %%page%% %%sep%% %%sitename%%',
				'description' => '%%excerpt%%',
				'noindex'     => false,
				'schema'      => 'post' === $pt ? 'BlogPosting' : ( in_array( $pt, array( 'page', 'product' ), true ) ? 'WebPage' : 'Article' ),
				'sitemap'     => 'attachment' !== $pt,
				'analysis'    => true,
			);
		}
		$pt_archives = array();
		foreach ( self::public_post_types() as $pt ) {
			$obj = get_post_type_object( $pt );
			if ( $obj && $obj->has_archive ) {
				$pt_archives[ $pt ] = array(
					'title'       => '%%pt_plural%% %%page%% %%sep%% %%sitename%%',
					'description' => '',
					'noindex'     => false,
				);
			}
		}
		$hours = array();
		foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $day ) {
			$hours[] = array(
				'day'    => $day,
				'closed' => in_array( $day, array( 'Saturday', 'Sunday' ), true ),
				'opens'  => '09:00',
				'closes' => '17:00',
			);
		}
		$taxonomies = array();
		foreach ( self::public_taxonomies() as $tax ) {
			$taxonomies[ $tax ] = array(
				'title'       => '%%term%% %%page%% %%sep%% %%sitename%%',
				'description' => '%%term_description%%',
				'noindex'     => 'post_format' === $tax,
				'sitemap'     => in_array( $tax, array( 'category', 'post_tag', 'product_cat' ), true ),
			);
		}

		$defaults = array(
			'general'     => array(
				'separator'               => '-',
				'home_title'              => '%%sitename%% %%sep%% %%tagline%%',
				'home_description'        => '',
				'knowledge_type'          => 'organization',
				'org_name'                => '',
				'org_logo'                => '',
				'person_name'             => '',
				'social_profiles'         => array(),
				'twitter_username'        => '',
				'facebook_app_id'         => '',
				'default_og_image'        => '',
				'output_on_conflict'      => false,
				'opengraph'               => true,
				'twitter_cards'           => true,
				'twitter_card_type'       => 'summary_large_image',
			),
			'post_types'  => $post_types,
			'taxonomies'  => $taxonomies,
			'archives'    => array(
				'author_title'       => '%%author%% %%page%% %%sep%% %%sitename%%',
				'author_description' => '',
				'author_noindex'     => false,
				'author_disabled'    => false,
				'date_title'         => '%%date%% %%page%% %%sep%% %%sitename%%',
				'date_noindex'       => true,
				'search_title'       => '%%searchphrase%% %%sep%% %%sitename%%',
				'notfound_title'     => '%%notfound%% %%sep%% %%sitename%%',
				'noindex_paginated'  => false,
				'noindex_empty_terms' => true,
				'pt_archives'        => $pt_archives,
			),
			'robots'      => array(
				'max_snippet'       => -1,
				'max_image_preview' => 'large',
				'max_video_preview' => -1,
			),
			'sitemap'     => array(
				'enabled'           => true,
				'include_images'    => true,
				'links_per_sitemap' => 1000,
				'exclude_posts'     => '',
				'exclude_terms'     => '',
				'authors'           => false,
				'cache_hours'       => 24,
			),
			'robots_txt'  => array(
				'custom'          => '',
				'include_sitemap' => true,
			),
			'breadcrumbs' => array(
				'enabled'        => true,
				'separator'      => '»',
				'home_label'     => 'Home',
				'show_home'      => true,
				'prefix'         => '',
				'show_current'   => true,
				'search_prefix'  => 'Search results for',
				'notfound_label' => 'Page not found',
			),
			'webmaster'   => array(
				'google'    => '',
				'bing'      => '',
				'yandex'    => '',
				'baidu'     => '',
				'pinterest' => '',
			),
			'roles'       => array(
				'manage_settings' => array( 'administrator' ),
				'edit_post_seo'   => array( 'administrator', 'editor', 'author' ),
			),
			'advanced'    => array(
				'redirect_attachments' => true,
				'nofollow_external'    => false,
				'open_external_blank'  => false,
				'remove_shortlink'     => true,
				'remove_rsd'           => false,
				'remove_generator'     => false,
				'strip_category_base'  => false,
				'remove_replytocom'    => true,
				'nofollow_image_links' => false,
				'rss_before'           => '',
				'rss_after'            => '',
			),
			'performance' => array(
				'cache_analysis' => true,
				'analysis_ttl'   => 12,
			),
			'images'      => array(
				'auto_alt'       => false,
				'alt_template'   => '%%filename%%',
				'auto_title'     => false,
			),
			'analyzer'    => array(
				'min_words'          => 300,
				'title_min'          => 30,
				'title_max'          => 60,
				'description_min'    => 120,
				'description_max'    => 160,
			),
			'modules'     => array(
				'redirections'     => true,
				'monitor_404'      => true,
				'link_counter'     => true,
				'local_seo'        => false,
				'woocommerce'      => true,
				'buddypress'       => true,
				'analytics'        => true,
				'instant_indexing' => false,
				'llms_txt'         => false,
				'schema'           => true,
				'sitemap'          => true,
				'image_seo'        => true,
				'role_manager'     => true,
				'page_builders'    => true,
			),
			'redirections' => array(
				'log_referrer'   => true,
				'max_404_rows'   => 5000,
				'ignore_404'     => "wp-content/\n.map\nfavicon.ico",
				'fallback'       => 'none',
				'fallback_url'   => '',
				'auto_post_redirect' => true,
			),
			'local'       => array(
				'type'        => 'LocalBusiness',
				'name'        => '',
				'description' => '',
				'street'      => '',
				'city'        => '',
				'region'      => '',
				'postal'      => '',
				'country'     => '',
				'phone'       => '',
				'email'       => '',
				'price_range' => '',
				'lat'         => '',
				'lng'         => '',
				'image'       => '',
				'hours'       => $hours,
				'same_as'     => array(),
				'area_served' => '',
				'cuisine'     => '',
				'menu_url'    => '',
				'contact_page' => 0,
				'about_page'   => 0,
			),
			'woocommerce' => array(
				'product_schema'   => true,
				'remove_wc_schema' => true,
				'noindex_cart'     => true,
				'noindex_hidden'   => true,
			),
			'analytics'   => array(
				'gsc_property'       => '',
				'gsc_sitemap_submit' => false,
				'ga4_id'             => '',
				'ga4_exclude_admins' => true,
				'ga4_property'       => '',
				'ga4_stream'         => '',
			),
			'links'       => array(
				'suggestions'      => true,
				'suggestion_count' => 8,
			),
			'indexnow'    => array(
				'post_types'  => array( 'post', 'page' ),
				'auto_submit' => true,
			),
			'llms'        => array(
				'post_types' => array( 'post', 'page' ),
				'limit'      => 50,
				'intro'      => '',
			),
			'buddypress'  => array(
				'member_title'   => '%%name%% %%sep%% %%sitename%%',
				'group_title'    => '%%name%% %%sep%% %%sitename%%',
				'noindex_members' => false,
				'noindex_groups'  => false,
			),
			'other'       => array(
				'remove_data_on_uninstall' => false,
				'show_admin_bar'           => true,
				'show_upgrade_prompts'     => true,
			),
		);

		/**
		 * Filter default settings (extensions add their own sections).
		 *
		 * @param array $defaults Defaults.
		 */
		return apply_filters( 'rankcraft_seo_default_settings', $defaults );
	}

	/**
	 * Public post types (excluding attachments).
	 *
	 * @return string[]
	 */
	public static function public_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	/**
	 * Public taxonomies.
	 *
	 * @return string[]
	 */
	public static function public_taxonomies(): array {
		return array_values( get_taxonomies( array( 'public' => true ), 'names' ) );
	}

	/**
	 * All settings merged with defaults.
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Get a dotted path, e.g. get( 'general.separator' ).
	 *
	 * @param string $path    Dotted path.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( string $path, $default = null ) {
		$value = self::all();
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $default;
			}
			$value = $value[ $segment ];
		}
		return $value;
	}

	/**
	 * Save a (partial) settings array after sanitization.
	 *
	 * @param array $incoming New values (partial allowed).
	 */
	public static function update( array $incoming ): array {
		$current  = self::all();
		$merged   = self::merge( $current, $incoming );
		$clean    = self::sanitize( $merged, self::defaults() );
		update_option( self::OPTION, $clean, true );
		self::$cache = null;
		/**
		 * Fires after settings are saved.
		 *
		 * @param array $clean Saved settings.
		 */
		do_action( 'rankcraft_seo_settings_updated', $clean );
		return self::all();
	}

	/**
	 * Flush request cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Recursive merge where scalars and lists in $override win.
	 *
	 * @param array $base     Base.
	 * @param array $override Override.
	 */
	public static function merge( array $base, array $override ): array {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! array_is_list( $base[ $key ] ) && ! array_is_list( $value ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Sanitize recursively using the type of the default value as schema.
	 * Unknown keys inside known sections are kept only for dynamic maps
	 * (post_types / taxonomies) whose children are typed by the first default child.
	 *
	 * @param mixed $value    Value.
	 * @param mixed $template Default template.
	 * @param string $key     Current key name.
	 * @return mixed
	 */
	public static function sanitize( $value, $template, string $key = '' ) {
		if ( is_bool( $template ) ) {
			return (bool) rest_sanitize_boolean( $value );
		}
		if ( is_int( $template ) ) {
			return (int) $value;
		}
		if ( is_array( $template ) ) {
			if ( ! is_array( $value ) ) {
				return $template;
			}
			if ( array_is_list( $template ) && isset( $template[0] ) && is_array( $template[0] ) ) {
				// List of records (opening hours): each item follows the first item's shape.
				$out = array();
				foreach ( array_values( $value ) as $item ) {
					$out[] = self::sanitize( $item, $template[0], $key );
				}
				return $out;
			}
			if ( array_is_list( $template ) ) {
				// List of strings (roles, social profiles, post types).
				$out = array();
				foreach ( $value as $item ) {
					if ( is_scalar( $item ) ) {
						$item  = in_array( $key, array( 'social_profiles', 'same_as' ), true ) ? esc_url_raw( (string) $item ) : Text::line( (string) $item );
						$out[] = $item;
					}
				}
				return array_values( array_filter( $out, 'strlen' ) );
			}
			$out = array();
			if ( in_array( $key, array( 'post_types', 'taxonomies', 'pt_archives' ), true ) && ! array_is_list( $template ) ) {
				$child_template = reset( $template );
				foreach ( $value as $child_key => $child ) {
					$child_key         = sanitize_key( (string) $child_key );
					$out[ $child_key ] = self::sanitize( $child, $template[ $child_key ] ?? $child_template, $child_key );
				}
				return $out;
			}
			foreach ( $template as $child_key => $child_template ) {
				$out[ $child_key ] = self::sanitize( $value[ $child_key ] ?? $child_template, $child_template, (string) $child_key );
			}
			// Preserve extension sections not described by the template.
			foreach ( $value as $child_key => $child ) {
				if ( ! array_key_exists( $child_key, $template ) && '' === $key ) {
					$out[ sanitize_key( (string) $child_key ) ] = self::sanitize_unknown( $child );
				}
			}
			return $out;
		}
		// Strings.
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( in_array( $key, array( 'org_logo', 'default_og_image', 'image', 'menu_url' ), true ) ) {
			return esc_url_raw( $value );
		}
		if ( 'fallback_url' === $key ) {
			return 0 === strpos( trim( $value ), '/' ) && 0 !== strpos( trim( $value ), '//' ) ? Text::line( $value ) : esc_url_raw( $value, array( 'http', 'https' ) );
		}
		if ( 'fallback' === $key ) {
			return in_array( $value, array( 'none', 'home', 'custom' ), true ) ? $value : 'none';
		}
		if ( 'email' === $key ) {
			return sanitize_email( $value );
		}
		if ( 'ga4_id' === $key ) {
			return preg_match( '/^G-[A-Z0-9]{4,16}$/', strtoupper( trim( $value ) ) ) ? strtoupper( trim( $value ) ) : '';
		}
		if ( 'ga4_property' === $key ) {
			return preg_match( '/^properties\/\d{1,20}$/', trim( $value ) ) ? trim( $value ) : '';
		}
		if ( 'ga4_stream' === $key ) {
			return preg_match( '/^properties\/\d{1,20}\/dataStreams\/\d{1,20}$/', trim( $value ) ) ? trim( $value ) : '';
		}
		if ( in_array( $key, array( 'custom', 'home_description', 'description', 'exclude_posts', 'exclude_terms', 'ignore_404', 'intro' ), true ) ) {
			return Text::area( $value );
		}
		if ( in_array( $key, array( 'rss_before', 'rss_after' ), true ) ) {
			return wp_kses_post( $value );
		}
		return Text::line( $value );
	}

	/**
	 * Generic sanitizer for extension-owned settings.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sanitize_unknown( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_key( $k ) ] = self::sanitize_unknown( $v );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		return Text::area( (string) $value );
	}
}
