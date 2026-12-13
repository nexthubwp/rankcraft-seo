<?php
/**
 * Feature registry.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Describes Free and Pro features. Free never contains Pro implementations;
 * Pro features are only listed so the UI can show what is available with
 * RankCraft SEO Pro. Availability of a Pro feature is decided exclusively by
 * the Pro plugin through the `rankcraft_seo_feature_available` filter, which
 * Pro answers server-side from its verified membership entitlement.
 */
final class Features {

	/**
	 * Registry.
	 *
	 * @return array<string,array{label:string,tier:string,description:string}>
	 */
	public static function registry(): array {
		$features = array(
			// Free.
			'metadata'          => array( 'tier' => 'free', 'label' => __( 'SEO metadata', 'rankcraft-seo' ), 'description' => __( 'Titles, descriptions, canonical, robots, social tags.', 'rankcraft-seo' ) ),
			'analyzer'          => array( 'tier' => 'free', 'label' => __( 'SEO Analyzer', 'rankcraft-seo' ), 'description' => __( 'Score content out of 100 with actionable checks.', 'rankcraft-seo' ) ),
			'schema'            => array( 'tier' => 'free', 'label' => __( 'Basic Schema', 'rankcraft-seo' ), 'description' => __( 'Article, WebSite, WebPage, Organization, Person, BreadcrumbList.', 'rankcraft-seo' ) ),
			'sitemap'           => array( 'tier' => 'free', 'label' => __( 'XML Sitemap', 'rankcraft-seo' ), 'description' => __( 'Sitemap index with posts, pages, taxonomies and images.', 'rankcraft-seo' ) ),
			'robots_txt'        => array( 'tier' => 'free', 'label' => __( 'Robots.txt', 'rankcraft-seo' ), 'description' => __( 'Edit the virtual robots.txt.', 'rankcraft-seo' ) ),
			'breadcrumbs'       => array( 'tier' => 'free', 'label' => __( 'Breadcrumbs', 'rankcraft-seo' ), 'description' => __( 'Shortcode, template tag and schema.', 'rankcraft-seo' ) ),
			'image_seo'         => array( 'tier' => 'free', 'label' => __( 'Image SEO', 'rankcraft-seo' ), 'description' => __( 'Missing ALT and title reports, automatic ALT fallback.', 'rankcraft-seo' ) ),
			'import_export'     => array( 'tier' => 'free', 'label' => __( 'Import & Export', 'rankcraft-seo' ), 'description' => __( 'Migrate from Yoast SEO, Rank Math and All in One SEO.', 'rankcraft-seo' ) ),
			// Pro (implemented only in RankCraft SEO Pro).
			'advanced_analyzer' => array( 'tier' => 'pro', 'label' => __( 'Advanced SEO Analyzer & Audit', 'rankcraft-seo' ), 'description' => __( 'Multiple focus keywords, advanced readability, site-wide audits and reports.', 'rankcraft-seo' ) ),
			'advanced_schema'   => array( 'tier' => 'pro', 'label' => __( 'Advanced Schema Builder', 'rankcraft-seo' ), 'description' => __( 'Several schemas per page, conditional templates, FAQ, HowTo, Review and ItemList builders and custom JSON-LD.', 'rankcraft-seo' ) ),
			'redirects'         => array( 'tier' => 'free', 'label' => __( 'Redirect Manager', 'rankcraft-seo' ), 'description' => __( '301/302/307/410 and regex redirects with hit counters.', 'rankcraft-seo' ) ),
			'monitor_404'       => array( 'tier' => 'free', 'label' => __( '404 Monitor', 'rankcraft-seo' ), 'description' => __( 'Log broken URLs and fix them with redirects.', 'rankcraft-seo' ) ),
			'local_seo'         => array( 'tier' => 'free', 'label' => __( 'Local SEO', 'rankcraft-seo' ), 'description' => __( 'Business details, opening hours and LocalBusiness schema.', 'rankcraft-seo' ) ),
			'woocommerce_seo'   => array( 'tier' => 'free', 'label' => __( 'WooCommerce SEO', 'rankcraft-seo' ), 'description' => __( 'Product schema, SKU, price, availability and product SEO.', 'rankcraft-seo' ) ),
			'ai'                => array( 'tier' => 'pro', 'label' => __( 'AI SEO Assistant', 'rankcraft-seo' ), 'description' => __( 'Generate titles, descriptions, FAQs, outlines and ALT text with your AI provider.', 'rankcraft-seo' ) ),
			'search_console'    => array( 'tier' => 'free', 'label' => __( 'Google Search Console', 'rankcraft-seo' ), 'description' => __( 'Clicks, impressions, CTR and positions from your verified property.', 'rankcraft-seo' ) ),
			'analytics'         => array( 'tier' => 'pro', 'label' => __( 'Advanced Analytics', 'rankcraft-seo' ), 'description' => __( 'Historical search performance reports and keyword tracking.', 'rankcraft-seo' ) ),
			'advanced_images'   => array( 'tier' => 'pro', 'label' => __( 'Advanced Image SEO', 'rankcraft-seo' ), 'description' => __( 'Bulk ALT editing, ALT templates and AI ALT generation.', 'rankcraft-seo' ) ),
			'advanced_sitemap'  => array( 'tier' => 'pro', 'label' => __( 'Advanced Sitemap', 'rankcraft-seo' ), 'description' => __( 'Video and News sitemaps and per-post-type rules.', 'rankcraft-seo' ) ),
			'regex_redirects'   => array( 'tier' => 'pro', 'label' => __( 'Regex redirects', 'rankcraft-seo' ), 'description' => __( 'Redirect rules with regular expressions and capture groups.', 'rankcraft-seo' ) ),
			'keyword_tracking'  => array( 'tier' => 'pro', 'label' => __( 'Keyword tracking', 'rankcraft-seo' ), 'description' => __( 'Track positions for chosen keywords and keep up to 16 months of Search Console history.', 'rankcraft-seo' ) ),
			'advanced_woocommerce' => array( 'tier' => 'pro', 'label' => __( 'Advanced WooCommerce SEO', 'rankcraft-seo' ), 'description' => __( 'Brand and GTIN mapping from attributes or custom fields, variation canonicals.', 'rankcraft-seo' ) ),
			'bulk_edit'         => array( 'tier' => 'pro', 'label' => __( 'Bulk SEO editing', 'rankcraft-seo' ), 'description' => __( 'Edit titles and descriptions for many posts at once.', 'rankcraft-seo' ) ),
		);

		/**
		 * Filter the feature registry.
		 *
		 * @param array $features Features.
		 */
		return apply_filters( 'rankcraft_seo_features', $features );
	}

