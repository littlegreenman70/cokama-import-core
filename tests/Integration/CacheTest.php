<?php
/**
 * Cache integration tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Integration;

use Cokama\Import\Model\TableData;
use Cokama\Import\Storage\Cache;
use Cokama\Import\Storage\Store;
use WP_UnitTestCase;

/**
 * @group integration
 */
final class CacheTest extends WP_UnitTestCase {

	private function store() {
		return new Store( 'kic_cache_' );
	}

	private function table( $value = 'Tea' ) {
		return TableData::from_array(
			array(
				'columns' => array( array( 'key' => 'name', 'label' => 'Name' ) ),
				'rows'    => array( array( array( 'v' => $value ) ) ),
			)
		);
	}

	public function test_small_table_is_stored_in_an_option() {
		$cache  = new Cache( $this->store() );
		$result = $cache->save( 'feed', $this->table() );

		$this->assertSame( 'option', $result['stored'] );
	}

	public function test_table_round_trips() {
		$cache = new Cache( $this->store() );
		$cache->save( 'feed', $this->table( 'Coffee' ) );

		$this->assertSame( 'Coffee', $cache->table( 'feed' )->get_cell( 0, 0 )['v'] );
	}

	public function test_unchanged_payload_is_not_rewritten() {
		$cache = new Cache( $this->store() );
		$cache->save( 'feed', $this->table() );
		$second = $cache->save( 'feed', $this->table() );

		$this->assertTrue( $second['unchanged'] );
	}

	public function test_changed_payload_rewrites() {
		$cache = new Cache( $this->store() );
		$cache->save( 'feed', $this->table( 'Tea' ) );
		$change = $cache->save( 'feed', $this->table( 'Coffee' ) );

		$this->assertFalse( $change['unchanged'] );
	}

	public function test_stale_flag_is_kept_in_the_option() {
		$cache = new Cache( $this->store() );
		$cache->save( 'feed', $this->table() );
		$cache->mark_stale( 'feed' );

		$this->assertTrue( $cache->get( 'feed' )['stale'] );
	}

	public function test_large_table_moves_to_the_custom_table() {
		$cache = new Cache( $this->store(), 10 );
		$result = $cache->save( 'feed', $this->table() );

		$this->assertSame( 'table', $result['stored'] );
	}

	public function test_custom_table_round_trips() {
		$cache = new Cache( $this->store(), 10 );
		$cache->save( 'feed', $this->table( 'Coffee' ) );

		$this->assertSame( 'Coffee', $cache->table( 'feed' )->get_cell( 0, 0 )['v'] );
	}

	public function test_custom_table_stale_flag() {
		$cache = new Cache( $this->store(), 10 );
		$cache->save( 'feed', $this->table() );
		$cache->mark_stale( 'feed' );

		$this->assertTrue( $cache->get( 'feed' )['stale'] );
	}

	public function test_delete_removes_the_cache() {
		$cache = new Cache( $this->store() );
		$cache->save( 'feed', $this->table() );
		$cache->delete( 'feed' );

		$this->assertNull( $cache->get( 'feed' ) );
	}
}
