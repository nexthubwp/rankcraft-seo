<?php
/**
 * Shared REST helpers.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Base controller. Authentication is the standard WordPress REST cookie +
 * `X-WP-Nonce` (wp_rest) or application passwords; every route declares a
 * permission_callback that checks capabilities.
 */
abstract class BaseController {

	/**
	 * Register routes.
	 */
	abstract public function register_routes(): void;

	/**
	 * Route helper.
	 *
	 * @param string   $route      Route.
	 * @param string   $methods    Methods.
	 * @param callable $callback   Callback.
	 * @param callable $permission Permission.
	 * @param array    $args       Args schema.
	 */
	protected function route( string $route, string $methods, callable $callback, callable $permission, array $args = array() ): void {
		register_rest_route(
			Routes::NS,
			$route,
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => $permission,
				'args'                => $args,
			)
		);
	}

	/**
	 * Permission: manage settings.
	 */
	public function can_manage(): bool {
		return Capabilities::can_manage();
	}

	/**
	 * Permission: edit SEO for any post.
	 */
	public function can_edit(): bool {
		return current_user_can( Capabilities::EDIT ) || Capabilities::can_manage();
	}

	/**
	 * Pagination args.
	 */
	protected function paging_args(): array {
		return array(
			'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ),
			'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100, 'sanitize_callback' => 'absint' ),
			'search'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
		);
	}

	/**
	 * Error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	protected function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error( 'nexpress_seo_' . $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Permission callback: manage capability + module switched on.
	 *
	 * @param string $module Module id (see Core\Modules).
	 */
	protected function perm_manage( string $module ): callable {
		return function () use ( $module ) {
			if ( ! $this->can_manage() ) {
				return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'rankcraft-seo' ), array( 'status' => rest_authorization_required_code() ) );
			}
			return $this->module_on( $module );
		};
	}

	/**
	 * Permission callback: edit capability + module switched on.
	 *
	 * @param string $module Module id.
	 */
	protected function perm_edit( string $module ): callable {
		return function () use ( $module ) {
			if ( ! $this->can_edit() ) {
				return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'rankcraft-seo' ), array( 'status' => rest_authorization_required_code() ) );
			}
			return $this->module_on( $module );
		};
	}

	/**
	 * Module check.
	 *
	 * @param string $module Module id.
	 * @return true|\WP_Error
	 */
	protected function module_on( string $module ) {
		if ( '' !== $module && ! \RankCraftSEO\Core\Modules::enabled( $module ) ) {
			return new \WP_Error( 'nxseo_module_disabled', __( 'This module is switched off. Turn it on in RankCraft SEO → Modules.', 'rankcraft-seo' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * CSV download payload.
	 *
	 * @param string $filename File name.
	 * @param string $csv      CSV text.
	 */
	protected function csv( string $filename, string $csv ): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'filename' => sanitize_file_name( $filename ),
				'csv'      => $csv,
			)
		);
	}
}
