<?php
/**
 * Field map tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Mapping\FieldMap;
use Cokama\Import\Model\TableData;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class FieldMapTest extends TestCase {

	private function reader_table() {
		return TableData::from_array(
			array(
				'columns'     => array(
					array( 'key' => 'product', 'label' => 'Product' ),
					array( 'key' => 'price', 'label' => 'Price' ),
					array( 'key' => 'start', 'label' => 'Start' ),
				),
				'rows'        => array(
					array( array( 'v' => 'Product' ), array( 'v' => 'Price' ), array( 'v' => 'Start' ) ),
					array( array( 'v' => 'Hall' ), array( 'v' => '€1.200,50' ), array( 'v' => '01/03/2026' ) ),
				),
				'header_rows' => 1,
			)
		);
	}

	public function test_columns_are_chosen_and_reordered() {
		$map = new FieldMap(
			array(
				array( 'key' => 'price', 'label' => 'Cost', 'type' => 'money' ),
				array( 'key' => 'product', 'label' => 'Item' ),
				array( 'key' => 'missing', 'label' => 'Nope' ),
			)
		);

		$mapped = $map->apply( $this->reader_table() );

		$this->assertSame( array( 'price', 'product' ), $mapped->column_keys() );
	}

	public function test_header_row_is_consumed() {
		$map    = new FieldMap( array( array( 'key' => 'product' ) ) );
		$mapped = $map->apply( $this->reader_table() );

		$this->assertSame( 0, $mapped->header_rows() );
	}

	public function test_money_value_is_cleaned_and_currency_kept() {
		$map    = new FieldMap( array( array( 'key' => 'price', 'type' => 'money' ) ) );
		$cell   = $map->apply( $this->reader_table() )->get_cell( 0, 0 );

		$this->assertSame( array( 'v' => 1200.5, 'f' => '€1.200,50', 's' => null, 'c' => 'EUR' ), $cell );
	}

	public function test_date_value_is_cleaned() {
		$map  = new FieldMap( array( array( 'key' => 'start', 'type' => 'date' ) ) );
		$cell = $map->apply( $this->reader_table() )->get_cell( 0, 0 );

		$this->assertSame( '2026-03-01', $cell['v'] );
	}

	public function test_hidden_and_renamed_columns() {
		$map    = new FieldMap( array( array( 'key' => 'product', 'label' => 'Item', 'hidden' => true ) ) );
		$column = $map->apply( $this->reader_table() )->columns()[0];

		$this->assertSame( array( 'key' => 'product', 'label' => 'Item', 'type' => 'text', 'width' => null, 'hidden' => true ), $column );
	}

	public function test_invalid_value_falls_back_to_original() {
		$table = TableData::from_array(
			array(
				'columns' => array( array( 'key' => 'price' ) ),
				'rows'    => array( array( array( 'v' => 'not a price' ) ) ),
			)
		);
		$map  = new FieldMap( array( array( 'key' => 'price', 'type' => 'money' ) ) );
		$cell = $map->apply( $table )->get_cell( 0, 0 );

		$this->assertSame( 'not a price', $cell['v'] );
	}
}
