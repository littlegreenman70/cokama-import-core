<?php
/**
 * TableData validation tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\InvalidTableDataException;
use Cokama\Import\Model\TableData;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class TableDataTest extends TestCase {

	private function sample() {
		return array(
			'schema'      => 1,
			'source'      => array(
				'type'        => 'xlsx',
				'name'        => 'a.xlsx',
				'sheet'       => 'Sheet1',
				'range'       => 'A1:B2',
				'imported_at' => '2026-12-13T15:00:00Z',
			),
			'columns'     => array(
				array( 'key' => 'name', 'label' => 'Name', 'type' => 'text' ),
				array( 'key' => 'price', 'label' => 'Price', 'type' => 'money' ),
			),
			'rows'        => array(
				array(
					array( 'v' => 'Tea', 'f' => 'Tea' ),
					array( 'v' => 1.5, 'f' => '€1.50', 'c' => 'EUR' ),
				),
			),
			'header_rows' => 1,
			'merges'      => array( 'A1:B1' ),
			'row_heights' => array( 1 => 24.5 ),
			'styles'      => array( 's1' => array( 'font' => array( 'bold' => true ) ) ),
		);
	}

	public function test_round_trip_keeps_every_field() {
		$table = TableData::from_array( $this->sample() );

		$expected = array(
			array(
				array( 'v' => 'Tea', 'f' => 'Tea', 's' => null ),
				array( 'v' => 1.5, 'f' => '€1.50', 's' => null, 'c' => 'EUR' ),
			),
		);

		$this->assertSame( $expected, $table->to_array()['rows'] );
	}

	public function test_unknown_schema_is_rejected() {
		$data           = $this->sample();
		$data['schema'] = 2;

		$this->expectException( InvalidTableDataException::class );
		TableData::from_array( $data );
	}

	public function test_cell_limit_is_enforced() {
		$data             = $this->sample();
		$data['rows']     = array_fill( 0, 3, $this->sample()['rows'][0] );
		$data['columns']  = array(
			array( 'key' => 'a' ),
			array( 'key' => 'b' ),
			array( 'key' => 'c' ),
		);
		$data['rows'][0]  = array( array( 'v' => 1 ), array( 'v' => 2 ), array( 'v' => 3 ) );

		$this->expectException( InvalidTableDataException::class );
		TableData::from_array( $data, array( 'max_cells' => 4 ) );
	}

	public function test_column_limit_is_enforced() {
		$data            = $this->sample();
		$data['columns'] = array(
			array( 'key' => 'a' ),
			array( 'key' => 'b' ),
			array( 'key' => 'c' ),
		);

		$this->expectException( InvalidTableDataException::class );
		TableData::from_array( $data, array( 'max_columns' => 2 ) );
	}

	public function test_style_limit_is_enforced() {
		$data           = $this->sample();
		$data['styles'] = array(
			's1' => array( 'font' => array( 'bold' => true ) ),
			's2' => array( 'font' => array( 'italic' => true ) ),
			's3' => array( 'font' => array( 'underline' => 'single' ) ),
		);

		$this->expectException( InvalidTableDataException::class );
		TableData::from_array( $data, array( 'max_styles' => 2 ) );
	}

	public function test_plain_cells_are_normalised() {
		$table = TableData::from_array(
			array(
				'columns' => array( array( 'key' => 'a', 'label' => 'A' ) ),
				'rows'    => array( array( 'hello' ) ),
			)
		);

		$this->assertSame(
			array(
				'v' => 'hello',
				'f' => 'hello',
				's' => null,
			),
			$table->get_cell( 0, 'a' )
		);
	}

	public function test_unsafe_links_are_dropped() {
		$table = TableData::from_array(
			array(
				'columns' => array( array( 'key' => 'a' ) ),
				'rows'    => array( array( array( 'v' => 'x', 'link' => 'javascript:alert(1)' ) ) ),
			)
		);

		$this->assertArrayNotHasKey( 'link', $table->get_cell( 0, 0 ) );
	}

	public function test_duplicate_column_keys_are_rejected() {
		$this->expectException( InvalidTableDataException::class );
		TableData::from_array(
			array(
				'columns' => array( array( 'key' => 'a' ), array( 'key' => 'a' ) ),
				'rows'    => array(),
			)
		);
	}

	public function test_signature_ignores_labels() {
		$one = TableData::from_array( $this->sample() );
		$two = $this->sample();
		$two['columns'][0]['label'] = 'Renamed';

		$this->assertSame( $one->signature(), TableData::from_array( $two )->signature() );
	}

	public function test_signature_changes_when_a_column_type_changes() {
		$one = TableData::from_array( $this->sample() );
		$two = $this->sample();
		$two['columns'][0]['type'] = 'long_text';

		$this->assertNotSame( $one->signature(), TableData::from_array( $two )->signature() );
	}

	public function test_get_cell_returns_null_outside_the_table() {
		$table = TableData::from_array( $this->sample() );

		$this->assertNull( $table->get_cell( 9, 0 ) );
	}

	public function test_data_rows_skip_the_header() {
		$table = TableData::from_array( $this->sample() );

		$this->assertCount( 0, $table->data_rows() );
	}

	public function test_cell_arrays_are_rejected() {
		$this->expectException( InvalidTableDataException::class );
		TableData::from_array(
			array(
				'columns' => array( array( 'key' => 'a' ) ),
				'rows'    => array( array( array( 'v' => array( 'nested' ) ) ) ),
			)
		);
	}
}