	/**
	 * Is a feature usable right now on this site?
	 *
	 * @param string $id Feature id.
	 */
	public static function available( string $id ): bool {
		$registry = self::registry();
		if ( ! isset( $registry[ $id ] ) ) {
			return false;
		}
		if ( 'free' === $registry[ $id ]['tier'] ) {
			return true;
		}
		/**
		 * Whether a Pro feature is available. Only RankCraft SEO Pro answers this,
		 * based on server-side membership verification.
		 *
		 * @param bool   $available Default false.
		 * @param string $id        Feature id.
		 */
		return (bool) apply_filters( 'rankcraft_seo_feature_available', false, $id );
	}

	/**
	 * Is the Pro extension installed and active (regardless of entitlement)?
	 */
	public static function pro_installed(): bool {
		return defined( 'RANKCRAFT_SEO_PRO_VERSION' );
	}

	/**
	 * Data for the admin UI.
	 */
	public static function for_ui(): array {
		$out = array();
		foreach ( self::registry() as $id => $f ) {
			$out[ $id ] = array(
				'label'       => $f['label'],
				'description' => $f['description'],
				'tier'        => $f['tier'],
				'available'   => self::available( $id ),
			);
		}
		return $out;
	}

	/**
	 * Where the "Upgrade" experience points. RankCraft SEO Pro is available
	 * exclusively through NextPress Hub membership; the URL is filterable so
	 * the Hub can set it. When empty the UI shows text without a link.
	 */
	public static function upgrade_url(): string {
		return (string) apply_filters( 'rankcraft_seo_upgrade_url', defined( 'RANKCRAFT_SEO_UPGRADE_URL' ) ? RANKCRAFT_SEO_UPGRADE_URL : '' );
	}
}
