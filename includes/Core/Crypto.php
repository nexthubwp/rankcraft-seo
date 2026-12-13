<?php
/**
 * Encryption for secrets at rest (AI API keys, Google tokens).
 *
 * @package RankCraftSEO
 */

namespace RankCraftSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * AES-256-GCM with a key derived from the site's own salts (wp-config.php).
 * Secrets are never returned to the browser; the UI only learns whether one is set.
 */
final class Crypto {

	/**
	 * Derived key.
	 */
	private static function key(): string {
		$material = ( defined( 'RANKCRAFT_SEO_KEY' ) ? (string) constant( 'RANKCRAFT_SEO_KEY' ) : '' ) . wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		return hash_hkdf( 'sha256', $material, 32, 'nexpress-seo/secret-store/v1' );
	}

	/**
	 * Encrypt.
	 *
	 * @param string $plain Plain text.
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $ct ) {
			return '';
		}
		return 'v1:' . base64_encode( $iv . $tag . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt ('' on failure, e.g. salts changed).
	 *
	 * @param string $blob Blob.
	 */
	public static function decrypt( string $blob ): string {
		if ( 0 !== strpos( $blob, 'v1:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $blob, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Store an encrypted secret in an option (not autoloaded).
	 *
	 * @param string $option Option.
	 * @param string $plain  Value ('' deletes).
	 */
	public static function put( string $option, string $plain ): void {
		if ( '' === $plain ) {
			delete_option( $option );
			return;
		}
		update_option( $option, self::encrypt( $plain ), false );
	}

	/**
	 * Read an encrypted secret.
	 *
	 * @param string $option Option.
	 */
	public static function get( string $option ): string {
		return self::decrypt( (string) get_option( $option, '' ) );
	}

	/**
	 * Mask for display ("sk-…a1b2").
	 *
	 * @param string $secret Secret.
	 */
	public static function mask( string $secret ): string {
		if ( '' === $secret ) {
			return '';
		}
		return strlen( $secret ) <= 8 ? str_repeat( '•', 6 ) : substr( $secret, 0, 3 ) . '…' . substr( $secret, -4 );
	}

	/**
	 * Decrypt a value stored by RankCraft SEO Pro 1.0 (its own key derivation),
	 * used once when Search Console moves from Pro to Free.
	 *
	 * @param string $blob Stored value.
	 */
	public static function decrypt_pro_v1( string $blob ): string {
		if ( 0 !== strpos( $blob, 'v1:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $blob, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$material = ( defined( 'RANKCRAFT_SEO_PRO_KEY' ) ? (string) constant( 'RANKCRAFT_SEO_PRO_KEY' ) : '' ) . wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		$key      = hash_hkdf( 'sha256', $material, 32, 'nexpress-seo-pro/secret-store/v1' );
		$plain    = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}
}
