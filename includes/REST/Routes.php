<?php
/**
 * REST route registry: /wp-json/rankcraft-seo/v1/.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Free controllers. Pro registers its own controllers in the same namespace.
 */
final class Routes {

	public const NS = 'rankcraft-seo/v1';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register.
	 */
	public function routes(): void {
		$controllers = array(
			new DashboardController(),
			new AnalyzerController(),
			new EditorController(),
			new ContentController(),
			new SettingsController(),
			new SchemaController(),
			new SitemapController(),
			new ImagesController(),
			new ToolsController(),
			new RedirectsController(),
			new GoogleController(),
			new LocalWooController(),
			new ModulesController(),
			new StatusController(),
			new LinksController(),
			new IndexNowController(),
		);
		/**
		 * Filter REST controllers (each must have register_routes()).
		 *
		 * @param array $controllers Controllers.
		 */
		foreach ( apply_filters( 'rankcraft_seo_rest_controllers', $controllers ) as $controller ) {
			if ( is_object( $controller ) && method_exists( $controller, 'register_routes' ) ) {
				$controller->register_routes();
			}
		}
	}
}
