<?php
/**
 * The table data contract.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Model;

use Cokama\Import\Exception\InvalidTableDataException;
use Cokama\Import\Support\Filters;
use Cokama\Import\Support\Strings;

/**
 * Versioned, JSON-safe table payload shared by every Cokama Import plugin.
 *
 * Schema 1. See docs/table-data-format.md. Values are always storable in
 * JSON; formulas are never kept, only their cached calculated value and the
 * formatted text the sheet displays.
 *
 * Cell keys: v (value), f (formatted text), s (style id), link (optional),
 * c (optional currency code for money columns).
 */
final class TableData {

	/**
	 * Payload schema version.
	 *
	 * @var int
	 */
	const SCHEMA = 1;

	/**
	 * Default cell cap.
	 *
	 * @var int
	 */
	const DEFAULT_MAX_CELLS = 50000;

	/**
	 * Default column cap.
	 *
	 * @var int
	 */
	const DEFAULT_MAX_COLUMNS = 200;

	/**
	 * Default distinct style cap.
	 *
	 * @var int
	 */
	const DEFAULT_MAX_STYLES = 255;

	/**
	 * Schema version of this payload.
	 *
	 * @var int
	 */
	private $schema = self::SCHEMA;

	/**
	 * Source description.
	 *
	 * @var array<mixed>
	 */
	private $source = array();

	/**
	 * Columns.
	 *
	 * @var array<mixed>
	 */
	private $columns = array();

	/**
	 * Rows of cells.
	 *
	 * @var array<mixed>
	 */
	private $rows = array();

	/**
	 * Number of leading header rows.
	 *
	 * @var int
	 */
	private $header_rows = 0;

	/**
	 * Merged ranges.
	 *
	 * @var array<mixed>
	 */
	private $merges = array();

	/**
	 * Row heights keyed by 1-based row number.
	 *
	 * @var array<mixed>
	 */
	private $row_heights = array();

	/**
	 * De-duplicated styles keyed by id.
	 *
	 * @var array<mixed>
	 */
	private $styles = array();

	/**
	 * Cell limit for this instance.
	 *
	 * @var int
	 */
	private $max_cells;

	/**
	 * Column limit.
	 *
	 * @var int
	 */
	private $max_columns;

	/**
	 * Style limit.
	 *
	 * @var int
	 */
	private $max_styles;

	/**
	 * Build a table.
	 *
	 * @param array<mixed> $data   Contract keys.
	 * @param array<mixed> $limits Optional overrides: max_cells, max_columns, max_styles.
	 * @throws InvalidTableDataException When the payload is invalid.
	 */
	public function __construct( array $data = array(), array $limits = array() ) {
		$this->max_cells   = self::limit( 'max_cells', self::DEFAULT_MAX_CELLS, $limits );
		$this->max_columns = self::limit( 'max_columns', self::DEFAULT_MAX_COLUMNS, $limits );
		$this->max_styles  = self::limit( 'max_styles', self::DEFAULT_MAX_STYLES, $limits );

		if ( isset( $data['schema'] ) ) {
			$schema = (int) $data['schema'];
			if ( self::SCHEMA !== $schema ) {
				throw new InvalidTableDataException( Strings::format( 'Unsupported table data schema: %s', $schema ) );
			}
		}

		$this->source      = self::normalise_source( isset( $data['source'] ) ? $data['source'] : array() );
		$this->columns     = self::normalise_columns( isset( $data['columns'] ) ? $data['columns'] : array() );
		$this->styles      = self::normalise_styles( isset( $data['styles'] ) ? $data['styles'] : array() );
		$this->rows        = self::normalise_rows( isset( $data['rows'] ) ? $data['rows'] : array(), count( $this->columns ) );
		$this->header_rows = isset( $data['header_rows'] ) ? max( 0, (int) $data['header_rows'] ) : 0;
		$this->merges      = self::normalise_merges( isset( $data['merges'] ) ? $data['merges'] : array() );
		$this->row_heights = self::normalise_row_heights( isset( $data['row_heights'] ) ? $data['row_heights'] : array() );

		$this->guard_limits( count( $this->columns ), $this->rows, count( $this->styles ) );
	}

