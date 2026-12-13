<?php
/**
 * Breadcrumb trail builder and renderer.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Breadcrumbs;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\Metadata\TermMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumbs: [rankcraft_breadcrumbs] shortcode, rankcraft_seo_breadcrumbs() and a dynamic block.
 */
final class Breadcrumbs {

	/**
	 * Instance.
	 *
	 * @var Breadcrumbs|null
	 */
	private static ?Breadcrumbs $instance = null;

	/**
	 * Cached trail.
	 *
	 * @var array|null
	 */
	private ?array $trail = null;

	/**
	 * Singleton.
	 */
	public static function instance(): Breadcrumbs {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_shortcode( 'rankcraft_breadcrumbs', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Dynamic block (server rendered, no editor script needed beyond core).
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			'nexpress-seo/breadcrumbs',
			array(
				'api_version'     => 3,
				'title'           => __( 'RankCraft Breadcrumbs', 'rankcraft-seo' ),
				'category'        => 'theme',
				'render_callback' => fn() => $this->render(),
			)
		);
	}

	/**
	 * Shortcode.
	 */
	public function shortcode(): string {
		return $this->render();
	}

	/**
	 * Build the trail for the current request.
	 *
	 * @return array<int,array{name:string,url:string}>
	 */
	public function trail(): array {
		if ( null !== $this->trail ) {
			return $this->trail;
		}
		$crumbs = array();
		$opts   = (array) Options::get( 'breadcrumbs' );
		if ( ! empty( $opts['show_home'] ) ) {
			$crumbs[] = array( 'name' => (string) ( $opts['home_label'] ?: __( 'Home', 'rankcraft-seo' ) ), 'url' => home_url( '/' ) );
		}

		if ( is_front_page() ) {
			// Only home.
		} elseif ( is_home() ) {
			$page_id = (int) get_option( 'page_for_posts' );
			if ( $page_id ) {
				$crumbs[] = array( 'name' => $this->post_label( $page_id ), 'url' => (string) get_permalink( $page_id ) );
			}
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$crumbs = array_merge( $crumbs, $this->for_post( $post ) );
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$tax = get_taxonomy( $term->taxonomy );
				if ( $tax && ! in_array( $term->taxonomy, array( 'category', 'post_tag' ), true ) && ! empty( $tax->object_type ) ) {
					$archive = $this->post_type_archive( (string) $tax->object_type[0] );
					if ( $archive ) {
						$crumbs[] = $archive;
					}
				}
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
					$ancestor = get_term( $ancestor_id, $term->taxonomy );
					if ( $ancestor instanceof \WP_Term ) {
						$crumbs[] = array( 'name' => $this->term_label( $ancestor ), 'url' => (string) get_term_link( $ancestor ) );
					}
				}
				$crumbs[] = array( 'name' => $this->term_label( $term ), 'url' => (string) get_term_link( $term ) );
			}
		} elseif ( is_post_type_archive() ) {
			$pt = get_query_var( 'post_type' );
			$archive = $this->post_type_archive( is_array( $pt ) ? (string) reset( $pt ) : (string) $pt );
			if ( $archive ) {
				$crumbs[] = $archive;
			}
		} elseif ( is_author() ) {
			$user = get_queried_object();
			if ( $user instanceof \WP_User ) {
				$crumbs[] = array( 'name' => $user->display_name, 'url' => get_author_posts_url( $user->ID ) );
			}
		} elseif ( is_date() ) {
			if ( is_year() || is_month() || is_day() ) {
				$y = (int) get_query_var( 'year' );
				$crumbs[] = array( 'name' => (string) $y, 'url' => get_year_link( $y ) );
				if ( is_month() || is_day() ) {
					$m = (int) get_query_var( 'monthnum' );
					$crumbs[] = array( 'name' => date_i18n( 'F', mktime( 0, 0, 0, $m, 1, $y ) ), 'url' => get_month_link( $y, $m ) );
					if ( is_day() ) {
						$d = (int) get_query_var( 'day' );
						$crumbs[] = array( 'name' => (string) $d, 'url' => get_day_link( $y, $m, $d ) );
					}
				}
			}
		} elseif ( is_search() ) {
			$crumbs[] = array( 'name' => trim( ( $opts['search_prefix'] ?? '' ) . ' ' . get_search_query( false ) ), 'url' => '' );
		} elseif ( is_404() ) {
			$crumbs[] = array( 'name' => (string) ( $opts['notfound_label'] ?? __( 'Page not found', 'rankcraft-seo' ) ), 'url' => '' );
		}

		/**
		 * Filter the breadcrumb trail.
		 *
		 * @param array $crumbs Crumbs.
		 */
		$this->trail = apply_filters( 'rankcraft_seo_breadcrumbs', $crumbs );
		return $this->trail;
	}

	/**
	 * Trail items for a post (after Home).
	 *
	 * @param \WP_Post $post Post.
	 */
	public function for_post( \WP_Post $post ): array {
		$crumbs = array();
		if ( 'post' === $post->post_type ) {
			$blog = (int) get_option( 'page_for_posts' );
			if ( $blog && 'page' === get_option( 'show_on_front' ) ) {
				$crumbs[] = array( 'name' => $this->post_label( $blog ), 'url' => (string) get_permalink( $blog ) );
			}
			$cats = get_the_category( $post->ID );
			if ( $cats ) {
				$cat = $cats[0];
				foreach ( array_reverse( get_ancestors( $cat->term_id, 'category', 'taxonomy' ) ) as $aid ) {
					$a = get_term( $aid, 'category' );
					if ( $a instanceof \WP_Term ) {
						$crumbs[] = array( 'name' => $this->term_label( $a ), 'url' => (string) get_term_link( $a ) );
					}
				}
				$crumbs[] = array( 'name' => $this->term_label( $cat ), 'url' => (string) get_term_link( $cat ) );
			}
		} elseif ( 'page' !== $post->post_type ) {
			$archive = $this->post_type_archive( $post->post_type );
			if ( $archive ) {
				$crumbs[] = $archive;
			}
			// First hierarchical taxonomy term (e.g. product_cat).
			foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
				if ( $tax->hierarchical && $tax->public ) {
					$terms = get_the_terms( $post->ID, $tax->name );
					if ( $terms && ! is_wp_error( $terms ) ) {
						$term = $terms[0];
						foreach ( array_reverse( get_ancestors( $term->term_id, $tax->name, 'taxonomy' ) ) as $aid ) {
							$a = get_term( $aid, $tax->name );
							if ( $a instanceof \WP_Term ) {
								$crumbs[] = array( 'name' => $this->term_label( $a ), 'url' => (string) get_term_link( $a ) );
							}
						}
						$crumbs[] = array( 'name' => $this->term_label( $term ), 'url' => (string) get_term_link( $term ) );
					}
					break;
				}
			}
		}
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
				$crumbs[] = array( 'name' => $this->post_label( (int) $ancestor ), 'url' => (string) get_permalink( $ancestor ) );
			}
		}
		$crumbs[] = array( 'name' => $this->post_label( $post->ID ), 'url' => (string) get_permalink( $post ) );
		return $crumbs;
	}

	/**
	 * Post type archive crumb.
	 *
	 * @param string $post_type Post type.
	 */
	private function post_type_archive( string $post_type ): ?array {
		$obj = get_post_type_object( $post_type );
		if ( ! $obj || ! $obj->has_archive ) {
			return null;
		}
		$link = get_post_type_archive_link( $post_type );
		return $link ? array( 'name' => (string) $obj->labels->name, 'url' => $link ) : null;
	}

	/**
	 * Label for a post (respects breadcrumb title override).
	 *
	 * @param int $post_id Post ID.
	 */
	private function post_label( int $post_id ): string {
		$custom = (string) PostMeta::get( $post_id, 'breadcrumb_title' );
		return '' !== $custom ? $custom : wp_strip_all_tags( get_the_title( $post_id ) );
	}

	/**
	 * Label for a term.
	 *
	 * @param \WP_Term $term Term.
	 */
	private function term_label( \WP_Term $term ): string {
		$custom = (string) TermMeta::get( $term->term_id, 'breadcrumb_title' );
		return '' !== $custom ? $custom : $term->name;
	}

	/**
	 * HTML output (escaped). Uses a nav with an ordered list.
	 */
	public function render(): string {
		if ( ! Options::get( 'breadcrumbs.enabled' ) ) {
			return '';
		}
		$trail = $this->trail();
		if ( ! $trail ) {
			return '';
		}
		$opts  = (array) Options::get( 'breadcrumbs' );
		$sep   = '<span class="rankcraft-breadcrumbs__sep nexpress-breadcrumbs__sep" aria-hidden="true">' . esc_html( (string) $opts['separator'] ) . '</span>';
		$last  = count( $trail ) - 1;
		$parts = array();
		foreach ( $trail as $i => $crumb ) {
			if ( $i === $last ) {
				if ( empty( $opts['show_current'] ) ) {
					break;
				}
				$parts[] = '<span class="rankcraft-breadcrumbs__current nexpress-breadcrumbs__current" aria-current="page">' . esc_html( $crumb['name'] ) . '</span>';
			} elseif ( ! empty( $crumb['url'] ) ) {
				$parts[] = '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
			} else {
				$parts[] = '<span>' . esc_html( $crumb['name'] ) . '</span>';
			}
		}
		$prefix = '' !== (string) $opts['prefix'] ? '<span class="rankcraft-breadcrumbs__prefix nexpress-breadcrumbs__prefix">' . esc_html( (string) $opts['prefix'] ) . '</span> ' : '';
		return '<nav class="rankcraft-breadcrumbs nexpress-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'rankcraft-seo' ) . '">' . $prefix . implode( ' ' . $sep . ' ', $parts ) . '</nav>';
	}
}
