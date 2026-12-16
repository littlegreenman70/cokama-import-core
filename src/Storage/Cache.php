<?php
/**
 * Table cache.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Storage;

use Cokama\Import\Exception\InvalidTableDataException;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Filters;
use Cokama\Import\Support\Json;
use Cokama\Import\Support\Strings;

/**
 * Stores the latest table for each source.
 *
 * Small payloads live in a non-autoloaded option. Anything over the
 * threshold (500 KB by default) moves to a custom table so wp_options stays
 * small and the whole cache is not read at boot. A hash stops unchanged data
 * being rewritten on every fetch.
 */
final class Cache {

	/**
	 * Default option/table threshold in bytes.
	 *
	 * @var int
	 */
	const THRESHOLD = 524288;

	/**
	 * Custom table version, bumped when the schema changes.
	 *
	 * @var int
	 */
	const TABLE_VERSION = 1;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Threshold in bytes.
	 *
	 * @var int
	 */
	private $threshold;

	/**
	 * Build the cache.
	 *
	 * @param Store    $store     Store.
	 * @param int|null $threshold Optional threshold override.
	 */
	public function __construct( Store $store, $threshold = null ) {
		$this->store     = $store;
		$this->threshold = null === $threshold
			? (int) Filters::value( 'cache_threshold', self::THRESHOLD )
			: max( 1, (int) $threshold );
	}

	/**
	 * Save a table for a source.
	 *
	 * @param string    $source_id Source id.
	 * @param TableData $data      Table.
	 * @return array{hash:string,updated_at:string,unchanged:bool,stored:string}
	 */
	public function save( $source_id, TableData $data ) {
		$payload = $data->to_array();
		$json    = $this->encode( $payload );
		$hash    = md5( $json );
		$now     = gmdate( 'Y-m-d\TH:i:s\Z' );

		$existing = $this->get( $source_id );
		if ( null !== $existing && $existing['hash'] === $hash && empty( $existing['stale'] ) ) {
			return array(
				'hash'       => $hash,
				'updated_at' => $existing['updated_at'],
				'unchanged'  => true,
				'stored'     => $existing['stored'],
			);
		}

		$record = array(
			'hash'       => $hash,
			'updated_at' => $now,
			'stale'      => 0,
			'data'       => $payload,
		);

		if ( strlen( $json ) > $this->threshold ) {
			$this->save_to_table( $source_id, $record, $json );
			$this->store->delete_option( 'cache_' . $source_id );
			$stored = 'table';
		} else {
			$this->store->update_option( 'cache_' . $source_id, $record );
			$this->delete_table_row( $source_id );
			$stored = 'option';
		}

		return array(
			'hash'       => $hash,
			'updated_at' => $now,
			'unchanged'  => false,
			'stored'     => $stored,
		);
	}

	/**
	 * Read the cached payload.
	 *
	 * @param string $source_id Source id.
	 * @throws InvalidTableDataException When stored data is corrupt.
	 * @return array<mixed>|null Keys: data, hash, updated_at, stale, stored.
	 */
	public function get( $source_id ) {
		$record = $this->store->get_option( 'cache_' . $source_id );
		if ( is_array( $record ) && isset( $record['data'], $record['hash'] ) ) {
			return $this->normalise_record( $record, 'option' );
		}

		$row = $this->table_row( $source_id );
		if ( null === $row ) {
			return null;
		}

		$data = $this->decode( (string) $row->data );

		return $this->normalise_record(
			array(
				'hash'       => (string) $row->hash,
				'updated_at' => (string) $row->updated_at,
				'stale'      => (int) $row->stale,
				'data'       => $data,
			),
			'table'
		);
	}

	/**
	 * Cached table as a TableData instance.
	 *
	 * @param string $source_id Source id.
	 * @return TableData|null
	 */
	public function table( $source_id ) {
		$record = $this->get( $source_id );
		if ( null === $record ) {
			return null;
		}

		return TableData::from_array( $record['data'] );
	}