	/**
	 * Resolve a filterable or overridden limit.
	 *
	 * @param string       $key      Limit key.
	 * @param int          $fallback Default.
	 * @param array<mixed> $limits   Overrides.
	 * @return int
	 */
	private static function limit( $key, $fallback, array $limits ) {
		if ( isset( $limits[ $key ] ) ) {
			return max( 1, (int) $limits[ $key ] );
		}

		return max( 1, (int) Filters::value( $key, $fallback ) );
	}

	/**
	 * Validate a payload and build a table.
	 *
	 * @param array<mixed> $data   Contract keys.
	 * @param array<mixed> $limits Optional limit overrides.
	 * @throws InvalidTableDataException When the payload is invalid.
	 * @return TableData
	 */
	public static function from_array( array $data, array $limits = array() ) {
		return new self( $data, $limits );
	}

	/**
	 * Export the payload.
	 *
	 * @return array<mixed>
	 */
	public function to_array() {
		return array(
			'schema'      => $this->schema,
			'source'      => $this->source,
			'columns'     => $this->columns,
			'rows'        => $this->rows,
			'header_rows' => $this->header_rows,
			'merges'      => $this->merges,
			'row_heights' => $this->row_heights,
			'styles'      => $this->styles,
		);
	}

	/**
	 * Source description.
	 *
	 * @return array<mixed>
	 */
	public function source() {
		return $this->source;
	}

	/**
	 * Columns.
	 *
	 * @return array<mixed>
	 */
	public function columns() {
		return $this->columns;
	}

	/**
	 * Column keys in order.
	 *
	 * @return array<mixed>
	 */
	public function column_keys() {
		$keys = array();
		foreach ( $this->columns as $column ) {
			$keys[] = $column['key'];
		}

		return $keys;
	}

