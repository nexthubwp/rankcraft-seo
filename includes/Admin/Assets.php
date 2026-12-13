<?php
/**
 * Reads the Vite build manifest.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Asset helper.
 */
final class Assets {

	/**
	 * Entry files from build/manifest.json for an entry name ('admin' or 'editor').
	 *
	 * @param string $entry Entry.
	 * @return array{js:string,css:string}|null
	 */
	public static function manifest( string $entry ): ?array {
		static $cache = array();
		if ( isset( $cache[ $entry ] ) ) {
			return $cache[ $entry ];
		}
		$js  = 'build/' . $entry . '.js';
		$css = 'build/' . $entry . '.css';
		if ( ! file_exists( RANKCRAFT_SEO_DIR . $js ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				add_action(
					'admin_notices',
					static function () {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'RankCraft SEO: compiled assets are missing. Run "npm run build" in the plugin folder.', 'rankcraft-seo' ) . '</p></div>';
					}
				);
			}
			return null;
		}
		$cache[ $entry ] = array(
			'js'  => $entry . '.js',
			'css' => file_exists( RANKCRAFT_SEO_DIR . $css ) ? $entry . '.css' : '',
		);
		return $cache[ $entry ];
	}
}
