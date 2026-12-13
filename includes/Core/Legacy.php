<?php
/**
 * Upgrade path and backward compatibility for sites that ran NexPress SEO (the product's name before 2.0).
 *
 * RankCraft SEO 2.0 is the same plugin under a new name, folder and code namespace. Everything it stores keeps its
 * pre-2.0 name (options, post/term/user meta, tables, transients, capabilities, cron events, encryption labels and the
 * protocol shared with the central Google service), so no data is renamed, copied or converted. This class covers the
 * rest:
 *
 *  - Hand-over: when the old `nexpress-seo` plugin is still active, RankCraft SEO deactivates it (silently, so its
 *    deactivation routine does not clear shared cron events) and, if `rankcraft-seo-pro` is installed, replaces
 *    `nexpress-seo-pro` with it.
 *  - Uninstall guard: deleting the old plugin afterwards never deletes the shared data or secrets.
 *  - Configuration: NEXPRESS_SEO_* constants and environment variables keep working.
 *  - Code: `NexPressSEO\…` classes, `nexpress_seo_*` hooks and functions, `[nexpress_*]` shortcodes, the
 *    `nexpress-seo/v1` REST namespace, `admin.php?page=nexpress-seo*` links and `window.NexPressSEO` keep working.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy compatibility.
 */
final class Legacy {

	/** Pre-2.0 plugin files. */
	public const OLD_FREE = 'nexpress-seo/nexpress-seo.php';
	public const OLD_PRO  = 'nexpress-seo-pro/nexpress-seo-pro.php';
	public const NEW_PRO  = 'rankcraft-seo-pro/rankcraft-seo-pro.php';

	/** Version that introduced the new name; used for deprecation notices. */
	public const SINCE = '2.0.0';

	/** Hand-over record (stored once; never contains secrets). */
	public const OPTION = 'nexpress_seo_rankcraft_migration';

	/** Old REST namespace, kept as an alias of rankcraft-seo/v1. */
	public const OLD_REST = 'nexpress-seo/v1';