	/**
	 * Column index for a key, or null.
	 *
	 * @param string $key Column key.
	 * @return int|null
	 */
	public function column_index( $key ) {
		foreach ( $this->columns as $index => $column ) {
			if ( $column['key'] === $key ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Column count.
	 *
	 * @return int
	 */
	public function column_count() {
		return count( $this->columns );
	}

	/**
	 * Rows.
	 *
	 * @return array<mixed>
	 */
	public function rows() {
		return $this->rows;
	}

	/**
	 * Row count.
	 *
	 * @return int
	 */
	public function row_count() {
		return count( $this->rows );
	}

	/**
	 * Whether there is no data row.
	 *
	 * @return bool
	 */
	public function is_empty() {
		return 0 === count( $this->rows );
	}

	/**
	 * Header row count.
	 *
	 * @return int
	 */
	public function header_rows() {
		return $this->header_rows;
	}

	/**
	 * Merged ranges.
	 *
	 * @return array<mixed>
	 */
	public function merges() {
		return $this->merges;
	}

	/**
	 * Row heights keyed by 1-based row number.
	 *
	 * @return array<mixed>
	 */
	public function row_heights() {
		return $this->row_heights;
	}

	/**
	 * Style dictionary.
	 *
	 * @return array<mixed>
	 */
	public function styles() {
		return $this->styles;
	}

	/**
	 * One style or null.
	 *
	 * @param string|null $id Style id.
	 * @return array<mixed>|null
	 */
	public function style( $id ) {
		return null !== $id && isset( $this->styles[ $id ] ) ? $this->styles[ $id ] : null;
	}

	/**
	 * Imported time in UTC.
	 *
	 * @return string|null
	 */
	public function imported_at() {
		return isset( $this->source['imported_at'] ) ? $this->source['imported_at'] : null;
	}

	/**
	 * One cell by row index (0-based) and column index or key.
	 *
	 * @param int        $row Row index.
	 * @param int|string $col Column index or key.
	 * @return array<mixed>|null
	 */
	public function get_cell( $row, $col ) {
		$row = (int) $row;
		if ( ! isset( $this->rows[ $row ] ) ) {
			return null;
		}

		if ( is_string( $col ) ) {
			$index = $this->column_index( $col );
			if ( null === $index ) {
				return null;
			}
			$col = $index;
		}

		$col = (int) $col;

		return isset( $this->rows[ $row ][ $col ] ) ? $this->rows[ $row ][ $col ] : null;
	}

	/**
	 * One row or null.
	 *
	 * @param int $row Row index.
	 * @return array<mixed>|null
	 */
	public function get_row( $row ) {
		return isset( $this->rows[ (int) $row ] ) ? $this->rows[ (int) $row ] : null;
	}

	/**
	 * Data rows, optionally skipping header rows.
	 *
	 * @param bool $skip_header Skip the leading header rows.
	 * @return array<mixed>
	 */
	public function data_rows( $skip_header = true ) {
		if ( $skip_header && $this->header_rows > 0 ) {
			return array_slice( $this->rows, $this->header_rows );
		}

		return $this->rows;
	}

	/**
	 * Copy with replacement rows.
	 *
	 * @param array<mixed> $rows Rows.
	 * @return TableData
	 */
	public function with_rows( array $rows ) {
		$data         = $this->to_array();
		$data['rows'] = $rows;

		return new self( $data, $this->limits() );
	}

	/**
	 * Copy with replacement columns.
	 *
	 * @param array<mixed> $columns Columns.
	 * @return TableData
	 */
	public function with_columns( array $columns ) {
		$data            = $this->to_array();
		$data['columns'] = $columns;

		return new self( $data, $this->limits() );
	}

	/**
	 * Copy with replacement source description.
	 *
	 * @param array<mixed> $source Source.
	 * @return TableData
	 */
	public function with_source( array $source ) {
		$data           = $this->to_array();
		$data['source'] = $source;

		return new self( $data, $this->limits() );
	}

	/**
	 * Column signature used by the last-good-data check.
	 *
	 * Labels are excluded on purpose: renaming a column is not a schema change.
	 *
	 * @return string
	 */
	public function signature() {
		$parts = array();
		foreach ( $this->columns as $column ) {
			$parts[] = $column['key'] . ':' . $column['type'];
		}

		return md5( implode( '|', $parts ) );
	}

	/**
	 * Limits used by this instance.
	 *
	 * @return array<mixed>
	 */
	public function limits() {
		return array(
			'max_cells'   => $this->max_cells,
			'max_columns' => $this->max_columns,
			'max_styles'  => $this->max_styles,
		);
	}

	/**
	 * Normalise the source block.
	 *
	 * @param mixed $source Source block.
	 * @throws InvalidTableDataException When imported_at is not a UTC timestamp.
	 * @return array<mixed>
	 */
	private static function normalise_source( $source ) {
		if ( ! is_array( $source ) ) {
			return array();
		}

		$normalised = array(
			'type'        => isset( $source['type'] ) ? (string) $source['type'] : '',
			'name'        => isset( $source['name'] ) ? (string) $source['name'] : '',
			'sheet'       => isset( $source['sheet'] ) ? (string) $source['sheet'] : null,
			'range'       => isset( $source['range'] ) ? (string) $source['range'] : null,
			'imported_at' => isset( $source['imported_at'] ) ? (string) $source['imported_at'] : '',
		);

		if ( '' !== $normalised['imported_at'] && ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $normalised['imported_at'] ) ) {
			throw new InvalidTableDataException( Strings::get( 'imported_at must be a UTC timestamp such as 2026-12-13T15:00:00Z.' ) );
		}

		return $normalised;
	}

	/**
	 * Normalise columns.
	 *
	 * @param mixed $columns Columns.
	 * @throws InvalidTableDataException When a column has no key or keys repeat.
	 * @return array<mixed>
	 */
	private static function normalise_columns( $columns ) {
		if ( ! is_array( $columns ) ) {
			throw new InvalidTableDataException( Strings::get( 'columns must be a list.' ) );
		}

		$normalised = array();
		$seen       = array();
		foreach ( $columns as $column ) {
			if ( ! is_array( $column ) || ! isset( $column['key'] ) || '' === (string) $column['key'] ) {
				throw new InvalidTableDataException( Strings::get( 'Every column needs a key.' ) );
			}

			$key = (string) $column['key'];
			if ( isset( $seen[ $key ] ) ) {
				throw new InvalidTableDataException( Strings::format( 'Duplicate column key: %s', $key ) );
			}
			$seen[ $key ] = true;

			$normalised[] = array(
				'key'    => $key,
				'label'  => isset( $column['label'] ) ? (string) $column['label'] : $key,
				'type'   => isset( $column['type'] ) ? (string) $column['type'] : 'text',
				'width'  => isset( $column['width'] ) && '' !== $column['width'] ? (int) $column['width'] : null,
				'hidden' => ! empty( $column['hidden'] ),
			);
		}

		return $normalised;
	}

	/**
	 * Normalise the style dictionary.
	 *
	 * @param mixed $styles Styles.
	 * @throws InvalidTableDataException When a style id or value is invalid.
	 * @return array<mixed>
	 */
	private static function normalise_styles( $styles ) {
		if ( ! is_array( $styles ) ) {
			throw new InvalidTableDataException( Strings::get( 'styles must be a dictionary.' ) );
		}

		$normalised = array();
		foreach ( $styles as $id => $style ) {
			$id = (string) $id;
			if ( ! preg_match( '/^s[0-9]+$/', $id ) ) {
				throw new InvalidTableDataException( Strings::get( 'Style ids must look like s1.' ) );
			}
			if ( ! is_array( $style ) ) {
				throw new InvalidTableDataException( Strings::format( 'Style %s must be an array.', $id ) );
			}
			$normalised[ $id ] = $style;
		}

		return $normalised;
	}

	/**
	 * Normalise rows and cells.
	 *
	 * @param mixed $rows       Rows.
	 * @param int   $column_max Declared column count.
	 * @throws InvalidTableDataException When a row or cell is invalid.
	 * @return array<mixed>
	 */
	private static function normalise_rows( $rows, $column_max ) {
		if ( ! is_array( $rows ) ) {
			throw new InvalidTableDataException( Strings::get( 'rows must be a list.' ) );
		}

		$normalised = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				throw new InvalidTableDataException( Strings::get( 'Every row must be a list of cells.' ) );
			}
			if ( count( $row ) > $column_max ) {
				throw new InvalidTableDataException( Strings::get( 'A row has more cells than there are columns.' ) );
			}

			$cells = array();
			foreach ( $row as $cell ) {
				$cells[] = self::normalise_cell( $cell );
			}
			$normalised[] = $cells;
		}

		return $normalised;
	}

