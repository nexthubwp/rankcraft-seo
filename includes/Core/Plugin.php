<?php
/**
 * Main plugin container.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

use RankCraftSEO\Admin\Admin;
use RankCraftSEO\Admin\Editor;
use RankCraftSEO\Admin\TermFields;
use RankCraftSEO\Breadcrumbs\Breadcrumbs;
use RankCraftSEO\Database\Migrator;
use RankCraftSEO\Integrations\Conflicts;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\Metadata\TermMeta;
use RankCraftSEO\REST\Routes;
use RankCraftSEO\Schema\SchemaOutput;
use RankCraftSEO\SEO\Head;
use RankCraftSEO\SEO\ImageSEO;
use RankCraftSEO\SEO\Robots;
use RankCraftSEO\SEO\Advanced;
use RankCraftSEO\Sitemap\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstraps every module. Pro and other extensions hook into
 * `rankcraft_seo_loaded` and the filters documented in docs/DEVELOPER.md.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Registered services keyed by id.
	 *
	 * @var array<string,object>
	 */
	private array $services = array();

	/**
	 * Get instance.
	 */
	public static function instance(): ?Plugin {
		return self::$instance;
	}

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot(): void {
		if ( null !== self::$instance ) {
			return;
		}
		self::$instance = new self();
		self::$instance->init();
	}

	/**
	 * Wire up modules.
	 */
	private function init(): void {
		Migrator::maybe_upgrade();

		$this->services = array(
			'capabilities' => new \RankCraftSEO\Security\Capabilities(),
			'post_meta'    => new PostMeta(),
			'term_meta'    => new TermMeta(),
			'conflicts'    => new Conflicts(),
			'head'         => new Head(),
			'schema'       => new SchemaOutput(),
			'sitemap'      => new Sitemap(),
			'robots'       => new Robots(),
			'breadcrumbs'  => Breadcrumbs::instance(),
			'image_seo'    => new ImageSEO(),
			'advanced'     => new Advanced(),
			'tweaks'       => new \RankCraftSEO\SEO\Tweaks(),
			'extra_checks' => new \RankCraftSEO\Analyzer\ExtraChecks(),
			'rest'         => new Routes(),
		);

		// Central RankCraft Google OAuth service: only on the RankCraft server (server configuration switches it on).
		\RankCraftSEO\Google\Broker::boot();

		// Feature modules (RankCraft SEO → Modules). A switched-off module is not loaded.
		$modules = array(
			'schema'           => array( 'post_schema' => \RankCraftSEO\Schema\PostSchema::class, 'blocks' => \RankCraftSEO\Blocks\Blocks::class ),
			'sitemap'          => array( 'html_sitemap' => \RankCraftSEO\Sitemap\HtmlSitemap::class ),
			'redirections'     => array( 'redirects' => \RankCraftSEO\Redirects\Handler::class, 'auto_redirects' => \RankCraftSEO\Redirects\AutoRedirects::class ),
			'monitor_404'      => array( 'redirects' => \RankCraftSEO\Redirects\Handler::class ),
			'link_counter'     => array( 'links' => \RankCraftSEO\Links\Links::class ),
			'local_seo'        => array( 'local_seo' => \RankCraftSEO\Local\LocalSEO::class ),
			'woocommerce'      => array( 'woocommerce' => \RankCraftSEO\WooCommerce\WooSEO::class ),
			'buddypress'       => array( 'buddypress' => \RankCraftSEO\Compat\BuddyPress::class ),
			'page_builders'    => array( 'page_builders' => \RankCraftSEO\Compat\PageBuilders::class ),
			'analytics'        => array( 'search_console' => \RankCraftSEO\Google\SearchConsole::class, 'ga4' => \RankCraftSEO\Google\Analytics::class ),
			'instant_indexing' => array( 'indexnow' => \RankCraftSEO\Indexing\IndexNow::class ),
			'llms_txt'         => array( 'llms_txt' => \RankCraftSEO\LLMS\LlmsTxt::class ),
		);
		foreach ( $modules as $module => $classes ) {
			if ( ! Modules::enabled( $module ) ) {
				continue;
			}
			foreach ( $classes as $id => $class ) {
				if ( ! isset( $this->services[ $id ] ) ) {
					$this->services[ $id ] = new $class();
				}
			}
		}

		if ( is_admin() ) {
			$this->services['admin']       = new Admin();
			$this->services['editor']      = new Editor();
			$this->services['term_fields'] = new TermFields();
		}

		foreach ( $this->services as $service ) {
			if ( method_exists( $service, 'register' ) ) {
				$service->register();
			}
		}

		/**
		 * Fires once RankCraft SEO Free is fully loaded. Extensions (Pro) attach here.
		 *
		 * @param Plugin $plugin Plugin container.
		 */
		do_action( 'rankcraft_seo_loaded', $this );
	}

	/**
	 * Retrieve a service.
	 *
	 * @param string $id Service id.
	 */
	public function get( string $id ): ?object {
		return $this->services[ $id ] ?? null;
	}

	/**
	 * Add or replace a service (used by extensions).
	 *
	 * @param string $id      Service id.
	 * @param object $service Service.
	 */
	public function set( string $id, object $service ): void {
		$this->services[ $id ] = $service;
	}

	/**
	 * Plugin version.
	 */
	public function version(): string {
		return RANKCRAFT_SEO_VERSION;
	}
}
