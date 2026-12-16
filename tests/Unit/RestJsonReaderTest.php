<?php
/**
 * REST/JSON API reader tests with queued fake responses.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\RestJsonReader;
use Cokama\Import\Tests\Unit\Fakes\FakeSequenceHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class RestJsonReaderTest extends TestCase {

	private function source( array $options = array(), $url = 'https://api.example.com/items' ) {
		return new Source(
			array(
				'id'      => 'api',
				'type'    => Source::TYPE_REST,
				'name'    => 'Items',
				'url'     => $url,
				'options' => $options,
			)
		);
	}

	public function test_single_page_reads_records_at_json_path_and_picks_fields() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '{"data":{"items":[{"id":1,"name":"Tea","hidden":"x"},{"id":2,"name":"Coffee","hidden":"y"}]}}' );
		$table = ( new RestJsonReader( $client ) )->read(
			$this->source(
				array(
					'json_path' => 'data.items',
					'fields'    => array( 'id', 'name' ),
				)
			),
			new ReadOptions()
		);
		$this->assertSame( 2, $table->row_count() );
		$this->assertSame( array( 'id', 'name' ), array_map( function ( $column ) { return $column['key']; }, $table->columns() ) );
		$this->assertSame( 'Tea', $table->rows()[0][1]['v'] );
	}

	public function test_api_key_header_is_added_without_leaking_on_error() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 500, 'server error' );
		try {
			( new RestJsonReader( $client ) )->read(
				$this->source(
					array(
						'api_key'        => 'super-secret-api-key',
						'api_key_header' => 'Authorization',
					)
				),
				new ReadOptions()
			);
			$this->fail( 'Expected HTTP failure.' );
		} catch ( ImportException $exception ) {
			$this->assertStringNotContainsString( 'super-secret-api-key', $exception->getMessage() );
			$this->assertSame( 'Bearer super-secret-api-key', $client->gets[0]['args']['headers']['Authorization'] );
		}
	}

	public function test_custom_header_value_and_options_headers_are_sent() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '[{"id":1}]' );
		( new RestJsonReader( $client ) )->read(
			$this->source(
				array(
					'header_name'  => 'X-Api-Key',
					'header_value' => 'key-999',
				)
			),
			new ReadOptions( array( 'headers' => array( 'X-Extra' => 'one' ) ) )
		);
		$this->assertSame( 'key-999', $client->gets[0]['args']['headers']['X-Api-Key'] );
		$this->assertSame( 'one', $client->gets[0]['args']['headers']['X-Extra'] );
	}

	public function test_page_pagination_stops_when_page_is_short() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '[{"id":1},{"id":2}]' );
		$client->queue_get( 200, '[{"id":3},{"id":4}]' );
		$client->queue_get( 200, '[{"id":5}]' );
		$table = ( new RestJsonReader( $client ) )->read(
			$this->source(
				array(
					'pagination' => 'page',
					'page_param' => 'p',
					'page_size'  => 2,
				)
			),
			new ReadOptions()
		);
		$this->assertSame( 5, $table->row_count() );
		$this->assertCount( 3, $client->gets );
		$this->assertStringContainsString( 'p=1', $client->gets[0]['url'] );
		$this->assertStringContainsString( 'p=2', $client->gets[1]['url'] );
		$this->assertStringContainsString( 'p=3', $client->gets[2]['url'] );
	}

	public function test_page_pagination_honours_page_cap() {
		$client = new FakeSequenceHttpClient();
		for ( $i = 1; $i <= 25; $i++ ) {
			$client->queue_get( 200, '[{"id":' . $i . '}]' );
		}
		$table = ( new RestJsonReader( $client ) )->read(
			$this->source( array( 'pagination' => 'page', 'page_param' => 'page' ) ),
			new ReadOptions()
		);
		$this->assertCount( 20, $client->gets );
		$this->assertSame( 20, $table->row_count() );
	}

	public function test_offset_pagination_sends_offset_and_limit() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '[{"id":1},{"id":2}]' );
		$client->queue_get( 200, '[{"id":3},{"id":4}]' );
		$client->queue_get( 200, '[{"id":5}]' );
		$table = ( new RestJsonReader( $client ) )->read(
			$this->source(
				array(
					'pagination'   => 'offset',
					'page_size'    => 2,
					'offset_param' => 'skip',
					'limit_param'  => 'take',
				)
			),
			new ReadOptions()
		);
		$this->assertSame( 5, $table->row_count() );
		$this->assertStringContainsString( 'skip=0', $client->gets[0]['url'] );
		$this->assertStringContainsString( 'take=2', $client->gets[0]['url'] );
		$this->assertStringContainsString( 'skip=2', $client->gets[1]['url'] );
		$this->assertStringContainsString( 'skip=4', $client->gets[2]['url'] );
	}

	public function test_next_url_in_body_is_followed() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '{"data":{"items":[{"id":1}],"next":"https://api.example.com/items?page=2"}}' );
		$client->queue_get( 200, '{"data":{"items":[{"id":2}]}}' );
		$table = ( new RestJsonReader( $client ) )->read(
			$this->source(
				array(
					'pagination' => 'next_url',
					'json_path'  => 'data.items',
					'next_path'  => 'data.next',
				)
			),
			new ReadOptions()
		);
		$this->assertSame( 2, $table->row_count() );
		$this->assertCount( 2, $client->gets );
		$this->assertSame( 'https://api.example.com/items?page=2', $client->gets[1]['url'] );
	}

	public function test_link_header_next_is_followed() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '[{"id":1}]', array( 'Link' => '<https://api.example.com/items?page=2>; rel="next", <https://api.example.com/items?page=9>; rel="last"' ) );
		$client->queue_get( 200, '[{"id":2}]' );
		$table = ( new RestJsonReader( $client ) )->read(
			$this->source( array( 'pagination' => 'link' ) ),
			new ReadOptions()
		);
		$this->assertSame( 2, $table->row_count() );
		$this->assertCount( 2, $client->gets );
		$this->assertSame( 'https://api.example.com/items?page=2', $client->gets[1]['url'] );
	}

	public function test_http_only_url_is_refused() {
		$this->expectException( ImportException::class );
		( new RestJsonReader( new FakeSequenceHttpClient() ) )->read(
			$this->source( array(), 'http://api.example.com/items' ),
			new ReadOptions()
		);
	}

	public function test_private_and_lan_addresses_are_refused() {
		$reader = new RestJsonReader( new FakeSequenceHttpClient() );
		foreach ( array( 'https://127.0.0.1/items', 'https://192.168.1.9/items', 'https://localhost/items' ) as $url ) {
			try {
				$reader->read( $this->source( array(), $url ), new ReadOptions() );
				$this->fail( 'Expected refusal for ' . $url );
			} catch ( ImportException $exception ) {
				$this->assertStringContainsString( 'Private and local', $exception->getMessage() );
			}
		}
	}

	public function test_pagination_next_url_to_private_address_is_refused() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '{"items":[{"id":1}],"next":"https://127.0.0.1/secret"}' );
		$this->expectException( ImportException::class );
		( new RestJsonReader( $client ) )->read(
			$this->source(
				array(
					'pagination' => 'next_url',
					'json_path'  => 'items',
					'next_path'  => 'next',
				)
			),
			new ReadOptions()
		);
	}

	public function test_invalid_json_is_refused() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '<html>not json</html>' );
		$this->expectException( ImportException::class );
		( new RestJsonReader( $client ) )->read( $this->source(), new ReadOptions() );
	}

	public function test_missing_json_path_is_refused() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '{"data":{"other":[]}}' );
		$this->expectException( ImportException::class );
		( new RestJsonReader( $client ) )->read(
			$this->source( array( 'json_path' => 'data.items' ) ),
			new ReadOptions()
		);
	}

	public function test_oversized_response_is_refused() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, str_repeat( 'a', 5000 ) );
		$this->expectException( ImportException::class );
		( new RestJsonReader( $client ) )->read( $this->source(), new ReadOptions( array( 'max_bytes' => 2048 ) ) );
	}
}
