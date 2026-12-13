<?php
/**
 * SEO fields on category, tag and custom taxonomy edit screens.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Admin;

use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\TermMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Server-rendered fields (no JS dependency) for terms.
 */
final class TermFields {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'attach' ) );
	}

	/**
	 * Attach to every public taxonomy.
	 */
	public function attach(): void {
		foreach ( Options::public_taxonomies() as $tax ) {
			add_action( "{$tax}_edit_form", array( $this, 'render' ), 20, 2 );
			add_action( "edited_{$tax}", array( $this, 'save' ), 10, 1 );
		}
	}

	/**
	 * Render.
	 *
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 */
	public function render( $term, $taxonomy ): void {
		if ( ! $term instanceof \WP_Term || ! current_user_can( 'edit_term', $term->term_id ) ) {
			return;
		}
		wp_nonce_field( 'nexpress_seo_term_' . $term->term_id, 'nexpress_seo_term_nonce' );
		$v = static fn( $k ) => TermMeta::get( $term->term_id, $k );
		$tpl = (array) Options::get( 'taxonomies.' . $taxonomy, array() );
		?>
		<h2><?php esc_html_e( 'RankCraft SEO', 'rankcraft-seo' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-title"><?php esc_html_e( 'SEO title', 'rankcraft-seo' ); ?></label></th>
				<td><input name="nxseo_term[title]" id="nxseo-term-title" type="text" value="<?php echo esc_attr( (string) $v( 'title' ) ); ?>" placeholder="<?php echo esc_attr( (string) ( $tpl['title'] ?? '' ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Leave empty to use the template from Titles & Meta. Variables such as %%term%% and %%sep%% are supported.', 'rankcraft-seo' ); ?></p></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-desc"><?php esc_html_e( 'Meta description', 'rankcraft-seo' ); ?></label></th>
				<td><textarea name="nxseo_term[description]" id="nxseo-term-desc" rows="3" placeholder="<?php echo esc_attr( (string) ( $tpl['description'] ?? '' ) ); ?>"><?php echo esc_textarea( (string) $v( 'description' ) ); ?></textarea></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-kw"><?php esc_html_e( 'Focus keyword', 'rankcraft-seo' ); ?></label></th>
				<td><input name="nxseo_term[focus_keyword]" id="nxseo-term-kw" type="text" value="<?php echo esc_attr( (string) $v( 'focus_keyword' ) ); ?>" /></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-canonical"><?php esc_html_e( 'Canonical URL', 'rankcraft-seo' ); ?></label></th>
				<td><input name="nxseo_term[canonical]" id="nxseo-term-canonical" type="url" value="<?php echo esc_attr( (string) $v( 'canonical' ) ); ?>" /></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-noindex"><?php esc_html_e( 'Robots', 'rankcraft-seo' ); ?></label></th>
				<td>
					<select name="nxseo_term[noindex]" id="nxseo-term-noindex">
						<option value="" <?php selected( $v( 'noindex' ), '' ); ?>><?php esc_html_e( 'Default for this taxonomy', 'rankcraft-seo' ); ?></option>
						<option value="0" <?php selected( $v( 'noindex' ), '0' ); ?>><?php esc_html_e( 'Index', 'rankcraft-seo' ); ?></option>
						<option value="1" <?php selected( $v( 'noindex' ), '1' ); ?>><?php esc_html_e( 'Noindex', 'rankcraft-seo' ); ?></option>
					</select>
					<label style="margin-left:12px"><input type="checkbox" name="nxseo_term[nofollow]" value="1" <?php checked( (bool) $v( 'nofollow' ) ); ?> /> <?php esc_html_e( 'Nofollow', 'rankcraft-seo' ); ?></label>
					<label style="margin-left:12px"><input type="checkbox" name="nxseo_term[sitemap_exclude]" value="1" <?php checked( (bool) $v( 'sitemap_exclude' ) ); ?> /> <?php esc_html_e( 'Exclude from sitemap', 'rankcraft-seo' ); ?></label>
				</td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-og-title"><?php esc_html_e( 'Social title', 'rankcraft-seo' ); ?></label></th>
				<td><input name="nxseo_term[og_title]" id="nxseo-term-og-title" type="text" value="<?php echo esc_attr( (string) $v( 'og_title' ) ); ?>" /></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-og-desc"><?php esc_html_e( 'Social description', 'rankcraft-seo' ); ?></label></th>
				<td><textarea name="nxseo_term[og_description]" id="nxseo-term-og-desc" rows="2"><?php echo esc_textarea( (string) $v( 'og_description' ) ); ?></textarea></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-og-image"><?php esc_html_e( 'Social image URL', 'rankcraft-seo' ); ?></label></th>
				<td><input name="nxseo_term[og_image]" id="nxseo-term-og-image" type="url" value="<?php echo esc_attr( (string) $v( 'og_image' ) ); ?>" /></td>
			</tr>
			<tr class="form-field">
				<th scope="row"><label for="nxseo-term-bc"><?php esc_html_e( 'Breadcrumb title', 'rankcraft-seo' ); ?></label></th>
				<td><input name="nxseo_term[breadcrumb_title]" id="nxseo-term-bc" type="text" value="<?php echo esc_attr( (string) $v( 'breadcrumb_title' ) ); ?>" /></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save.
	 *
	 * @param int $term_id Term ID.
	 */
	public function save( $term_id ): void {
		if ( ! isset( $_POST['nexpress_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexpress_seo_term_nonce'] ) ), 'nexpress_seo_term_' . $term_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', (int) $term_id ) ) {
			return;
		}
		$input = isset( $_POST['nxseo_term'] ) ? (array) wp_unslash( $_POST['nxseo_term'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in TermMeta::set().
		foreach ( TermMeta::keys() as $key ) {
			if ( 'focus_keyword' === $key || isset( $input[ $key ] ) || in_array( $key, array( 'nofollow', 'sitemap_exclude' ), true ) ) {
				TermMeta::set( (int) $term_id, $key, $input[ $key ] ?? '' );
			}
		}
	}
}
