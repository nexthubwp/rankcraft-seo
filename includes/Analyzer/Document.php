<?php
/**
 * Lightweight HTML document model for analysis.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Analyzer;

defined( 'ABSPATH' ) || exit;

/**
 * Parsed content.
 */
final class Document {

	/**
	 * Raw HTML.
	 *
	 * @var string
	 */
	private string $html;

	/**
	 * Plain text cache.
	 *
	 * @var string|null
	 */
	private ?string $text = null;

	/**
	 * Constructor.
	 *
	 * @param string $html HTML.
	 */
	public function __construct( string $html ) {
		// Drop script/style and HTML comments (block delimiters).
		$html       = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', $html );
		$html       = preg_replace( '/<!--.*?-->/s', '', (string) $html );
		$this->html = (string) $html;
	}

	/**
	 * Raw HTML.
	 */
	public function html(): string {
		return $this->html;
	}

	/**
	 * Plain text with block boundaries as newlines.
	 */
	public function text(): string {
		if ( null === $this->text ) {
			$t = preg_replace( '#</(p|div|h[1-6]|li|blockquote|tr|section|article|figcaption)>|<br\s*/?>#i', "$0\n", $this->html );
			$t = html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' );
			$this->text = trim( (string) preg_replace( "/[ \t]+/u", ' ', $t ) );
		}
		return $this->text;
	}

	/**
	 * Word count (Unicode).
	 */
	public function word_count(): int {
		return count( Text::words( $this->text() ) );
	}

	/**
	 * Paragraph texts.
	 *
	 * @return string[]
	 */
	public function paragraphs(): array {
		$out = array();
		if ( preg_match_all( '#<p[^>]*>(.*?)</p>#is', $this->html, $m ) ) {
			foreach ( $m[1] as $p ) {
				$t = trim( html_entity_decode( wp_strip_all_tags( $p ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $t ) {
					$out[] = $t;
				}
			}
		}
		if ( ! $out ) {
			// Classic content without <p>: split on blank lines.
			foreach ( preg_split( "/\n\s*\n/", $this->text() ) ?: array() as $p ) {
				$p = trim( $p );
				if ( '' !== $p ) {
					$out[] = $p;
				}
			}
		}
		return $out;
	}

	/**
	 * Introduction (first paragraph, or first 10% of text).
	 */
	public function intro_text(): string {
		$paras = $this->paragraphs();
		if ( $paras ) {
			return $paras[0];
		}
		$text = $this->text();
		return mb_substr( $text, 0, max( 200, (int) ( mb_strlen( $text ) * 0.1 ) ) );
	}

	/**
	 * Headings of given levels.
	 *
	 * @param int[] $levels Levels.
	 * @return array<int,array{level:int,text:string}>
	 */
	public function headings( array $levels ): array {
		$out = array();
		if ( preg_match_all( '#<h([1-6])[^>]*>(.*?)</h\1>#is', $this->html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $h ) {
				if ( in_array( (int) $h[1], $levels, true ) ) {
					$out[] = array(
						'level' => (int) $h[1],
						'text'  => trim( html_entity_decode( wp_strip_all_tags( $h[2] ), ENT_QUOTES, 'UTF-8' ) ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Images with alt.
	 *
	 * @return array<int,array{src:string,alt:string}>
	 */
	public function images(): array {
		$out = array();
		if ( preg_match_all( '#<img\b[^>]*>#i', $this->html, $m ) ) {
			foreach ( $m[0] as $tag ) {
				$src = preg_match( '/\ssrc=(["\'])(.*?)\1/i', $tag, $s ) ? $s[2] : '';
				$alt = preg_match( '/\salt=(["\'])(.*?)\1/i', $tag, $a ) ? html_entity_decode( $a[2], ENT_QUOTES, 'UTF-8' ) : '';
				$out[] = array( 'src' => $src, 'alt' => $alt );
			}
		}
		return $out;
	}

	/**
	 * Links split by internal/external.
	 *
	 * @param string $host Site host.
	 * @return array{internal:string[],external:string[]}
	 */
	public function links( string $host ): array {
		$internal = array();
		$external = array();
		if ( preg_match_all( '#<a\b[^>]*\shref=(["\'])(.*?)\1#i', $this->html, $m ) ) {
			foreach ( $m[2] as $href ) {
				$href = trim( html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ) );
				if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript):#i', $href ) ) {
					continue;
				}
				$h = wp_parse_url( $href, PHP_URL_HOST );
				if ( ! $h || strtolower( $h ) === strtolower( $host ) || str_ends_with( strtolower( $h ), '.' . strtolower( $host ) ) ) {
					$internal[] = $href;
				} else {
					$external[] = $href;
				}
			}
		}
		return array( 'internal' => $internal, 'external' => $external );
	}
}
