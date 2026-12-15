<?php
/**
 * Local smoke checks for cokama-import-core, run against www.cokama.new.
 *
 * Usage: wp eval-file tests/smoke/local.php
 *
 * Uses throwaway options under the cokama_kic_smoke_ prefix and removes them
 * before exiting. No external network call is made.
 *
 * @package Cokama\Import\Tests
 */

$cokama_root = dirname( dirname( __DIR__ ) );
require_once $cokama_root . '/vendor/autoload.php';

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Mapping\CsvSafe;
use Cokama\Import\Mapping\Sanitiser;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\ReaderFactory;
use Cokama\Import\Schedule\Scheduler;
use Cokama\Import\Storage\Alert;
use Cokama\Import\Storage\Cache;
use Cokama\Import\Storage\FetchLog;
use Cokama\Import\Storage\Store;
use Cokama\Import\Sync\Importer;

$cokama_fixtures = dirname( __DIR__ ) . '/fixtures';
$cokama_failures = array();
$cokama_store    = new Store( 'cokama_kic_smoke_' );
$cokama_scheduler = new Scheduler( $cokama_store );

$cokama_check = static function ( $condition, $message ) use ( &$cokama_failures ) {
	if ( ! $condition ) {
		$cokama_failures[] = $message;
	}
};

$cokama_reader  = new ReaderFactory();
$cokama_results = array(
	'styled.xlsx'            => Source::TYPE_XLSX,
	'classes-timetable.xlsx' => Source::TYPE_XLSX,
	'prices.csv'             => Source::TYPE_CSV,
	'utf8-bom.csv'           => Source::TYPE_CSV,
	'ods-sample.ods'         => Source::TYPE_ODS,
	'legacy.xls'             => Source::TYPE_XLS,
	'stocks.json'            => Source::TYPE_JSON,
);

