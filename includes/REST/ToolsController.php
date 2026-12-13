<?php
/**
 * Import / export / activity endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Integrations\Exporter;
use RankCraftSEO\Integrations\Importer;

defined( 'ABSPATH' ) || exit;

/**
 * Tools.
 */
final class ToolsController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route( '/import/sources', \WP_REST_Server::READABLE, array( $this, 'sources' ), array( $this, 'can_manage' ) );
		$this->route(
			'/import/run',
			\WP_REST_Server::CREATABLE,
			array( $this, 'run' ),
			array( $this, 'can_manage' ),
			array(
				'source'    => array( 'type' => 'string', 'required' => true, 'enum' => array_keys( Importer::sources() ) ),
				'batch'     => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key' ),
				'offset'    => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
				'overwrite' => array( 'type' => 'boolean', 'default' => false ),
				'settings'  => array( 'type' => 'boolean', 'default' => true ),
			)
		);
		$this->route(
			'/import/rollback',
			\WP_REST_Server::CREATABLE,
			array( $this, 'rollback' ),
			array( $this, 'can_manage' ),
			array( 'batch' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key' ) )
		);
		$this->route( '/import/history', \WP_REST_Server::READABLE, array( $this, 'history' ), array( $this, 'can_manage' ) );
		$this->route(
			'/export',
			\WP_REST_Server::READABLE,
			array( $this, 'export' ),
			array( $this, 'can_manage' ),
			array(
				'settings' => array( 'type' => 'boolean', 'default' => true ),
				'meta'     => array( 'type' => 'boolean', 'default' => true ),
			)
		);
		$this->route(
			'/import/file',
			\WP_REST_Server::CREATABLE,
			array( $this, 'import_file' ),
			array( $this, 'can_manage' ),
			array( 'data' => array( 'type' => 'object', 'required' => true ) )
		);
		$this->route(
			'/activity',
			\WP_REST_Server::READABLE,
			array( $this, 'activity' ),
			array( $this, 'can_manage' ),
			array(
				'type'  => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key' ),
				'limit' => array( 'type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => 200 ),
			)
		);
	}

	/**
	 * Detected sources with previews.
	 */
	public function sources(): \WP_REST_Response {
		$out = array();
		foreach ( array_keys( Importer::sources() ) as $source ) {
			$out[] = Importer::preview( $source );
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Run one batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function run( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response(
			Importer::run( (string) $request['source'], (string) $request['batch'], (int) $request['offset'], (bool) $request['overwrite'], (bool) $request['settings'] )
		);
	}

	/**
	 * Rollback.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function rollback( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( Importer::rollback( (string) $request['batch'] ) );
	}

	/**
	 * History + logs.
	 */
	public function history(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'batches' => Importer::history(),
				'logs'    => ActivityLog::recent( 50, 'import' ),
			)
		);
	}

	/**
	 * Export JSON.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function export( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( Exporter::export( (bool) $request['settings'], (bool) $request['meta'] ) );
	}

	/**
	 * Restore JSON.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import_file( \WP_REST_Request $request ) {
		$result = Exporter::import( (array) $request['data'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Activity log.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function activity( \WP_REST_Request $request ): \WP_REST_Response {
		$type = (string) $request['type'];
		return rest_ensure_response( ActivityLog::recent( (int) $request['limit'], '' !== $type ? $type : null ) );
	}
}
