<?php
/**
 * Frontend <head> output: title, description, robots, canonical, Open Graph, Twitter, verification.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\SEO;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Integrations\Conflicts;

defined( 'ABSPATH' ) || exit;

/**
 * Head output.
 */
final class Head {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'setup' ), 1 );
	}

	/**
	 * Attach frontend hooks once WP knows the query.
	 */
	public function setup(): void {
		if ( is_admin() || is_feed() || is_robots() || ! Conflicts::should_output() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( $this, 'title' ), 15 );
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( $this, 'head' ), 1 );
	}

	/**
	 * Document title.
	 *
	 * @param string $title Title.
	 */
	public function title( $title ): string {
		$ctx = Context::current();
		return '' !== $ctx['title'] ? $ctx['title'] : (string) $title;
	}

	/**
	 * Robots directives via core wp_robots.
	 *
	 * @param array $robots Directives.
	 */
	public function robots( array $robots ): array {
		$ctx = Context::current();
		if ( $ctx['noindex'] || ! get_option( 'blog_public' ) ) {
			unset( $robots['index'], $robots['max-snippet'], $robots['max-image-preview'], $robots['max-video-preview'] );
			$robots['noindex'] = true;
		} else {
			$robots['index']             = true;
			$robots['max-snippet']       = (string) (int) Options::get( 'robots.max_snippet', -1 );
			$robots['max-image-preview'] = in_array( Options::get( 'robots.max_image_preview' ), array( 'none', 'standard', 'large' ), true ) ? Options::get( 'robots.max_image_preview' ) : 'large';
			$robots['max-video-preview'] = (string) (int) Options::get( 'robots.max_video_preview', -1 );
		}
		if ( $ctx['nofollow'] ) {
			unset( $robots['follow'] );
			$robots['nofollow'] = true;
		} elseif ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}
		foreach ( $ctx['robots_extra'] as $flag ) {
			$robots[ $flag ] = true;
		}
		return $robots;
	}

	/**
	 * Print head tags.
	 */
	public function head(): void {
		$ctx  = Context::current();
		$tags = array();

		$tags[] = '<!-- RankCraft SEO ' . esc_html( RANKCRAFT_SEO_VERSION ) . ' -->';
		if ( '' !== $ctx['description'] ) {
			$tags[] = sprintf( '<meta name="description" content="%s" />', esc_attr( $ctx['description'] ) );
		}
		if ( '' !== $ctx['canonical'] && ! $ctx['noindex'] ) {
			$tags[] = sprintf( '<link rel="canonical" href="%s" />', esc_url( $ctx['canonical'] ) );
		}

		$tags = array_merge( $tags, $this->verification() );

		if ( Options::get( 'general.opengraph' ) ) {
			$tags = array_merge( $tags, $this->opengraph( $ctx ) );
		}
		if ( Options::get( 'general.twitter_cards' ) ) {
			$tags = array_merge( $tags, $this->twitter( $ctx ) );
		}
		$tags[] = '<!-- /RankCraft SEO -->';

		/**
		 * Filter the head tags before printing.
		 *
		 * @param string[] $tags Tags (already escaped).
		 * @param array    $ctx  Context.
		 */
		$tags = apply_filters( 'rankcraft_seo_head_tags', $tags, $ctx );
		echo "\n" . implode( "\n", $tags ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each tag escaped above.
	}

	/**
	 * Webmaster verification tags.
	 */
	private function verification(): array {
		$map  = array(
			'google'    => 'google-site-verification',
			'bing'      => 'msvalidate.01',
			'yandex'    => 'yandex-verification',
			'baidu'     => 'baidu-site-verification',
			'pinterest' => 'p:domain_verify',
		);
		$out = array();
		if ( ! is_front_page() ) {
			return $out;
		}
		foreach ( $map as $key => $name ) {
			$code = trim( (string) Options::get( 'webmaster.' . $key ) );
			if ( '' !== $code ) {
				// Accept either a raw code or a pasted meta tag.
				if ( preg_match( '/content=["\']([^"\']+)["\']/', $code, $m ) ) {
					$code = $m[1];
				}
				$out[] = sprintf( '<meta name="%s" content="%s" />', esc_attr( $name ), esc_attr( $code ) );
			}
		}
		return $out;
	}

	/**
	 * Open Graph tags.
	 *
	 * @param array $ctx Context.
	 */
	private function opengraph( array $ctx ): array {
		$out   = array();
		$out[] = sprintf( '<meta property="og:locale" content="%s" />', esc_attr( get_locale() ) );
		$out[] = sprintf( '<meta property="og:type" content="%s" />', esc_attr( $ctx['og_type'] ) );
		if ( '' !== $ctx['og_title'] ) {
			$out[] = sprintf( '<meta property="og:title" content="%s" />', esc_attr( $ctx['og_title'] ) );
		}
		if ( '' !== $ctx['og_description'] ) {
			$out[] = sprintf( '<meta property="og:description" content="%s" />', esc_attr( $ctx['og_description'] ) );
		}
		if ( '' !== $ctx['canonical'] ) {
			$out[] = sprintf( '<meta property="og:url" content="%s" />', esc_url( $ctx['canonical'] ) );
		}
		$out[] = sprintf( '<meta property="og:site_name" content="%s" />', esc_attr( wp_strip_all_tags( get_bloginfo( 'name' ) ) ) );
		$fb = trim( (string) Options::get( 'general.facebook_app_id' ) );
		if ( '' !== $fb ) {
			$out[] = sprintf( '<meta property="fb:app_id" content="%s" />', esc_attr( $fb ) );
		}
		if ( 'article' === $ctx['og_type'] && $ctx['object'] instanceof \WP_Post ) {
			$post  = $ctx['object'];
			$out[] = sprintf( '<meta property="article:published_time" content="%s" />', esc_attr( get_post_time( 'c', true, $post ) ) );
			$out[] = sprintf( '<meta property="article:modified_time" content="%s" />', esc_attr( get_post_modified_time( 'c', true, $post ) ) );
			$cats = get_the_category( $post->ID );
			if ( $cats ) {
				$out[] = sprintf( '<meta property="article:section" content="%s" />', esc_attr( $cats[0]->name ) );
			}
			foreach ( (array) get_the_tags( $post->ID ) as $tag ) {
				if ( $tag instanceof \WP_Term ) {
					$out[] = sprintf( '<meta property="article:tag" content="%s" />', esc_attr( $tag->name ) );
				}
			}
		}
		if ( ! empty( $ctx['image']['url'] ) ) {
			$img   = $ctx['image'];
			$out[] = sprintf( '<meta property="og:image" content="%s" />', esc_url( $img['url'] ) );
			if ( 0 === strpos( $img['url'], 'https://' ) ) {
				$out[] = sprintf( '<meta property="og:image:secure_url" content="%s" />', esc_url( $img['url'] ) );
			}
			if ( ! empty( $img['width'] ) ) {
				$out[] = sprintf( '<meta property="og:image:width" content="%d" />', (int) $img['width'] );
				$out[] = sprintf( '<meta property="og:image:height" content="%d" />', (int) $img['height'] );
			}
			if ( ! empty( $img['alt'] ) ) {
				$out[] = sprintf( '<meta property="og:image:alt" content="%s" />', esc_attr( $img['alt'] ) );
			}
			if ( ! empty( $img['type'] ) ) {
				$out[] = sprintf( '<meta property="og:image:type" content="%s" />', esc_attr( $img['type'] ) );
			}
		}
		return $out;
	}

	/**
	 * Twitter Card tags.
	 *
	 * @param array $ctx Context.
	 */
	private function twitter( array $ctx ): array {
		$type  = 'summary' === Options::get( 'general.twitter_card_type' ) ? 'summary' : 'summary_large_image';
		$out   = array( sprintf( '<meta name="twitter:card" content="%s" />', esc_attr( $type ) ) );
		if ( '' !== $ctx['twitter_title'] ) {
			$out[] = sprintf( '<meta name="twitter:title" content="%s" />', esc_attr( $ctx['twitter_title'] ) );
		}
		if ( '' !== $ctx['twitter_description'] ) {
			$out[] = sprintf( '<meta name="twitter:description" content="%s" />', esc_attr( $ctx['twitter_description'] ) );
		}
		if ( '' !== $ctx['twitter_image'] ) {
			$out[] = sprintf( '<meta name="twitter:image" content="%s" />', esc_url( $ctx['twitter_image'] ) );
		}
		$handle = ltrim( trim( (string) Options::get( 'general.twitter_username' ) ), '@' );
		if ( '' !== $handle ) {
			$out[] = sprintf( '<meta name="twitter:site" content="@%s" />', esc_attr( $handle ) );
		}
		if ( $ctx['object'] instanceof \WP_Post ) {
			$author_handle = ltrim( (string) get_the_author_meta( 'twitter', (int) $ctx['object']->post_author ), '@' );
			if ( '' !== $author_handle ) {
				$out[] = sprintf( '<meta name="twitter:creator" content="@%s" />', esc_attr( $author_handle ) );
			}
		}
		return $out;
	}
}
