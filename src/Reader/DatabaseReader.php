<?php
/**
 * Database reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reads tables or read-only SELECT queries from this site's database.
 */
final class DatabaseReader implements ReaderInterface {

	/**
	 * SQL reader.
	 *
	 * @var MySqlReader
	 */
	private $reader;

	/**
	 * Build the reader.
	 *
	 * @param object|null $wpdb Optional wpdb instance.
	 */
	public function __construct( $wpdb = null ) {
		$this->reader = new MySqlReader( $wpdb );
	}

	/**
	 * Read the table or query.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		return $this->reader->read( $source, $options );
	}
}
