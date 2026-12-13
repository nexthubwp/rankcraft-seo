<?php
/**
 * Plugin Name:       RankCraft SEO
 * Plugin URI:        https://wordpress.org/plugins/rankcraft-seo/
 * Description:       Complete on-page SEO for WordPress: titles and meta, content analysis, JSON-LD schema, XML sitemaps, robots.txt, breadcrumbs, Open Graph, Twitter Cards, image SEO and migration from other SEO plugins.
 * Version:           2.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            RankCraft
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rankcraft-seo
 * Domain Path:       /languages
 *
 * @package RankCraftSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'RANKCRAFT_SEO_VERSION', '2.1.0' );
define( 'RANKCRAFT_SEO_DB_VERSION', '1.1.0' );
define( 'RANKCRAFT_SEO_FILE', __FILE__ );
define( 'RANKCRAFT_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'RANKCRAFT_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'RANKCRAFT_SEO_BASENAME', plugin_basename( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'RankCraft SEO requires PHP 8.1 or newer.', 'rankcraft-seo' ) . '</p></div>';
		}
	);
	return;
}

require_once RANKCRAFT_SEO_DIR . 'includes/autoload.php';

// NEXPRESS_SEO_* settings in wp-config.php keep working.
\RankCraftSEO\Core\Legacy::config_constants();

register_activation_hook( __FILE__, array( \RankCraftSEO\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \RankCraftSEO\Core\Activator::class, 'deactivate' ) );

// Upgrading from NexPress SEO (the pre-2.0 name): the old plugin loaded first in this request. Stay idle now; from
// the next request on, RankCraft SEO runs alone on the same settings and data.
if ( \RankCraftSEO\Core\Legacy::old_plugin_loaded() ) {
	\RankCraftSEO\Core\Legacy::defer();
	return;
}

require_once RANKCRAFT_SEO_DIR . 'includes/functions.php';
\RankCraftSEO\Core\Legacy::boot();

add_action( 'plugins_loaded', array( \RankCraftSEO\Core\Plugin::class, 'boot' ), 5 );
add_action( 'wp_initialize_site', array( \RankCraftSEO\Core\Activator::class, 'new_site' ), 20 );
