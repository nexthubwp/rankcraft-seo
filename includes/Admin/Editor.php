<?php
/**
 * On-page SEO editor: Gutenberg sidebar + Classic Editor / WooCommerce meta box.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Admin;

use RankCraftSEO\Core\Features;
use RankCraftSEO\Core\Options;
use RankCraftSEO\Metadata\PostMeta;
use RankCraftSEO\REST\Routes;
use RankCraftSEO\Schema\SchemaGenerator;
use RankCraftSEO\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Editor integration. The same React panel renders in the block editor
 * sidebar (meta saved through core REST) and in a classic meta box (meta
 * saved through hidden inputs on post submit).
 */
final class Editor {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_editor' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_classic' ), 10, 2 );
	}

	/**
	 * Is this post type handled?
	 *
	 * @param string $post_type Post type.
	 */
	private function supported( string $post_type ): bool {
		return in_array( $post_type, Options::public_post_types(), true );
	}

	/**
	 * Data passed to the editor bundle.
	 *
	 * @param \WP_Post $post Post.
	 */
	private function data( \WP_Post $post ): array {
		$pt = (array) Options::get( 'post_types.' . $post->post_type, array() );
		return array(
			'restUrl'       => esc_url_raw( rest_url( Routes::NS . '/' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'postId'        => $post->ID,
			'postType'      => $post->post_type,
			'titleTemplate' => (string) ( $pt['title'] ?? '%%title%% %%sep%% %%sitename%%' ),
			'descTemplate'  => (string) ( $pt['description'] ?? '%%excerpt%%' ),
			'defaultNoindex' => ! empty( $pt['noindex'] ),
			'defaultSchema' => (string) ( $pt['schema'] ?? 'Article' ),
			'schemaTypes'   => SchemaGenerator::FREE_TYPES,
			'siteName'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'homeUrl'       => home_url( '/' ),
			'separator'     => (string) Options::get( 'general.separator' ),
			'analyzer'      => Options::get( 'analyzer' ),
			'permalink'     => (string) get_permalink( $post ),
			'features'      => Features::for_ui(),
			'upgradeUrl'    => Features::upgrade_url(),
			'showUpgrade'   => (bool) Options::get( 'other.show_upgrade_prompts', true ),
			'ogImageDefault' => (string) Options::get( 'general.default_og_image' ),
			'twitterCard'   => (string) Options::get( 'general.twitter_card_type' ),
			'richTypes'     => (object) \RankCraftSEO\Schema\Types::available(),
			'linkSuggestions' => \RankCraftSEO\Core\Modules::enabled( 'link_counter' ) && (bool) Options::get( 'links.suggestions', true ),
			// Fields added by extensions (key => type), editable by sections registered on window.RankCraftSEOEditor.
			'analyzerUrl'   => current_user_can( \RankCraftSEO\Security\Capabilities::MANAGE ) ? admin_url( 'admin.php?page=rankcraft-seo-analyzer&post_id=' . $post->ID ) : '',
			'extraMeta'     => (object) array_map( static fn( $f ) => (string) $f[0], array_diff_key( PostMeta::fields(), array_flip( PostMeta::CORE_KEYS ) ) ),
		);
	}

	/**
	 * Enqueue the editor bundle.
	 *
	 * @param string $mode 'block' or 'classic'.
	 * @param \WP_Post $post Post.
	 */
	private function enqueue( string $mode, \WP_Post $post ): void {
		$asset = Assets::manifest( 'editor' );
		if ( ! $asset ) {
			return;
		}
		$deps = array( 'react', 'react-dom', 'wp-element', 'wp-i18n', 'wp-data', 'wp-dom-ready' );
		if ( 'block' === $mode ) {
			$deps = array_merge( $deps, array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-core-data' ) );
		}
		wp_enqueue_media();
		if ( $asset['css'] ) {
			wp_enqueue_style( 'rankcraft-seo-editor', RANKCRAFT_SEO_URL . 'build/' . $asset['css'], array(), RANKCRAFT_SEO_VERSION );
		}
		wp_enqueue_script( 'rankcraft-seo-editor', RANKCRAFT_SEO_URL . 'build/' . $asset['js'], $deps, RANKCRAFT_SEO_VERSION, true );
		wp_set_script_translations( 'rankcraft-seo-editor', 'rankcraft-seo', RANKCRAFT_SEO_DIR . 'languages' );
		$data         = $this->data( $post );
		$data['mode'] = $mode;
		wp_add_inline_script( 'rankcraft-seo-editor', 'window.rankcraftSeoEditor = ' . wp_json_encode( $data ) . ';', 'before' );
		/**
		 * Fires after the editor panel is enqueued (RankCraft SEO Pro enqueues its sections here,
		 * with `rankcraft-seo-editor` as a dependency).
		 *
		 * @param \WP_Post $post Post.
		 * @param string   $mode block|classic.
		 */
		do_action( 'rankcraft_seo_editor_enqueue', $post, $mode );
	}

	/**
	 * Block editor.
	 */
	public function block_editor(): void {
		$post = get_post();
		if ( ! $post || ! $this->supported( $post->post_type ) || ! Capabilities::can_edit_post( $post->ID ) ) {
			return;
		}
		$this->enqueue( 'block', $post );
	}

	/**
	 * Classic editor meta box (also covers the WooCommerce product screen).
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post.
	 */
	public function meta_box( $post_type, $post ): void {
		if ( ! $post instanceof \WP_Post || ! $this->supported( (string) $post_type ) || ! Capabilities::can_edit_post( $post->ID ) ) {
			return;
		}
		if ( function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post( $post ) ) {
			return;
		}
		add_meta_box( 'rankcraft-seo', __( 'RankCraft SEO', 'rankcraft-seo' ), array( $this, 'render_meta_box' ), (string) $post_type, 'normal', 'high' );
		$this->enqueue( 'classic', $post );
	}

	/**
	 * Meta box markup: hidden inputs the React panel keeps in sync.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'nexpress_seo_classic_' . $post->ID, 'nexpress_seo_nonce' );
		echo '<div><div id="rankcraft-seo-metabox" class="' . esc_attr( Admin::APP_CLASS ) . '">';
		foreach ( PostMeta::all( $post->ID ) as $key => $value ) {
			if ( 'score' === $key ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '';
			}
			printf( '<input type="hidden" name="nxseo[%1$s]" id="nxseo-field-%1$s" value="%2$s" />', esc_attr( $key ), esc_attr( (string) $value ) );
		}
		echo '<div id="rankcraft-seo-metabox-root"></div></div></div>';
	}

	/**
	 * Save classic meta box fields.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public function save_classic( $post_id, $post ): void {
		if ( ! isset( $_POST['nexpress_seo_nonce'], $_POST['nxseo'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexpress_seo_nonce'] ) ), 'nexpress_seo_classic_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! Capabilities::can_edit_post( (int) $post_id ) ) {
			return;
		}
		$fields = PostMeta::fields();
		$input  = (array) wp_unslash( $_POST['nxseo'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per field in PostMeta::set().
		foreach ( $fields as $key => $def ) {
			if ( 'score' === $key || ! array_key_exists( $key, $input ) ) {
				continue;
			}
			PostMeta::set( (int) $post_id, $key, $input[ $key ] );
		}
	}
}
