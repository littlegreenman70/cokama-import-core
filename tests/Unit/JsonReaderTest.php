<?php
/**
 * JSON reader tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\JsonReader;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class JsonReaderTest extends TestCase {

	private function source() {
		return new Source(
			array(
				'id'   => 'stocks',
				'type' => 'json',
				'name' => 'stocks.json',
				'path' => dirname( __DIR__ ) . '/fixtures/stocks.json',
			)
		);
	}

	public function test_path_selects_the_quote_list() {
		$table = ( new JsonReader() )->read( $this->source(), new ReadOptions( array( 'json_path' => 'data.quotes' ) ) );

		$this->assertSame( 3, $table->row_count() );
	}

	public function test_nested_object_is_flattened_one_level() {
		$table = ( new JsonReader() )->read( $this->source(), new ReadOptions( array( 'json_path' => 'data.quotes' ) ) );

		$this->assertContains( 'price.amount', $table->column_keys() );
	}

	public function test_scalar_values_are_kept() {
		$table = ( new JsonReader() )->read( $this->source(), new ReadOptions( array( 'json_path' => 'data.quotes' ) ) );

		$this->assertSame( 'AAPL', $table->get_cell( 0, 'symbol' )['v'] );
	}

	public function test_fields_are_reported_for_a_picker() {
		$fields = ( new JsonReader() )->fields( $this->source(), new ReadOptions( array( 'json_path' => 'data.quotes' ) ) );

		$this->assertSame( array( 'symbol', 'price.amount', 'price.currency', 'change', 'volume' ), $fields );
	}

	public function test_missing_path_is_reported() {
		$this->expectException( ImportException::class );
		( new JsonReader() )->read( $this->source(), new ReadOptions( array( 'json_path' => 'data.nope' ) ) );
	}

	public function test_invalid_json_is_reported() {
		$source = new Source(
			array(
				'id'      => 'bad',
				'type'    => 'json',
				'name'    => 'bad.json',
				'content' => '{"broken":',
			)
		);

		$this->expectException( ImportException::class );
		( new JsonReader() )->read( $source, new ReadOptions() );
	}

	public function test_single_object_becomes_one_row() {
		$source = new Source(
			array(
				'id'      => 'one',
				'type'    => 'json',
				'name'    => 'one.json',
				'content' => '{"name":"Aoife","age":41}',
			)
		);
		$table  = ( new JsonReader() )->read( $source, new ReadOptions() );

		$this->assertSame( 'Aoife', $table->get_cell( 0, 'name' )['v'] );
	}
}
