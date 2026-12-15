<?php
/**
 * Encrypted storage helper for API keys and service-account keys.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Support;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Strings;

/**
 * Encrypts small secrets with AES-256-CBC and an HMAC-SHA256 tag.
 *
 * The key is derived from the site's WordPress salts (or an explicit secret
 * passed by tests). Ciphertext is safe to store in options; plaintext and the
 * key are never included in errors.
 */
final class SecretBox {

	const PREFIX = 'kic1';

	/**
	 * Encrypt a secret.
	 *
	 * @param string      $plaintext Secret text.
	 * @param string|null $secret    Optional site secret override (tests).
	 * @throws ImportException When encryption is unavailable.
	 * @return string
	 */
	public static function encrypt( $plaintext, $secret = null ) {
		$plaintext = (string) $plaintext;
		$key       = self::key( $secret );
		$iv        = random_bytes( 16 );
		$cipher    = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $cipher ) {
			throw new ImportException( Strings::get( 'The secret could not be encrypted.' ) );
		}
		$mac = hash_hmac( 'sha256', self::PREFIX . '|' . $iv . '|' . $cipher, $key, true );

		return self::PREFIX . '.' . self::encode( $iv ) . '.' . self::encode( $cipher ) . '.' . self::encode( $mac );
	}

	/**
	 * Decrypt a stored secret.
	 *
	 * @param string      $payload Ciphertext from encrypt().
	 * @param string|null $secret  Optional site secret override (tests).
	 * @throws ImportException When the payload is not valid for this site.
	 * @return string
	 */
	public static function decrypt( $payload, $secret = null ) {
		$parts = explode( '.', (string) $payload );
		if ( 4 !== count( $parts ) || self::PREFIX !== $parts[0] ) {
			throw new ImportException( Strings::get( 'The stored secret could not be read.' ) );
		}
		$iv     = self::decode( $parts[1] );
		$cipher = self::decode( $parts[2] );
		$mac    = self::decode( $parts[3] );
		if ( false === $iv || false === $cipher || false === $mac || 16 !== strlen( $iv ) ) {
			throw new ImportException( Strings::get( 'The stored secret could not be read.' ) );
		}
		$key      = self::key( $secret );
		$expected = hash_hmac( 'sha256', self::PREFIX . '|' . $iv . '|' . $cipher, $key, true );
		if ( ! hash_equals( $expected, $mac ) ) {
			throw new ImportException( Strings::get( 'The stored secret could not be read on this site.' ) );
		}
		$plain = openssl_decrypt( $cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $plain ) {
			throw new ImportException( Strings::get( 'The stored secret could not be read on this site.' ) );
		}

		return (string) $plain;
	}

	/**
	 * Whether a value looks like an encrypted SecretBox payload.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_encrypted( $value ) {
		return 0 === strpos( (string) $value, self::PREFIX . '.' ) && 4 === count( explode( '.', (string) $value ) );
	}

	/**
	 * Derive the encryption key.
	 *
	 * @param string|null $secret Optional override.
	 * @throws ImportException When no site secret is available.
	 * @return string
	 */
	private static function key( $secret ) {
		$material = null !== $secret && '' !== (string) $secret ? (string) $secret : self::site_secret();
		if ( '' === $material ) {
			throw new ImportException( Strings::get( 'The site secret keys are not configured, so keys cannot be stored securely.' ) );
		}

		return hash( 'sha256', 'cokama-import-secret|' . $material, true );
	}

	/**
	 * Site salt material from WordPress.
	 *
	 * @return string
	 */
	private static function site_secret() {
		if ( function_exists( 'wp_salt' ) ) {
			return (string) wp_salt( 'auth' ) . (string) wp_salt( 'secure_auth' );
		}
		$parts = array();
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT' ) as $constant ) {
			if ( defined( $constant ) ) {
				$parts[] = (string) constant( $constant );
			}
		}

		return implode( '|', $parts );
	}

	/**
	 * URL-safe base64 encoding.
	 *
	 * @param string $data Raw bytes.
	 * @return string
	 */
	private static function encode( $data ) {
		return rtrim( strtr( base64_encode( (string) $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext transport, not obfuscation.
	}

	/**
	 * URL-safe base64 decoding.
	 *
	 * @param string $data Encoded text.
	 * @return string|false
	 */
	private static function decode( $data ) {
		return base64_decode( strtr( (string) $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary ciphertext transport, not obfuscation.
	}
}
