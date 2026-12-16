<?php
/**
 * Builds TableData from a simple matrix or record list.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Mapping\ColumnTypes;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Text;

/**
 * Shared conversion used by the link, service-account, database and REST readers.
 */
final class MatrixBuilder {

	/**
	 * Build a table from a list of rows of scalars.
	 *
	 * The first row is used as the header when header_rows is 1 or more.
	 * Column types come from the column_types option (position or keyed by slug).
	 *
	 * @param Source       $source  Source descriptor.
	 * @param array<mixed> $matrix  Rows of scalar values.
	 * @param array<mixed> $options options: header_rows, column_types, type, sheet, range, name.
	 * @return TableData
	 */
	public static function from_matrix( Source $source, array $matrix, array $options = array() ) {
		$type        = isset( $options['type'] ) ? (string) $options['type'] : $source->type();
		$header_rows = isset( $options['header_rows'] ) ? max( 0, min( 5, (int) $options['header_rows'] ) ) : 1;
		$rows        = array();
		$width       = 0;
		foreach ( $matrix as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = array();
			foreach ( $row as $cell ) {
				$clean[] = is_scalar( $cell ) || null === $cell ? $cell : '';
			}
			$width  = max( $width, count( $clean ) );
			$rows[] = $clean;
		}
		if ( empty( $rows ) ) {
			return self::empty_table( $source, $type, isset( $options['sheet'] ) ? $options['sheet'] : $source->sheet(), isset( $options['range'] ) ? $options['range'] : $source->range() );
		}
		$header_rows = min( $header_rows, count( $rows ) );
		$header      = $header_rows > 0 ? $rows[0] : array();
		$type_map    = isset( $options['column_types'] ) && is_array( $options['column_types'] ) ? $options['column_types'] : array();
		$columns     = array();
		$seen        = array();
		for ( $col = 0; $col < $width; $col++ ) {
			$raw   = isset( $header[ $col ] ) ? Text::normalise( $header[ $col ] ) : '';
			$label = '' !== $raw ? $raw : 'Column ' . ( $col + 1 );
			$key   = Text::slug( $raw );
			if ( '' === $key ) {
				$key = 'column_' . ( $col + 1 );
			}
			$base   = $key;
			$suffix = 2;
			while ( isset( $seen[ $key ] ) ) {
				$key = $base . '_' . $suffix;
				++$suffix;
			}
			$seen[ $key ] = true;
			$column_type  = isset( $type_map[ $col ] ) ? (string) $type_map[ $col ] : ( isset( $type_map[ $key ] ) ? (string) $type_map[ $key ] : 'text' );
			$columns[]    = array(
				'key'    => $key,
				'label'  => $label,
				'type'   => ColumnTypes::normalise( $column_type ),
				'width'  => null,
				'hidden' => false,
			);
		}
		$out_rows = array();
		foreach ( $rows as $row ) {
			$cells = array();
			for ( $col = 0; $col < $width; $col++ ) {
				$value   = array_key_exists( $col, $row ) ? $row[ $col ] : '';
				$cells[] = array(
					'v' => $value,
					'f' => null === $value ? '' : (string) $value,
					's' => null,
				);
			}
			$out_rows[] = $cells;
		}

		return new TableData(
			array(
				'schema'      => TableData::SCHEMA,
				'source'      => array(
					'type'        => $type,
					'name'        => isset( $options['name'] ) ? (string) $options['name'] : $source->name(),
					'sheet'       => isset( $options['sheet'] ) ? $options['sheet'] : $source->sheet(),
					'range'       => isset( $options['range'] ) ? $options['range'] : $source->range(),
					'imported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
				'columns'     => $columns,
				'rows'        => $out_rows,
				'header_rows' => $header_rows,
			)
		);
	}

	/**
	 * Build a table from associative records (no header row in the data).
	 *
	 * @param Source       $source  Source descriptor.
	 * @param array<mixed> $records Records.
	 * @param array<mixed> $options options: fields, column_types, type, name.
	 * @return TableData
	 */
	public static function from_records( Source $source, array $records, array $options = array() ) {
		$type   = isset( $options['type'] ) ? (string) $options['type'] : $source->type();
		$fields = isset( $options['fields'] ) && is_array( $options['fields'] ) && ! empty( $options['fields'] ) ? array_values( array_map( 'strval', $options['fields'] ) ) : array();
		$flat   = array();
		foreach ( $records as $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}
			$flat[] = self::flatten( $record );
		}
		if ( empty( $flat ) ) {
			return self::empty_table( $source, $type, null, null );
		}
		if ( empty( $fields ) ) {
			foreach ( $flat as $record ) {
				foreach ( array_keys( $record ) as $key ) {
					$key = (string) $key;
					if ( ! in_array( $key, $fields, true ) ) {
						$fields[] = $key;
					}
				}
			}
		}
		$type_map = isset( $options['column_types'] ) && is_array( $options['column_types'] ) ? $options['column_types'] : array();
		$columns  = array();
		$seen     = array();
		$sources  = array();
		foreach ( $fields as $field ) {
			$key = Text::slug( $field );
			if ( '' === $key ) {
				$key = 'field';
			}
			$base   = $key;
			$suffix = 2;
			while ( isset( $seen[ $key ] ) ) {
				$key = $base . '_' . $suffix;
				++$suffix;
			}
			$seen[ $key ] = true;
			$sources[]    = $field;
			$column_type  = isset( $type_map[ $field ] ) ? (string) $type_map[ $field ] : ( isset( $type_map[ $key ] ) ? (string) $type_map[ $key ] : 'text' );
			$columns[]    = array(
				'key'    => $key,
				'label'  => $field,
				'type'   => ColumnTypes::normalise( $column_type ),
				'width'  => null,
				'hidden' => false,
			);
		}
		$out_rows = array();
		foreach ( $flat as $record ) {
			$cells = array();
			foreach ( $sources as $field ) {
				$value   = array_key_exists( $field, $record ) ? $record[ $field ] : '';
				$cells[] = array(
					'v' => is_scalar( $value ) || null === $value ? $value : '',
					'f' => is_scalar( $value ) ? ( is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value ) : '',
					's' => null,
				);
			}
			$out_rows[] = $cells;
		}

		return new TableData(
			array(
				'schema'      => TableData::SCHEMA,
				'source'      => array(
					'type'        => $type,
					'name'        => isset( $options['name'] ) ? (string) $options['name'] : $source->name(),
					'sheet'       => null,
					'range'       => null,
					'imported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
				'columns'     => $columns,
				'rows'        => $out_rows,
				'header_rows' => 0,
			)
		);
	}

	/**
	 * Flatten one level of nested objects into dot keys.
	 *
	 * @param array<mixed> $record Record.
	 * @return array<mixed>
	 */
	private static function flatten( array $record ) {
		$out = array();
		foreach ( $record as $key => $value ) {
			$key = (string) $key;
			if ( is_array( $value ) ) {
				if ( self::is_list( $value ) ) {
					$out[ $key ] = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : (string) json_encode( $value );
				} else {
					foreach ( $value as $sub => $sub_value ) {
						$out[ $key . '.' . $sub ] = is_scalar( $sub_value ) || null === $sub_value ? $sub_value : '';
					}
				}
				continue;
			}
			$out[ $key ] = $value;
		}

		return $out;
	}

	/**
	 * Whether an array is a list.
	 *
	 * @param array<mixed> $value Value.
	 * @return bool
	 */
	private static function is_list( array $value ) {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Empty table.
	 *
	 * @param Source $source Source.
	 * @param string $type   Type.
	 * @param mixed  $sheet  Sheet.
	 * @param mixed  $range  Range.
	 * @return TableData
	 */
	private static function empty_table( Source $source, $type, $sheet, $range ) {
		return new TableData(
			array(
				'schema'      => TableData::SCHEMA,
				'source'      => array(
					'type'        => (string) $type,
					'name'        => $source->name(),
					'sheet'       => $sheet,
					'range'       => $range,
					'imported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
				'columns'     => array(),
				'rows'        => array(),
				'header_rows' => 0,
			)
		);
	}
}