	/** Configuration constants that may still be defined under the old prefix in wp-config.php. */
	private const CONFIG = array( 'KEY', 'PRO_KEY', 'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'GOOGLE_REDIRECT_URI', 'CONFIG_FILE', 'OAUTH_BROKER', 'OAUTH_BROKER_URL', 'GOOGLE_VIA_HUB', 'UPGRADE_URL', 'BROKER_TEST' );

	/** Shortcodes registered under both names (existing posts keep the old tags). */
	private const SHORTCODES = array( 'breadcrumbs', 'html_sitemap', 'local', 'location', 'locations', 'schema', 'store_locator' );

	/** Public hooks renamed from nexpress_seo_* to rankcraft_seo_* (generated from the code; f = filter, a = action). */
	private const HOOKS = array(
		'admin_enqueue' => 'a', 'admin_pages' => 'f', 'analysis_checks' => 'f', 'analysis_content' => 'f', 'breadcrumbs' => 'f',
		'broker_client_ip' => 'f', 'broker_revoke_at_google' => 'f', 'conflicts' => 'f', 'content_filters' => 'f',
		'content_query_args' => 'f', 'content_rows' => 'f', 'context' => 'f', 'dashboard_search_performance' => 'f',
		'default_settings' => 'f', 'editor_enqueue' => 'a', 'feature_available' => 'f', 'features' => 'f', 'ga4_print' => 'f',
		'google_scopes' => 'f', 'google_via_hub' => 'f', 'gsc_max_days' => 'f', 'gsc_report' => 'f', 'head_tags' => 'f',
		'indexnow_pre_submit' => 'f', 'loaded' => 'a', 'module_enabled' => 'f', 'oauth_broker_url' => 'f',
		'post_meta_fields' => 'f', 'post_meta_sanitize' => 'f', 'pro_access_changed' => 'a', 'pro_loaded' => 'a',
		'pro_settings_updated' => 'a', 'pro_status' => 'f', 'product_schema' => 'f', 'redirect_before' => 'f',
		'redirect_match' => 'f', 'redirect_match_types' => 'f', 'redirect_validate_source' => 'f', 'rest_controllers' => 'f',
		'schema_build' => 'f', 'schema_definitions' => 'f', 'schema_enabled' => 'f', 'schema_graph' => 'f', 'schema_node' => 'f',
		'schema_types' => 'f', 'settings_updated' => 'a', 'sitemap_providers' => 'f', 'template_var' => 'f', 'upgrade_url' => 'f',
	);

	/**
	 * Option snapshot taken before the old plugin's uninstall routine runs.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $snapshot = null;

	/**
	 * Map old configuration constants to the new names (wp-config.php is loaded before plugins).
	 */
	public static function config_constants(): void {
		foreach ( self::CONFIG as $name ) {
			if ( ! defined( 'RANKCRAFT_SEO_' . $name ) && defined( 'NEXPRESS_SEO_' . $name ) ) {
				define( 'RANKCRAFT_SEO_' . $name, constant( 'NEXPRESS_SEO_' . $name ) );
			}
		}
	}

	/**
	 * Old name of an environment variable or constant, or '' when it has none.
	 *
	 * @param string $name New name.
	 */
	public static function old_name( string $name ): string {
		return 0 === strpos( $name, 'RANKCRAFT_SEO_' ) ? 'NEXPRESS_SEO_' . substr( $name, 14 ) : '';
	}

	/**
	 * Is the pre-2.0 plugin loaded in this request? (It sorts before rankcraft-seo, so it loads first.)
	 */
	public static function old_plugin_loaded(): bool {
		return defined( 'NEXPRESS_SEO_VERSION' ) || class_exists( '\NexPressSEO\Core\Plugin', false );
	}

	/**
	 * The old plugin booted in this request; RankCraft SEO stays idle and takes over from the next request.
	 */
	public static function defer(): void {
		add_action( 'plugins_loaded', array( self::class, 'hand_over' ), 0 );
	}

	/**
	 * Everything that runs on every request once RankCraft SEO is the active plugin.
	 */
	public static function boot(): void {
		spl_autoload_register( array( self::class, 'autoload' ) );
		add_action( 'plugins_loaded', array( self::class, 'hand_over' ), 0 );
		foreach ( self::HOOKS as $suffix => $type ) {
			if ( 'f' === $type ) {
				add_filter( 'rankcraft_seo_' . $suffix, self::filter_bridge( $suffix ), 10, 99 );
			} else {
				add_action( 'rankcraft_seo_' . $suffix, self::action_bridge( $suffix ), 10, 99 );
			}
		}
		add_action( 'init', array( self::class, 'shortcodes' ), 99 );
		add_action( 'rest_api_init', array( self::class, 'rest_alias' ), 999 );
		add_action( 'admin_menu', array( self::class, 'admin_redirect' ), 0 ); // Before WordPress rejects the unknown page slug.
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_rankcraft_seo_migration_notice', array( self::class, 'dismiss' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'js_alias' ), 99 );
		add_action( 'pre_uninstall_plugin', array( self::class, 'guard_uninstall' ), 1 );
		add_action( 'deleted_plugin', array( self::class, 'restore_after_uninstall' ), 1 );
	}

	/**
	 * `NexPressSEO\X` → alias of `RankCraftSEO\X` (the NextPress Hub and Connector use the old names).
	 *
	 * @param string $class_name Requested class.
	 */
	public static function autoload( string $class_name ): void {
		if ( 0 !== strpos( $class_name, 'NexPressSEO\\' ) ) {
			return;
		}
		$new = 'RankCraftSEO\\' . substr( $class_name, 12 );
		if ( class_exists( $new ) || interface_exists( $new ) || trait_exists( $new ) ) {
			class_alias( $new, $class_name );
		}
	}

	/**
	 * Filter bridge: callbacks still attached to the old name run, with a deprecation notice.
	 *
	 * @param string $suffix Hook suffix.
	 */
	private static function filter_bridge( string $suffix ): \Closure {
		return static function ( ...$args ) use ( $suffix ) {
			$old = 'nexpress_seo_' . $suffix;
			return has_filter( $old ) ? apply_filters_deprecated( $old, $args, self::SINCE, 'rankcraft_seo_' . $suffix ) : $args[0];
		};
	}

	/**
	 * Action bridge.
	 *
	 * @param string $suffix Hook suffix.
	 */
	private static function action_bridge( string $suffix ): \Closure {
		return static function ( ...$args ) use ( $suffix ): void {
			$old = 'nexpress_seo_' . $suffix;
			if ( 'loaded' === $suffix && defined( 'NEXPRESS_SEO_PRO_VERSION' ) ) {
				return; // The old Pro plugin is still loaded in this request (it is being switched off): never boot it.
			}
			if ( has_action( $old ) ) {
				do_action_deprecated( $old, $args, self::SINCE, 'rankcraft_seo_' . $suffix );
			}
		};
	}

	/**
	 * Keep the old shortcode tags working in existing content.
	 */
	public static function shortcodes(): void {
		global $shortcode_tags;
		foreach ( self::SHORTCODES as $tag ) {
			if ( isset( $shortcode_tags[ 'rankcraft_' . $tag ] ) && ! isset( $shortcode_tags[ 'nexpress_' . $tag ] ) ) {
				add_shortcode( 'nexpress_' . $tag, $shortcode_tags[ 'rankcraft_' . $tag ] );
			}
		}
	}

	/**
	 * Register every rankcraft-seo/v1 route a second time under nexpress-seo/v1 (same handlers and permissions).
	 *
	 * @param \WP_REST_Server $server Server.
	 */
	public static function rest_alias( $server ): void {
		$prefix = '/rankcraft-seo/v1';
		foreach ( $server->get_routes( 'rankcraft-seo/v1' ) as $route => $handlers ) {
			if ( 0 !== strpos( $route, $prefix . '/' ) ) {
				continue;
			}
			$args = array();
			foreach ( $handlers as $h ) {
				$h['methods'] = implode( ',', array_keys( array_filter( (array) $h['methods'] ) ) );
				unset( $h['accept_json'], $h['accept_raw'] );
				$args[] = $h;
			}
			register_rest_route( self::OLD_REST, substr( $route, strlen( $prefix ) ), $args );
		}
	}

	/**
	 * Bookmarks and links from other plugins: admin.php?page=nexpress-seo… → admin.php?page=rankcraft-seo….
	 */
	public static function admin_redirect(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
		if ( 'nexpress-seo' !== $page && 0 !== strpos( $page, 'nexpress-seo-' ) ) {
			return;
		}
		$args         = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$args['page'] = 'rankcraft-seo' . substr( $page, 12 );
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', array_map( 'strval', array_filter( $args, 'is_scalar' ) ) ), admin_url( 'admin.php' ) ), 301 );
		exit;
	}

	/**
	 * `window.NexPressSEO` → `window.RankCraftSEO` for admin scripts written against the old global.
	 */
	public static function js_alias(): void {
		if ( wp_script_is( 'rankcraft-seo-admin', 'enqueued' ) ) {
			wp_add_inline_script( 'rankcraft-seo-admin', 'window.NexPressSEO = window.NexPressSEO || window.RankCraftSEO;' );
		}
	}

	/**
	 * Deactivate the old plugins (and switch to RankCraft SEO Pro when it is installed). Runs once per change.
	 */
	public static function hand_over(): void {
		$old_free = self::is_active( self::OLD_FREE );
		$old_pro  = self::is_active( self::OLD_PRO );
		if ( ! $old_free && ! $old_pro ) {
			return;
		}
		$pro_installed = file_exists( WP_PLUGIN_DIR . '/' . self::NEW_PRO );
		self::replace( self::OLD_FREE, '' );
		self::replace( self::OLD_PRO, $pro_installed ? self::NEW_PRO : '' );

		$record = get_option( self::OPTION, array() );
		$record = is_array( $record ) ? $record : array();
		$record = array_merge(
			$record,
			array(
				'at'        => time(),
				'from'      => (string) ( $record['from'] ?? ( defined( 'NEXPRESS_SEO_VERSION' ) ? constant( 'NEXPRESS_SEO_VERSION' ) : '' ) ),
				'to'        => RANKCRAFT_SEO_VERSION,
				'pro'       => $old_pro ? ( $pro_installed ? 'replaced' : 'missing' ) : (string) ( $record['pro'] ?? 'none' ),
				'dismissed' => false,
			)
		);
		update_option( self::OPTION, $record, false );
		update_option( 'nexpress_seo_flush_rewrite', 1, true ); // Adds the rankcraft-sitemap.xsl rule.
		ActivityLog::add( 'settings', __( 'NexPress SEO was replaced by RankCraft SEO. All settings and data were kept.', 'rankcraft-seo' ) );
	}

	/**
	 * Is a plugin active on this site or network-wide? (Read straight from the options; no admin includes needed.)
	 *
	 * @param string $file Plugin file.
	 */
	private static function is_active( string $file ): bool {
		if ( in_array( $file, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $file ] );
	}

	/**
	 * Swap (or remove) a plugin in the active lists without running its deactivation routine, which would clear
	 * the cron events and rewrite rules RankCraft SEO shares with it.
	 *
	 * @param string $old Old plugin file.
	 * @param string $new Replacement ('' = just deactivate).
	 */
	private static function replace( string $old, string $new ): void {
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( $old, $active, true ) ) {
			$active = array_values( array_diff( $active, array( $old ) ) );
			if ( '' !== $new && ! in_array( $new, $active, true ) ) {
				$active[] = $new;
			}
			sort( $active );
			update_option( 'active_plugins', $active );
		}
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			if ( isset( $network[ $old ] ) ) {
				unset( $network[ $old ] );
				if ( '' !== $new ) {
					$network[ $new ] = time();
				}
				update_site_option( 'active_sitewide_plugins', $network );
			}
		}
	}

	/**
	 * One-time notice after the hand-over.
	 */
	public static function notice(): void {
		$record = get_option( self::OPTION );
		if ( ! is_array( $record ) || ! empty( $record['dismissed'] ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$old_installed = file_exists( WP_PLUGIN_DIR . '/' . self::OLD_FREE ) || file_exists( WP_PLUGIN_DIR . '/' . self::OLD_PRO );
		$pro_missing   = 'missing' === ( $record['pro'] ?? '' ) && ! file_exists( WP_PLUGIN_DIR . '/' . self::NEW_PRO );
		$lines         = array( __( 'NexPress SEO is now RankCraft SEO. Your settings, SEO data, redirects, schema, sitemaps and Google connection were kept, so there is nothing to set up again.', 'rankcraft-seo' ) );
		if ( $pro_missing ) {
			$lines[] = __( 'NexPress SEO Pro was deactivated because it only works with the old plugin. Install RankCraft SEO Pro to turn your Pro features back on; your Pro data is kept.', 'rankcraft-seo' );
		}
		if ( $old_installed ) {
			$lines[] = __( 'The old NexPress SEO plugins are deactivated. You can delete them from the Plugins screen; RankCraft SEO makes sure this never deletes your data.', 'rankcraft-seo' );
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=rankcraft_seo_migration_notice' ), 'rankcraft_seo_migration_notice' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'RankCraft SEO', 'rankcraft-seo' ) . '</strong></p>';
		foreach ( $lines as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}
		echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Dismiss', 'rankcraft-seo' ) . '</a></p></div>';
	}

	/**
	 * Hide the notice.
	 */
	public static function dismiss(): void {
		check_admin_referer( 'rankcraft_seo_migration_notice' );
		if ( current_user_can( 'activate_plugins' ) ) {
			$record = get_option( self::OPTION );
			if ( is_array( $record ) ) {
				$record['dismissed'] = true;
				update_option( self::OPTION, $record, false );
			}
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Before WordPress runs the OLD plugin's uninstall.php: that file would delete data RankCraft SEO now uses
	 * (always the Pro secrets and cron events, and everything when "remove data on uninstall" is on). Remove the file
	 * (WordPress deletes the whole folder next anyway); if that is not possible, neutralise it.
	 *
	 * @param string $plugin Plugin file being uninstalled.
	 */
	public static function guard_uninstall( $plugin ): void {
		if ( ! in_array( $plugin, array( self::OLD_FREE, self::OLD_PRO ), true ) ) {
			return;
		}
		$file = WP_PLUGIN_DIR . '/' . dirname( $plugin ) . '/uninstall.php';
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
		}
		if ( ! file_exists( $file ) ) {
			return;
		}
		// Could not remove it: make it see "keep data", and put back anything it deletes anyway.
		foreach ( array( 'nexpress_seo_settings', 'nexpress_seo_pro_settings' ) as $option ) {
			add_filter( 'option_' . $option, array( self::class, 'keep_data' ), PHP_INT_MAX );
		}
		global $wpdb;
		self::$snapshot = array();
		$rows           = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'nexpress_seo_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $row ) {
			self::$snapshot[ $row->option_name ] = array( maybe_unserialize( $row->option_value ), $row->autoload );
		}
	}

	/**
	 * Force "do not remove data" while the old uninstall routine reads the settings.
	 *
	 * @param mixed $value Settings.
	 * @return mixed
	 */
	public static function keep_data( $value ) {
		if ( is_array( $value ) ) {
			unset( $value['remove_data_on_uninstall'] );
			if ( isset( $value['other'] ) && is_array( $value['other'] ) ) {
				$value['other']['remove_data_on_uninstall'] = false;
			}
		}
		return $value;
	}

	/**
	 * Put back options the old uninstall routine deleted.
	 *
	 * @param string $plugin Plugin file.
	 */
	public static function restore_after_uninstall( $plugin ): void {
		if ( null === self::$snapshot || ! in_array( $plugin, array( self::OLD_FREE, self::OLD_PRO ), true ) ) {
			return;
		}
		foreach ( self::$snapshot as $name => $row ) {
			if ( false === get_option( $name ) ) {
				add_option( $name, $row[0], '', $row[1] );
			}
		}
		self::$snapshot = null;
	}
}
