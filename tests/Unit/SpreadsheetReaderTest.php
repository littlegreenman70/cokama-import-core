<?php
/**
 * Spreadsheet reader tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Mapping\ColumnTypes;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\SpreadsheetReader;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class SpreadsheetReaderTest extends TestCase {

	private function fixture( $name, array $extra = array() ) {
		return new Source(
			array_merge(
				array(
					'id'   => 'fixture',
					'type' => 'xlsx',
					'name' => $name,
					'path' => dirname( __DIR__ ) . '/fixtures/' . $name,
				),
				$extra
			)
		);
	}

	public function test_styled_workbook_keeps_look_and_feel() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertCount( 3, $table->styles() );
	}

	public function test_merged_title_is_kept() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertSame( array( 'A1:E1' ), $table->merges() );
	}

	public function test_money_keeps_raw_value_and_shown_text() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);
		$cell  = $table->get_cell( 2, 1 );

		$this->assertSame( array( 'v' => 1200.5, 'f' => '€1,200.50', 's' => 's3' ), $cell );
	}

	public function test_dates_keep_the_excel_serial_and_shown_text() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertSame( '01/03/2026', $table->get_cell( 2, 2 )['f'] );
	}

	public function test_hyperlink_is_kept() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertSame( 'https://cokama.com/', $table->get_cell( 2, 3 )['link'] );
	}

	public function test_formula_cached_value_is_used_without_calculating() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertSame( 2200.49, $table->get_cell( 2, 4 )['v'] );
	}

	public function test_column_widths_are_converted_to_pixels() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertGreaterThan( 100, $table->columns()[0]['width'] );
	}

	public function test_row_height_is_kept() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertArrayHasKey( 1, $table->row_heights() );
	}

	public function test_styles_can_be_turned_off() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions(
				array(
					'header_rows' => 2,
					'keep_styles' => false,
				)
			)
		);

		$this->assertCount( 0, $table->styles() );
	}

	public function test_range_limits_cells() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx', array( 'range' => 'A1:B4' ) ),
			new ReadOptions( array( 'header_rows' => 2 ) )
		);

		$this->assertCount( 2, $table->columns() );
	}

	public function test_sheets_are_listed() {
		$names = ( new SpreadsheetReader() )->sheet_names( $this->fixture( 'styled.xlsx' ) );

		$this->assertSame( array( 'Prices', 'Notes' ), $names );
	}

	public function test_named_sheet_is_read() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx', array( 'sheet' => 'Notes' ) ),
			new ReadOptions( array( 'header_rows' => 0 ) )
		);

		$this->assertSame( 'Made for tests', $table->get_cell( 0, 0 )['v'] );
	}

	public function test_missing_sheet_is_reported() {
		$this->expectException( ImportException::class );
		( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx', array( 'sheet' => 'Nope' ) ),
			new ReadOptions()
		);
	}

	public function test_messy_timetable_values_are_preserved() {
		$table = ( new SpreadsheetReader() )->read( $this->fixture( 'classes-timetable.xlsx' ), new ReadOptions() );

		$this->assertSame( 'Wed & Fri', $table->get_cell( 4, 1 )['v'] );
	}

	public function test_semicolon_csv_with_windows_1252_is_read() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'prices.csv', array( 'type' => 'csv' ) ),
			new ReadOptions()
		);

		$this->assertSame( '€1.200,50', $table->get_cell( 1, 1 )['v'] );
	}

	public function test_csv_with_bom_and_quoted_newline_is_read() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'utf8-bom.csv', array( 'type' => 'csv' ) ),
			new ReadOptions()
		);

		$this->assertSame( "Line one\r\nLine two", $table->get_cell( 1, 1 )['v'] );
	}

	public function test_big_csv_is_refused_by_the_cell_cap() {
		$this->expectException( ImportException::class );
		( new SpreadsheetReader() )->read( $this->fixture( 'big.csv', array( 'type' => 'csv' ) ), new ReadOptions() );
	}

	public function test_big_csv_imports_when_the_cap_is_raised() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'big.csv', array( 'type' => 'csv' ) ),
			new ReadOptions( array( 'max_cells' => 100000 ) )
		);

		$this->assertSame( 601, $table->row_count() );
	}

	public function test_binary_file_with_xlsx_name_is_refused() {
		$this->expectException( ImportException::class );
		( new SpreadsheetReader() )->read( $this->fixture( 'bad.xlsx' ), new ReadOptions() );
	}

	public function test_ods_file_is_read() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'ods-sample.ods', array( 'type' => 'ods' ) ),
			new ReadOptions()
		);

		$this->assertSame( 'Item', $table->get_cell( 0, 0 )['v'] );
	}

	public function test_legacy_xls_file_is_read() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'legacy.xls', array( 'type' => 'xls' ) ),
			new ReadOptions()
		);

		$this->assertSame( 'Brian', $table->get_cell( 2, 0 )['v'] );
	}

	public function test_column_types_can_be_supplied_by_position() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'prices.csv', array( 'type' => 'csv' ) ),
			new ReadOptions( array( 'column_types' => array( ColumnTypes::TEXT, ColumnTypes::MONEY, ColumnTypes::TEXT ) ) )
		);

		$this->assertSame( ColumnTypes::MONEY, $table->columns()[1]['type'] );
	}

	public function test_file_over_the_byte_cap_is_refused() {
		$this->expectException( ImportException::class );
		( new SpreadsheetReader() )->read(
			$this->fixture( 'styled.xlsx' ),
			new ReadOptions( array( 'max_bytes' => 100 ) )
		);
	}

	public function test_json_content_is_referred_to_the_json_reader() {
		$this->expectException( ImportException::class );
		( new SpreadsheetReader() )->read(
			$this->fixture( 'stocks.json', array( 'type' => 'csv' ) ),
			new ReadOptions()
		);
	}

	public function test_header_rows_can_be_turned_off() {
		$table = ( new SpreadsheetReader() )->read(
			$this->fixture( 'classes-timetable.xlsx' ),
			new ReadOptions( array( 'header_rows' => 0 ) )
		);

		$this->assertSame( 'column_1', $table->columns()[0]['key'] );
	}
}