try {
	$cokama_fixture_report = array();
	foreach ( $cokama_results as $cokama_name => $cokama_type ) {
		$cokama_source = new Source(
			array(
				'id'   => 'fixture-' . preg_replace( '/[^A-Za-z0-9_-]/', '-', $cokama_name ),
				'type' => $cokama_type,
				'name' => $cokama_name,
				'path' => $cokama_fixtures . '/' . $cokama_name,
			)
		);
		$cokama_table  = $cokama_reader->read(
			$cokama_source,
			new ReadOptions(
				array(
					'json_path'   => 'data.quotes',
					'date_order'  => 'dmy',
					'header_rows' => 1,
					'keep_styles' => true,
				)
			)
		);
		$cokama_cell = $cokama_table->get_cell( 1, 0 );
		$cokama_check( $cokama_table->row_count() > 0, $cokama_name . ' produced no rows' );
		if ( 'styled.xlsx' === $cokama_name ) {
			$cokama_check( null !== $cokama_cell && '' !== (string) $cokama_cell['f'], 'styled.xlsx has no formatted text' );
		}
		$cokama_fixture_report[ $cokama_name ] = $cokama_table->row_count();
	}

	foreach ( array( 'bad.xlsx' => Source::TYPE_XLSX, 'big.csv' => Source::TYPE_CSV ) as $cokama_name => $cokama_type ) {
		$cokama_refused = false;
		try {
			$cokama_reader->read(
				new Source(
					array(
						'id'   => 'bad',
						'type' => $cokama_type,
						'name' => $cokama_name,
						'path' => $cokama_fixtures . '/' . $cokama_name,
					)
				),
				new ReadOptions()
			);
		} catch ( ImportException $cokama_exception ) {
			$cokama_refused = true;
		}
		$cokama_check( $cokama_refused, $cokama_name . ' was not refused' );
	}

	$cokama_check( false === strpos( Sanitiser::text( '<b>Hello</b>' ), '<b>' ), 'Sanitiser left markup' );
	$cokama_check( "'" === substr( (string) CsvSafe::cell( '=cmd|calc' ), 0, 1 ), 'CSV guard did not prefix the cell' );

	// Render the styled fixture as a plain table.
	$cokama_render_table = $cokama_reader->read(
		new Source(
			array(
				'id'   => 'render',
				'type' => Source::TYPE_XLSX,
				'name' => 'styled.xlsx',
				'path' => $cokama_fixtures . '/styled.xlsx',
			)
		),
		new ReadOptions( array( 'header_rows' => 1 ) )
	);
	$cokama_html = '<table>';
	foreach ( $cokama_render_table->rows() as $cokama_row ) {
		$cokama_html .= '<tr>';
		foreach ( $cokama_row as $cokama_cell ) {
			$cokama_html .= '<td>' . esc_html( $cokama_cell['f'] ) . '</td>';
		}
		$cokama_html .= '</tr>';
	}
	$cokama_html .= '</table>';
	$cokama_check( false !== strpos( $cokama_html, '<table>' ) && false !== strpos( $cokama_html, '</table>' ), 'render produced no table' );

	// Last good data, alert once on failure, once on recovery.
	$cokama_cache = new Cache( $cokama_store );
	$cokama_alert = new Alert( $cokama_store );
	$cokama_log   = new FetchLog( $cokama_store );
	$cokama_imp   = new Importer( $cokama_reader, $cokama_cache, $cokama_log, $cokama_alert );

	$cokama_good = new Source(
		array(
			'id'   => 'live',
			'type' => Source::TYPE_CSV,
			'name' => 'prices.csv',
			'path' => $cokama_fixtures . '/prices.csv',
		)
	);
	$cokama_bad = new Source(
		array(
			'id'   => 'live',
			'type' => Source::TYPE_CSV,
			'name' => 'missing.csv',
			'path' => $cokama_fixtures . '/missing.csv',
		)
	);
	$cokama_opts = new ReadOptions( array( 'header_rows' => 1 ) );

	$cokama_first = $cokama_imp->fetch( $cokama_good, $cokama_opts );
	$cokama_rows  = $cokama_first->rows();
	$cokama_check( $cokama_first->status() === 'ok', 'first fetch was not ok' );
	$cokama_check( $cokama_rows > 0, 'first fetch returned no rows' );
	$cokama_check( $cokama_cache->get( 'live' )['stale'] === false, 'first fetch marked cache stale' );

	$cokama_imp->fetch( $cokama_bad, $cokama_opts );
	$cokama_cached = $cokama_cache->get( 'live' );
	$cokama_check( is_array( $cokama_cached ) && count( $cokama_cached['data']['rows'] ) === $cokama_rows, 'failed fetch lost last good data' );
	$cokama_check( true === $cokama_cached['stale'], 'failed fetch did not mark cache stale' );
	$cokama_check( $cokama_alert->state( 'live' ) === 'failing', 'failure did not set alert state' );
	$cokama_check( count( $cokama_alert->notices() ) === 1, 'failure did not raise exactly one notice' );

	$cokama_imp->fetch( $cokama_bad, $cokama_opts );
	$cokama_check( count( $cokama_alert->notices() ) === 1, 'repeated failure raised another notice' );

	$cokama_imp->fetch( $cokama_good, $cokama_opts );
	$cokama_check( $cokama_alert->state( 'live' ) === 'ok', 'recovery did not reset alert state' );
	$cokama_check( count( $cokama_alert->notices() ) === 2, 'recovery did not raise one notice' );
	$cokama_check( $cokama_cache->get( 'live' )['stale'] === false, 'recovery left cache stale' );

	// Scheduler.
	$cokama_scheduler->register_intervals();
	$cokama_scheduler->schedule( 'live', '1' );
	$cokama_check( $cokama_scheduler->is_scheduled( 'live' ), 'scheduler did not schedule live' );
	$cokama_check( $cokama_scheduler->interval_for( 'live' ) === '1', 'scheduler stored wrong interval' );
	Scheduler::unschedule_all( 'cokama_kic_smoke_' );
	$cokama_check( ! $cokama_scheduler->is_scheduled( 'live' ), 'unschedule_all left the live event' );
} finally {
	Scheduler::unschedule_all( 'cokama_kic_smoke_' );
	$cokama_store->delete_options_like( '' );
}

echo wp_json_encode(
	array(
		'ok'       => empty( $cokama_failures ),
		'errors'   => $cokama_failures,
		'fixtures' => isset( $cokama_fixture_report ) ? $cokama_fixture_report : array(),
	)
), "\n";

if ( ! empty( $cokama_failures ) ) {
	exit( 1 );
}
