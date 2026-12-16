<?php
/**
 * Formula injection guard tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Mapping\CsvSafe;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class CsvSafeTest extends TestCase {

	public function test_equals_is_prefixed() {
		$this->assertSame( "'=1+1", CsvSafe::cell( '=1+1' ) );
	}

	public function test_plus_is_prefixed() {
		$this->assertSame( "'+1", CsvSafe::cell( '+1' ) );
	}

	public function test_minus_is_prefixed() {
		$this->assertSame( "'-1", CsvSafe::cell( '-1' ) );
	}

	public function test_at_sign_is_prefixed() {
		$this->assertSame( "'@cmd", CsvSafe::cell( '@cmd' ) );
	}

	public function test_tab_is_prefixed() {
		$this->assertSame( "'\tcmd", CsvSafe::cell( "\tcmd" ) );
	}

	public function test_leading_space_does_not_hide_a_formula() {
		$this->assertSame( "' =1+1", CsvSafe::cell( ' =1+1' ) );
	}

	public function test_plain_text_is_unchanged() {
		$this->assertSame( 'Tea', CsvSafe::cell( 'Tea' ) );
	}

	public function test_numbers_are_unchanged() {
		$this->assertSame( 42, CsvSafe::cell( 42 ) );
	}

	public function test_a_whole_row_is_guarded() {
		$this->assertSame( array( "'=1", 'Tea' ), CsvSafe::row( array( '=1', 'Tea' ) ) );
	}
}
