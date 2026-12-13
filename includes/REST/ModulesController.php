<?php
/**
 * Modules and setup wizard endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * GET/POST /modules, GET/POST /setup.
 */
final class ModulesController extends BaseController {

	public const WIZARD_OPTION = 'nexpress_seo_wizard';

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route( '/modules', \WP_REST_Server::READABLE, array( $this, 'list' ), array( $this, 'can_manage' ) );
		$this->route(
			'/modules',
			\WP_REST_Server::CREATABLE,
			array( $this, 'save' ),
			array( $this, 'can_manage' ),
			array(
				'modules' => array(
					'type'     => 'object',
					'required' => true,
				),
			)
		);
		$this->route( '/setup', \WP_REST_Server::READABLE, array( $this, 'setup_status' ), array( $this, 'can_manage' ) );
		$this->route(
			'/setup',
			\WP_REST_Server::CREATABLE,
			array( $this, 'setup_save' ),
			array( $this, 'can_manage' ),
			array(
				'mode'     => array(
					'type' => 'string',
					'enum' => array( 'easy', 'advanced' ),
				),
				'settings' => array( 'type' => 'object' ),
				'complete' => array( 'type' => 'boolean' ),
				'skip'     => array( 'type' => 'boolean' ),
			)
		);
	}

	/**
	 * Module list.
	 */
	public function list(): \WP_REST_Response {
		return rest_ensure_response( Modules::for_ui() );
	}

	/**
	 * Switch modules on/off.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function save( \WP_REST_Request $r ): \WP_REST_Response {
		$known = array_keys( Modules::registry() );
		$in    = array();
		foreach ( (array) $r['modules'] as $id => $on ) {
			if ( in_array( (string) $id, $known, true ) ) {
				$in[ (string) $id ] = (bool) rest_sanitize_boolean( $on );
			}
		}
		Options::update( array( 'modules' => $in ) );
		update_option( 'nexpress_seo_flush_rewrite', 1, true );
		/* translators: %s: module list */
		ActivityLog::add( 'settings', sprintf( __( 'Modules updated: %s', 'rankcraft-seo' ), implode( ', ', array_map( static fn( $k, $v ) => $k . ( $v ? ' on' : ' off' ), array_keys( $in ), $in ) ) ) );
		return rest_ensure_response( Modules::for_ui() );
	}

	/**
	 * Wizard state.
	 */
	public function setup_status(): \WP_REST_Response {
		$state = (array) get_option( self::WIZARD_OPTION, array() );
		return rest_ensure_response(
			array(
				'completed'   => ! empty( $state['completed'] ),
				'skipped'     => ! empty( $state['skipped'] ),
				'mode'        => (string) ( $state['mode'] ?? 'easy' ),
				'conflicts'   => \RankCraftSEO\Integrations\Conflicts::active(),
				'site_name'   => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'permalinks'  => '' !== (string) get_option( 'permalink_structure' ),
				'woocommerce' => class_exists( 'WooCommerce' ),
				'buddypress'  => Modules::requirement_met( 'buddypress' ),
				'importers'   => array_filter( \RankCraftSEO\Integrations\Importer::sources(), static fn( $k ) => \RankCraftSEO\Integrations\Importer::detected( $k ), ARRAY_FILTER_USE_KEY ),
			)
		);
	}

	/**
	 * Save a wizard step (settings go through the normal sanitizer).
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function setup_save( \WP_REST_Request $r ): \WP_REST_Response {
		$settings = (array) ( $r['settings'] ?? array() );
		// The wizard may only touch these sections.
		$settings = array_intersect_key( $settings, array_flip( array( 'general', 'modules', 'sitemap', 'advanced', 'archives', 'local', 'analytics', 'redirections', 'roles' ) ) );
		if ( $settings ) {
			Options::update( $settings );
		}
		$state = (array) get_option( self::WIZARD_OPTION, array() );
		if ( isset( $r['mode'] ) ) {
			$state['mode'] = (string) $r['mode'];
		}
		if ( ! empty( $r['complete'] ) ) {
			$state['completed'] = time();
			ActivityLog::add( 'settings', __( 'Setup wizard completed', 'rankcraft-seo' ) );
		}
		if ( ! empty( $r['skip'] ) ) {
			$state['skipped'] = time();
		}
		update_option( self::WIZARD_OPTION, $state, false );
		return $this->setup_status();
	}
}
