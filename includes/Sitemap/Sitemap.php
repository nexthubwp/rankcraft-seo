<?php
/**
 * XML sitemap engine.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Sitemap;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Serves /sitemap_index.xml and /{name}-sitemap{n}.xml.
 * Providers are pluggable through `rankcraft_seo_sitemap_providers`.
 */
final class Sitemap {

	public const CACHE_VERSION_OPTION = 'nexpress_seo_sitemap_version';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'rewrite' ), 5 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve' ), 0 );
		add_filter( 'wp_sitemaps_enabled', array( $this, 'core_sitemaps' ) );
		add_filter( 'redirect_canonical', array( $this, 'no_trailing_slash' ), 10, 2 );

		// Cache invalidation.
		add_action( 'save_post', array( $this, 'invalidate_on_post' ), 10, 2 );
		add_action( 'deleted_post', array( self::class, 'invalidate' ) );
		add_action( 'edited_term', array( self::class, 'invalidate' ) );
		add_action( 'created_term', array( self::class, 'invalidate' ) );
		add_action( 'delete_term', array( self::class, 'invalidate' ) );
		add_action( 'rankcraft_seo_settings_updated', array( self::class, 'on_settings_saved' ) );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
	}

	/**
	 * Is the RankCraft sitemap enabled?
	 */
	public static function enabled(): bool {
		return (bool) Options::get( 'sitemap.enabled', true );
	}

	/**
	 * Rewrite rules.
	 */
	public function rewrite(): void {
		if ( ! self::enabled() ) {
			return;
		}
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?nxseo_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?nxseo_sitemap=redirect', 'top' );
		add_rewrite_rule( '^rankcraft-sitemap\.xsl$', 'index.php?nxseo_sitemap=xsl', 'top' );
		add_rewrite_rule( '^nexpress-sitemap\.xsl$', 'index.php?nxseo_sitemap=xsl', 'top' ); // Name before 2.0 (cached sitemaps).
		add_rewrite_rule( '^([a-z0-9_\-]+)-sitemap([0-9]*)\.xml$', 'index.php?nxseo_sitemap=$matches[1]&nxseo_sitemap_page=$matches[2]', 'top' );
	}

	/**
	 * Flush rewrites once after activation or a sitemap setting change.
	 */
	public function maybe_flush(): void {
		if ( get_option( 'nexpress_seo_flush_rewrite' ) ) {
			update_option( 'nexpress_seo_flush_rewrite', 0, true ); // Keep it autoloaded so normal requests need no query.
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Settings saved.
	 */
	public static function on_settings_saved(): void {
		self::invalidate();
		update_option( 'nexpress_seo_flush_rewrite', 1, true );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 */
	public function query_vars( array $vars ): array {
		$vars[] = 'nxseo_sitemap';
		$vars[] = 'nxseo_sitemap_page';
		return $vars;
	}

	/**
	 * Disable WP core sitemaps when ours is active.
	 *
	 * @param bool $enabled Enabled.
	 */
	public function core_sitemaps( $enabled ): bool {
		return self::enabled() ? false : (bool) $enabled;
	}

	/**
	 * Avoid canonical redirects adding a trailing slash to .xml/.xsl.
	 *
	 * @param string $redirect  Redirect URL.
	 * @param string $requested Requested URL.
	 * @return string|false
	 */
	public function no_trailing_slash( $redirect, $requested ) {
		if ( get_query_var( 'nxseo_sitemap' ) ) {
			return false;
		}
		return $redirect;
	}

	/**
	 * Providers.
	 *
	 * @return ProviderInterface[]
	 */
	public static function providers(): array {
		$providers = array();
		foreach ( Options::public_post_types() as $pt ) {
			if ( Options::get( 'post_types.' . $pt . '.sitemap' ) && ! Options::get( 'post_types.' . $pt . '.noindex' ) ) {
				$providers[ $pt ] = new PostTypeProvider( $pt );
			}
		}
		foreach ( Options::public_taxonomies() as $tax ) {
			if ( Options::get( 'taxonomies.' . $tax . '.sitemap' ) && ! Options::get( 'taxonomies.' . $tax . '.noindex' ) ) {
				$providers[ $tax ] = new TaxonomyProvider( $tax );
			}
		}
		if ( Options::get( 'sitemap.authors' ) && ! Options::get( 'archives.author_noindex' ) && ! Options::get( 'archives.author_disabled' ) ) {
			$providers['author'] = new AuthorProvider();
		}
		/**
		 * Filter sitemap providers. Keys are the sitemap name ("{key}-sitemap.xml").
		 *
		 * @param ProviderInterface[] $providers Providers.
		 */
		$providers = apply_filters( 'rankcraft_seo_sitemap_providers', $providers );
		$keyed = array();
		foreach ( $providers as $p ) {
			if ( $p instanceof ProviderInterface && preg_match( '/^[a-z0-9_\-]+$/', $p->name() ) ) {
				$keyed[ $p->name() ] = $p;
			}
		}
		return $keyed;
	}

	/**
	 * Links per sitemap page.
	 */
	public static function per_page(): int {
		return max( 10, min( 50000, (int) Options::get( 'sitemap.links_per_sitemap', 1000 ) ) );
	}

	/**
	 * Serve requests.
	 */
	public function serve(): void {
		$which = get_query_var( 'nxseo_sitemap' );
		if ( ! $which || ! self::enabled() ) {
			return;
		}
		$which = sanitize_key( (string) $which );
		if ( 'xsl' === $which ) {
			$this->send_headers( 'text/xsl' );
			echo Stylesheet::xsl(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static XSL.
			exit;
		}
		if ( 'redirect' === $which ) {
			wp_safe_redirect( self::url(), 301, 'RankCraft SEO' );
			exit;
		}
		$page = max( 1, (int) get_query_var( 'nxseo_sitemap_page' ) );
		$xml  = 'index' === $which ? $this->index_xml() : $this->sitemap_xml( $which, $page );
		if ( null === $xml ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		$this->send_headers( 'application/xml' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_xml().
		exit;
	}

	/**
	 * Headers.
	 *
	 * @param string $type Content type.
	 */
	private function send_headers( string $type ): void {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: ' . $type . '; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex, follow', true );
		}
	}

	/**
	 * Cached build.
	 *
	 * @param string   $key     Cache key.
	 * @param callable $builder Builder.
	 */
	private function cached( string $key, callable $builder ): ?string {
		$ttl     = max( 0, (int) Options::get( 'sitemap.cache_hours', 24 ) ) * HOUR_IN_SECONDS;
		$version = (int) get_option( self::CACHE_VERSION_OPTION, 1 );
		$tkey    = 'nxseo_sm_' . md5( $key . '|' . $version );
		if ( $ttl > 0 ) {
			$hit = get_transient( $tkey );
			if ( is_string( $hit ) ) {
				return $hit;
			}
		}
		$xml = $builder();
		if ( null !== $xml && $ttl > 0 ) {
			set_transient( $tkey, $xml, $ttl );
		}
		return $xml;
	}

	/**
	 * Sitemap index.
	 */
	public function index_xml(): ?string {
		return $this->cached(
			'index',
			function () {
				$out  = $this->open( 'sitemapindex' );
				foreach ( self::providers() as $provider ) {
					$pages = (int) ceil( $provider->count() / self::per_page() );
					for ( $i = 1; $i <= $pages; $i++ ) {
						$out .= "\t<sitemap>\n\t\t<loc>" . esc_xml( self::url( $provider->name(), $i, $pages ) ) . "</loc>\n";
						$lastmod = $provider->lastmod( $i, self::per_page() );
						if ( $lastmod ) {
							$out .= "\t\t<lastmod>" . esc_xml( $lastmod ) . "</lastmod>\n";
						}
						$out .= "\t</sitemap>\n";
					}
				}
				return $out . "</sitemapindex>\n<!-- Generated by RankCraft SEO -->";
			}
		);
	}

	/**
	 * A provider page.
	 *
	 * @param string $name Provider.
	 * @param int    $page Page.
	 */
	public function sitemap_xml( string $name, int $page ): ?string {
		$providers = self::providers();
		if ( ! isset( $providers[ $name ] ) ) {
			return null;
		}
		$provider = $providers[ $name ];
		return $this->cached(
			$name . '|' . $page,
			function () use ( $provider, $page ) {
				$entries = $provider->entries( $page, self::per_page() );
				if ( ! $entries && $page > 1 ) {
					return null;
				}
				$extra_ns = $provider->namespaces();
				$out      = $this->open( 'urlset', $extra_ns );
				foreach ( $entries as $e ) {
					$out .= "\t<url>\n\t\t<loc>" . esc_xml( $e['loc'] ) . "</loc>\n";
					if ( ! empty( $e['lastmod'] ) ) {
						$out .= "\t\t<lastmod>" . esc_xml( $e['lastmod'] ) . "</lastmod>\n";
					}
					foreach ( $e['images'] ?? array() as $img ) {
						$out .= "\t\t<image:image>\n\t\t\t<image:loc>" . esc_xml( $img ) . "</image:loc>\n\t\t</image:image>\n";
					}
					if ( ! empty( $e['raw'] ) ) {
						$out .= $e['raw']; // Provider-built, escaped XML (e.g. video/news extensions).
					}
					$out .= "\t</url>\n";
				}
				return $out . "</urlset>\n<!-- Generated by RankCraft SEO -->";
			}
		);
	}

	/**
	 * XML prologue + root.
	 *
	 * @param string $root     Root element.
	 * @param array  $extra_ns Extra namespaces.
	 */
	private function open( string $root, array $extra_ns = array() ): string {
		$xsl = home_url( '/rankcraft-sitemap.xsl' );
		$ns  = ' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
		if ( 'urlset' === $root ) {
			$ns .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
			foreach ( $extra_ns as $prefix => $uri ) {
				$ns .= ' xmlns:' . esc_attr( $prefix ) . '="' . esc_url( $uri ) . '"';
			}
		}
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n<{$root}{$ns}>\n";
	}

	/**
	 * Public URL of a sitemap.
	 *
	 * @param string $name  Provider name or 'index'.
	 * @param int    $page  Page.
	 * @param int    $pages Total pages.
	 */
	public static function url( string $name = 'index', int $page = 1, int $pages = 1 ): string {
		if ( 'index' === $name ) {
			return home_url( '/sitemap_index.xml' );
		}
		$suffix = $pages > 1 ? (string) $page : '';
		return home_url( '/' . $name . '-sitemap' . $suffix . '.xml' );
	}

	/**
	 * Invalidate cache when a public post changes.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public function invalidate_on_post( $post_id, $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}
		if ( in_array( $post->post_type, Options::public_post_types(), true ) ) {
			self::invalidate();
		}
	}

	/**
	 * Bump the cache version (O(1) invalidation of all sitemap transients).
	 */
	public static function invalidate(): void {
		update_option( self::CACHE_VERSION_OPTION, (int) get_option( self::CACHE_VERSION_OPTION, 1 ) + 1, false );
	}

	/**
	 * Manual regeneration from the admin.
	 */
	public static function regenerate(): array {
		self::invalidate();
		flush_rewrite_rules( false );
		update_option( 'nexpress_seo_sitemap_generated', time(), false );
		ActivityLog::add( 'sitemap', __( 'Sitemap regenerated', 'rankcraft-seo' ) );
		return self::status();
	}

	/**
	 * Status for the dashboard/admin.
	 */
	public static function status(): array {
		$rows = array();
		$total = 0;
		foreach ( self::providers() as $key => $p ) {
			$count  = $p->count();
			$total += $count;
			$pages  = (int) ceil( $count / self::per_page() );
			$rows[] = array(
				'name'  => $p->name(),
				'label' => $p->label(),
				'count' => $count,
				'url'   => self::url( $p->name(), 1, max( 1, $pages ) ),
				'pages' => $pages,
				'tier'  => $p instanceof PostTypeProvider || $p instanceof TaxonomyProvider || $p instanceof AuthorProvider ? 'free' : 'pro',
			);
		}
		$physical = file_exists( ABSPATH . 'sitemap_index.xml' ) || file_exists( ABSPATH . 'sitemap.xml' );
		return array(
			'enabled'          => self::enabled(),
			'index_url'        => self::url(),
			'providers'        => $rows,
			'total_urls'       => $total,
			'last_generated'   => (int) get_option( 'nexpress_seo_sitemap_generated', 0 ),
			'blog_public'      => (bool) get_option( 'blog_public' ),
			'physical_file'    => $physical,
			'pretty_permalinks' => (bool) get_option( 'permalink_structure' ),
		);
	}

	/**
	 * Parse a comma/space separated ID list.
	 *
	 * @param string $list List.
	 * @return int[]
	 */
	public static function ids( string $list ): array {
		return array_values( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $list ) ?: array() ) ) );
	}
}
