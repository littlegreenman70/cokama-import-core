<?php
/**
 * URL reader tests with a fake HTTP client.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\JsonReader;
use Cokama\Import\Reader\SpreadsheetReader;
use Cokama\Import\Reader\UrlReader;
use Cokama\Import\Tests\Unit\Fakes\FakeHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class UrlReaderTest extends TestCase {

	private function source( $url = 'https://feeds.example.com/prices.csv' ) {
		return new Source(
			array(
				'id'   => 'feed',
				'type' => 'url',
				'name' => 'prices.csv',
				'url'  => $url,
			)
		);
	}

	private function reader( FakeHttpClient $client ) {
		return new UrlReader( $client, new SpreadsheetReader(), new JsonReader() );
	}

	public function test_csv_from_a_url_is_read() {
		$client = new FakeHttpClient( 200, "Name,Price\nTea,1.50\n" );
		$table  = $this->reader( $client )->read( $this->source(), new ReadOptions() );

		$this->assertSame( 2, $table->row_count() );
	}

	public function test_json_from_a_url_is_read() {
		$body   = '{"data":{"items":[{"a":1},{"a":2}]}}';
		$client = new FakeHttpClient( 200, $body );
		$table  = $this->reader( $client )->read(
			$this->source( 'https://feeds.example.com/data.json' ),
			new ReadOptions( array( 'json_path' => 'data.items' ) )
		);

		$this->assertSame( 2, $table->row_count() );
	}

	public function test_http_is_refused_by_default() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient( 200, "a,b\n1,2\n" ) )->read(
			$this->source( 'http://feeds.example.com/prices.csv' ),
			new ReadOptions()
		);
	}

	public function test_http_can_be_allowed_explicitly() {
		$client = new FakeHttpClient( 200, "a,b\n1,2\n" );
		$table  = $this->reader( $client )->read(
			$this->source( 'http://feeds.example.com/prices.csv' ),
			new ReadOptions( array( 'allow_http' => true ) )
		);

		$this->assertSame( 2, $table->row_count() );
	}

	public function test_auth_headers_are_passed_to_the_client() {
		$client = new FakeHttpClient( 200, "a,b\n1,2\n" );
		$this->reader( $client )->read(
			$this->source(),
			new ReadOptions( array( 'headers' => array( 'Authorization' => 'Bearer secret' ) ) )
		);

		$this->assertSame( 'Bearer secret', $client->args['headers']['Authorization'] );
	}

	public function test_loopback_address_is_refused() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient() )->validate_url( 'https://127.0.0.1/feed.csv' );
	}

	public function test_private_network_address_is_refused() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient() )->validate_url( 'https://192.168.1.5/feed.csv' );
	}

	public function test_localhost_name_is_refused() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient() )->validate_url( 'https://localhost/feed.csv' );
	}

	public function test_credentials_in_url_are_refused() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient() )->validate_url( 'https://user:pass@feeds.example.com/x.csv' );
	}

	public function test_other_schemes_are_refused() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient() )->validate_url( 'file:///etc/passwd' );
	}

	public function test_non_success_status_is_reported() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient( 500, 'oops' ) )->read( $this->source(), new ReadOptions() );
	}

	public function test_oversized_body_is_refused() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient( 200, str_repeat( 'x', 100 ) ) )->read(
			$this->source(),
			new ReadOptions( array( 'max_bytes' => 10 ) )
		);
	}

	public function test_empty_body_is_reported() {
		$this->expectException( ImportException::class );
		$this->reader( new FakeHttpClient( 200, "   \n" ) )->read( $this->source(), new ReadOptions() );
	}

	public function test_bytes_are_recorded_on_the_source() {
		$client = new FakeHttpClient( 200, "a,b\n1,2\n" );
		$source = $this->source();
		$this->reader( $client )->read( $source, new ReadOptions() );

		$this->assertSame( 8, $source->bytes() );
	}
}
