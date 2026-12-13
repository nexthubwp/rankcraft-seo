<?php
/**
 * Prints JSON-LD on the frontend.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Schema;

use RankCraftSEO\Integrations\Conflicts;
use RankCraftSEO\SEO\Context;

defined( 'ABSPATH' ) || exit;

/**
 * JSON-LD output.
 */
final class SchemaOutput {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print_schema' ), 3 );
	}

	/**
	 * Output.
	 */
	public function print_schema(): void {
		if ( is_admin() || is_feed() || ! Conflicts::should_output() ) {
			return;
		}
		/**
		 * Disable schema output entirely.
		 *
		 * @param bool $enabled Enabled.
		 */
		if ( ! apply_filters( 'rankcraft_seo_schema_enabled', true ) ) {
			return;
		}
		$graph = SchemaGenerator::graph( Context::current() );
		if ( ! $graph ) {
			return;
		}
		$json = wp_json_encode( SchemaGenerator::document( $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( $json ) {
			wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json', 'class' => 'rankcraft-seo-schema' ) );
		}
	}
}
