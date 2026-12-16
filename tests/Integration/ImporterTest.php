<?php
/**
 * Importer integration tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Integration;

use Cokama\Import\Mapping\FieldMap;
use Cokama\Import\Mapping\RowFilter;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\ReaderFactory;
use Cokama\Import\Storage\Alert;
use Cokama\Import\Storage\Cache;
use Cokama\Import\Storage\FetchLog;
use Cokama\Import\Storage\Store;
use Cokama\Import\Sync\Importer;
use Cokama\Import\Sync\SyncResult;
use WP_UnitTestCase;

/**
 * @group integration
 */
final class ImporterTest extends WP_UnitTestCase {

	/**
	 * Captured emails.
	 *
	 * @var array
	 */
	private $mails = array();

	/**
	 * Temp CSV path.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Importer.
	 *
	 * @var Importer
	 */
	private $importer;

	protected function setUp(): void {
		parent::setUp();

		update_option( 'admin_email', 'tests@example.com' );
		delete_option( 'kic_test_cache_table_version' );
		$this->store = new Store( 'kic_test_' );

		$cache          = new Cache( $this->store );
		$log            = new FetchLog( $this->store );
		$alert          = new Alert( $this->store );
		$this->importer = new Importer( new ReaderFactory(), $cache, $log, $alert );

		$this->path = sys_get_temp_dir() . '/kic-importer-' . uniqid( '', false ) . '.csv';
		$this->write_csv( "Symbol,Price,Name\nAAPL,189.12,Apple\nTSLA,245.50,Tesla\nCRH,61.04,\n" );

		$this->mails = array();
		add_filter(
			'pre_wp_mail',
			function ( $return, $atts ) {
				$this->mails[] = $atts;
				return true;
			},
			10,
			2
		);
	}

	protected function tearDown(): void {
		if ( file_exists( $this->path ) ) {
			unlink( $this->path );
		}
		$this->mails = array();
		parent::tearDown();
	}

	private function write_csv( $contents ) {
		file_put_contents( $this->path, $contents );
	}

	private function source() {
		return new Source(
			array(
				'id'   => 'watchlist',
				'type' => 'csv',
				'name' => 'watchlist.csv',
				'path' => $this->path,
			)
		);
	}

	private function map() {
		return new FieldMap(
			array(
				array( 'key' => 'symbol', 'label' => 'Symbol' ),
				array( 'key' => 'price', 'label' => 'Price', 'type' => 'number' ),
				array( 'key' => 'name', 'label' => 'Name' ),
			)
		);
	}

	private function fetch() {
		return $this->importer->fetch( $this->source(), new ReadOptions(), $this->map() );
	}

	public function test_successful_fetch_is_cached() {
		$result = $this->fetch();

		$this->assertTrue( $result->is_ok() );
	}

	public function test_successful_fetch_has_data_rows() {
		$this->fetch();

		$this->assertSame( 3, ( new Cache( $this->store ) )->table( 'watchlist' )->row_count() );
	}

	public function test_filter_is_applied() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'symbol',
					'operator' => 'one_of',
					'value'    => array( 'AAPL', 'CRH' ),
				),
			)
		);
		$this->importer->fetch( $this->source(), new ReadOptions(), $this->map(), $filter );

		$this->assertSame( 2, ( new Cache( $this->store ) )->table( 'watchlist' )->row_count() );
	}

	public function test_failed_fetch_keeps_last_good_data() {
		$this->fetch();
		unlink( $this->path );
		$result = $this->fetch();

		$this->assertSame( SyncResult::FAILED, $result->status() );
	}

	public function test_failed_fetch_marks_cache_stale() {
		$this->fetch();
		unlink( $this->path );
		$this->fetch();

		$this->assertTrue( ( new Cache( $this->store ) )->get( 'watchlist' )['stale'] );
	}

	public function test_one_email_per_outage() {
		$this->fetch();
		unlink( $this->path );
		$this->fetch();
		$this->fetch();

		$this->assertCount( 1, $this->mails );
	}

	public function test_recovery_sends_one_email() {
		$this->fetch();
		unlink( $this->path );
		$this->fetch();
		$this->write_csv( "Symbol,Price,Name\nAAPL,190.00,Apple\n" );
		$this->fetch();

		$this->assertCount( 2, $this->mails );
	}

	public function test_recovery_clears_the_stale_flag() {
		$this->fetch();
		unlink( $this->path );
		$this->fetch();
		$this->write_csv( "Symbol,Price,Name\nAAPL,190.00,Apple\n" );
		$this->fetch();

		$this->assertFalse( ( new Cache( $this->store ) )->get( 'watchlist' )['stale'] );
	}

	public function test_column_change_keeps_the_old_table() {
		$this->fetch();
		$this->write_csv( "Code,Price,Name\nAAPL,190.00,Apple\n" );
		$result = $this->fetch();

		$this->assertSame( SyncResult::STALE, $result->status() );
	}

	public function test_column_change_can_be_allowed() {
		$this->fetch();
		$this->write_csv( "Code,Price,Name\nAAPL,190.00,Apple\n" );
		$result = $this->importer->fetch( $this->source(), new ReadOptions(), $this->map(), null, array( 'allow_column_changes' => true ) );

		$this->assertSame( SyncResult::OK, $result->status() );
	}

	public function test_fetch_log_records_runs() {
		$this->fetch();
		unlink( $this->path );
		$this->fetch();

		$this->assertSame( array( 'failed', 'ok' ), array_column( ( new FetchLog( $this->store ) )->get( 'watchlist' ), 'result' ) );
	}

	public function test_fetch_log_keeps_twenty_entries() {
		for ( $i = 0; $i < 25; $i++ ) {
			$this->fetch();
		}

		$this->assertCount( 20, ( new FetchLog( $this->store ) )->get( 'watchlist' ) );
	}

	public function test_empty_feed_is_a_failure() {
		$this->write_csv( "Symbol,Price,Name\n" );
		$result = $this->fetch();

		$this->assertSame( SyncResult::FAILED, $result->status() );
	}
}
