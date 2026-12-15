<?php
/**
 * Field mapping.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Strings;

/**
 * Chooses, orders, renames, hides and types columns.
 *
 * Applying a map converts the reader's table into a data table: header rows
 * are consumed, values are cleaned into their column type, and the original
 * formatted text is kept for display.
 */
final class FieldMap {

	/**
	 * Map entries in output order.
	 *
	 * @var array<mixed>
	 */
	private $columns = array();

	/**
	 * Build a field map.
	 *
	 * @param array<mixed> $columns Entries: key, label, type, hidden, width.
	 * @throws ImportException When an entry has no key.
	 */
	public function __construct( array $columns = array() ) {
		foreach ( $columns as $column ) {
			if ( is_string( $column ) ) {
				$column = array( 'key' => $column );
			}
			if ( ! is_array( $column ) || ! isset( $column['key'] ) || '' === (string) $column['key'] ) {
				throw new ImportException( Strings::get( 'Every mapped column needs a key.' ) );
			}

			$key             = (string) $column['key'];
			$this->columns[] = array(
				'key'    => $key,
				'label'  => isset( $column['label'] ) ? (string) $column['label'] : $key,
				'type'   => ColumnTypes::normalise( isset( $column['type'] ) ? $column['type'] : ColumnTypes::TEXT ),
				'hidden' => ! empty( $column['hidden'] ),
				'width'  => isset( $column['width'] ) && '' !== $column['width'] ? (int) $column['width'] : null,
			);
		}
	}

	/**
	 * Build a map from stored configuration.
	 *
	 * @param array<mixed> $columns Entries.
	 * @return FieldMap
	 */
	public static function from_array( array $columns ) {
		return new self( $columns );
	}

	/**
	 * Map entries.
	 *
	 * @return array<mixed>
	 */
	public function columns() {
		return $this->columns;
	}

	/**
	 * Apply the map to a reader table.
	 *
	 * @param TableData         $data    Reader table.
	 * @param ValueCleaner|null $cleaner Cleaner.
	 * @return TableData
	 */
	public function apply( TableData $data, ?ValueCleaner $cleaner = null ) {
		$cleaner = null !== $cleaner ? $cleaner : new ValueCleaner();
		$index   = array();
		foreach ( $data->columns() as $position => $column ) {
			$index[ $column['key'] ] = $position;
		}

		$columns = array();
		$picked  = array();
		foreach ( $this->columns as $entry ) {
			if ( ! isset( $index[ $entry['key'] ] ) ) {
				continue;
			}
			$picked[]  = $index[ $entry['key'] ];
			$columns[] = array(
				'key'    => $entry['key'],
				'label'  => $entry['label'],
				'type'   => $entry['type'],
				'width'  => $entry['width'],
				'hidden' => $entry['hidden'],
			);
		}

		$rows = array();
		foreach ( $data->data_rows( true ) as $row ) {
			$cells = array();
			foreach ( $picked as $position => $source_index ) {
				$cell    = isset( $row[ $source_index ] ) ? $row[ $source_index ] : array(
					'v' => '',
					'f' => '',
					's' => null,
				);
				$type    = $columns[ $position ]['type'];
				$cleaned = $cleaner->clean( isset( $cell['v'] ) ? $cell['v'] : null, $type );

				$output = array(
					'v' => $cleaned->is_valid() ? $cleaned->value() : ( isset( $cell['v'] ) ? $cell['v'] : null ),
					'f' => isset( $cell['f'] ) ? $cell['f'] : '',
					's' => isset( $cell['s'] ) ? $cell['s'] : null,
				);
				if ( isset( $cell['link'] ) ) {
					$output['link'] = $cell['link'];
				}
				if ( null !== $cleaned->currency() ) {
					$output['c'] = $cleaned->currency();
				}
				$cells[] = $output;
			}
			$rows[] = $cells;
		}

		return new TableData(
			array(
				'schema'      => TableData::SCHEMA,
				'source'      => $data->source(),
				'columns'     => $columns,
				'rows'        => $rows,
				'header_rows' => 0,
				'merges'      => array(),
				'row_heights' => array(),
				'styles'      => $data->styles(),
			),
			$data->limits()
		);
	}
}
