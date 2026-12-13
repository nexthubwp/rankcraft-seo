<?php
/**
 * Text sanitizing that keeps %%variables%% intact.
 *
 * WordPress' sanitize_text_field() and sanitize_textarea_field() remove anything
 * that looks like a URL-encoded octet (%XX). In SEO templates that destroys
 * variables whose name starts with two hex letters, e.g. %%date%% became
 * "%te%%" and %%category%% became "%tegory%%". These helpers protect the
 * percent signs while the core sanitizer runs.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Template-safe text sanitizers.
 */
final class Text {

	/** Private-use character that stands in for "%" while sanitizing. */
	private const PCT = "\u{E000}";

	/**
	 * Single-line text (sanitize_text_field semantics, % kept).
	 *
	 * @param mixed $value Value.
	 */
	public static function line( $value ): string {
		$v = str_replace( self::PCT, '', (string) $value );
		return str_replace( self::PCT, '%', sanitize_text_field( str_replace( '%', self::PCT, $v ) ) );
	}

	/**
	 * Multi-line text (sanitize_textarea_field semantics, % kept).
	 *
	 * @param mixed $value Value.
	 */
	public static function area( $value ): string {
		$v = str_replace( self::PCT, '', (string) $value );
		return str_replace( self::PCT, '%', sanitize_textarea_field( str_replace( '%', self::PCT, $v ) ) );
	}

	/**
	 * Repair values damaged by the old sanitizing (RankCraft SEO 1.0.x).
	 * Only rewrites the exact damaged form of a known variable, e.g. "%te%%"
	 * when not preceded by another "%", back to "%%date%%".
	 *
	 * @param string $value Stored value.
	 */
	public static function repair( string $value ): string {
		if ( false === strpos( $value, '%' ) ) {
			return $value;
		}
		foreach ( self::damaged_map() as $damaged => $fixed ) {
			$value = (string) preg_replace( '/(?<!%)' . preg_quote( $damaged, '/' ) . '/', $fixed, $value );
		}
		return $value;
	}

	/**
	 * Damaged form => original for every variable name that starts with two hex characters.
	 *
	 * @return array<string,string>
	 */
	private static function damaged_map(): array {
		$out = array();
		foreach ( self::variable_names() as $name ) {
			if ( strlen( $name ) > 2 && ctype_xdigit( substr( $name, 0, 2 ) ) ) {
				$out[ '%' . substr( $name, 2 ) . '%%' ] = '%%' . $name . '%%';
			}
		}
		// Longest first so "%tegory_description%%" wins over shorter matches.
		uksort( $out, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		return $out;
	}

	/**
	 * Variable names known to RankCraft SEO and to the importers.
	 *
	 * @return string[]
	 */
	private static function variable_names(): array {
		// Variables of RankCraft SEO plus those of the importers' sources (Yoast, Rank Math, SEOPress).
		$names = array( 'date', 'datetime', 'category', 'categories', 'category_description', 'description', 'author_description', 'cf_', 'ct_desc_', 'filename' );
		foreach ( array_keys( \RankCraftSEO\Metadata\TemplateVars::documented() ) as $token ) {
			$names[] = trim( (string) $token, '%' );
		}
		return array_values( array_unique( array_map( 'strval', $names ) ) );
	}
}
