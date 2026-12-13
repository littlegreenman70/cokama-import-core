<?php
/**
 * REST route integration tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Integration;

use Cokama\Import\Model\TableData;
use Cokama\Import\Rest\Routes;
use Cokama\Import\Storage\Cache;
use Cokama\Import\Storage\Store;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * @group integration
 */
final class RoutesTest extends WP_UnitTestCase {

	private function cache( $prefix = 'kicrest_' ) {
		return new Cache( new Store( $prefix ) );
	}

	private function save( Cache $cache ) {
		$cache->save(
			'feed',
			TableData::from_array(
				array(
					'columns' => array(
						array( 'key' => 'symbol', 'label' => 'Symbol' ),
						array( 'key' => 'price', 'label' => 'Price', 'type' => 'number' ),
					),
					'rows'    => array(
						array( array( 'v' => 'AAPL' ), array( 'v' => 189.12 ) ),
					),
				)
			)
		);
	}

	private function register( Routes $routes, $prefix, $is_public ) {
		add_action(
			'rest_api_init',
			function () use ( $routes, $prefix, $is_public ) {
				$routes->register( $prefix, $is_public ? '__return_true' : '__return_false' );
			}
		);
		do_action( 'rest_api_init' );
	}

	private function request( $prefix = 'kicrest' ) {
		return new WP_REST_Request( 'GET', '/' . $prefix . '/v1/source/feed' );
	}

	public function test_published_table_is_returned() {
		$cache = $this->cache();
		$this->save( $cache );

		$routes = new Routes( $cache );
		$this->register( $routes, 'kicrest', true );
		$response = rest_do_request( $this->request() );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_response_has_the_table_rows() {
		$cache = $this->cache();
		$this->save( $cache );

		$this->register( new Routes( $cache ), 'kicrest', true );
		$data = rest_do_request( $this->request() )->get_data();

		$this->assertSame( 'AAPL', $data['rows'][0][0]['v'] );
	}

	public function test_response_has_an_etag() {
		$cache = $this->cache();
		$this->save( $cache );

		$this->register( new Routes( $cache ), 'kicrest', true );
		$headers = rest_do_request( $this->request() )->get_headers();

		$this->assertArrayHasKey( 'ETag', $headers );
	}

	public function test_matching_etag_returns_not_modified() {
		$cache = $this->cache();
		$this->save( $cache );

		$this->register( new Routes( $cache ), 'kicrest', true );
		$first  = rest_do_request( $this->request() );
		$etag   = $first->get_headers()['ETag'];
		$second = $this->request();
		$second->set_header( 'If-None-Match', $etag );

		$this->assertSame( 304, rest_do_request( $second )->get_status() );
	}

	public function test_unpublished_table_is_forbidden() {
		$cache = $this->cache( 'kicrest2_' );
		$this->save( $cache );

		$this->register( new Routes( $cache ), 'kicrest2', false );
		$response = rest_do_request( $this->request( 'kicrest2' ) );

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_unknown_table_is_not_found() {
		$cache = $this->cache( 'kicrest3_' );
		$this->register( new Routes( $cache ), 'kicrest3', true );
		$request = new WP_REST_Request( 'GET', '/kicrest3/v1/source/missing' );
		$response = rest_do_request( $request );

		$this->assertSame( 404, $response->get_status() );
	}

	public function test_output_carries_no_stored_options() {
		$cache = $this->cache( 'kicrest4_' );
		$this->save( $cache );

		$this->register( new Routes( $cache ), 'kicrest4', true );
		$data = rest_do_request( new WP_REST_Request( 'GET', '/kicrest4/v1/source/feed' ) )->get_data();

		$this->assertArrayNotHasKey( 'options', $data );
	}
}
