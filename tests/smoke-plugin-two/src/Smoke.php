<?php
/**
 * Smoke test behaviour for prefixed copy one.
 *
 * @package CokamaSmoke\Two
 */

namespace CokamaSmoke\Two;

use CokamaSmoke\Two\Vendor\Cokama\Import\Exception\ImportException;
use CokamaSmoke\Two\Vendor\Cokama\Import\Mapping\CsvSafe;
use CokamaSmoke\Two\Vendor\Cokama\Import\Mapping\Sanitiser;
use CokamaSmoke\Two\Vendor\Cokama\Import\Model\ReadOptions;
use CokamaSmoke\Two\Vendor\Cokama\Import\Model\Source;
use CokamaSmoke\Two\Vendor\Cokama\Import\Reader\ReaderFactory;
use CokamaSmoke\Two\Vendor\Cokama\Import\Schedule\Scheduler;
use CokamaSmoke\Two\Vendor\Cokama\Import\Storage\Alert;
use CokamaSmoke\Two\Vendor\Cokama\Import\Storage\Cache;
use CokamaSmoke\Two\Vendor\Cokama\Import\Storage\FetchLog;
use CokamaSmoke\Two\Vendor\Cokama\Import\Storage\Store;
use CokamaSmoke\Two\Vendor\Cokama\Import\Sync\Importer;

/**
 * Runs the smoke checks.
 */
final class Smoke {

	/**
	 * Option prefix for this plugin.
	 */
	const PREFIX = 'cokama_smoke_two_';

	/**
	 * Cron hook.
	 */
	const HOOK = 'cokama_smoke_two_fetch';

	/**
	 * Store.
	 *
	 * @return Store
	 */
	private static function store() {
		return new Store( self::PREFIX );
	}

	/**
	 * Activate the cron hook.
	 *
	 * @return void
	 */
	public static function activate() {
		add_filter( 'cron_schedules', array( new Scheduler( self::store() ), 'add_intervals' ) );
	}

	/**
	 * Remove every cron event this plugin created.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Scheduler::unschedule_all( self::PREFIX );
	}

	/**
	 * Read every fixture and return a report.
	 *
	 * @return array
	 */
	public static function fixtures() {
		$dir     = (string) getenv( 'COKAMA_SMOKE_FIXTURES' );
		$reader  = new ReaderFactory();
		$results = array();

		$files = array(
			'styled.xlsx'          => Source::TYPE_XLSX,
			'classes-timetable.xlsx' => Source::TYPE_XLSX,
			'prices.csv'           => Source::TYPE_CSV,
			'utf8-bom.csv'         => Source::TYPE_CSV,
			'ods-sample.ods'       => Source::TYPE_ODS,
			'legacy.xls'           => Source::TYPE_XLS,
			'stocks.json'          => Source::TYPE_JSON,
		);

		foreach ( $files as $name => $type ) {
			$source = new Source(
				array(
					'id'   => 'fixture-' . preg_replace( '/[^A-Za-z0-9_-]/', '-', $name ),
					'type' => $type,
					'name' => $name,
					'path' => $dir . '/' . $name,
				)
			);
			$options = new ReadOptions(
				array(
					'json_path'    => 'data.quotes',
					'date_order'   => 'dmy',
					'header_rows'  => 1,
					'keep_styles'  => true,
				)
			);
			$table = $reader->read( $source, $options );
			$cell  = $table->get_cell( 1, 0 );

			$results[ $name ] = array(
				'rows' => $table->row_count(),
				'cols' => $table->column_count(),
				'text' => null === $cell ? '' : $cell['f'],
			);
		}

		$results['bad.xlsx'] = self::expect_failure( $dir . '/bad.xlsx', Source::TYPE_XLSX );
		$results['big.csv']  = self::expect_failure( $dir . '/big.csv', Source::TYPE_CSV );
		$results['html']     = Sanitiser::text( '<b>Hello</b>' );
		$results['csv']      = CsvSafe::cell( '=cmd|calc' );

		return $results;
	}

	/**
	 * Read a file that must be refused.
	 *
	 * @param string $path Path.
	 * @param string $type Source type.
	 * @return string
	 */
	private static function expect_failure( $path, $type ) {
		$source = new Source(
			array(
				'id'   => 'bad',
				'type' => $type,
				'name' => basename( $path ),
				'path' => $path,
			)
		);
		try {
			( new ReaderFactory() )->read( $source, new ReadOptions() );
		} catch ( ImportException $exception ) {
			return 'refused: ' . $exception->getMessage();
		}

		return 'NOT REFUSED';
	}