	/**
	 * Mark a cached table stale or fresh.
	 *
	 * @param string $source_id Source id.
	 * @param bool   $stale     Stale flag.
	 * @return void
	 */
	public function mark_stale( $source_id, $stale = true ) {
		$record = $this->get( $source_id );
		if ( null === $record ) {
			return;
		}

		if ( 'option' === $record['stored'] ) {
			$raw = $this->store->get_option( 'cache_' . $source_id );
			if ( ! is_array( $raw ) ) {
				return;
			}
			$raw['stale'] = $stale ? 1 : 0;
			$this->store->update_option( 'cache_' . $source_id, $raw );

			return;
		}

		global $wpdb;
		$table = $this->table_name();
		$wpdb->update( $table, array( 'stale' => $stale ? 1 : 0 ), array( 'source_id' => $source_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Engine cache table, not a core object.
	}

	/**
	 * Delete a source's cache.
	 *
	 * @param string $source_id Source id.
	 * @return void
	 */
	public function delete( $source_id ) {
		$this->store->delete_option( 'cache_' . $source_id );
		$this->delete_table_row( $source_id );
	}

	/**
	 * Custom cache table name.
	 *
	 * @return string
	 */
	public function table_name() {
		return $this->store->table( 'import_cache' );
	}

	/**
	 * Make sure the custom table exists.
	 *
	 * @return void
	 */
	public function install_table() {
		global $wpdb;

		$version = (int) $this->store->get_option( 'cache_table_version', 0 );
		if ( self::TABLE_VERSION === $version ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = $this->table_name();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				source_id varchar(191) NOT NULL,
				hash char(32) NOT NULL,
				updated_at datetime NOT NULL,
				stale tinyint(1) NOT NULL DEFAULT 0,
				data longtext NOT NULL,
				PRIMARY KEY  (source_id)
			) {$charset};"
		);

		// Only remember the schema version when the table is really there, so a
		// failed CREATE is retried on the next save instead of being skipped.
		if ( ! $this->table_exists( $table ) ) {
			return;
		}

		$this->store->update_option( 'cache_table_version', self::TABLE_VERSION );
	}

	/**
	 * Normalise a stored record.
	 *
	 * @param array<mixed> $record Raw record.
	 * @param string       $stored Storage kind.
	 * @throws InvalidTableDataException When the cached schema is not supported.
	 * @return array<mixed>
	 */
	private function normalise_record( array $record, $stored ) {
		$data = isset( $record['data'] ) && is_array( $record['data'] ) ? $record['data'] : array();
		if ( isset( $data['schema'] ) && TableData::SCHEMA !== (int) $data['schema'] ) {
			throw new InvalidTableDataException( Strings::format( 'Unsupported cached table schema: %d', (int) $data['schema'] ) );
		}

		return array(
			'data'       => $data,
			'hash'       => (string) $record['hash'],
			'updated_at' => (string) $record['updated_at'],
			'stale'      => ! empty( $record['stale'] ),
			'stored'     => $stored,
		);
	}

	/**
	 * Write a record to the custom table.
	 *
	 * @param string       $source_id Source id.
	 * @param array<mixed> $record    Record.
	 * @param string       $json      Encoded payload.
	 * @return void
	 */
	private function save_to_table( $source_id, array $record, $json ) {
		global $wpdb;
		$this->install_table();

		$table = $this->table_name();
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Engine cache table, not a core object.
			$table,
			array(
				'source_id'  => $source_id,
				'hash'       => $record['hash'],
				'updated_at' => gmdate( 'Y-m-d H:i:s', strtotime( $record['updated_at'] ) ),
				'stale'      => 0,
				'data'       => $json,
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Read one custom table row.
	 *
	 * @param string $source_id Source id.
	 * @return object|null
	 */
	private function table_row( $source_id ) {
		global $wpdb;

		$table = $this->table_name();
		if ( ! $this->table_exists( $table ) ) {
			return null;
		}

		return $wpdb->get_row( $wpdb->prepare( 'SELECT source_id, hash, updated_at, stale, data FROM %i WHERE source_id = %s', $table, $source_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Engine cache table, not a core object.
	}

	/**
	 * Delete a custom table row.
	 *
	 * @param string $source_id Source id.
	 * @return void
	 */
	private function delete_table_row( $source_id ) {
		global $wpdb;

		$table = $this->table_name();
		if ( ! $this->table_exists( $table ) ) {
			return;
		}

		$wpdb->delete( $table, array( 'source_id' => $source_id ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Engine cache table, not a core object.
	}

	/**
	 * Whether a table exists.
	 *
	 * SHOW CREATE TABLE is used rather than SHOW TABLES because it also reports
	 * temporary tables, which is what the WordPress test library creates.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		$suppress = $wpdb->suppress_errors( true );
		$exists   = $wpdb->get_var( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Engine cache table existence check.
		$wpdb->suppress_errors( $suppress );

		return is_string( $exists ) && '' !== $exists;
	}

	/**
	 * Encode a payload deterministically.
	 *
	 * @param array<mixed> $payload Payload.
	 * @throws InvalidTableDataException When the table cannot be encoded.
	 * @return string
	 */
	private function encode( array $payload ) {
		$json = Json::encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			throw new InvalidTableDataException( Strings::get( 'This table could not be saved because it contains invalid text.' ) );
		}

		return $json;
	}

	/**
	 * Decode a stored payload.
	 *
	 * @param string $json JSON.
	 * @throws InvalidTableDataException When stored data is corrupt.
	 * @return array<mixed>
	 */
	private function decode( $json ) {
		$data = json_decode( $json, true, 64 );
		if ( ! is_array( $data ) ) {
			throw new InvalidTableDataException( Strings::get( 'Stored table data is corrupt.' ) );
		}

		return $data;
	}
}
