<?php
/**
 * Dashboard data (local metrics only; search data comes from Pro when connected).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Features;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Integrations\Conflicts;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\SEO\ImageSEO;
use RankCraftSEO\SEO\Robots;
use RankCraftSEO\Sitemap\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * GET /dashboard, GET /features.
 */
final class DashboardController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route( '/dashboard', \WP_REST_Server::READABLE, array( $this, 'dashboard' ), array( $this, 'can_manage' ) );
		$this->route( '/features', \WP_REST_Server::READABLE, array( $this, 'features' ), array( $this, 'can_edit' ) );
	}

	/**
	 * Features + Pro status.
	 */
	public function features(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'features'    => Features::for_ui(),
				'pro'         => self::pro_status(),
				'upgrade_url' => Features::upgrade_url(),
			)
		);
	}

	/**
	 * Pro status as reported by the Pro plugin (null when Pro is not installed).
	 */
	public static function pro_status(): ?array {
		/**
		 * Pro status. Only RankCraft SEO Pro provides this.
		 *
		 * @param array|null $status Status.
		 */
		$status = apply_filters( 'rankcraft_seo_pro_status', null );
		return is_array( $status ) ? $status : null;
	}

	/**
	 * Content metrics computed with aggregate SQL.
	 */
	private function content_metrics(): array {
		global $wpdb;
		$types = array_values( array_filter( Options::public_post_types(), static fn( $t ) => ! Options::get( 'post_types.' . $t . '.noindex' ) ) );
		if ( ! $types ) {
			return array( 'published' => 0, 'scored' => 0, 'average' => 0, 'good' => 0, 'ok' => 0, 'poor' => 0, 'unscored' => 0, 'missing_description' => 0, 'missing_keyword' => 0, 'noindex' => 0, 'indexable' => 0 );
		}
		$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$k    = PostMeta::PREFIX;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() list built from array_fill placeholders.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(p.ID) AS published,
					SUM( CASE WHEN CAST(s.meta_value AS UNSIGNED) > 0 THEN 1 ELSE 0 END ) AS scored,
					AVG( CASE WHEN CAST(s.meta_value AS UNSIGNED) > 0 THEN CAST(s.meta_value AS UNSIGNED) END ) AS average,
					SUM( CASE WHEN CAST(s.meta_value AS UNSIGNED) >= 80 THEN 1 ELSE 0 END ) AS good,
					SUM( CASE WHEN CAST(s.meta_value AS UNSIGNED) BETWEEN 50 AND 79 THEN 1 ELSE 0 END ) AS ok,
					SUM( CASE WHEN CAST(s.meta_value AS UNSIGNED) BETWEEN 1 AND 49 THEN 1 ELSE 0 END ) AS poor,
					SUM( CASE WHEN d.meta_value IS NULL OR d.meta_value = '' THEN 1 ELSE 0 END ) AS missing_description,
					SUM( CASE WHEN f.meta_value IS NULL OR f.meta_value = '' THEN 1 ELSE 0 END ) AS missing_keyword,
					SUM( CASE WHEN n.meta_value = '1' THEN 1 ELSE 0 END ) AS noindex
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} n ON n.post_id = p.ID AND n.meta_key = %s
				WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($in)",
				...array_merge( array( $k . 'score', $k . 'description', $k . 'focus_keyword', $k . 'noindex' ), $types )
			),
			ARRAY_A
		);
		// phpcs:enable
		$m = array_map( 'intval', (array) $row );
		$m['average']   = $row && $row['average'] ? (int) round( (float) $row['average'] ) : 0;
		$m['unscored']  = max( 0, $m['published'] - $m['scored'] );
		$m['indexable'] = max( 0, $m['published'] - $m['noindex'] );
		return $m;
	}

	/**
	 * Focus keywords with scores (local data).
	 */
	private function top_keywords(): array {
		$q = new \WP_Query(
			array(
				'post_type'      => Options::public_post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 8,
				'meta_key'       => PostMeta::PREFIX . 'score', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value_num',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'meta_query'     => array( array( 'key' => PostMeta::PREFIX . 'focus_keyword', 'value' => '', 'compare' => '!=' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		return array_map(
			static fn( $p ) => array(
				'keyword' => (string) PostMeta::get( $p->ID, 'focus_keyword' ),
				'post_id' => $p->ID,
				'title'   => wp_strip_all_tags( get_the_title( $p ) ),
				'score'   => (int) PostMeta::get( $p->ID, 'score' ),
				'edit'    => (string) get_edit_post_link( $p->ID, 'raw' ),
			),
			$q->posts
		);
	}

	/**
	 * Issues derived from local configuration and content.
	 *
	 * @param array $content Content metrics.
	 * @param array $images  Image stats.
	 * @param array $sitemap Sitemap status.
	 */
	private function issues( array $content, array $images, array $sitemap ): array {
		$issues = array();
		if ( ! get_option( 'blog_public' ) ) {
			$issues[] = array( 'severity' => 'critical', 'title' => __( 'Search engines are discouraged', 'rankcraft-seo' ), 'description' => __( 'Settings → Reading asks search engines not to index this site. Every page is noindex.', 'rankcraft-seo' ), 'link' => admin_url( 'options-reading.php' ) );
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			$issues[] = array( 'severity' => 'warning', 'title' => __( 'Plain permalinks', 'rankcraft-seo' ), 'description' => __( 'Descriptive URLs help search engines and visitors. Choose a permalink structure such as "Post name".', 'rankcraft-seo' ), 'link' => admin_url( 'options-permalink.php' ) );
		}
		$conflicts = Conflicts::active();
		if ( $conflicts ) {
			$issues[] = array( 'severity' => 'warning', 'title' => __( 'Another SEO plugin is active', 'rankcraft-seo' ), 'description' => implode( ', ', $conflicts ), 'route' => 'import' );
		}
		if ( $content['poor'] > 0 ) {
			/* translators: %d: count */
			$issues[] = array( 'severity' => 'warning', 'title' => sprintf( _n( '%d item has a poor SEO score', '%d items have a poor SEO score', $content['poor'], 'rankcraft-seo' ), $content['poor'] ), 'description' => __( 'Scores below 50 out of 100.', 'rankcraft-seo' ), 'route' => 'content?status=poor' );
		}
		if ( $content['missing_description'] > 0 ) {
			/* translators: %d: count */
			$issues[] = array( 'severity' => 'warning', 'title' => sprintf( _n( '%d item has no custom meta description', '%d items have no custom meta description', $content['missing_description'], 'rankcraft-seo' ), $content['missing_description'] ), 'description' => __( 'The description template is used instead. Hand-written descriptions usually earn more clicks.', 'rankcraft-seo' ), 'route' => 'content?status=no_description' );
		}
		if ( $content['unscored'] > 0 ) {
			/* translators: %d: count */
			$issues[] = array( 'severity' => 'info', 'title' => sprintf( _n( '%d item has not been analyzed', '%d items have not been analyzed', $content['unscored'], 'rankcraft-seo' ), $content['unscored'] ), 'description' => __( 'Open Content SEO and run "Analyze" to score them.', 'rankcraft-seo' ), 'route' => 'content?status=unscored' );
		}
		if ( $images['missing_alt'] > 0 ) {
			/* translators: %d: count */
			$issues[] = array( 'severity' => 'warning', 'title' => sprintf( _n( '%d image is missing ALT text', '%d images are missing ALT text', $images['missing_alt'], 'rankcraft-seo' ), $images['missing_alt'] ), 'description' => __( 'ALT text helps accessibility and image search.', 'rankcraft-seo' ), 'route' => 'images' );
		}
		if ( $sitemap['physical_file'] ) {
			$issues[] = array( 'severity' => 'warning', 'title' => __( 'A physical sitemap file exists', 'rankcraft-seo' ), 'description' => __( 'A sitemap.xml or sitemap_index.xml file in the site root overrides the dynamic sitemap.', 'rankcraft-seo' ), 'route' => 'sitemap' );
		}
		if ( Robots::physical_file_exists() ) {
			$issues[] = array( 'severity' => 'info', 'title' => __( 'A physical robots.txt file exists', 'rankcraft-seo' ), 'description' => __( 'Edits made in RankCraft SEO will not apply until that file is removed.', 'rankcraft-seo' ), 'route' => 'settings/robots' );
		}
		if ( '' === (string) Options::get( 'general.org_logo' ) && 'organization' === Options::get( 'general.knowledge_type' ) && ! has_custom_logo() ) {
			$issues[] = array( 'severity' => 'info', 'title' => __( 'No organization logo', 'rankcraft-seo' ), 'description' => __( 'Add a logo so search engines can show it in knowledge panels.', 'rankcraft-seo' ), 'route' => 'titles' );
		}
		return $issues;
	}

	/**
	 * Dashboard payload.
	 */
	public function dashboard(): \WP_REST_Response {
		$content = $this->content_metrics();
		$images  = ImageSEO::stats();
		$sitemap = Sitemap::status();
		/**
		 * Search performance data for the dashboard. Free returns null; Pro fills it
		 * only with real data from a connected Google Search Console property.
		 *
		 * @param array|null $data Data.
		 */
		$search = apply_filters( 'rankcraft_seo_dashboard_search_performance', null );
		return rest_ensure_response(
			array(
				'content'   => $content,
				'images'    => $images,
				'sitemap'   => array(
					'enabled'        => $sitemap['enabled'],
					'url'            => $sitemap['index_url'],
					'total_urls'     => $sitemap['total_urls'],
					'sitemaps'       => count( $sitemap['providers'] ),
					'last_generated' => $sitemap['last_generated'],
				),
				'issues'    => $this->issues( $content, $images, $sitemap ),
				'keywords'  => $this->top_keywords(),
				'activity'  => ActivityLog::recent( 8 ),
				'search'    => is_array( $search ) ? $search : null,
				'pro'       => self::pro_status(),
				'conflicts' => Conflicts::active(),
			)
		);
	}
}
