<?php
/**
 * CSV formula injection guard.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

/**
 * Prefixes spreadsheet formula starters so exported cells are inert.
 *
 * Covers =, +, -, @, tab and carriage return, including values that start with
 * whitespace before one of those characters.
 */
final class CsvSafe {

	/**
	 * Guard one cell value for CSV export.
	 *
	 * @param mixed $value Cell value.
	 * @return mixed
	 */
	public static function cell( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		if ( preg_match( '/^\s*[=+\-@\t\r]/', $value ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * Guard every cell of a row.
	 *
	 * @param array<mixed> $row Row values.
	 * @return array<mixed>
	 */
	public static function row( array $row ) {
		$safe = array();
		foreach ( $row as $key => $cell ) {
			$safe[ $key ] = self::cell( $cell );
		}

		return $safe;
	}
}
