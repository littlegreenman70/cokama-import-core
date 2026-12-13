<?php
/**
 * Fetch pipeline.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Sync;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Exception\InvalidTableDataException;
use Cokama\Import\Mapping\FieldMap;
use Cokama\Import\Mapping\RowFilter;
use Cokama\Import\Mapping\TableMapper;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Reader\ReaderFactory;
use Cokama\Import\Storage\Alert;
use Cokama\Import\Storage\Cache;
use Cokama\Import\Storage\FetchLog;
use Cokama\Import\Support\Strings;

/**
 * Runs one fetch: read, map, validate, cache, log, alert.
 *
 * Last good data rules: a new fetch only replaces the cache when it parsed,
 * has at least one row and its columns still match the mapping (unless column
 * changes are allowed). Otherwise the old table stays, is marked stale, and
 * the failure is reported once.
 */
final class Importer {

	/**
	 * Reader factory.
	 *
	 * @var ReaderFactory
	 */
	private $readers;

	/**
	 * Cache.
	 *
	 * @var Cache
	 */
	private $cache;

	/**
	 * Fetch log.
	 *
	 * @var FetchLog
	 */
	private $log;

	/**
	 * Alerts.
	 *
	 * @var Alert
	 */
	private $alert;

	/**
	 * Build the importer.
	 *
	 * @param ReaderFactory $readers Reader factory.
	 * @param Cache         $cache   Cache.
	 * @param FetchLog      $log     Fetch log.
	 * @param Alert         $alert   Alerts.
	 */
	public function __construct( ReaderFactory $readers, Cache $cache, FetchLog $log, Alert $alert ) {
		$this->readers = $readers;
		$this->cache   = $cache;
		$this->log     = $log;
		$this->alert   = $alert;
	}

	/**
	 * Fetch one source.
	 *
	 * @param Source         $source  Source.
	 * @param ReadOptions    $options Read options.
	 * @param FieldMap|null  $map     Field map.
	 * @param RowFilter|null $filter  Row filter.
	 * @param array<mixed>   $config  allow_column_changes, name.
	 * @throws ImportException When the feed returns no rows and there is no earlier data.
	 * @return SyncResult
	 */
	public function fetch( Source $source, ReadOptions $options, ?FieldMap $map = null, ?RowFilter $filter = null, array $config = array() ) {
		$started   = microtime( true );
		$source_id = $source->id();
		$context   = array(
			'name' => isset( $config['name'] ) && '' !== $config['name'] ? (string) $config['name'] : $source->name(),
		);

		$previous = $this->previous( $source_id );

		try {
			$table = $this->readers->read( $source, $options );
			if ( null !== $map ) {
				$table = ( new TableMapper( $map, $filter ) )->apply( $table );
			} elseif ( null !== $filter ) {
				$table = $filter->apply( $table );
			}

			if ( 0 === $table->row_count() || 0 === $table->column_count() ) {
				throw new ImportException( Strings::get( 'The feed returned no rows.' ) );
			}

			if ( null !== $previous && empty( $config['allow_column_changes'] ) && $previous->signature() !== $table->signature() ) {
				$message = Strings::get( 'The feed columns changed. The last good data is still shown.' );
				$this->cache->mark_stale( $source_id, true );
				$this->finish( $source_id, SyncResult::STALE, $table->row_count(), $started, $source, $message, $context );

				return new SyncResult(
					array(
						'status'   => SyncResult::STALE,
						'rows'     => $table->row_count(),
						'columns'  => $table->column_count(),
						'duration' => $this->duration( $started ),
						'bytes'    => $source->bytes(),
						'message'  => $message,
						'table'    => $previous,
						'changed'  => false,
					)
				);
			}

			$saved = $this->cache->save( $source_id, $table );

			$this->finish( $source_id, SyncResult::OK, $table->row_count(), $started, $source, '', $context );

			return new SyncResult(
				array(
					'status'   => SyncResult::OK,
					'rows'     => $table->row_count(),
					'columns'  => $table->column_count(),
					'duration' => $this->duration( $started ),
					'bytes'    => $source->bytes(),
					'table'    => $table,
					'changed'  => ! $saved['unchanged'],
				)
			);
		} catch ( \Exception $exception ) {
			return $this->fail( $source_id, $started, $source, $previous, $exception->getMessage(), $context );
		}
	}

	/**
	 * Load the previous table, treating corrupt cache as absent.
	 *
	 * @param string $source_id Source id.
	 * @return TableData|null
	 */
	private function previous( $source_id ) {
		try {
			return $this->cache->table( $source_id );
		} catch ( InvalidTableDataException $exception ) {
			$this->cache->delete( $source_id );

			return null;
		}
	}

	/**
	 * Record a failure and keep the old data.
	 *
	 * @param string         $source_id Source id.
	 * @param float          $started   Start time.
	 * @param Source         $source    Source.
	 * @param TableData|null $previous Previous table.
	 * @param string         $message   Message.
	 * @param array<mixed>   $context   Alert context.
	 * @return SyncResult
	 */
	private function fail( $source_id, $started, Source $source, $previous, $message, array $context ) {
		if ( null !== $previous ) {
			$this->cache->mark_stale( $source_id, true );
		}

		$this->finish( $source_id, SyncResult::FAILED, null !== $previous ? $previous->row_count() : 0, $started, $source, $message, $context );

		return new SyncResult(
			array(
				'status'   => SyncResult::FAILED,
				'rows'     => null !== $previous ? $previous->row_count() : 0,
				'columns'  => null !== $previous ? $previous->column_count() : 0,
				'duration' => $this->duration( $started ),
				'bytes'    => $source->bytes(),
				'message'  => $message,
				'table'    => $previous,
				'changed'  => false,
			)
		);
	}

	/**
	 * Log the fetch and update the alert state.
	 *
	 * @param string       $source_id Source id.
	 * @param string       $status    Result.
	 * @param int          $rows      Rows.
	 * @param float        $started   Start time.
	 * @param Source       $source    Source.
	 * @param string       $message   Message.
	 * @param array<mixed> $context   Alert context.
	 * @return void
	 */
	private function finish( $source_id, $status, $rows, $started, Source $source, $message, array $context ) {
		$ok = SyncResult::OK === $status;

		$this->log->add(
			$source_id,
			array(
				'time'     => gmdate( 'Y-m-d\TH:i:sZ' ),
				'duration' => $this->duration( $started ),
				'rows'     => $rows,
				'bytes'    => $source->bytes(),
				'result'   => $status,
				'error'    => $ok ? '' : $message,
			)
		);

		$this->alert->check( $source_id, $ok, $message, $context );
	}

	/**
	 * Milliseconds since a start time.
	 *
	 * @param float $started Start time.
	 * @return int
	 */
	private function duration( $started ) {
		return (int) round( ( microtime( true ) - $started ) * 1000 );
	}
}
