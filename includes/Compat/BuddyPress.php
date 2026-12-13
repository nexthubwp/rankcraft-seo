<?php
/**
 * BuddyPress member profiles and groups.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Compat;

use RankCraftSEO\Core\Modules;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\TemplateVars;

defined( 'ABSPATH' ) || exit;

/**
 * Titles, descriptions, canonicals and robots for BuddyPress profile and group
 * pages (Settings → BuddyPress). %%name%% is the member or group name.
 */
final class BuddyPress {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_filter( 'rankcraft_seo_context', array( $this, 'context' ), 20 );
	}

	/**
	 * Adjust the SEO context on BuddyPress pages.
	 *
	 * @param array $ctx Context.
	 * @return array
	 */
	public function context( $ctx ): array {
		$ctx = (array) $ctx;
		if ( ! Modules::enabled( 'buddypress' ) || ! function_exists( 'bp_is_user' ) ) {
			return $ctx;
		}
		if ( bp_is_user() ) {
			$name = function_exists( 'bp_get_displayed_user_fullname' ) ? (string) bp_get_displayed_user_fullname() : '';
			$url  = function_exists( 'bp_members_get_user_url' ) ? (string) bp_members_get_user_url( bp_displayed_user_id() ) : ( function_exists( 'bp_displayed_user_domain' ) ? (string) bp_displayed_user_domain() : '' );
			return $this->apply( $ctx, (string) Options::get( 'buddypress.member_title' ), $name, '', $url, (bool) Options::get( 'buddypress.noindex_members' ) );
		}
		if ( function_exists( 'bp_is_group' ) && bp_is_group() && function_exists( 'groups_get_current_group' ) ) {
			$group = groups_get_current_group();
			if ( $group ) {
				$url = function_exists( 'bp_get_group_url' ) ? (string) bp_get_group_url( $group ) : ( function_exists( 'bp_get_group_permalink' ) ? (string) bp_get_group_permalink( $group ) : '' );
				return $this->apply( $ctx, (string) Options::get( 'buddypress.group_title' ), (string) $group->name, (string) $group->description, $url, (bool) Options::get( 'buddypress.noindex_groups' ) );
			}
		}
		return $ctx;
	}

	/**
	 * Fill the context.
	 *
	 * @param array  $ctx      Context.
	 * @param string $template Title template.
	 * @param string $name     Member/group name.
	 * @param string $desc     Description.
	 * @param string $url      Canonical URL.
	 * @param bool   $noindex  Noindex.
	 */
	private function apply( array $ctx, string $template, string $name, string $desc, string $url, bool $noindex ): array {
		$title = TemplateVars::replace( str_replace( '%%name%%', $name, $template ), array() );
		if ( '' !== trim( $title ) ) {
			$ctx['title'] = TemplateVars::clean( $title );
		}
		if ( '' !== trim( $desc ) ) {
			$ctx['description'] = wp_trim_words( wp_strip_all_tags( $desc ), 30, '…' );
		}
		if ( '' !== $url ) {
			$ctx['canonical'] = $url;
		}
		if ( $noindex ) {
			$ctx['noindex'] = true;
		}
		return $ctx;
	}
}
