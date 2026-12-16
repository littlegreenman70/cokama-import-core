<?php
/**
 * Row and column limiting read filter.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Model\Range;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Limits how much of a worksheet PhpSpreadsheet loads.
 *
 * Large sheets are read only inside the requested range, or inside the cell
 * and column caps, so a hostile or accidental big file cannot exhaust memory.
 */
final class CellLimitFilter implements IReadFilter {

	/**
	 * First row to load.
	 *
	 * @var int
	 */
	private $min_row;

	/**
	 * Last row to load.
	 *
	 * @var int
	 */
	private $max_row;

	/**
	 * First column to load.
	 *
	 * @var int
	 */
	private $min_column;

	/**
	 * Last column to load.
	 *
	 * @var int
	 */
	private $max_column;

	/**
	 * Build a filter.
	 *
	 * @param int $min_row    First row (1-based).
	 * @param int $max_row    Last row.
	 * @param int $min_column First column.
	 * @param int $max_column Last column.
	 */
	public function __construct( $min_row, $max_row, $min_column, $max_column ) {
		$this->min_row    = max( 1, (int) $min_row );
		$this->max_row    = max( $this->min_row, (int) $max_row );
		$this->min_column = max( 1, (int) $min_column );
		$this->max_column = max( $this->min_column, (int) $max_column );
	}

	/**
	 * Should this cell be read?
	 *
	 * @param string $column_address Column letters.
	 * @param int    $row            Row number.
	 * @param string $worksheet_name Worksheet name.
	 * @return bool
	 */
	public function readCell( $column_address, $row, $worksheet_name = '' ) {
		$row = (int) $row;
		if ( $row < $this->min_row || $row > $this->max_row ) {
			return false;
		}

		$column = Range::column_index( $column_address );

		return $column >= $this->min_column && $column <= $this->max_column;
	}
}