	/**
	 * Render the styled sheet as a plain table.
	 *
	 * @return string
	 */
	public static function render() {
		$dir    = (string) getenv( 'COKAMA_SMOKE_FIXTURES' );
		$source = new Source(
			array(
				'id'   => 'render',
				'type' => Source::TYPE_XLSX,
				'name' => 'styled.xlsx',
				'path' => $dir . '/styled.xlsx',
			)
		);
		$table = ( new ReaderFactory() )->read( $source, new ReadOptions( array( 'header_rows' => 1 ) ) );

		$html = '<table>';
		foreach ( $table->rows() as $row ) {
			$html .= '<tr>';
			foreach ( $row as $cell ) {
				$html .= '<td>' . esc_html( $cell['f'] ) . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</table>';

		return $html;
	}

	/**
	 * Build the sync services.
	 *
	 * @return array
	 */
	private static function services() {
		$store = self::store();

		return array(
			'store'  => $store,
			'cache'  => new Cache( $store ),
			'log'    => new FetchLog( $store ),
			'alert'  => new Alert( $store ),
			'reader' => new ReaderFactory(),
		);
	}

	/**
	 * Fetch a feed URL once.
	 *
	 * @param string $url  URL.
	 * @param string $mode good or missing.
	 * @return array
	 */
	public static function fetch( $url, $mode = 'good' ) {
		$services = self::services();
		$source   = new Source(
			array(
				'id'   => 'live',
				'type' => Source::TYPE_URL,
				'name' => 'live.csv',
				'url'  => $mode === 'missing' ? preg_replace( '~/[^/]*$~', '/missing.csv', $url ) : $url,
			)
		);
		$importer = new Importer( $services['reader'], $services['cache'], $services['log'], $services['alert'] );
		$result   = $importer->fetch( $source, new ReadOptions( array( 'header_rows' => 1 ) ) );
		$cached   = $services['cache']->get( 'live' );

		return array(
			'status' => $result->status(),
			'rows'   => $result->rows(),
			'cached' => null === $cached ? 0 : count( $cached['data']['rows'] ),
			'stale'  => null === $cached ? null : (bool) $cached['stale'],
			'state'  => $services['alert']->state( 'live' ),
			'notices' => count( $services['alert']->notices() ),
			'log'    => count( $services['log']->get( 'live' ) ),
		);
	}

	/**
	 * Schedule the live source for one minute.
	 *
	 * @return array
	 */
	public static function schedule() {
		$scheduler = new Scheduler( self::store() );
		add_filter( 'cron_schedules', array( $scheduler, 'add_intervals' ) );
		$scheduler->schedule( 'live', '1' );
		$events = wp_get_scheduled_event( self::HOOK, array( 'live' ) );

		return array(
			'scheduled' => false !== $events,
			'interval'  => $scheduler->interval_for( 'live' ),
		);
	}

	/**
	 * Cron callback.
	 *
	 * @param string $source_id Source id.
	 * @return void
	 */
	public static function cron_fetch( $source_id = '' ) {
		$services  = self::services();
		$scheduler = new Scheduler( $services['store'] );
		if ( ! $scheduler->acquire( $source_id ) ) {
			return;
		}
		$url  = (string) getenv( 'COKAMA_SMOKE_FIXTURE_URL' );
		$mode = (string) get_option( self::PREFIX . 'url_mode', 'good' );
		if ( 'missing' === $mode ) {
			$url = preg_replace( '~/[^/]*$~', '/missing.csv', $url );
		}
		$source = new Source(
			array(
				'id'   => $source_id,
				'type' => Source::TYPE_URL,
				'name' => 'live.csv',
				'url'  => $url,
			)
		);
		$importer = new Importer( $services['reader'], $services['cache'], $services['log'], $services['alert'] );
		$importer->fetch( $source, new ReadOptions( array( 'header_rows' => 1 ) ) );
		$scheduler->release( $source_id );
	}

	/**
	 * Current cache, alert and log state for the live source.
	 *
	 * @return array
	 */
	public static function state() {
		$services = self::services();
		$cached   = $services['cache']->get( 'live' );
		$log      = $services['log']->get( 'live' );

		return array(
			'cached'  => null === $cached ? 0 : count( $cached['data']['rows'] ),
			'stale'   => null === $cached ? null : (bool) $cached['stale'],
			'state'   => $services['alert']->state( 'live' ),
			'notices' => count( $services['alert']->notices() ),
			'log'     => count( $log ),
			'result'  => empty( $log ) ? '' : (string) $log[0]['result'],
		);
	}

	/**
	 * Unschedule and report what is left.
	 *
	 * @return int
	 */
	public static function cleanup() {
		Scheduler::unschedule_all( self::PREFIX );
		$cron = _get_cron_array();

		$left = 0;
		foreach ( (array) $cron as $events ) {
			foreach ( (array) $events as $hooks ) {
				foreach ( array_keys( (array) $hooks ) as $hook ) {
					if ( false !== strpos( (string) $hook, 'cokama_smoke_two_' ) ) {
						$left++;
					}
				}
			}
		}

		return $left;
	}
}
