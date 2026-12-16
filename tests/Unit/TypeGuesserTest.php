<?php
/**
 * Type guesser tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Mapping\TypeGuesser;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class TypeGuesserTest extends TestCase {

	public function test_money_column() {
		$this->assertSame( 'money', ( new TypeGuesser() )->guess( array( '€1.20', '€2.50', '€10.00' ) )['type'] );
	}

	public function test_date_column() {
		$this->assertSame( 'date', ( new TypeGuesser() )->guess( array( '12/03/2026', '13/03/2026' ) )['type'] );
	}

	public function test_plain_numbers() {
		$this->assertSame( 'number', ( new TypeGuesser() )->guess( array( '1', '2', '1,200' ) )['type'] );
	}

	public function test_email_column() {
		$this->assertSame( 'email', ( new TypeGuesser() )->guess( array( 'a@b.ie', 'c@d.com' ) )['type'] );
	}

	public function test_url_column() {
		$this->assertSame( 'url', ( new TypeGuesser() )->guess( array( 'https://a.ie', 'https://b.ie' ) )['type'] );
	}

	public function test_phone_column_with_spaces() {
		$this->assertSame( 'phone', ( new TypeGuesser() )->guess( array( '086 123 4567', '+353 86 000 1111' ) )['type'] );
	}

	public function test_yes_no_column() {
		$this->assertSame( 'boolean', ( new TypeGuesser() )->guess( array( 'yes', 'no', 'yes' ) )['type'] );
	}

	public function test_percent_column() {
		$this->assertSame( 'percent', ( new TypeGuesser() )->guess( array( '12%', '5.5%' ) )['type'] );
	}

	public function test_day_time_column() {
		$this->assertSame( 'day_time', ( new TypeGuesser() )->guess( array( 'Mon 09:30', 'Tue 10:00' ) )['type'] );
	}

	public function test_duration_column() {
		$this->assertSame( 'duration', ( new TypeGuesser() )->guess( array( '1h 30m', '45 mins' ) )['type'] );
	}

	public function test_symbols_stay_text() {
		$this->assertSame( 'text', ( new TypeGuesser() )->guess( array( 'AAPL', 'TSLA', 'CRH' ) )['type'] );
	}

	public function test_empty_sample_is_text_with_zero_confidence() {
		$this->assertSame( 0.0, ( new TypeGuesser() )->guess( array( '', '   ' ) )['confidence'] );
	}
}
