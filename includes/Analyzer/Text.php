<?php
/**
 * Text helpers (Unicode-aware, accent-insensitive).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Analyzer;

defined( 'ABSPATH' ) || exit;

/**
 * Text utilities.
 */
final class Text {

	/**
	 * Lowercase, strip accents, collapse whitespace.
	 *
	 * @param string $text Text.
	 */
	public static function normalize( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = remove_accents( mb_strtolower( $text, 'UTF-8' ) );
		$text = preg_replace( '/[\x{2018}\x{2019}\x{201C}\x{201D}]/u', "'", $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	/**
	 * Words.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function words( string $text ): array {
		$parts = preg_split( '/[^\p{L}\p{N}\']+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return $parts ? $parts : array();
	}

	/**
	 * Whole-phrase match with word boundaries.
	 *
	 * @param string $haystack Haystack (raw).
	 * @param string $needle   Normalized needle.
	 */
	public static function contains( string $haystack, string $needle ): bool {
		return self::count( $haystack, $needle ) > 0;
	}

	/**
	 * Count whole-phrase occurrences.
	 *
	 * @param string $haystack Haystack (raw).
	 * @param string $needle   Normalized needle.
	 */
	public static function count( string $haystack, string $needle ): int {
		if ( '' === $needle ) {
			return 0;
		}
		$h       = self::normalize( $haystack );
		$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( $needle, '/' ) . '(?![\p{L}\p{N}])/u';
		return (int) preg_match_all( $pattern, $h );
	}

	/**
	 * Character position of first match (or PHP_INT_MAX).
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Normalized needle.
	 */
	public static function position( string $haystack, string $needle ): int {
		$pos = mb_strpos( self::normalize( $haystack ), $needle );
		return false === $pos ? PHP_INT_MAX : (int) $pos;
	}

	/**
	 * All words of $needle appear in $haystack (both normalized).
	 *
	 * @param string $needle   Needle.
	 * @param string $haystack Haystack.
	 */
	public static function all_words_in( string $needle, string $haystack ): bool {
		$words = self::words( $needle );
		if ( ! $words ) {
			return false;
		}
		$h = ' ' . $haystack . ' ';
		foreach ( $words as $w ) {
			if ( false === mb_strpos( $h, ' ' . $w . ' ' ) ) {
				return false;
			}
		}
		return true;
	}
}
