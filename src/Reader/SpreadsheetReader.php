<?php
/**
 * Spreadsheet reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Mapping\ColumnTypes;
use Cokama\Import\Model\Range;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Style\StyleRegistry;
use Cokama\Import\Support\Filters;
use Cokama\Import\Support\TempFile;
use Cokama\Import\Support\Text;
use PhpOffice\PhpSpreadsheet\Cell\Cell as SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\Reader\Ods;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Cokama\Import\Support\Strings;

/**
 * Reads XLSX, XLS, ODS and CSV.
 *
 * Styles are optional but on by default. Formulas are never calculated: the
 * cached result written by the spreadsheet program is used. Macros, external
 * links and images are ignored.
 */
final class SpreadsheetReader implements ReaderInterface {

	/**
	 * Default byte cap.
	 *
	 * @var int
	 */
	const DEFAULT_MAX_BYTES = 10485760;

	/**
	 * Read a spreadsheet or CSV source.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the file cannot be read.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$bytes = $this->bytes( $source, $options );
		$type  = FileTypeDetector::detect( $bytes, $source->name() );

		if ( Source::TYPE_JSON === $type ) {
			throw new ImportException( Strings::get( 'This file looks like JSON. Use the JSON source type.' ) );
		}

		if ( Source::TYPE_CSV === $type ) {
			return $this->read_text( $bytes, $source, $options );
		}

		$this->require_engine();

		return $this->read_spreadsheet( $bytes, $type, $source, $options );
	}

	/**
	 * Make sure the spreadsheet engine is installed.
	 *
	 * PhpSpreadsheet is an optional dependency, so a plugin that only reads
	 * CSV and JSON does not ship it. Asking for an XLSX without it gets a
	 * plain-English error rather than a fatal.
	 *
	 * @throws ImportException When PhpSpreadsheet is missing.
	 * @return void
	 */
	private function require_engine() {
		if ( class_exists( '\\PhpOffice\\PhpSpreadsheet\\Reader\\Xlsx' ) ) {
			return;
		}

		throw new ImportException( Strings::get( 'Reading XLSX, XLS and ODS files needs the spreadsheet engine, which this plugin does not include. Upload a CSV file instead.' ) );
	}

	/**
	 * Sheet names for a source, for the sheet picker.
	 *
	 * @param Source $source Source.
	 * @throws ImportException When the file cannot be read.
	 * @return array<mixed>
	 */
	public function sheet_names( Source $source ) {
		$options = new ReadOptions();
		$bytes   = $this->bytes( $source, $options );
		$type    = FileTypeDetector::detect( $bytes, $source->name() );

		if ( Source::TYPE_CSV === $type || Source::TYPE_JSON === $type ) {
			return array();
		}

		$this->require_engine();

		$temp = TempFile::create( $bytes );
		try {
			$reader = $this->reader_for( $type, false );
			$names  = $reader->listWorksheetNames( $temp );
		} finally {
			TempFile::delete( $temp );
		}

		return $names;
	}

	/**
	 * Fetch the raw bytes for a source.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When there is nothing readable.
	 * @return string
	 */
	private function bytes( Source $source, ReadOptions $options ) {
		if ( null !== $source->content() ) {
			$bytes = $source->content();
		} elseif ( null !== $source->path() ) {
			if ( ! is_readable( $source->path() ) ) {
				throw new ImportException( Strings::get( 'The file could not be read.' ) );
			}
			$bytes = (string) file_get_contents( $source->path() );
		} else {
			throw new ImportException( Strings::get( 'This source has no file or content.' ) );
		}

		$source->set_bytes( strlen( $bytes ) );

		$max_bytes = $options->get( 'max_bytes' );
		$max_bytes = null === $max_bytes ? (int) Filters::value( 'max_source_bytes', self::DEFAULT_MAX_BYTES ) : (int) $max_bytes;
		if ( strlen( $bytes ) > $max_bytes ) {
			throw new ImportException(
				Strings::format( 'This file is larger than the %s MB import limit.', round( $max_bytes / 1048576, 1 ) )
			);
		}

		return $bytes;
	}

