<?php
/**
 * Redirects and 404 monitor endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Redirects\Handler;
use RankCraftSEO\Redirects\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects controller.
 */
final class RedirectsController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$item_args = array(
			'source'     => array( 'type' => 'string' ),
			'target'     => array( 'type' => 'string' ),
			'code'       => array( 'type' => 'integer', 'enum' => Repository::CODES ),
			'match_type' => array( 'type' => 'string', 'enum' => Repository::MATCHES ),
			'status'     => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ) ),
			'notes'      => array( 'type' => 'string' ),
		);
		$this->route(
			'/redirects',
			\WP_REST_Server::READABLE,
			array( $this, 'index' ),
			$this->perm_manage( 'redirections' ),
			$this->paging_args() + array(
				'status'     => array( 'type' => 'string', 'default' => '' ),
				'match_type' => array( 'type' => 'string', 'default' => '' ),
				'orderby'    => array( 'type' => 'string', 'default' => 'created', 'enum' => array( 'created', 'hits', 'source', 'last_hit' ) ),
			)
		);
		$this->route( '/redirects', \WP_REST_Server::CREATABLE, array( $this, 'create' ), $this->perm_manage( 'redirections' ), $item_args );
		$this->route( '/redirects/(?P<id>\d+)', \WP_REST_Server::CREATABLE, array( $this, 'update' ), $this->perm_manage( 'redirections' ), $item_args );
		$this->route(
			'/redirects/bulk',
			\WP_REST_Server::CREATABLE,
			array( $this, 'bulk' ),
			$this->perm_manage( 'redirections' ),
			array(
				'ids'    => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'required' => true ),
				'action' => array( 'type' => 'string', 'enum' => array( 'delete', 'activate', 'deactivate' ), 'required' => true ),
			)
		);
		$this->route( '/redirects/stats', \WP_REST_Server::READABLE, array( $this, 'stats' ), $this->perm_manage( 'redirections' ) );
		$this->route( '/redirects/export', \WP_REST_Server::READABLE, array( $this, 'export' ), $this->perm_manage( 'redirections' ) );
		$this->route(
			'/redirects/import',
			\WP_REST_Server::CREATABLE,
			array( $this, 'import' ),
			$this->perm_manage( 'redirections' ),
			array(
				'csv'             => array( 'type' => 'string', 'required' => true ),
				'update_existing' => array( 'type' => 'boolean', 'default' => false ),
			)
		);
		$this->route(
			'/redirects/test',
			\WP_REST_Server::CREATABLE,
			array( $this, 'test' ),
			$this->perm_manage( 'redirections' ),
			array( 'url' => array( 'type' => 'string', 'required' => true ) )
		);
		$this->route(
			'/404',
			\WP_REST_Server::READABLE,
			array( $this, 'logs' ),
			$this->perm_manage( 'monitor_404' ),
			$this->paging_args() + array( 'orderby' => array( 'type' => 'string', 'default' => 'last_seen', 'enum' => array( 'last_seen', 'hits' ) ) )
		);
		$this->route(
			'/404/delete',
			\WP_REST_Server::CREATABLE,
			array( $this, 'delete_logs' ),
			$this->perm_manage( 'monitor_404' ),
			array(
				'ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'default' => array() ),
				'all' => array( 'type' => 'boolean', 'default' => false ),
			)
		);
	}

	/**
	 * List.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		return rest_ensure_response( Repository::query( $r->get_params() ) );
	}

	/**
	 * Fields from a request.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	private function fields( \WP_REST_Request $r ): array {
		$out = array();
		foreach ( array( 'source', 'target', 'code', 'match_type', 'status', 'notes' ) as $k ) {
			if ( null !== $r[ $k ] ) {
				$out[ $k ] = $r[ $k ];
			}
		}
		return $out;
	}

	/**
	 * Create.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $r ) {
		$res = Repository::create( $this->fields( $r ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		ActivityLog::add( 'redirect', sprintf( /* translators: 1: source, 2: target */ __( 'Redirect added: %1$s → %2$s', 'rankcraft-seo' ), $res['source'], $res['target'] ?: (string) $res['code'] ) );
		return new \WP_REST_Response( $res, 201 );
	}

	/**
	 * Update.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $r ) {
		$res = Repository::update( (int) $r['id'], $this->fields( $r ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Bulk.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function bulk( \WP_REST_Request $r ): \WP_REST_Response {
		$ids = array_slice( (array) $r['ids'], 0, 500 );
		$n   = 'delete' === $r['action'] ? Repository::delete( $ids ) : Repository::set_status( $ids, 'activate' === $r['action'] ? 'active' : 'inactive' );
		ActivityLog::add( 'redirect', sprintf( /* translators: 1: action, 2: count */ __( 'Redirects bulk %1$s: %2$d', 'rankcraft-seo' ), $r['action'], $n ) );
		return rest_ensure_response( array( 'affected' => $n ) );
	}

	/**
	 * Stats.
	 */
	public function stats(): \WP_REST_Response {
		return rest_ensure_response( Repository::stats() + array( 'match_types' => Repository::allowed_matches() ) );
	}

	/**
	 * CSV export.
	 */
	public function export(): \WP_REST_Response {
		return $this->csv( 'redirects-' . gmdate( 'Y-m-d' ) . '.csv', Repository::export_csv() );
	}

	/**
	 * CSV import.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import( \WP_REST_Request $r ) {
		$csv = (string) $r['csv'];
		if ( strlen( $csv ) > 5 * 1024 * 1024 ) {
			return $this->error( 'too_large', __( 'The CSV file is larger than 5 MB.', 'rankcraft-seo' ), 413 );
		}
		$res = Repository::import_csv( $csv, (bool) $r['update_existing'] );
		ActivityLog::add( 'redirect', sprintf( /* translators: 1: created, 2: updated */ __( 'Redirects imported: %1$d created, %2$d updated', 'rankcraft-seo' ), $res['created'], $res['updated'] ) );
		return rest_ensure_response( $res );
	}

	/**
	 * Test which rule a URL hits.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function test( \WP_REST_Request $r ): \WP_REST_Response {
		$m = Repository::match( (string) $r['url'] );
		return rest_ensure_response( $m ? array( 'match' => true, 'id' => $m[0], 'target' => $m[1], 'code' => $m[2] ) : array( 'match' => false ) );
	}

	/**
	 * 404 log.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function logs( \WP_REST_Request $r ): \WP_REST_Response {
		return rest_ensure_response( Handler::list_404( $r->get_params() ) );
	}

	/**
	 * Delete 404 rows.
	 *
	 * @param \WP_REST_Request $r Request.
	 */
	public function delete_logs( \WP_REST_Request $r ): \WP_REST_Response {
		return rest_ensure_response( array( 'deleted' => Handler::delete_404( (array) $r['ids'], (bool) $r['all'] ) ) );
	}
}
