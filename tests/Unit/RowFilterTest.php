<?php
/**
 * Row filter tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Mapping\RowFilter;
use Cokama\Import\Model\TableData;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class RowFilterTest extends TestCase {

	private function table() {
		return TableData::from_array(
			array(
				'columns' => array(
					array( 'key' => 'symbol', 'label' => 'Symbol' ),
					array( 'key' => 'price', 'label' => 'Price', 'type' => 'number' ),
					array( 'key' => 'name', 'label' => 'Name' ),
				),
				'rows'    => array(
					array( array( 'v' => 'AAPL' ), array( 'v' => 189.12 ), array( 'v' => 'Apple' ) ),
					array( array( 'v' => 'TSLA' ), array( 'v' => 245.5 ), array( 'v' => 'Tesla' ) ),
					array( array( 'v' => 'CRH' ), array( 'v' => 61.04 ), array( 'v' => '' ) ),
				),
			)
		);
	}

	public function test_symbol_is_one_of_the_watchlist() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'symbol',
					'operator' => 'one_of',
					'value'    => array( 'AAPL', 'TSLA' ),
				),
			)
		);

		$this->assertSame( 2, $filter->apply( $this->table() )->row_count() );
	}

	public function test_and_group_needs_both_rules() {
		$filter = new RowFilter(
			array(
				'match' => 'and',
				'rules' => array(
					array(
						'column'   => 'price',
						'operator' => 'greater_than',
						'value'    => 100,
					),
					array(
						'column'   => 'symbol',
						'operator' => 'not_equals',
						'value'    => 'TSLA',
					),
				),
			)
		);

		$this->assertSame( 1, $filter->apply( $this->table() )->row_count() );
	}

	public function test_or_group_needs_one_rule() {
		$filter = new RowFilter(
			array(
				'match' => 'or',
				'rules' => array(
					array(
						'column'   => 'symbol',
						'operator' => 'equals',
						'value'    => 'CRH',
					),
					array(
						'column'   => 'price',
						'operator' => 'greater_than',
						'value'    => 240,
					),
				),
			)
		);

		$this->assertSame( 2, $filter->apply( $this->table() )->row_count() );
	}

	public function test_nested_group() {
		$filter = new RowFilter(
			array(
				'match' => 'and',
				'rules' => array(
					array(
						'match' => 'or',
						'rules' => array(
							array(
								'column'   => 'symbol',
								'operator' => 'equals',
								'value'    => 'AAPL',
							),
							array(
								'column'   => 'symbol',
								'operator' => 'equals',
								'value'    => 'CRH',
							),
						),
					),
					array(
						'column'   => 'price',
						'operator' => 'less_than',
						'value'    => 100,
					),
				),
			)
		);

		$this->assertSame( 1, $filter->apply( $this->table() )->row_count() );
	}

	public function test_contains_is_case_insensitive() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'name',
					'operator' => 'contains',
					'value'    => 'SLA',
				),
			)
		);

		$this->assertSame( 1, $filter->apply( $this->table() )->row_count() );
	}

	public function test_starts_with() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'symbol',
					'operator' => 'starts_with',
					'value'    => 'aa',
				),
			)
		);

		$this->assertSame( 1, $filter->apply( $this->table() )->row_count() );
	}

	public function test_between_is_inclusive() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'price',
					'operator' => 'between',
					'value'    => array( 61.04, 189.12 ),
				),
			)
		);

		$this->assertSame( 2, $filter->apply( $this->table() )->row_count() );
	}

	public function test_is_empty() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'name',
					'operator' => 'is_empty',
				),
			)
		);

		$this->assertSame( 1, $filter->apply( $this->table() )->row_count() );
	}

	public function test_not_empty() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'name',
					'operator' => 'not_empty',
				),
			)
		);

		$this->assertSame( 2, $filter->apply( $this->table() )->row_count() );
	}

	public function test_unknown_operator_is_rejected() {
		$this->expectException( ImportException::class );
		new RowFilter(
			array(
				array(
					'column'   => 'name',
					'operator' => 'regex',
					'value'    => 'x',
				),
			)
		);
	}

	public function test_unknown_column_never_matches() {
		$filter = new RowFilter(
			array(
				array(
					'column'   => 'missing',
					'operator' => 'equals',
					'value'    => 'x',
				),
			)
		);

		$this->assertSame( 0, $filter->apply( $this->table() )->row_count() );
	}
}
