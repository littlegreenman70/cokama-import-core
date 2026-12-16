<?php
/**
 * A1 notation range.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Model;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Strings;

/**
 * Parses simple A1 ranges such as A1:F40 or B2.
 */
final class Range {

	/**
	 * First column index (1-based).
	 *
	 * @var int
	 */
	private $start_column;

	/**
	 * First row (1-based).
	 *
	 * @var int
	 */
	private $start_row;

	/**
	 * Last column index (1-based).
	 *
	 * @var int
	 */
	private $end_column;

	/**
	 * Last row.
	 *
	 * @var int
	 */
	private $end_row;

	/**
	 * Build a range.
	 *
	 * @param int $start_column First column.
	 * @param int $start_row    First row.
	 * @param int $end_column   Last column.
	 * @param int $end_row      Last row.
	 */
	private function __construct( $start_column, $start_row, $end_column, $end_row ) {
		$this->start_column = $start_column;
		$this->start_row    = $start_row;
		$this->end_column   = $end_column;
		$this->end_row      = $end_row;
	}

	/**
	 * Parse A1 notation.
	 *
	 * @param string $range Range string.
	 * @throws ImportException When the range cannot be parsed.
	 * @return Range
	 */
	public static function parse( $range ) {
		$range = strtoupper( trim( (string) $range ) );
		if ( '' === $range ) {
			throw new ImportException( Strings::get( 'The range is empty.' ) );
		}

		if ( ! preg_match( '/^([A-Z]{1,3})([0-9]{1,7})(?::([A-Z]{1,3})([0-9]{1,7}))?$/', $range, $matches ) ) {
			throw new ImportException( Strings::get( 'Ranges must look like A1:F40.' ) );
		}

		$start_column = self::column_index( $matches[1] );
		$start_row    = (int) $matches[2];
		if ( isset( $matches[3] ) && '' !== $matches[3] ) {
			$end_column = self::column_index( $matches[3] );
			$end_row    = isset( $matches[4] ) ? (int) $matches[4] : $start_row;
		} else {
			$end_column = $start_column;
			$end_row    = $start_row;
		}

		if ( $end_column < $start_column || $end_row < $start_row ) {
			throw new ImportException( Strings::get( 'The range end must come after its start.' ) );
		}

		return new self( $start_column, $start_row, $end_column, $end_row );
	}

	/**
	 * Convert letters to a 1-based column index.
	 *
	 * @param string $letters Column letters.
	 * @return int
	 */
	public static function column_index( $letters ) {
		$index   = 0;
		$letters = strtoupper( (string) $letters );
		$length  = strlen( $letters );
		for ( $i = 0; $i < $length; $i++ ) {
			$index = ( $index * 26 ) + ( ord( $letters[ $i ] ) - 64 );
		}

		return $index;
	}

	/**
	 * Convert a 1-based column index to letters.
	 *
	 * @param int $index Column index.
	 * @return string
	 */
	public static function column_letters( $index ) {
		$letters = '';
		$index   = (int) $index;
		while ( $index > 0 ) {
			$remainder = ( $index - 1 ) % 26;
			$letters   = chr( 65 + $remainder ) . $letters;
			$index     = (int) floor( ( $index - 1 ) / 26 );
		}

		return $letters;
	}

	/**
	 * First column.
	 *
	 * @return int
	 */
	public function start_column() {
		return $this->start_column;
	}

	/**
	 * First row.
	 *
	 * @return int
	 */
	public function start_row() {
		return $this->start_row;
	}

	/**
	 * Last column.
	 *
	 * @return int
	 */
	public function end_column() {
		return $this->end_column;
	}

	/**
	 * Last row.
	 *
	 * @return int
	 */
	public function end_row() {
		return $this->end_row;
	}

	/**
	 * Row count covered.
	 *
	 * @return int
	 */
	public function row_count() {
		return ( $this->end_row - $this->start_row ) + 1;
	}

	/**
	 * Column count covered.
	 *
	 * @return int
	 */
	public function column_count() {
		return ( $this->end_column - $this->start_column ) + 1;
	}

	/**
	 * Cell count covered.
	 *
	 * @return int
	 */
	public function cell_count() {
		return $this->row_count() * $this->column_count();
	}

	/**
	 * A1 notation for the range.
	 *
	 * @return string
	 */
	public function to_string() {
		$start = self::column_letters( $this->start_column ) . $this->start_row;
		$end   = self::column_letters( $this->end_column ) . $this->end_row;

		return $start === $end ? $start : $start . ':' . $end;
	}
}
