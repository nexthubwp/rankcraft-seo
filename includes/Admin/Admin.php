<?php
/**
 * Admin menu and React app bootstrap.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Admin;

use RankCraftSEO\Core\Features;
use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;
use RankCraftSEO\REST\DashboardController;
use RankCraftSEO\REST\Routes;
use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * One React app serves every admin page; each submenu has its own slug so
 * WordPress highlights the right menu item and deep links work.
 */
final class Admin {

	/**
	 * CSS scope class of the admin app; the design system's utilities apply only inside it.
	 */
	const APP_CLASS = 'nxseo-app';

	/**
	 * Hook suffixes of our pages.
	 *
	 * @var string[]
	 */
	private array $hooks = array();

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . RANKCRAFT_SEO_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'user_has_cap', array( $this, 'admin_caps' ), 10, 1 );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Site administrators always hold the plugin capabilities, even before roles are synced.
	 *
	 * @param array $allcaps Caps.
	 */
	public function admin_caps( $allcaps ): array {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ Capabilities::MANAGE ] = true;
			$allcaps[ Capabilities::EDIT ]   = true;
		}
		return (array) $allcaps;
	}

	/**
	 * Page definitions: route => [slug, label, capability, tier].
	 */
	public static function pages(): array {
		$pages = array(
			'dashboard'    => array( 'rankcraft-seo', __( 'Dashboard', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'analyzer'     => array( 'rankcraft-seo-analyzer', __( 'SEO Analyzer', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'content'      => array( 'rankcraft-seo-content', __( 'Content SEO', 'rankcraft-seo' ), Capabilities::EDIT ),
			'titles'       => array( 'rankcraft-seo-titles', __( 'Titles & Meta', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'schema'       => array( 'rankcraft-seo-schema', __( 'Schema', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'sitemap'      => array( 'rankcraft-seo-sitemap', __( 'Sitemap', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'redirections' => array( 'rankcraft-seo-redirections', __( 'Redirections', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'images'       => array( 'rankcraft-seo-images', __( 'Image SEO', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'local'        => array( 'rankcraft-seo-local', __( 'Local SEO', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'woocommerce'  => array( 'rankcraft-seo-woocommerce', __( 'WooCommerce SEO', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'ai'           => array( 'rankcraft-seo-ai', __( 'AI SEO', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'analytics'    => array( 'rankcraft-seo-analytics', __( 'Analytics', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'settings'     => array( 'rankcraft-seo-settings', __( 'Settings', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'modules'      => array( 'rankcraft-seo-modules', __( 'Modules', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'import'       => array( 'rankcraft-seo-import', __( 'Import & Export', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'status'       => array( 'rankcraft-seo-status', __( 'Status & Tools', 'rankcraft-seo' ), Capabilities::MANAGE ),
			'wizard'       => array( 'rankcraft-seo-wizard', __( 'Setup Wizard', 'rankcraft-seo' ), Capabilities::MANAGE ),
		);
		if ( ! class_exists( 'WooCommerce' ) || ! Modules::enabled( 'woocommerce' ) ) {
			unset( $pages['woocommerce'] );
		}
		// Pages of switched-off modules are hidden (their data is kept).
		foreach ( array( 'redirections' => 'redirections', 'local' => 'local_seo', 'analytics' => 'analytics' ) as $route => $module ) {
			if ( 'redirections' === $route ? ! ( Modules::enabled( 'redirections' ) || Modules::enabled( 'monitor_404' ) ) : ! Modules::enabled( $module ) ) {
				unset( $pages[ $route ] );
			}
		}
		/**
		 * Filter admin pages.
		 *
		 * @param array $pages Pages.
		 */
		return apply_filters( 'rankcraft_seo_admin_pages', $pages );
	}

	/**
	 * Register menu.
	 */
	public function menu(): void {
		$pages = self::pages();
		$icon  = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="M3 2h7.5a5 5 0 0 1 2.5 9.33L17 18h-4.4l-3-6H7v6H3zM7 4.8v4.4h3.3a2.2 2.2 0 0 0 0-4.4z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$top_cap = current_user_can( Capabilities::MANAGE ) ? Capabilities::MANAGE : Capabilities::EDIT;
		$top_slug = current_user_can( Capabilities::MANAGE ) ? 'rankcraft-seo' : 'rankcraft-seo-content';

		$this->hooks[] = (string) add_menu_page( __( 'RankCraft SEO', 'rankcraft-seo' ), __( 'RankCraft SEO', 'rankcraft-seo' ), $top_cap, $top_slug, array( $this, 'render' ), $icon, 58 );
		foreach ( $pages as $route => [ $slug, $label, $cap ] ) {
			$feature_locked = 'ai' === $route && ! $this->route_available( $route );
			$menu_label     = $feature_locked ? $label . ' <span class="nxseo-menu-pro">PRO</span>' : $label;
			// The wizard has no menu entry (opened from the dashboard and Status & Tools).
			$hook          = (string) add_submenu_page( 'wizard' === $route ? '' : $top_slug, $label, $menu_label, $cap, $slug, array( $this, 'render' ) );
			$this->hooks[] = $hook;
			if ( 'wizard' === $route && $hook ) {
				// Pages without a parent have no title in the admin header; give it one.
				add_action(
					'load-' . $hook,
					static function () use ( $label ) {
						$GLOBALS['title'] = $label; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						add_filter( 'parent_file', static fn() => 'rankcraft-seo' );
					}
				);
			}
		}
	}

	/**
	 * Whether a Pro-only route is available.
	 *
	 * @param string $route Route.
	 */
	private function route_available( string $route ): bool {
		$map = array(
			'redirections' => 'redirects',
			'local'        => 'local_seo',
			'woocommerce'  => 'woocommerce_seo',
			'ai'           => 'ai',
			'analytics'    => 'search_console',
		);
		return isset( $map[ $route ] ) ? Features::available( $map[ $route ] ) : true;
	}

	/**
	 * Root element.
	 */
	public function render(): void {
		echo '<div class="wrap nxseo-wrap"><div id="rankcraft-seo-app" class="' . esc_attr( self::APP_CLASS ) . '"><noscript>' . esc_html__( 'RankCraft SEO requires JavaScript.', 'rankcraft-seo' ) . '</noscript></div></div>';
	}

	/**
	 * Body class to tidy the admin chrome on our pages.
	 *
	 * @param string $classes Classes.
	 */
	public function body_class( $classes ): string {
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->id, $this->hooks, true ) ) {
			$classes .= ' rankcraft-seo-admin';
		}
		return (string) $classes;
	}

	/**
	 * Current route from ?page=.
	 */
	private function current_route(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( self::pages() as $route => [ $slug ] ) {
			if ( $slug === $page ) {
				return $route;
			}
		}
		return 'dashboard';
	}

	/**
	 * Enqueue the app on our pages only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( string $hook ): void {
		// Menu badge style everywhere in admin (tiny).
		wp_add_inline_style( 'common', '#adminmenu .nxseo-menu-pro{display:inline-block;margin-left:4px;padding:0 4px;border:1px solid rgba(255,255,255,.5);border-radius:3px;color:#fff;font-size:9px;line-height:14px;font-weight:600;vertical-align:middle}' );

		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		$asset = Assets::manifest( 'admin' );
		if ( ! $asset ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'rankcraft-seo-admin', RANKCRAFT_SEO_URL . 'build/' . $asset['css'], array(), RANKCRAFT_SEO_VERSION );
		wp_enqueue_script( 'rankcraft-seo-admin', RANKCRAFT_SEO_URL . 'build/' . $asset['js'], array( 'wp-i18n' ), RANKCRAFT_SEO_VERSION, true );
		wp_set_script_translations( 'rankcraft-seo-admin', 'rankcraft-seo', RANKCRAFT_SEO_DIR . 'languages' );

		$pages = array();
		foreach ( self::pages() as $route => [ $slug, $label, $cap ] ) {
			if ( current_user_can( $cap ) ) {
				$pages[] = array( 'route' => $route, 'slug' => $slug, 'label' => $label );
			}
		}
		$user = wp_get_current_user();
		wp_add_inline_script(
			'rankcraft-seo-admin',
			'window.rankcraftSeoData = ' . wp_json_encode(
				array(
					'version'     => RANKCRAFT_SEO_VERSION,
					'restUrl'     => esc_url_raw( rest_url( Routes::NS . '/' ) ),
					'wpRestUrl'   => esc_url_raw( rest_url() ),
					'nonce'       => wp_create_nonce( 'wp_rest' ),
					'adminUrl'    => esc_url_raw( admin_url() ),
					'route'       => $this->current_route(),
					'pages'       => $pages,
					'features'    => Features::for_ui(),
					'modules'     => array_combine( array_column( Modules::for_ui(), 'id' ), array_map( static fn( $m ) => $m['enabled'] && $m['available'], Modules::for_ui() ) ),
					'wizard'      => (array) get_option( \RankCraftSEO\REST\ModulesController::WIZARD_OPTION, array() ),
					'pro'         => DashboardController::pro_status(),
					'proInstalled' => Features::pro_installed(),
					'upgradeUrl'  => Features::upgrade_url(),
					'showUpgrade' => (bool) Options::get( 'other.show_upgrade_prompts', true ),
					'woocommerce' => class_exists( 'WooCommerce' ),
					'siteName'    => wp_strip_all_tags( get_bloginfo( 'name' ) ),
					'homeUrl'     => home_url( '/' ),
					'canManage'   => Capabilities::can_manage(),
					'user'        => array( 'name' => $user->display_name, 'avatar' => get_avatar_url( $user->ID, array( 'size' => 64 ) ), 'profile' => admin_url( 'profile.php' ) ),
					'logoUrl'     => RANKCRAFT_SEO_URL . 'assets/images/logo.svg',
					'helpUrl'     => 'https://wordpress.org/support/plugin/rankcraft-seo/',
					'contentFilters' => \RankCraftSEO\REST\ContentController::extra_filters(),
				)
			) . ';',
			'before'
		);
		/**
		 * Fires after the admin app is enqueued (Pro enqueues its bundle here).
		 */
		do_action( 'rankcraft_seo_admin_enqueue' );
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 */
	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=rankcraft-seo-settings' ) ) . '">' . esc_html__( 'Settings', 'rankcraft-seo' ) . '</a>' );
		return $links;
	}
}
