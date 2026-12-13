<?php
/**
 * JSON-LD graph builder (basic schema types).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Schema;

use RankCraftSEO\Breadcrumbs\Breadcrumbs;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\SEO\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a connected @graph: Organization|Person, WebSite, WebPage, Article|BlogPosting, BreadcrumbList.
 */
final class SchemaGenerator {

	public const FREE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'WebPage', 'None' );

	/**
	 * Build the graph for a context.
	 *
	 * @param array      $ctx   Resolved context (see Context).
	 * @param array|null $trail Breadcrumb trail; computed from the current request when null.
	 */
	public static function graph( array $ctx, ?array $trail = null ): array {
		$home     = home_url( '/' );
		$site_id  = $home . '#website';
		$pub      = self::publisher();
		$graph    = array();
		if ( $pub ) {
			$graph[] = $pub;
		}

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => $site_id,
			'url'        => $home,
			'name'       => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);
		$tagline = wp_strip_all_tags( get_bloginfo( 'description' ) );
		if ( '' !== $tagline ) {
			$website['description'] = $tagline;
		}
		if ( $pub ) {
			$website['publisher'] = array( '@id' => $pub['@id'] );
		}
		$graph[] = $website;

		$url = '' !== $ctx['canonical'] ? $ctx['canonical'] : self::current_url();
		if ( in_array( $ctx['type'], array( '404' ), true ) ) {
			return self::finish( $graph, $ctx );
		}

		$page_id = $url . '#webpage';
		$page    = array(
			'@type'      => self::page_type( $ctx ),
			'@id'        => $page_id,
			'url'        => $url,
			'name'       => $ctx['title'],
			'isPartOf'   => array( '@id' => $site_id ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( '' !== $ctx['description'] ) {
			$page['description'] = $ctx['description'];
		}

		$image_piece = null;
		if ( ! empty( $ctx['image']['url'] ) ) {
			$image_piece = array(
				'@type'      => 'ImageObject',
				'@id'        => $url . '#primaryimage',
				'url'        => $ctx['image']['url'],
				'contentUrl' => $ctx['image']['url'],
			);
			if ( ! empty( $ctx['image']['width'] ) ) {
				$image_piece['width']  = (int) $ctx['image']['width'];
				$image_piece['height'] = (int) $ctx['image']['height'];
			}
			if ( ! empty( $ctx['image']['alt'] ) ) {
				$image_piece['caption'] = $ctx['image']['alt'];
			}
			$page['primaryImageOfPage'] = array( '@id' => $image_piece['@id'] );
		}

		$post = $ctx['object'] instanceof \WP_Post ? $ctx['object'] : null;
		if ( $post ) {
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );
		}

		$trail = $trail ?? ( Options::get( 'breadcrumbs.enabled' ) ? Breadcrumbs::instance()->trail() : array() );
		if ( count( $trail ) > 1 ) {
			$items = array();
			foreach ( array_values( $trail ) as $i => $crumb ) {
				$item = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => $crumb['name'],
				);
				if ( ! empty( $crumb['url'] ) ) {
					$item['item'] = $crumb['url'];
				}
				$items[] = $item;
			}
			$graph[]            = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $items,
			);
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}

		if ( $image_piece ) {
			$graph[] = $image_piece;
		}
		$graph[] = $page;

		if ( $post && 'post' === $ctx['type'] ) {
			$article = self::article( $post, $ctx, $url, $page_id, $pub, $image_piece );
			if ( $article ) {
				$graph = array_merge( $graph, $article );
			}
		}

		if ( 'author' === $ctx['type'] && $ctx['object'] instanceof \WP_User ) {
			$graph[] = self::person( $ctx['object'] );
		}

		return self::finish( $graph, $ctx );
	}

	/**
	 * Apply extension filter and drop empty pieces.
	 *
	 * @param array $graph Graph.
	 * @param array $ctx   Context.
	 */
	private static function finish( array $graph, array $ctx ): array {
		/**
		 * Filter the JSON-LD graph. Pro adds advanced types here.
		 *
		 * @param array $graph Pieces.
		 * @param array $ctx   Context.
		 */
		$graph = apply_filters( 'rankcraft_seo_schema_graph', $graph, $ctx );
		return array_values( array_filter( $graph ) );
	}

	/**
	 * WebPage subtype.
	 *
	 * @param array $ctx Context.
	 */
	private static function page_type( array $ctx ): string {
		switch ( $ctx['type'] ) {
			case 'term':
			case 'archive':
			case 'date':
			case 'home':
				return 'CollectionPage';
			case 'search':
				return 'SearchResultsPage';
			default:
				return 'WebPage';
		}
	}

	/**
	 * Article piece (+ author Person).
	 *
	 * @param \WP_Post   $post    Post.
	 * @param array      $ctx     Context.
	 * @param string     $url     URL.
	 * @param string     $page_id WebPage id.
	 * @param array|null $pub     Publisher.
	 * @param array|null $image   Image piece.
	 */
	private static function article( \WP_Post $post, array $ctx, string $url, string $page_id, ?array $pub, ?array $image ): array {
		$type = self::post_schema_type( $post );
		if ( ! in_array( $type, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) {
			return array();
		}
		$author  = get_userdata( (int) $post->post_author );
		$pieces  = array();
		$article = array(
			'@type'            => $type,
			'@id'              => $url . '#article',
			'headline'         => mb_substr( wp_strip_all_tags( get_the_title( $post ) ), 0, 110 ),
			'description'      => $ctx['description'],
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'mainEntityOfPage' => array( '@id' => $page_id ),
			'isPartOf'         => array( '@id' => $page_id ),
			'inLanguage'       => get_bloginfo( 'language' ),
			'wordCount'        => str_word_count( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ),
		);
		if ( $author ) {
			$person            = self::person( $author );
			$article['author'] = array(
				'@id'  => $person['@id'],
				'name' => $person['name'],
			);
			$pieces[] = $person;
		}
		if ( $pub ) {
			$article['publisher'] = array( '@id' => $pub['@id'] );
		}
		if ( $image ) {
			$article['image'] = array( '@id' => $image['@id'] );
		}
		$tags = get_the_tags( $post->ID );
		if ( $tags && ! is_wp_error( $tags ) ) {
			$article['keywords'] = wp_list_pluck( $tags, 'name' );
		}
		$cats = get_the_category( $post->ID );
		if ( $cats ) {
			$article['articleSection'] = wp_list_pluck( $cats, 'name' );
		}
		if ( comments_open( $post ) || (int) $post->comment_count > 0 ) {
			$article['commentCount'] = (int) $post->comment_count;
		}
		if ( '' === $article['description'] ) {
			unset( $article['description'] );
		}
		array_unshift( $pieces, $article );
		return $pieces;
	}

	/**
	 * The schema type configured for a post (meta overrides post type default).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function post_schema_type( \WP_Post $post ): string {
		$type = (string) PostMeta::get( $post->ID, 'schema_type' );
		if ( '' === $type ) {
			$type = (string) Options::get( 'post_types.' . $post->post_type . '.schema', 'Article' );
		}
		return $type;
	}

	/**
	 * Person piece for a user.
	 *
	 * @param \WP_User $user User.
	 */
	public static function person( \WP_User $user ): array {
		$person = array(
			'@type' => 'Person',
			'@id'   => home_url( '/' ) . '#/schema/person/' . md5( (string) $user->ID ),
			'name'  => $user->display_name,
			'url'   => get_author_posts_url( $user->ID ),
		);
		$bio = wp_strip_all_tags( (string) $user->description );
		if ( '' !== $bio ) {
			$person['description'] = $bio;
		}
		$avatar = get_avatar_url( $user->ID, array( 'size' => 96 ) );
		if ( $avatar ) {
			$person['image'] = array(
				'@type' => 'ImageObject',
				'url'   => $avatar,
			);
		}
		$same = array();
		if ( $user->user_url ) {
			$same[] = $user->user_url;
		}
		if ( $same ) {
			$person['sameAs'] = $same;
		}
		return $person;
	}

	/**
	 * Organization or Person representing the site.
	 */
	public static function publisher(): ?array {
		$home  = home_url( '/' );
		$same  = array_values( array_filter( (array) Options::get( 'general.social_profiles', array() ) ) );
		$tw    = ltrim( trim( (string) Options::get( 'general.twitter_username' ) ), '@' );
		if ( '' !== $tw ) {
			$same[] = 'https://x.com/' . rawurlencode( $tw );
		}
		if ( 'person' === Options::get( 'general.knowledge_type' ) ) {
			$name = trim( (string) Options::get( 'general.person_name' ) );
			if ( '' === $name ) {
				return null;
			}
			$piece = array(
				'@type' => array( 'Person', 'Organization' ),
				'@id'   => $home . '#person',
				'name'  => $name,
			);
		} else {
			$name = trim( (string) Options::get( 'general.org_name' ) );
			if ( '' === $name ) {
				$name = wp_strip_all_tags( get_bloginfo( 'name' ) );
			}
			$piece = array(
				'@type' => 'Organization',
				'@id'   => $home . '#organization',
				'name'  => $name,
				'url'   => $home,
			);
		}
		$logo = (string) Options::get( 'general.org_logo' );
		if ( '' === $logo && has_custom_logo() ) {
			$logo = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
		}
		if ( '' !== $logo ) {
			$piece['logo'] = array(
				'@type' => 'ImageObject',
				'@id'   => $home . '#logo',
				'url'   => $logo,
			);
			$piece['image'] = array( '@id' => $home . '#logo' );
		}
		if ( $same ) {
			$piece['sameAs'] = array_values( array_unique( $same ) );
		}
		return $piece;
	}

	/**
	 * Current URL fallback.
	 */
	private static function current_url(): string {
		global $wp;
		return home_url( add_query_arg( array(), isset( $wp->request ) ? user_trailingslashit( $wp->request ) : '/' ) );
	}

	/**
	 * Wrap a graph as JSON-LD document.
	 *
	 * @param array $graph Graph.
	 */
	public static function document( array $graph ): array {
		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Structural validation used by the admin preview. Checks required/recommended properties
	 * for the types Free generates and that every @id reference resolves.
	 *
	 * @param array $graph Graph.
	 * @return array{errors:string[],warnings:string[]}
	 */
	public static function validate( array $graph ): array {
		$errors   = array();
		$warnings = array();
		$ids      = array();
		foreach ( $graph as $piece ) {
			if ( isset( $piece['@id'] ) ) {
				$ids[ $piece['@id'] ] = true;
			}
		}
		$required = array(
			'Article'        => array( 'headline', 'datePublished', 'author' ),
			'BlogPosting'    => array( 'headline', 'datePublished', 'author' ),
			'NewsArticle'    => array( 'headline', 'datePublished', 'author' ),
			'WebSite'        => array( 'url', 'name' ),
			'WebPage'        => array( 'url', 'name' ),
			'Organization'   => array( 'name', 'url' ),
			'Person'         => array( 'name' ),
			'BreadcrumbList' => array( 'itemListElement' ),
		);
		$recommended = array(
			'Article'     => array( 'image', 'publisher', 'dateModified' ),
			'BlogPosting' => array( 'image', 'publisher', 'dateModified' ),
			'Organization' => array( 'logo' ),
		);
		$walk = static function ( $node ) use ( &$walk, $ids, &$errors ) {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( 1 === count( $node ) && isset( $node['@id'] ) && ! isset( $ids[ $node['@id'] ] ) ) {
				/* translators: %s: @id */
				$errors[] = sprintf( __( 'Reference %s does not resolve to a node in the graph.', 'rankcraft-seo' ), $node['@id'] );
			}
			foreach ( $node as $v ) {
				$walk( $v );
			}
		};
		foreach ( $graph as $piece ) {
			$types = (array) ( $piece['@type'] ?? array() );
			if ( ! $types ) {
				$errors[] = __( 'A node is missing @type.', 'rankcraft-seo' );
				continue;
			}
			foreach ( $types as $type ) {
				foreach ( $required[ $type ] ?? array() as $prop ) {
					if ( empty( $piece[ $prop ] ) && ! ( 'Organization' === $type && in_array( 'Person', $types, true ) ) ) {
						/* translators: 1: type, 2: property */
						$errors[] = sprintf( __( '%1$s is missing required property "%2$s".', 'rankcraft-seo' ), $type, $prop );
					}
				}
				foreach ( $recommended[ $type ] ?? array() as $prop ) {
					if ( empty( $piece[ $prop ] ) ) {
						/* translators: 1: type, 2: property */
						$warnings[] = sprintf( __( '%1$s is missing recommended property "%2$s".', 'rankcraft-seo' ), $type, $prop );
					}
				}
			}
			foreach ( $piece as $k => $v ) {
				if ( '@id' !== $k ) {
					$walk( $v );
				}
			}
		}
		return array(
			'errors'   => array_values( array_unique( $errors ) ),
			'warnings' => array_values( array_unique( $warnings ) ),
		);
	}
}