	/**
	 * Parse CSV or other delimited text.
	 *
	 * @param string      $bytes   Raw bytes.
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the text is unusable.
	 * @return TableData
	 */
	private function read_text( $bytes, Source $source, ReadOptions $options ) {
		$encoding  = $options->get( 'csv_encoding' );
		$converted = is_string( $encoding ) && '' !== $encoding ? TextSniffer::from_encoding( $bytes, $encoding ) : null;
		$text      = null !== $converted ? $converted : TextSniffer::to_utf8( $bytes );

		$delimiter = $options->get( 'csv_delimiter' );
		if ( ! is_string( $delimiter ) || '' === $delimiter ) {
			$delimiter = TextSniffer::delimiter( $text );
		}

		$max_cells   = $this->max_cells( $options );
		$max_columns = $this->max_columns( $options );

		$temp   = TempFile::create( $text );
		$handle = fopen( $temp, 'r' );
		if ( false === $handle ) {
			TempFile::delete( $temp );
			throw new ImportException( Strings::get( 'The CSV file could not be opened.' ) );
		}

		$raw       = array();
		$max_width = 0;
		try {
			while ( true ) {
				$row = fgetcsv( $handle, 0, $delimiter, '"', '' );
				if ( false === $row || ! is_array( $row ) ) {
					break;
				}
				$width     = count( $row );
				$max_width = max( $max_width, $width );
				if ( $max_width > $max_columns ) {
					throw new ImportException(
						Strings::format( 'This CSV has more than %1$d columns; the limit is %2$d.', $max_width, $max_columns )
					);
				}
				if ( count( $raw ) * $max_width > $max_cells ) {
					throw new ImportException(
						Strings::format( 'This CSV has more than %1$d cells; the limit is %2$d.', count( $raw ) * $max_width, $max_cells )
					);
				}
				$raw[] = $row;
			}
		} finally {
			fclose( $handle );
			TempFile::delete( $temp );
		}

		$rows = array();
		foreach ( $raw as $index => $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cells[] = array(
					'v' => $cell,
					'f' => $cell,
					's' => null,
				);
			}
			if ( count( $cells ) < $max_width ) {
				$cells = array_pad(
					$cells,
					$max_width,
					array(
						'v' => '',
						'f' => '',
						's' => null,
					)
				);
			}
			$rows[ $index ] = $cells;
		}

