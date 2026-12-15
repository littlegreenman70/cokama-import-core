<?php
/**
 * SecretBox encryption tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\SecretBox;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class SecretBoxTest extends TestCase {

	public function test_round_trip_encrypts_and_decrypts() {
		$secret = '{"client_email":"a@b.example","private_key":"-----BEGIN PRIVATE KEY-----abc"}';
		$cipher = SecretBox::encrypt( $secret, 'site-secret-material' );
		$this->assertStringStartsWith( 'kic1.', $cipher );
		$this->assertStringNotContainsString( 'private_key', $cipher );
		$this->assertSame( $secret, SecretBox::decrypt( $cipher, 'site-secret-material' ) );
	}

	public function test_same_plaintext_gets_a_fresh_iv() {
		$first  = SecretBox::encrypt( 'api-key-123', 'site-secret-material' );
		$second = SecretBox::encrypt( 'api-key-123', 'site-secret-material' );
		$this->assertNotSame( $first, $second );
	}

	public function test_wrong_site_secret_cannot_decrypt() {
		$cipher = SecretBox::encrypt( 'api-key-123', 'site-secret-material' );
		$this->expectException( ImportException::class );
		SecretBox::decrypt( $cipher, 'other-secret' );
	}

	public function test_tampered_payload_is_refused() {
		$cipher = SecretBox::encrypt( 'api-key-123', 'site-secret-material' );
		$parts  = explode( '.', $cipher );
		$parts[2] = $parts[2] . 'A';
		$this->expectException( ImportException::class );
		SecretBox::decrypt( implode( '.', $parts ), 'site-secret-material' );
	}

	public function test_garbage_payload_is_refused() {
		$this->expectException( ImportException::class );
		SecretBox::decrypt( 'not-an-encrypted-value', 'site-secret-material' );
	}

	public function test_error_does_not_contain_secret_or_site_key() {
		$cipher = SecretBox::encrypt( 'super-secret-api-key', 'site-secret-material' );
		try {
			SecretBox::decrypt( $cipher, 'wrong-site-secret' );
			$this->fail( 'Expected decrypt failure.' );
		} catch ( ImportException $exception ) {
			$message = $exception->getMessage();
			$this->assertStringNotContainsString( 'super-secret-api-key', $message );
			$this->assertStringNotContainsString( 'wrong-site-secret', $message );
			$this->assertStringNotContainsString( 'site-secret-material', $message );
		}
	}

	public function test_is_encrypted_recognises_payloads() {
		$cipher = SecretBox::encrypt( 'api-key-123', 'site-secret-material' );
		$this->assertTrue( SecretBox::is_encrypted( $cipher ) );
		$this->assertFalse( SecretBox::is_encrypted( 'plain-text' ) );
	}

	public function test_missing_site_secret_is_refused() {
		$this->expectException( ImportException::class );
		SecretBox::encrypt( 'api-key-123' );
	}
}
