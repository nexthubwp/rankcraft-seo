<?php
/**
 * Module manager: which feature modules are switched on.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Modules can be switched off in RankCraft SEO → Modules. A disabled module
 * registers no hooks and adds no output. Data is always kept.
 */
final class Modules {

	/**
	 * Module ids => required plugin (no translated strings, safe to use before `init`).
	 */
	private const IDS = array(
		'schema'           => '',
		'sitemap'          => '',
		'redirections'     => '',
		'monitor_404'      => '',
		'link_counter'     => '',
		'image_seo'        => '',
		'local_seo'        => '',
		'woocommerce'      => 'WooCommerce',
		'buddypress'       => 'BuddyPress',
		'page_builders'    => '',
		'analytics'        => '',
		'instant_indexing' => '',
		'llms_txt'         => '',
		'role_manager'     => '',
	);

	/**
	 * Module definitions.
	 *
	 * @return array<string,array{label:string,description:string,requires?:string,requires_label?:string}>
	 */
	public static function registry(): array {
		return array(
			'schema'           => array( 'label' => __( 'Schema (Structured Data)', 'rankcraft-seo' ), 'description' => __( 'JSON-LD graph, per-post schema types, FAQ and HowTo blocks.', 'rankcraft-seo' ) ),
			'sitemap'          => array( 'label' => __( 'Sitemap', 'rankcraft-seo' ), 'description' => __( 'XML sitemap index and HTML sitemap.', 'rankcraft-seo' ) ),
			'redirections'     => array( 'label' => __( 'Redirections', 'rankcraft-seo' ), 'description' => __( '301, 302, 307, 410 and 451 redirects with hit counters and import/export.', 'rankcraft-seo' ) ),
			'monitor_404'      => array( 'label' => __( '404 Monitor', 'rankcraft-seo' ), 'description' => __( 'Log URLs that return 404 and redirect them in one click.', 'rankcraft-seo' ) ),
			'link_counter'     => array( 'label' => __( 'Link Counter & Suggestions', 'rankcraft-seo' ), 'description' => __( 'Count internal, external and incoming links and suggest internal links in the editor.', 'rankcraft-seo' ) ),
			'image_seo'        => array( 'label' => __( 'Image SEO', 'rankcraft-seo' ), 'description' => __( 'Add missing ALT and title attributes automatically.', 'rankcraft-seo' ) ),
			'local_seo'        => array( 'label' => __( 'Local SEO', 'rankcraft-seo' ), 'description' => __( 'LocalBusiness schema, opening hours and a contact shortcode.', 'rankcraft-seo' ) ),
			'woocommerce'      => array( 'label' => __( 'WooCommerce', 'rankcraft-seo' ), 'description' => __( 'Product schema and store indexing rules.', 'rankcraft-seo' ), 'requires' => 'WooCommerce', 'requires_label' => 'WooCommerce' ),
			'buddypress'       => array( 'label' => __( 'BuddyPress', 'rankcraft-seo' ), 'description' => __( 'Titles, descriptions and indexing for member profiles and groups.', 'rankcraft-seo' ), 'requires' => 'BuddyPress', 'requires_label' => 'BuddyPress' ),
			'page_builders'    => array( 'label' => __( 'Page builders & ACF', 'rankcraft-seo' ), 'description' => __( 'Analyze Elementor, Divi and ACF content.', 'rankcraft-seo' ) ),
			'analytics'        => array( 'label' => __( 'Analytics', 'rankcraft-seo' ), 'description' => __( 'Google Search Console overview and the Google Analytics 4 tag.', 'rankcraft-seo' ) ),
			'instant_indexing' => array( 'label' => __( 'Instant Indexing', 'rankcraft-seo' ), 'description' => __( 'Notify Bing, Yandex and other IndexNow engines when content changes.', 'rankcraft-seo' ) ),
			'llms_txt'         => array( 'label' => __( 'llms.txt', 'rankcraft-seo' ), 'description' => __( 'Serve an llms.txt file that points AI tools to your key content.', 'rankcraft-seo' ) ),
			'role_manager'     => array( 'label' => __( 'Role Manager', 'rankcraft-seo' ), 'description' => __( 'Choose which roles can manage settings and edit SEO fields.', 'rankcraft-seo' ) ),
		);
	}

	/**
	 * Whether a module is switched on (and its required plugin is active).
	 *
	 * @param string $id Module id.
	 */
	public static function enabled( string $id ): bool {
		if ( ! array_key_exists( $id, self::IDS ) ) {
			return false;
		}
		if ( ! self::requirement_met( $id ) ) {
			return false;
		}
		$on = (bool) Options::get( 'modules.' . $id, false );

		/**
		 * Filter whether a module is enabled.
		 *
		 * @param bool   $on Enabled.
		 * @param string $id Module id.
		 */
		return (bool) apply_filters( 'rankcraft_seo_module_enabled', $on, $id );
	}

	/**
	 * Whether the plugin a module depends on is active.
	 *
	 * @param string $id Module id.
	 */
	public static function requirement_met( string $id ): bool {
		$req = self::IDS[ $id ] ?? '';
		if ( 'WooCommerce' === $req ) {
			return class_exists( 'WooCommerce' );
		}
		if ( 'BuddyPress' === $req ) {
			return class_exists( 'BuddyPress' ) || function_exists( 'buddypress' );
		}
		return true;
	}

	/**
	 * Data for the admin UI.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_ui(): array {
		$out = array();
		foreach ( self::registry() as $id => $m ) {
			$out[] = array(
				'id'          => $id,
				'label'       => $m['label'],
				'description' => $m['description'],
				'enabled'     => (bool) Options::get( 'modules.' . $id, false ),
				'available'   => self::requirement_met( $id ),
				'requires'    => $m['requires_label'] ?? '',
			);
		}
		return $out;
	}
}
