<?php
/**
 * FAQ and HowTo blocks with structured data.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Blocks;

use RankCraftSEO\Core\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * `nexpress-seo/faq` and `nexpress-seo/howto` are dynamic blocks: the editor
 * stores attributes, PHP renders the HTML, and the same attributes produce a
 * FAQPage / HowTo node in the page's JSON-LD graph.
 */
final class Blocks {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'rankcraft_seo_schema_graph', array( $this, 'graph' ), 16, 2 );
	}

	/**
	 * Register block types and the editor script.
	 */
	public function register_blocks(): void {
		$asset = RANKCRAFT_SEO_DIR . 'build/blocks.js';
		if ( ! file_exists( $asset ) ) {
			return;
		}
		wp_register_script( 'rankcraft-seo-blocks', RANKCRAFT_SEO_URL . 'build/blocks.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), RANKCRAFT_SEO_VERSION, true );
		wp_set_script_translations( 'rankcraft-seo-blocks', 'rankcraft-seo', RANKCRAFT_SEO_DIR . 'languages' );

		register_block_type(
			'nexpress-seo/faq',
			array(
				'api_version'     => 3,
				'title'           => __( 'FAQ (RankCraft SEO)', 'rankcraft-seo' ),
				'category'        => 'text',
				'editor_script'   => 'rankcraft-seo-blocks',
				'render_callback' => array( $this, 'render_faq' ),
				'attributes'      => array(
					'questions' => array(
						'type'    => 'array',
						'default' => array(),
					),
					'headingLevel' => array(
						'type'    => 'number',
						'default' => 3,
					),
				),
			)
		);
		register_block_type(
			'nexpress-seo/howto',
			array(
				'api_version'     => 3,
				'title'           => __( 'How-to (RankCraft SEO)', 'rankcraft-seo' ),
				'category'        => 'text',
				'editor_script'   => 'rankcraft-seo-blocks',
				'render_callback' => array( $this, 'render_howto' ),
				'attributes'      => array(
					'description' => array(
						'type'    => 'string',
						'default' => '',
					),
					'totalTime'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'steps'       => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Clean FAQ items.
	 *
	 * @param array $attrs Attributes.
	 * @return array<int,array{question:string,answer:string}>
	 */
	private static function questions( array $attrs ): array {
		$out = array();
		foreach ( (array) ( $attrs['questions'] ?? array() ) as $q ) {
			$question = trim( wp_strip_all_tags( (string) ( $q['question'] ?? '' ) ) );
			$answer   = trim( wp_kses_post( (string) ( $q['answer'] ?? '' ) ) );
			if ( '' !== $question && '' !== $answer ) {
				$out[] = array(
					'question' => $question,
					'answer'   => $answer,
				);
			}
		}
		return $out;
	}

	/**
	 * Clean HowTo steps.
	 *
	 * @param array $attrs Attributes.
	 * @return array<int,array{name:string,text:string}>
	 */
	private static function steps( array $attrs ): array {
		$out = array();
		foreach ( (array) ( $attrs['steps'] ?? array() ) as $s ) {
			$name = trim( wp_strip_all_tags( (string) ( $s['name'] ?? '' ) ) );
			$text = trim( wp_kses_post( (string) ( $s['text'] ?? '' ) ) );
			if ( '' !== $name || '' !== $text ) {
				$out[] = array(
					'name' => $name,
					'text' => $text,
				);
			}
		}
		return $out;
	}

	/**
	 * Render the FAQ block.
	 *
	 * @param array $attrs Attributes.
	 */
	public function render_faq( $attrs ): string {
		$items = self::questions( (array) $attrs );
		if ( ! $items ) {
			return '';
		}
		$h    = 'h' . max( 2, min( 6, (int) ( $attrs['headingLevel'] ?? 3 ) ) );
		$html = '<div class="nxseo-faq">';
		foreach ( $items as $q ) {
			$html .= '<div class="nxseo-faq-item"><' . $h . ' class="nxseo-faq-question">' . esc_html( $q['question'] ) . '</' . $h . '><div class="nxseo-faq-answer">' . wpautop( $q['answer'] ) . '</div></div>';
		}
		return $html . '</div>';
	}

	/**
	 * Render the HowTo block.
	 *
	 * @param array $attrs Attributes.
	 */
	public function render_howto( $attrs ): string {
		$attrs = (array) $attrs;
		$steps = self::steps( $attrs );
		if ( ! $steps ) {
			return '';
		}
		$html = '<div class="nxseo-howto">';
		if ( '' !== (string) ( $attrs['description'] ?? '' ) ) {
			$html .= '<div class="nxseo-howto-description">' . wpautop( wp_kses_post( (string) $attrs['description'] ) ) . '</div>';
		}
		$html .= '<ol class="nxseo-howto-steps">';
		foreach ( $steps as $s ) {
			$html .= '<li class="nxseo-howto-step">' . ( '' !== $s['name'] ? '<strong class="nxseo-howto-step-name">' . esc_html( $s['name'] ) . '</strong> ' : '' ) . '<div class="nxseo-howto-step-text">' . wpautop( $s['text'] ) . '</div></li>';
		}
		return $html . '</ol></div>';
	}

	/**
	 * Find our blocks (including inside nested blocks).
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $name   Block name.
	 * @return array<int,array> Attribute arrays.
	 */
	private static function find( array $blocks, string $name ): array {
		$found = array();
		foreach ( $blocks as $b ) {
			if ( ( $b['blockName'] ?? '' ) === $name ) {
				$found[] = (array) ( $b['attrs'] ?? array() );
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$found = array_merge( $found, self::find( $b['innerBlocks'], $name ) );
			}
		}
		return $found;
	}

	/**
	 * Add FAQPage / HowTo nodes for the blocks on this post.
	 *
	 * @param array $graph Graph.
	 * @param array $ctx   Context.
	 */
	public function graph( $graph, $ctx ): array {
		$graph = (array) $graph;
		$post  = $ctx['object'] ?? null;
		if ( ! Modules::enabled( 'schema' ) || ! $post instanceof \WP_Post || ! has_blocks( $post->post_content ) ) {
			return $graph;
		}
		foreach ( $graph as $n ) {
			if ( in_array( $n['@type'] ?? '', array( 'FAQPage', 'HowTo' ), true ) ) {
				return $graph; // Another source (e.g. Pro's builder) already describes it.
			}
		}
		$url    = ( $ctx['canonical'] ?? '' ) ?: (string) get_permalink( $post );
		$blocks = parse_blocks( $post->post_content );

		$questions = array();
		foreach ( self::find( $blocks, 'nexpress-seo/faq' ) as $attrs ) {
			$questions = array_merge( $questions, self::questions( $attrs ) );
		}
		if ( $questions ) {
			$graph[] = array(
				'@type'            => 'FAQPage',
				'@id'              => $url . '#faq',
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'mainEntity'       => array_map(
					static fn( $q ) => array(
						'@type'          => 'Question',
						'name'           => $q['question'],
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => wp_strip_all_tags( $q['answer'] ),
						),
					),
					$questions
				),
			);
		}

		$howtos = self::find( $blocks, 'nexpress-seo/howto' );
		if ( $howtos ) {
			$attrs = $howtos[0];
			$steps = self::steps( $attrs );
			if ( $steps ) {
				$node = array(
					'@type'            => 'HowTo',
					'@id'              => $url . '#howto',
					'name'             => wp_strip_all_tags( get_the_title( $post ) ),
					'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
					'step'             => array(),
				);
				if ( '' !== (string) ( $attrs['description'] ?? '' ) ) {
					$node['description'] = wp_strip_all_tags( (string) $attrs['description'] );
				}
				if ( preg_match( '/^P(T?\d+[HMSD])+$/', (string) ( $attrs['totalTime'] ?? '' ) ) ) {
					$node['totalTime'] = (string) $attrs['totalTime'];
				}
				foreach ( $steps as $i => $s ) {
					$node['step'][] = array_filter(
						array(
							'@type'    => 'HowToStep',
							'position' => $i + 1,
							'name'     => $s['name'],
							'text'     => wp_strip_all_tags( $s['text'] ),
							'url'      => $url . '#step-' . ( $i + 1 ),
						)
					);
				}
				$graph[] = $node;
			}
		}
		return $graph;
	}
}
