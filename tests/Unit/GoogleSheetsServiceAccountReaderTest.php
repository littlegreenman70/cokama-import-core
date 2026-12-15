<?php
/**
 * Google service-account reader tests (throwaway key, fake HTTP only).
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\GoogleSheetsServiceAccountReader;
use Cokama\Import\Tests\Unit\Fakes\FakeSequenceHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class GoogleSheetsServiceAccountReaderTest extends TestCase {

	/**
	 * Throwaway private key.
	 *
	 * @var string
	 */
	private $private_key = '';

	/**
	 * Throwaway public key.
	 *
	 * @var string
	 */
	private $public_key = '';

	protected function setUp(): void {
		parent::setUp();
		GoogleSheetsServiceAccountReader::reset_cache();
		$resource = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		if ( false === $resource ) {
			$this->markTestSkipped( 'OpenSSL key generation is unavailable.' );
		}
		openssl_pkey_export( $resource, $this->private_key );
		$details          = openssl_pkey_get_details( $resource );
		$this->public_key = (string) $details['key'];
	}

	private function account() {
		return array(
			'type'         => 'service_account',
			'client_email' => 'reader@example-project.iam.gserviceaccount.com',
			'private_key'  => $this->private_key,
		);
	}

	private function decode_segment( $segment ) {
		$padded = strtr( $segment, '-_', '+/' );
		$padded .= str_repeat( '=', ( 4 - strlen( $padded ) % 4 ) % 4 );
		return base64_decode( $padded, true );
	}

	public function test_jwt_is_signed_with_the_service_account_key() {
		$jwt   = GoogleSheetsServiceAccountReader::jwt( $this->account(), 1700000000 );
		$parts = explode( '.', $jwt );
		$this->assertCount( 3, $parts );
		$header  = json_decode( (string) $this->decode_segment( $parts[0] ), true );
		$claims  = json_decode( (string) $this->decode_segment( $parts[1] ), true );
		$verified = openssl_verify( $parts[0] . '.' . $parts[1], (string) $this->decode_segment( $parts[2] ), $this->public_key, OPENSSL_ALGO_SHA256 );
		$this->assertSame( 1, $verified );
		$this->assertSame( 'RS256', $header['alg'] );
		$this->assertSame( 'reader@example-project.iam.gserviceaccount.com', $claims['iss'] );
		$this->assertSame( 'https://www.googleapis.com/auth/spreadsheets.readonly', $claims['scope'] );
		$this->assertSame( 'https://oauth2.googleapis.com/token', $claims['aud'] );
		$this->assertSame( 1700003600, $claims['exp'] );
	}

	public function test_token_is_cached_until_expiry() {
		$client = new FakeSequenceHttpClient();
		$client->queue_post( 200, '{"access_token":"token-one","expires_in":3600}' );
		$client->queue_post( 200, '{"access_token":"token-two","expires_in":3600}' );
		$reader = new GoogleSheetsServiceAccountReader( $client );
		$base   = time();
		$first  = $reader->token( $this->account(), $base );
		$second = $reader->token( $this->account(), $base + 10 );
		$third  = $reader->token( $this->account(), $base + 3600 );
		$this->assertSame( 'token-one', $first );
		$this->assertSame( 'token-one', $second );
		$this->assertSame( 'token-two', $third );
		$this->assertCount( 2, $client->posts );
		$this->assertStringContainsString( 'grant_type=urn%3Aietf%3Aparams%3Aoauth%3Agrant-type%3Ajwt-bearer', $client->posts[0]['args']['body'] );
	}

	public function test_values_get_is_read_with_bearer_token() {
		$client = new FakeSequenceHttpClient();
		$client->queue_post( 200, '{"access_token":"token-abc","expires_in":3600}' );
		$client->queue_get( 200, '{"values":[["Name","Price"],["Tea","1.50"],["Coffee","2.00"]]}' );
		$source = new Source(
			array(
				'id'      => 'private',
				'type'    => Source::TYPE_GOOGLE_SHEETS,
				'name'    => 'Private prices',
				'url'     => 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/edit',
				'options' => array(
					'service_account' => $this->account(),
					'sheet'           => 'Prices',
					'range'           => 'A1:B10',
				),
			)
		);
		$table = ( new GoogleSheetsServiceAccountReader( $client ) )->read( $source, new ReadOptions() );
		$this->assertCount( 1, $client->posts );
		$this->assertStringContainsString( '/v4/spreadsheets/ABC1234567890123456789/values/', $client->gets[0]['url'] );
		$this->assertStringContainsString( 'majorDimension=ROWS', $client->gets[0]['url'] );
		$this->assertSame( 'Bearer token-abc', $client->gets[0]['args']['headers']['Authorization'] );
		$this->assertSame( 3, $table->row_count() );
		$this->assertSame( 'Tea', $table->rows()[1][0]['v'] );
		$this->assertSame( 0, strpos( (string) $table->columns()[0]['label'], 'Name' ) );
	}

	public function test_bad_json_key_is_refused() {
		$source = new Source(
			array(
				'id'      => 'private',
				'type'    => Source::TYPE_GOOGLE_SHEETS,
				'url'     => 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/edit',
				'options' => array( 'service_account' => '{not json' ),
			)
		);
		$this->expectException( ImportException::class );
		( new GoogleSheetsServiceAccountReader( new FakeSequenceHttpClient() ) )->read( $source, new ReadOptions() );
	}

	public function test_403_names_the_service_account_email_not_the_key() {
		$client = new FakeSequenceHttpClient();
		$client->queue_post( 200, '{"access_token":"secret-token-value","expires_in":3600}' );
		$client->queue_get( 403, '{"error":{"message":"forbidden"}}' );
		$source = new Source(
			array(
				'id'      => 'private',
				'type'    => Source::TYPE_GOOGLE_SHEETS,
				'url'     => 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/edit',
				'options' => array(
					'service_account' => $this->account(),
					'sheet'           => 'Sheet1',
				),
			)
		);
		try {
			( new GoogleSheetsServiceAccountReader( $client ) )->read( $source, new ReadOptions() );
			$this->fail( 'Expected 403 message.' );
		} catch ( ImportException $exception ) {
			$message = $exception->getMessage();
			$this->assertStringContainsString( 'reader@example-project.iam.gserviceaccount.com', $message );
			$this->assertStringNotContainsString( 'secret-token-value', $message );
			$this->assertStringNotContainsString( 'PRIVATE KEY', $message );
		}
	}

	public function test_refused_token_does_not_leak_key_or_signature() {
		$client = new FakeSequenceHttpClient();
		$client->queue_post( 400, '{"error":"invalid_grant"}' );
		$reader = new GoogleSheetsServiceAccountReader( $client );
		try {
			$reader->token( $this->account(), time() );
			$this->fail( 'Expected token refusal.' );
		} catch ( ImportException $exception ) {
			$message = $exception->getMessage();
			$this->assertStringNotContainsString( 'PRIVATE KEY', $message );
			$jwt = $this->client_jwt( $client );
			$this->assertNotEmpty( $jwt );
			$this->assertStringNotContainsString( $jwt, $message );
		}
	}

	private function client_jwt( FakeSequenceHttpClient $client ) {
		$body = isset( $client->posts[0]['args']['body'] ) ? (string) $client->posts[0]['args']['body'] : '';
		parse_str( $body, $parsed );
		return isset( $parsed['assertion'] ) ? (string) $parsed['assertion'] : '';
	}
}
