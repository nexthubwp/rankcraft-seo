<?php
/**
 * Readability metrics.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Analyzer;

defined( 'ABSPATH' ) || exit;

/**
 * Flesch reading ease, sentence and paragraph length.
 */
final class Readability {

	/**
	 * Compute metrics.
	 *
	 * @param Document $doc Document.
	 */
	public static function analyze( Document $doc ): array {
		$text      = $doc->text();
		$sentences = self::sentences( $text );
		$words     = Text::words( $text );
		$wc        = max( 1, count( $words ) );
		$sc        = max( 1, count( $sentences ) );
		$syll      = 0;
		foreach ( $words as $w ) {
			$syll += self::syllables( $w );
		}
		$flesch = round( 206.835 - 1.015 * ( $wc / $sc ) - 84.6 * ( $syll / $wc ), 1 );
		$flesch = max( 0, min( 100, $flesch ) );

		$long = 0;
		foreach ( $sentences as $s ) {
			if ( count( Text::words( $s ) ) > 20 ) {
				++$long;
			}
		}
		$long_par = 0;
		foreach ( $doc->paragraphs() as $p ) {
			if ( count( Text::words( $p ) ) > 150 ) {
				++$long_par;
			}
		}
		return array(
			'flesch'            => $flesch,
			'flesch_label'      => self::label( $flesch ),
			'sentences'         => count( $sentences ),
			'avg_sentence'      => round( $wc / $sc, 1 ),
			'long_sentence_pct' => count( $sentences ) ? round( $long / count( $sentences ) * 100 ) : 0,
			'long_paragraphs'   => $long_par,
		);
	}

	/**
	 * Split sentences.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function sentences( string $text ): array {
		$parts = preg_split( '/(?<=[.!?。！？])\s+|\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_filter( array_map( 'trim', $parts ?: array() ), static fn( $s ) => count( Text::words( $s ) ) > 0 ) );
	}

	/**
	 * English syllable heuristic.
	 *
	 * @param string $word Word.
	 */
	public static function syllables( string $word ): int {
		$word = strtolower( preg_replace( '/[^a-z]/i', '', remove_accents( $word ) ) );
		if ( '' === $word ) {
			return 1;
		}
		if ( strlen( $word ) <= 3 ) {
			return 1;
		}
		$word = preg_replace( '/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $word );
		$word = preg_replace( '/^y/', '', (string) $word );
		$n    = preg_match_all( '/[aeiouy]{1,2}/', (string) $word );
		return max( 1, (int) $n );
	}

	/**
	 * Label.
	 *
	 * @param float $score Score.
	 */
	public static function label( float $score ): string {
		if ( $score >= 80 ) {
			return __( 'easy', 'rankcraft-seo' );
		}
		if ( $score >= 60 ) {
			return __( 'fairly easy', 'rankcraft-seo' );
		}
		if ( $score >= 50 ) {
			return __( 'fairly difficult', 'rankcraft-seo' );
		}
		if ( $score >= 30 ) {
			return __( 'difficult', 'rankcraft-seo' );
		}
		return __( 'very difficult', 'rankcraft-seo' );
	}
}
