<?php
/**
 * Fetch log.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Storage;

/**
 * Keeps the last 20 fetches per source.
 *
 * Each entry is small: time, duration, rows, bytes, result and a short error.
 * The log is for the admin screen, not for debugging request bodies, so no
 * URLs with tokens or auth headers are stored.
 */
final class FetchLog {

	/**
	 * Entries kept per source.
	 *
	 * @var int
	 */
	const LIMIT = 20;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Build the log.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Add an entry.
	 *
	 * @param string       $source_id Source id.
	 * @param array<mixed> $entry     Keys: time, duration, rows, bytes, result, error.
	 * @return void
	 */
	public function add( $source_id, array $entry ) {
		$entries = $this->get( $source_id );

		$error = isset( $entry['error'] ) ? (string) $entry['error'] : '';
		if ( strlen( $error ) > 200 ) {
			$error = substr( $error, 0, 197 ) . '...';
		}

		$record = array(
			'time'     => isset( $entry['time'] ) ? (string) $entry['time'] : gmdate( 'Y-m-d\TH:i:s\Z' ),
			'duration' => isset( $entry['duration'] ) ? max( 0, (int) $entry['duration'] ) : 0,
			'rows'     => isset( $entry['rows'] ) ? max( 0, (int) $entry['rows'] ) : 0,
			'bytes'    => isset( $entry['bytes'] ) ? max( 0, (int) $entry['bytes'] ) : 0,
			'result'   => isset( $entry['result'] ) ? (string) $entry['result'] : 'error',
			'error'    => $error,
		);

		array_unshift( $entries, $record );
		$entries = array_slice( $entries, 0, self::LIMIT );

		$this->store->update_option( 'fetch_log_' . $source_id, $entries );
	}

	/**
	 * Entries for a source, newest first.
	 *
	 * @param string $source_id Source id.
	 * @return array<mixed>
	 */
	public function get( $source_id ) {
		$entries = $this->store->get_option( 'fetch_log_' . $source_id, array() );
		if ( ! is_array( $entries ) ) {
			return array();
		}

		return array_values( $entries );
	}

	/**
	 * Delete the log for a source.
	 *
	 * @param string $source_id Source id.
	 * @return void
	 */
	public function clear( $source_id ) {
		$this->store->delete_option( 'fetch_log_' . $source_id );
	}
}