		return $this->build_table( $rows, $source, $options, Source::TYPE_CSV, null, 1, 1, array(), array() );
	}

	/**
	 * Parse a binary spreadsheet.
	 *
	 * @param string      $bytes   Raw bytes.
	 * @param string      $type    Detected type.
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the workbook cannot be read.
	 * @return TableData
	 */
	private function read_spreadsheet( $bytes, $type, Source $source, ReadOptions $options ) {
		$keep_styles = $options->keep_styles();
		$max_cells   = $this->max_cells( $options );
		$max_columns = $this->max_columns( $options );
		$max_styles  = $this->max_styles( $options );

		$sheet_name = $source->sheet();
		$range      = null !== $source->range() && '' !== $source->range() ? Range::parse( $source->range() ) : null;

		$min_row = $range ? $range->start_row() : 1;
		$min_col = $range ? $range->start_column() : 1;
		$max_row = $range ? $range->end_row() : $max_cells;
		$max_col = $range ? $range->end_column() : $max_columns;

		$temp = TempFile::create( $bytes );
		try {
			$reader = $this->reader_for( $type, $keep_styles );
			$reader->setReadDataOnly( ! $keep_styles );
			$reader->setReadFilter( new CellLimitFilter( $min_row, $max_row, $min_col, $max_col ) );
			if ( null !== $sheet_name && '' !== $sheet_name ) {
				$reader->setLoadSheetsOnly( array( $sheet_name ) );
			}
			$spreadsheet = $reader->load( $temp );
		} catch ( ImportException $exception ) {
			throw $exception;
		} catch ( \Exception $exception ) {
			throw new ImportException( Strings::format( 'The spreadsheet could not be read: %s', $exception->getMessage() ) );
		} finally {
			TempFile::delete( $temp );
		}

		if ( null !== $sheet_name && '' !== $sheet_name ) {
			$sheet = $spreadsheet->getSheetByName( $sheet_name );
			if ( null === $sheet ) {
				throw new ImportException( Strings::format( 'There is no sheet called "%s" in this file.', $sheet_name ) );
			}
		} else {
			$sheet = $spreadsheet->getSheet( 0 );
		}

		$last_row = $sheet->getHighestDataRow();
		$last_col = Range::column_index( $sheet->getHighestDataColumn() );

		$end_row = $range ? min( $range->end_row(), $last_row ) : $last_row;
		$end_col = $range ? min( $range->end_column(), $last_col ) : min( $last_col, $max_columns );

		$row_count = max( 0, $end_row - $min_row + 1 );
		$col_count = max( 0, $end_col - $min_col + 1 );
		if ( $row_count * $col_count > $max_cells ) {
			throw new ImportException(
				Strings::format( 'This sheet has more than %1$d cells; the limit is %2$d.', $row_count * $col_count, $max_cells )
			);
		}

		$registry = new StyleRegistry( $max_styles );
		$rows     = array();
		for ( $row = $min_row; $row <= $end_row; $row++ ) {
			$cells = array();
			for ( $col = $min_col; $col <= $end_col; $col++ ) {
				$cells[] = $this->read_cell( $sheet, Range::column_letters( $col ) . $row, $registry, $keep_styles );
			}
			$rows[ $row ] = $cells;
		}

		$widths = array();
		if ( $keep_styles ) {
			for ( $col = $min_col; $col <= $end_col; $col++ ) {
				$width          = $sheet->getColumnDimension( Range::column_letters( $col ) )->getWidth( 'px' );
				$widths[ $col ] = $width > 0 ? (int) round( $width ) : null;
			}
		}

		$heights = array();
		if ( $keep_styles ) {
			for ( $row = $min_row; $row <= $end_row; $row++ ) {
				$height = $sheet->getRowDimension( $row )->getRowHeight( 'px' );
				if ( $height > 0 ) {
					$heights[ $row ] = round( $height, 2 );
				}
			}
		}

		$merges = array();
		if ( $keep_styles ) {
			foreach ( $sheet->getMergeCells() as $merge ) {
				try {
					$merge_range = Range::parse( $merge );
				} catch ( ImportException $exception ) {
					continue;
				}
				if ( $merge_range->start_row() <= $end_row && $merge_range->end_row() >= $min_row && $merge_range->start_column() <= $end_col && $merge_range->end_column() >= $min_col ) {
					$merges[] = strtoupper( $merge );
				}
			}
		}

		$actual_sheet = $sheet->getTitle();
		$actual_range = Range::column_letters( $min_col ) . $min_row . ':' . Range::column_letters( $max_col ) . $max_row;

		return $this->build_table(
			$rows,
			$source,
			$options,
			$type,
			$actual_sheet,
			$min_row,
			$min_col,
			array(
				'styles'      => $registry->styles(),
				'widths'      => $widths,
				'row_heights' => $heights,
				'merges'      => $merges,
			),
			array( 'range' => $actual_range )
		);
	}

	/**
	 * Read one cell into the contract shape.
	 *
	 * @param Worksheet     $sheet       Worksheet.
	 * @param string        $coordinate  Cell coordinate.
	 * @param StyleRegistry $registry   Style registry.
	 * @param bool          $keep_styles Whether styles are kept.
	 * @return array<mixed>
	 */
	private function read_cell( Worksheet $sheet, $coordinate, StyleRegistry $registry, $keep_styles ) {
		$cell = $sheet->getCell( $coordinate );

		$value = $cell->getValue();
		if ( is_string( $value ) && '' !== $value && '=' === substr( $value, 0, 1 ) ) {
			$value = $cell->getOldCalculatedValue();
			if ( null === $value ) {
				$value = '';
			}
		} elseif ( $value instanceof RichText ) {
			$value = $value->getPlainText();
		}

		if ( null !== $value && ! is_scalar( $value ) ) {
			$value = '';
		}

		$formatted = $this->formatted_text( $cell, $value );

		$output = array(
			'v' => $value,
			'f' => $formatted,
			's' => $keep_styles ? $registry->register( $sheet, $cell ) : null,
		);

		$link = $cell->getHyperlink();
		if ( '' !== $link->getUrl() && ! $link->isInternal() ) {
			$output['link'] = $link->getUrl();
		}

		return $output;
	}

	/**
	 * Build the formatted text the sheet displays, without calculating.
	 *
	 * @param SpreadsheetCell $cell  Cell.
	 * @param mixed           $value Cached or raw value.
	 * @return string
	 */
	private function formatted_text( SpreadsheetCell $cell, $value ) {
		if ( null === $value || '' === $value ) {
			return '';
		}

		if ( is_bool( $value ) ) {
			return $value ? 'TRUE' : 'FALSE';
		}

		if ( ! is_int( $value ) && ! is_float( $value ) ) {
			return (string) $value;
		}

		$format = (string) $cell->getStyle()->getNumberFormat()->getFormatCode();
		if ( '' === $format || 'General' === $format ) {
			return (string) $value;
		}

		try {
			return (string) NumberFormat::toFormattedString( $value, $format );
		} catch ( \Exception $exception ) {
			return (string) $value;
		}
	}

	/**
	 * Build a table from rows of cells.
	 *
	 * @param array<mixed> $rows     Rows keyed by 1-based row number.
	 * @param Source       $source   Source.
	 * @param ReadOptions  $options  Options.
	 * @param string       $type     Source type.
	 * @param string|null  $sheet    Sheet name.
	 * @param int          $first_row_number First source row.
	 * @param int          $first_col First source column.
	 * @param array<mixed> $extra    styles, widths, row_heights, merges.
	 * @param array<mixed> $meta     Extra source metadata.
	 * @return TableData
	 */
	private function build_table( array $rows, Source $source, ReadOptions $options, $type, $sheet, $first_row_number, $first_col, array $extra, array $meta ) {
		$rows = $this->drop_trailing_empty( $rows );
		if ( empty( $rows ) ) {
			return new TableData(
				array(
					'schema'  => TableData::SCHEMA,
					'source'  => array(
						'type'        => $type,
						'name'        => $source->name(),
						'sheet'       => $sheet,
						'range'       => isset( $meta['range'] ) ? $meta['range'] : null,
						'imported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
					),
					'columns' => array(),
					'rows'    => array(),
				),
				$this->limits( $options )
			);
		}

		$column_count = 0;
		foreach ( $rows as $row ) {
			$column_count = max( $column_count, count( $row ) );
		}

		$header_rows = $options->get( 'header_rows' );
		$header_rows = null === $header_rows ? 1 : max( 0, (int) $header_rows );
		$header_rows = min( $header_rows, count( $rows ) );

		$header_row    = reset( $rows );
		$header_values = array();
		for ( $col = 0; $col < $column_count; $col++ ) {
			$header_values[ $col ] = '';
			if ( $header_rows > 0 && isset( $header_row[ $col ]['f'] ) ) {
				$header_values[ $col ] = Text::normalise( $header_row[ $col ]['f'] );
			}
		}

		$type_map = $options->get( 'column_types', array() );
		$type_map = is_array( $type_map ) ? $type_map : array();

		$columns = array();
		$seen    = array();
		for ( $col = 0; $col < $column_count; $col++ ) {
			$label = '' !== $header_values[ $col ] ? $header_values[ $col ] : 'Column ' . ( $col + 1 );
			$key   = Text::slug( $header_values[ $col ] );
			if ( '' === $key ) {
				$key = 'column_' . ( $first_col + $col );
			}
			$suffix = 2;
			$base   = $key;
			while ( isset( $seen[ $key ] ) ) {
				$key = $base . '_' . $suffix;
				++$suffix;
			}
			$seen[ $key ] = true;

			$column_type = isset( $type_map[ $col ] ) ? (string) $type_map[ $col ] : 'text';
			if ( isset( $type_map[ $key ] ) ) {
				$column_type = (string) $type_map[ $key ];
			}

			$columns[] = array(
				'key'    => $key,
				'label'  => $label,
				'type'   => ColumnTypes::normalise( $column_type ),
				'width'  => isset( $extra['widths'][ $first_col + $col ] ) ? $extra['widths'][ $first_col + $col ] : null,
				'hidden' => false,
			);
		}

		$normalised_rows = array();
		foreach ( $rows as $row ) {
			$cells = array();
			for ( $col = 0; $col < $column_count; $col++ ) {
				$cells[] = isset( $row[ $col ] ) ? $row[ $col ] : array(
					'v' => '',
					'f' => '',
					's' => null,
				);
			}
			$normalised_rows[] = $cells;
		}

		return new TableData(
			array(
				'schema'      => TableData::SCHEMA,
				'source'      => array(
					'type'        => $type,
					'name'        => $source->name(),
					'sheet'       => $sheet,
					'range'       => isset( $meta['range'] ) ? $meta['range'] : null,
					'imported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
				'columns'     => $columns,
				'rows'        => $normalised_rows,
				'header_rows' => $header_rows,
				'merges'      => isset( $extra['merges'] ) ? $extra['merges'] : array(),
				'row_heights' => isset( $extra['row_heights'] ) ? $extra['row_heights'] : array(),
				'styles'      => isset( $extra['styles'] ) ? $extra['styles'] : array(),
			),
			$this->limits( $options )
		);
	}

	/**
	 * Remove trailing empty rows and trailing empty cells.
	 *
	 * @param array<mixed> $rows Rows keyed by row number.
	 * @return array<mixed>
	 */
	private function drop_trailing_empty( array $rows ) {
		$last_col = 0;
		foreach ( $rows as $row ) {
			foreach ( $row as $index => $cell ) {
				if ( ! $this->cell_is_empty( $cell ) ) {
					$last_col = max( $last_col, $index + 1 );
				}
			}
		}

		if ( 0 === $last_col ) {
			return array();
		}

		$trimmed = array();
		foreach ( $rows as $row_number => $row ) {
			$trimmed[ $row_number ] = array_slice( $row, 0, $last_col );
		}

		while ( ! empty( $trimmed ) ) {
			$last_row = end( $trimmed );
			$empty    = true;
			foreach ( $last_row as $cell ) {
				if ( ! $this->cell_is_empty( $cell ) ) {
					$empty = false;
					break;
				}
			}
			if ( ! $empty ) {
				break;
			}
			array_pop( $trimmed );
		}

		return array_values( $trimmed );
	}

	/**
	 * Whether a cell has no value.
	 *
	 * @param array<mixed> $cell Cell.
	 * @return bool
	 */
	private function cell_is_empty( array $cell ) {
		if ( ! isset( $cell['v'] ) || false === $cell['v'] ) {
			return true;
		}

		return '' === trim( (string) $cell['v'] );
	}

	/**
	 * Create a PhpSpreadsheet reader for a type.
	 *
	 * @param string $type        Detected type.
	 * @param bool   $keep_styles Whether styles will be read.
	 * @throws ImportException When the type has no reader.
	 * @return Xlsx|Xls|Ods
	 */
	private function reader_for( $type, $keep_styles ) {
		if ( Source::TYPE_XLSX === $type ) {
			$reader = new Xlsx();
			$reader->setReadEmptyCells( $keep_styles );
		} elseif ( Source::TYPE_XLS === $type ) {
			$reader = new Xls();
		} elseif ( Source::TYPE_ODS === $type ) {
			$reader = new Ods();
		} else {
			throw new ImportException( Strings::format( 'The file type "%s" needs a different reader.', $type ) );
		}

		return $reader;
	}

	/**
	 * Cell cap.
	 *
	 * @param ReadOptions $options Options.
	 * @return int
	 */
	private function max_cells( ReadOptions $options ) {
		$value = $options->get( 'max_cells' );

		return null === $value ? (int) Filters::value( 'max_cells', TableData::DEFAULT_MAX_CELLS ) : (int) $value;
	}

	/**
	 * Column cap.
	 *
	 * @param ReadOptions $options Options.
	 * @return int
	 */
	private function max_columns( ReadOptions $options ) {
		$value = $options->get( 'max_columns' );

		return null === $value ? (int) Filters::value( 'max_columns', TableData::DEFAULT_MAX_COLUMNS ) : (int) $value;
	}

	/**
	 * Style cap.
	 *
	 * @param ReadOptions $options Options.
	 * @return int
	 */
	private function max_styles( ReadOptions $options ) {
		$value = $options->get( 'max_styles' );

		return null === $value ? (int) Filters::value( 'max_styles', TableData::DEFAULT_MAX_STYLES ) : (int) $value;
	}

	/**
	 * Limits for TableData.
	 *
	 * @param ReadOptions $options Options.
	 * @return array<mixed>
	 */
	private function limits( ReadOptions $options ) {
		return array(
			'max_cells'   => $this->max_cells( $options ),
			'max_columns' => $this->max_columns( $options ),
			'max_styles'  => $this->max_styles( $options ),
		);
	}
}
