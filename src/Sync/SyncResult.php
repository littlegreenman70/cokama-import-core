<?php
/**
 * One fetch result.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Sync;

use Cokama\Import\Model\TableData;

/**
 * Outcome of one fetch, ready for the admin screen.
 */
final class SyncResult {

	/**
	 * Status: ok.
	 *
	 * @var string
	 */
	const OK = 'ok';

	/**
	 * Status: parsed but rejected, old data kept.
	 *
	 * @var string
	 */
	const STALE = 'stale';

	/**
	 * Status: failed, old data kept.
	 *
	 * @var string
	 */
	const FAILED = 'failed';

	/**
	 * Status.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * Data rows.
	 *
	 * @var int
	 */
	private $rows;

	/**
	 * Columns.
	 *
	 * @var int
	 */
	private $columns;

	/**
	 * Duration in milliseconds.
	 *
	 * @var int
	 */
	private $duration;

	/**
	 * Bytes fetched.
	 *
	 * @var int
	 */
	private $bytes;

	/**
	 * Plain-English message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Table to render now, if any.
	 *
	 * @var TableData|null
	 */
	private $table;

	/**
	 * Whether the cached payload changed.
	 *
	 * @var bool
	 */
	private $changed;

	/**
	 * When the fetch finished (UTC ISO).
	 *
	 * @var string
	 */
	private $at;

	/**
	 * Build a result.
	 *
	 * @param array<mixed> $args Keys: status, rows, columns, duration, bytes, message, table, changed.
	 */
	public function __construct( array $args = array() ) {
		$this->status   = isset( $args['status'] ) ? (string) $args['status'] : self::FAILED;
		$this->rows     = isset( $args['rows'] ) ? max( 0, (int) $args['rows'] ) : 0;
		$this->columns  = isset( $args['columns'] ) ? max( 0, (int) $args['columns'] ) : 0;
		$this->duration = isset( $args['duration'] ) ? max( 0, (int) $args['duration'] ) : 0;
		$this->bytes    = isset( $args['bytes'] ) ? max( 0, (int) $args['bytes'] ) : 0;
		$this->message  = isset( $args['message'] ) ? (string) $args['message'] : '';
		$this->table    = isset( $args['table'] ) && $args['table'] instanceof TableData ? $args['table'] : null;
		$this->changed  = ! empty( $args['changed'] );
		$this->at       = gmdate( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * Status.
	 *
	 * @return string
	 */
	public function status() {
		return $this->status;
	}

	/**
	 * Whether the fetch succeeded.
	 *
	 * @return bool
	 */
	public function is_ok() {
		return self::OK === $this->status;
	}

	/**
	 * Rows.
	 *
	 * @return int
	 */
	public function rows() {
		return $this->rows;
	}

	/**
	 * Columns.
	 *
	 * @return int
	 */
	public function columns() {
		return $this->columns;
	}

	/**
	 * Duration in milliseconds.
	 *
	 * @return int
	 */
	public function duration() {
		return $this->duration;
	}

	/**
	 * Bytes.
	 *
	 * @return int
	 */
	public function bytes() {
		return $this->bytes;
	}

	/**
	 * Message.
	 *
	 * @return string
	 */
	public function message() {
		return $this->message;
	}

	/**
	 * Table to render, if any.
	 *
	 * @return TableData|null
	 */
	public function table() {
		return $this->table;
	}

	/**
	 * Whether the cache changed.
	 *
	 * @return bool
	 */
	public function changed() {
		return $this->changed;
	}

	/**
	 * Finished time.
	 *
	 * @return string
	 */
	public function at() {
		return $this->at;
	}

	/**
	 * Export for logs and the REST screen.
	 *
	 * @return array<mixed>
	 */
	public function to_array() {
		return array(
			'status'   => $this->status,
			'rows'     => $this->rows,
			'columns'  => $this->columns,
			'duration' => $this->duration,
			'bytes'    => $this->bytes,
			'message'  => $this->message,
			'changed'  => $this->changed,
			'at'       => $this->at,
		);
	}
}
