<?php
/**
 * Capabilities and Role Manager.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Security;

use RankCraftSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Two capabilities:
 *  - nexpress_seo_manage: settings, tools, import/export.
 *  - nexpress_seo_edit:   per-post SEO fields (still requires edit_post on the object).
 */
final class Capabilities {

	public const MANAGE = 'nexpress_seo_manage';
	public const EDIT   = 'nexpress_seo_edit';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'rankcraft_seo_settings_updated', array( self::class, 'sync_roles' ) );
	}

	/**
	 * Apply the role configuration to WP roles. Administrators always keep both caps.
	 */
	public static function sync_roles(): void {
		Options::flush();
		$manage = (array) Options::get( 'roles.manage_settings', array( 'administrator' ) );
		$edit   = (array) Options::get( 'roles.edit_post_seo', array( 'administrator', 'editor', 'author' ) );
		$roles  = wp_roles();
		foreach ( $roles->role_objects as $slug => $role ) {
			$is_admin = 'administrator' === $slug;
			if ( $is_admin || in_array( $slug, $manage, true ) ) {
				$role->add_cap( self::MANAGE );
			} else {
				$role->remove_cap( self::MANAGE );
			}
			if ( $is_admin || in_array( $slug, $edit, true ) ) {
				$role->add_cap( self::EDIT );
			} else {
				$role->remove_cap( self::EDIT );
			}
		}
	}

	/**
	 * Current user can manage plugin.
	 */
	public static function can_manage(): bool {
		return current_user_can( self::MANAGE ) || current_user_can( 'manage_options' );
	}

	/**
	 * Current user can edit SEO for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function can_edit_post( int $post_id ): bool {
		return ( current_user_can( self::EDIT ) || current_user_can( 'manage_options' ) ) && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Remove caps from all roles (uninstall).
	 */
	public static function remove_all(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( self::MANAGE );
			$role->remove_cap( self::EDIT );
		}
	}
}
