<?php
/**
 * Status, tools and migrations.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Analyzer\Analyzer;
use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Database\Migrator;
use RankCraftSEO\Database\ProDataMigration;
use RankCraftSEO\Links\Links;
use RankCraftSEO\Redirects\Importer as RedirectImporter;

defined( 'ABSPATH' ) || exit;

/**
 * GET /status, POST /tools/{action}, GET /migration, POST /migration/{run|rollback},
 * GET /import/redirects, POST /import/redirects/{preview|run}.
 */
final class StatusController extends BaseController {

	public const TOOLS = array( 'recalculate_scores', 'reindex_links', 'clear_404_log', 'reset_redirect_hits', 'flush_sitemap_cache', 'flush_rewrite_rules', 'clear_analysis_cache', 'reset_settings' );

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route( '/status', \WP_REST_Server::READABLE, array( $this, 'status' ), array( $this, 'can_manage' ) );
		$this->route(
			'/tools/(?P<action>[a-z0-9_]+)',
			\WP_REST_Server::CREATABLE,
			array( $this, 'tool' ),
			array( $this, 'can_manage' ),
			array(
				'action' => array(
					'type' => 'string',
					'enum' => self::TOOLS,
				),
				'offset' => array(
					'type'    => 'integer',
					'default' => 0,
					'minimum' => 0,
				),
				'confirm' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		$this->route( '/migration', \WP_REST_Server::READABLE, array( $this, 'migration' ), array( $this, 'can_manage' ) );
		$this->route( '/migration/run', \WP_REST_Server::CREATABLE, array( $this, 'migration_run' ), array( $this, 'can_manage' ) );
		$this->route( '/migration/rollback', \WP_REST_Server::CREATABLE, array( $this, 'migration_rollback' ), array( $this, 'can_manage' ), array( 'id' => array( 'type' => 'string', 'required' => true ) ) );
		$this->route( '/import/redirects', \WP_REST_Server::READABLE, array( $this, 'redirect_sources' ), $this->perm_manage( 'redirections' ) );
		$this->route(
			'/import/redirects/(?P<step>preview|run)',
			\WP_REST_Server::CREATABLE,
			array( $this, 'redirect_import' ),
			$this->perm_manage( 'redirections' ),
			array(
				'source' => array(
					'type'     => 'string',
					'enum'     => array( 'rankmath', 'redirection' ),
					'required' => true,
				),
			)
		);
	}

	/**
	 * System status.
	 */
	public function status(): \WP_REST_Response {
		global $wpdb;
		$tables = array();
		foreach ( array( 'activity_logs', 'migration_backup', 'redirects', '404_logs', 'links' ) as $t ) {
			$name   = Migrator::table( $t );
			$exists = $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$tables[] = array(
				'name'   => $name,
				'exists' => $exists,
				'rows'   => $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$name}" ) : 0, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			);
		}
		$crons = array();
		foreach ( array( 'nexpress_seo_daily', 'nexpress_seo_404_cleanup', 'nexpress_seo_gsc_sync' ) as $hook ) {
			$next    = wp_next_scheduled( $hook );
			$crons[] = array(
				'hook' => $hook,
				'next' => $next ? (int) $next : 0,
			);
		}
		return rest_ensure_response(
			array(
				'environment' => array(
					'rankcraft_seo' => RANKCRAFT_SEO_VERSION,
					'db_version'   => (string) get_option( Migrator::VERSION_OPTION, '' ),
					'wordpress'    => get_bloginfo( 'version' ),
					'php'          => PHP_VERSION,
					'database'     => $wpdb->db_server_info(),
					'multisite'    => is_multisite(),
					'memory_limit' => (string) ini_get( 'memory_limit' ),
					'permalinks'   => (string) get_option( 'permalink_structure' ),
					'https'        => 0 === strpos( home_url(), 'https://' ),
					'search_engines_discouraged' => '0' === (string) get_option( 'blog_public' ),
					'environment_type' => wp_get_environment_type(),
					'pro'          => defined( 'RANKCRAFT_SEO_PRO_VERSION' ) ? (string) constant( 'RANKCRAFT_SEO_PRO_VERSION' ) : '',
				),
				'tables'      => $tables,
				'cron'        => $crons,
				'conflicts'   => \RankCraftSEO\Integrations\Conflicts::active(),
				'modules'     => Modules::for_ui(),
			)
		);
	}

	/**
	 * Run a tool.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function tool( \WP_REST_Request $r ) {
		global $wpdb;
		$action = (string) $r['action'];
		$offset = (int) $r['offset'];
		switch ( $action ) {
			case 'recalculate_scores':
				$q = new \WP_Query(
					array(
						'post_type'      => Options::public_post_types(),
						'post_status'    => array( 'publish', 'draft', 'future', 'private', 'pending' ),
						'posts_per_page' => 25,
						'offset'         => $offset,
						'orderby'        => 'ID',
						'order'          => 'ASC',
						'fields'         => 'ids',
					)
				);
				foreach ( $q->posts as $id ) {
					Analyzer::analyze_post( (int) $id );
				}
				$next = count( $q->posts ) < 25 ? -1 : $offset + 25;
				return rest_ensure_response( array( 'done' => $offset + count( $q->posts ), 'total' => (int) $q->found_posts, 'next' => $next ) );
			case 'reindex_links':
				if ( ! Modules::enabled( 'link_counter' ) ) {
					return $this->error( 'nxseo_module_disabled', __( 'Turn on the Link Counter module first.', 'rankcraft-seo' ), 403 );
				}
				return rest_ensure_response( Links::reindex_batch( $offset, 50 ) );
			case 'clear_404_log':
				$wpdb->query( 'TRUNCATE TABLE ' . Migrator::table( '404_logs' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
				break;
			case 'reset_redirect_hits':
				$wpdb->query( 'UPDATE ' . Migrator::table( 'redirects' ) . ' SET hits = 0, last_hit = NULL' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
				break;
			case 'flush_sitemap_cache':
				\RankCraftSEO\Sitemap\Sitemap::invalidate();
				delete_transient( 'nxseo_llms_txt' );
				break;
			case 'flush_rewrite_rules':
				flush_rewrite_rules( false );
				break;
			case 'clear_analysis_cache':
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_nxseo_an_' ) . '%', $wpdb->esc_like( '_transient_timeout_nxseo_an_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'reset_settings':
				if ( ! $r['confirm'] ) {
					return $this->error( 'nxseo_confirm', __( 'Confirm to reset all settings.', 'rankcraft-seo' ), 400 );
				}
				// Backed up in the migration log first so it can be restored.
				$log   = (array) get_option( ProDataMigration::LOG_OPTION, array() );
				$log[] = array(
					'id'       => 'settings-reset-' . gmdate( 'YmdHis' ),
					'time'     => time(),
					'type'     => 'settings_reset',
					'snapshot' => array( 'settings' => get_option( Options::OPTION, array() ) ),
				);
				update_option( ProDataMigration::LOG_OPTION, array_slice( $log, -20 ), false );
				update_option( Options::OPTION, array(), true );
				Options::flush();
				break;
		}
		/* translators: %s: tool id */
		ActivityLog::add( 'tools', sprintf( __( 'Tool run: %s', 'rankcraft-seo' ), $action ) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Migration preview + log.
	 */
	public function migration(): \WP_REST_Response {
		$plan = ProDataMigration::preview();
		foreach ( $plan['settings'] as &$s ) {
			unset( $s['values'] );
		}
		unset( $s );
		return rest_ensure_response(
			array(
				'preview' => $plan,
				'log'     => ProDataMigration::log(),
				'done'    => (string) get_option( ProDataMigration::DONE_OPTION, '' ),
			)
		);
	}

	/**
	 * Run the Pro → Free data move again (fills only empty Free data).
	 */
	public function migration_run(): \WP_REST_Response {
		return rest_ensure_response( array( 'entry' => ProDataMigration::run( true ) ) + $this->migration()->get_data() );
	}

	/**
	 * Roll back a logged migration/import/reset.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function migration_rollback( \WP_REST_Request $r ) {
		$id = sanitize_text_field( (string) $r['id'] );
		if ( 0 === strpos( $id, 'redirects-' ) ) {
			$ok = RedirectImporter::rollback( $id );
		} elseif ( 0 === strpos( $id, 'templates-' ) ) {
			$ok = \RankCraftSEO\Database\TemplateRepair::rollback( $id );
		} else {
			$ok = ProDataMigration::rollback( $id );
		}
		if ( ! $ok ) {
			return $this->error( 'nxseo_rollback', __( 'That entry cannot be rolled back (already rolled back or not found).', 'rankcraft-seo' ), 404 );
		}
		return $this->migration();
	}

	/**
	 * Redirect import sources.
	 */
	public function redirect_sources(): \WP_REST_Response {
		return rest_ensure_response( RedirectImporter::sources() );
	}

	/**
	 * Preview or run a redirect import.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function redirect_import( \WP_REST_Request $r ): \WP_REST_Response {
		$source = (string) $r['source'];
		return rest_ensure_response( 'run' === $r['step'] ? RedirectImporter::import( $source ) : RedirectImporter::preview( $source ) );
	}
}