	/**
	 * Normalise one cell.
	 *
	 * @param mixed $cell Cell.
	 * @throws InvalidTableDataException When the cell is not JSON-safe.
	 * @return array<mixed>
	 */
	private static function normalise_cell( $cell ) {
		if ( ! is_array( $cell ) ) {
			$cell = array( 'v' => $cell );
		}

		$value = array_key_exists( 'v', $cell ) ? $cell['v'] : null;

		if ( is_float( $value ) && ( is_nan( $value ) || is_infinite( $value ) ) ) {
			throw new InvalidTableDataException( Strings::get( 'Cell values must be finite.' ) );
		}
		if ( null !== $value && ! is_scalar( $value ) ) {
			throw new InvalidTableDataException( Strings::get( 'Cell values must be strings, numbers, booleans or null.' ) );
		}

		$formatted = array_key_exists( 'f', $cell ) && null !== $cell['f'] ? (string) $cell['f'] : '';
		if ( '' === $formatted && is_scalar( $value ) ) {
			$formatted = self::scalar_text( $value );
		}

		$style = null;
		if ( isset( $cell['s'] ) && '' !== (string) $cell['s'] ) {
			$style = (string) $cell['s'];
			if ( ! preg_match( '/^s[0-9]+$/', $style ) ) {
				throw new InvalidTableDataException( Strings::get( 'Cell style ids must look like s1.' ) );
			}
		}

		$normalised = array(
			'v' => $value,
			'f' => $formatted,
			's' => $style,
		);

		if ( isset( $cell['link'] ) && '' !== (string) $cell['link'] ) {
			$link = self::safe_link( (string) $cell['link'] );
			if ( null !== $link ) {
				$normalised['link'] = $link;
			}
		}

		if ( isset( $cell['c'] ) && '' !== (string) $cell['c'] ) {
			$normalised['c'] = strtoupper( (string) $cell['c'] );
		}

		return $normalised;
	}

