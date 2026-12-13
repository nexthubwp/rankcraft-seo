<?php
/**
 * Settings endpoints.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\REST;

use RankCraftSEO\Core\ActivityLog;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\TemplateVars;
use RankCraftSEO\SEO\Robots;

defined( 'ABSPATH' ) || exit;

/**
 * GET/POST /settings, GET /settings/meta, GET /robots.
 */
final class SettingsController extends BaseController {

	/** {@inheritDoc} */
	public function register_routes(): void {
		$this->route( '/settings', \WP_REST_Server::READABLE, array( $this, 'get' ), array( $this, 'can_manage' ) );
		$this->route(
			'/settings',
			\WP_REST_Server::CREATABLE,
			array( $this, 'save' ),
			array( $this, 'can_manage' ),
			array( 'settings' => array( 'type' => 'object', 'required' => true ) )
		);
		$this->route( '/settings/meta', \WP_REST_Server::READABLE, array( $this, 'meta' ), array( $this, 'can_manage' ) );
		$this->route( '/robots', \WP_REST_Server::READABLE, array( $this, 'robots' ), array( $this, 'can_manage' ) );
	}

	/**
	 * All settings.
	 */
	public function get(): \WP_REST_Response {
		return rest_ensure_response( Options::all() );
	}

	/**
	 * Save partial settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$incoming = (array) $request['settings'];
		// Administrators always manage settings.
		if ( isset( $incoming['roles']['manage_settings'] ) && is_array( $incoming['roles']['manage_settings'] ) && ! in_array( 'administrator', $incoming['roles']['manage_settings'], true ) ) {
			$incoming['roles']['manage_settings'][] = 'administrator';
		}
		$saved = Options::update( $incoming );
		ActivityLog::add( 'settings', __( 'Settings updated', 'rankcraft-seo' ), array( 'sections' => array_keys( $incoming ) ) );
		return rest_ensure_response( $saved );
	}

	/**
	 * Labels and choices the settings UI needs.
	 */
	public function meta(): \WP_REST_Response {
		$post_types = array();
		foreach ( Options::public_post_types() as $pt ) {
			$obj          = get_post_type_object( $pt );
			$post_types[] = array( 'name' => $pt, 'label' => $obj->labels->name, 'singular' => $obj->labels->singular_name, 'has_archive' => (bool) $obj->has_archive );
		}
		$taxonomies = array();
		foreach ( Options::public_taxonomies() as $tax ) {
			$obj          = get_taxonomy( $tax );
			$taxonomies[] = array( 'name' => $tax, 'label' => $obj->labels->name );
		}
		$roles = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[] = array( 'value' => $slug, 'label' => translate_user_role( $name ) );
		}
		return rest_ensure_response(
			array(
				'post_types'    => $post_types,
				'taxonomies'    => $taxonomies,
				'roles'         => $roles,
				'variables'     => TemplateVars::documented(),
				'separators'    => array( '-', '–', '—', '|', '·', '•', '»', '«', '~', '*', '/', ':' ),
				'site'          => array(
					'name'    => wp_strip_all_tags( get_bloginfo( 'name' ) ),
					'tagline' => wp_strip_all_tags( get_bloginfo( 'description' ) ),
					'url'     => home_url( '/' ),
					'public'  => (bool) get_option( 'blog_public' ),
				),
				'schema_types'  => \RankCraftSEO\Schema\SchemaGenerator::FREE_TYPES,
			)
		);
	}

	/**
	 * Robots.txt preview.
	 */
	public function robots(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'preview'  => Robots::preview(),
				'physical' => Robots::physical_file_exists(),
				'url'      => home_url( '/robots.txt' ),
			)
		);
	}
}
