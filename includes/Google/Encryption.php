<?php
/**
 * Encryption of the Google OAuth records kept by the central RankCraft service (Broker).
 *
 * Key: GOOGLE_OAUTH_ENCRYPTION_KEY (environment variable or constant; 32+ random bytes, given as base64, hex or a long
 * random string). Rotation: put the old key in GOOGLE_OAUTH_ENCRYPTION_KEY_PREVIOUS (a comma-separated list is allowed)
 * and the new one in GOOGLE_OAUTH_ENCRYPTION_KEY: records are read with whichever key wrote them and re-encrypted with
 * the current key the next time they are saved (the daily clean-up re-encrypts all of them).
 * Without GOOGLE_OAUTH_ENCRYPTION_KEY the records use Core\Crypto (WordPress salts), as in 1.5–1.6.
 *
 * Format: "g1:<key id>:<base64(iv | tag | ciphertext)>", AES-256-GCM, key id = first 8 hex of SHA-256 of the derived key.
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Google;

use RankCraftSEO\Core\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Encryption.
 */
final class Encryption {

	public const ENV_KEY      = 'GOOGLE_OAUTH_ENCRYPTION_KEY';
	public const ENV_PREVIOUS = 'GOOGLE_OAUTH_ENCRYPTION_KEY_PREVIOUS';

	/**
	 * Raw value of a setting (constant first, then environment).
	 *
	 * @param string $name Name.
	 */
	private static function setting( string $name ): string {
		if ( defined( $name ) ) {
			return trim( (string) constant( $name ) );
		}
		foreach ( array( $_ENV[ $name ] ?? null, $_SERVER[ $name ] ?? null, getenv( $name ) ) as $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( is_string( $v ) && '' !== trim( $v ) ) {
				return trim( $v );
			}
		}
		return '';
	}

	/**
	 * 32-byte key from a configured value ('' when it is too weak to use).
	 *
	 * @param string $value Configured value.
	 */
	private static function derive( string $value ): string {
		if ( strlen( $value ) < 32 ) {
			return '';
		}
		$raw = ctype_xdigit( $value ) && 64 <= strlen( $value ) ? hex2bin( $value ) : base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$ikm = ( is_string( $raw ) && strlen( $raw ) >= 32 ) ? $raw : $value;
		return hash_hkdf( 'sha256', $ikm, 32, 'nexpress-seo/google-oauth/v1' );
	}

	/**
	 * Current key, or '' when GOOGLE_OAUTH_ENCRYPTION_KEY is not set (Core\Crypto is used then).
	 */
	public static function current(): string {
		return self::derive( self::setting( self::ENV_KEY ) );
	}

	/**
	 * Is a dedicated key configured?
	 */
	public static function configured(): bool {
		return '' !== self::current();
	}

	/**
	 * Problem with the configured key ('' = fine or not set).
	 */
	public static function problem(): string {
		$v = self::setting( self::ENV_KEY );
		return '' !== $v && '' === self::derive( $v ) ? 'weak_key' : '';
	}

	/**
	 * Key id.
	 *
	 * @param string $key Derived key.
	 */
	private static function kid( string $key ): string {
		return substr( hash( 'sha256', $key ), 0, 8 );
	}

	/**
	 * Every key that may have written a stored record: current first, then previous ones.
	 *
	 * @return array<string,string> key id => key
	 */
	private static function keys(): array {
		$out = array();
		$cur = self::current();
		if ( '' !== $cur ) {
			$out[ self::kid( $cur ) ] = $cur;
		}
		foreach ( explode( ',', self::setting( self::ENV_PREVIOUS ) ) as $v ) {
			$k = self::derive( trim( $v ) );
			if ( '' !== $k ) {
				$out[ self::kid( $k ) ] = $k;
			}
		}
		return $out;
	}

	/**
	 * Encrypt with the current key.
	 *
	 * @param string $plain Plain text.
	 */
	public static function encrypt( string $plain ): string {
		$key = self::current();
		if ( '' === $key ) {
			return Crypto::encrypt( $plain );
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		return false === $ct ? '' : 'g1:' . self::kid( $key ) . ':' . base64_encode( $iv . $tag . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a record written with the current, a previous, or the WordPress-salt key ('' when none fits).
	 *
	 * @param string $blob Blob.
	 */
	public static function decrypt( string $blob ): string {
		if ( 0 === strpos( $blob, 'v1:' ) ) {
			return Crypto::decrypt( $blob );
		}
		if ( ! preg_match( '/^g1:([a-f0-9]{8}):(.+)$/s', $blob, $m ) ) {
			return '';
		}
		$keys = self::keys();
		if ( ! isset( $keys[ $m[1] ] ) ) {
			return '';
		}
		$raw = base64_decode( $m[2], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $keys[ $m[1] ], OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Was this blob written with something other than the current key (so it should be re-encrypted)?
	 *
	 * @param string $blob Blob.
	 */
	public static function stale( string $blob ): bool {
		$cur = self::current();
		if ( '' === $cur ) {
			return 0 === strpos( $blob, 'g1:' ); // the dedicated key was removed: move back to Core\Crypto
		}
		return 0 !== strpos( $blob, 'g1:' . self::kid( $cur ) . ':' );
	}
}