	/**
	 * Render a scalar as display text.
	 *
	 * @param mixed $value Scalar.
	 * @return string
	 */
	private static function scalar_text( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? 'TRUE' : 'FALSE';
		}

		return (string) $value;
	}

	/**
	 * Return a safe link or null.
	 *
	 * @param string $link Candidate link.
	 * @return string|null
	 */
	private static function safe_link( $link ) {
		$link = trim( $link );
		if ( ! preg_match( '#^([a-z][a-z0-9+.-]*):#i', $link, $matches ) ) {
			return null;
		}

		$scheme = strtolower( $matches[1] );
		if ( ! in_array( $scheme, array( 'http', 'https', 'mailto', 'tel' ), true ) ) {
			return null;
		}

		if ( preg_match( '/[\x00-\x20]/', $link ) ) {
			return null;
		}

		return $link;
	}

	/**
	 * Normalise merges.
	 *
	 * @param mixed $merges Merges.
	 * @return array<mixed>
	 */
	private static function normalise_merges( $merges ) {
		if ( ! is_array( $merges ) ) {
			return array();
		}

		$normalised = array();
		foreach ( $merges as $merge ) {
			$merge = strtoupper( trim( (string) $merge ) );
			if ( preg_match( '/^[A-Z]{1,3}[0-9]{1,7}(:[A-Z]{1,3}[0-9]{1,7})?$/', $merge ) ) {
				$normalised[] = $merge;
			}
		}

		return array_values( array_unique( $normalised ) );
	}

	/**
	 * Normalise the row height map.
	 *
	 * @param mixed $heights Heights.
	 * @return array<mixed>
	 */
	private static function normalise_row_heights( $heights ) {
		if ( ! is_array( $heights ) ) {
			return array();
		}

		$normalised = array();
		foreach ( $heights as $row => $height ) {
			$row    = (int) $row;
			$height = (float) $height;
			if ( $row > 0 && $height > 0 ) {
				$normalised[ $row ] = round( $height, 2 );
			}
		}

		return $normalised;
	}

	/**
	 * Enforce the caps.
	 *
	 * @param int          $columns Column count.
	 * @param array<mixed> $rows    Rows.
	 * @param int          $styles  Distinct style count.
	 * @throws InvalidTableDataException When a cap is exceeded.
	 * @return void
	 */
	private function guard_limits( $columns, array $rows, $styles ) {
		if ( $columns > $this->max_columns ) {
			throw new InvalidTableDataException(
				Strings::format( 'This table has %1$d columns; the limit is %2$d.', $columns, $this->max_columns )
			);
		}

		$cells = $columns * count( $rows );
		if ( $cells > $this->max_cells ) {
			throw new InvalidTableDataException(
				Strings::format( 'This table has %1$d cells; the limit is %2$d.', $cells, $this->max_cells )
			);
		}

		if ( $styles > $this->max_styles ) {
			throw new InvalidTableDataException(
				Strings::format( 'This table uses %1$d distinct styles; the limit is %2$d. Turn off "keep styles" to import it.', $styles, $this->max_styles )
			);
		}
	}
}
