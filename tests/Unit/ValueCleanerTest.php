<?php
/**
 * Value cleaning tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Mapping\ValueCleaner;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class ValueCleanerTest extends TestCase {

	public function test_euro_amount_with_uk_grouping() {
		$value = ( new ValueCleaner() )->clean( '€1,200.50', 'money' );

		$this->assertSame( 1200.5, $value->value() );
	}

	public function test_european_amount_keeps_currency_separately() {
		$value = ( new ValueCleaner() )->clean( '€1.200,50', 'money' );

		$this->assertSame( 'EUR', $value->currency() );
	}

	public function test_negative_money_in_parentheses() {
		$value = ( new ValueCleaner() )->clean( '(1,200)', 'money' );

		$this->assertSame( -1200, $value->value() );
	}

	public function test_percent_keeps_the_number() {
		$value = ( new ValueCleaner() )->clean( '12%', 'percent' );

		$this->assertSame( 12, $value->value() );
	}

	public function test_plain_number_with_thousands_separator() {
		$value = ( new ValueCleaner() )->clean( '1,200', 'number' );

		$this->assertSame( 1200, $value->value() );
	}

	public function test_decimal_with_three_places_and_zero_integer_is_not_thousands() {
		$value = ( new ValueCleaner() )->clean( '0.125', 'number' );

		$this->assertSame( 0.125, $value->value() );
	}

	public function test_irish_date_order_is_the_default() {
		$value = ( new ValueCleaner() )->clean( '03/04/2026', 'date' );

		$this->assertSame( '2026-04-03', $value->value() );
	}

	public function test_american_date_order_can_be_chosen() {
		$value = ( new ValueCleaner( 'mdy' ) )->clean( '03/04/2026', 'date' );

		$this->assertSame( '2026-03-04', $value->value() );
	}

	public function test_excel_serial_date() {
		$value = ( new ValueCleaner() )->clean( 46082, 'date' );

		$this->assertSame( '2026-03-01', $value->value() );
	}

	public function test_written_month_date() {
		$value = ( new ValueCleaner() )->clean( '12 Dec 2026', 'date' );

		$this->assertSame( '2026-12-12', $value->value() );
	}

	public function test_impossible_date_is_invalid_but_keeps_text() {
		$value = ( new ValueCleaner() )->clean( '31/02/2026', 'date' );

		$this->assertFalse( $value->is_valid() );
	}

	public function test_time_with_dot_and_am() {
		$value = ( new ValueCleaner() )->clean( '9.30am', 'time' );

		$this->assertSame( '09:30', $value->value() );
	}

	public function test_twelve_hour_time_conversion() {
		$value = ( new ValueCleaner() )->clean( '7.30pm', 'time' );

		$this->assertSame( '19:30', $value->value() );
	}

	public function test_excel_time_fraction() {
		$value = ( new ValueCleaner() )->clean( 0.5, 'time' );

		$this->assertSame( '12:00', $value->value() );
	}

	public function test_day_short_form_to_iso_number() {
		$value = ( new ValueCleaner() )->clean( 'Mon', 'day_time' );

		$this->assertSame( '1', $value->value() );
	}

	public function test_every_tuesday_phrase() {
		$value = ( new ValueCleaner() )->clean( 'Every Tuesday', 'day_time' );

		$this->assertSame( array( 2 ), $value->extras()['days'] );
	}

	public function test_two_days_with_ampersand() {
		$value = ( new ValueCleaner() )->clean( 'Wed & Fri', 'day_time' );

		$this->assertSame( '3,5', $value->value() );
	}

	public function test_day_and_time_range() {
		$value = ( new ValueCleaner() )->clean( 'Wed & Fri 19:30 - 21:00', 'day_time' );

		$this->assertSame( '3,5 19:30-21:00', $value->value() );
	}

	public function test_time_range_without_day() {
		$value = ( new ValueCleaner() )->clean( '10am-12', 'day_time' );

		$this->assertSame( '10:00-12:00', $value->value() );
	}

	public function test_weekday_range_expands() {
		$value = ( new ValueCleaner() )->clean( 'Mon-Fri', 'day_time' );

		$this->assertSame( '1,2,3,4,5', $value->value() );
	}

	public function test_duration_with_units() {
		$value = ( new ValueCleaner() )->clean( '1h 30m', 'duration' );

		$this->assertSame( 5400, $value->value() );
	}

	public function test_duration_hours_and_minutes() {
		$value = ( new ValueCleaner() )->clean( '01:30', 'duration' );

		$this->assertSame( 5400, $value->value() );
	}

	public function test_phone_with_spaces() {
		$value = ( new ValueCleaner() )->clean( '086 123 4567', 'phone' );

		$this->assertSame( '0861234567', $value->value() );
	}

	public function test_phone_with_country_code() {
		$value = ( new ValueCleaner() )->clean( '+353 86 123 4567', 'phone' );

		$this->assertSame( '+353861234567', $value->value() );
	}

	public function test_invalid_email_is_flagged() {
		$value = ( new ValueCleaner() )->clean( 'not-an-email', 'email' );

		$this->assertFalse( $value->is_valid() );
	}

	public function test_link_must_be_http() {
		$value = ( new ValueCleaner() )->clean( 'javascript:alert(1)', 'url' );

		$this->assertFalse( $value->is_valid() );
	}

	public function test_yes_is_boolean_true() {
		$value = ( new ValueCleaner() )->clean( 'yes', 'boolean' );

		$this->assertTrue( $value->value() );
	}

	public function test_weird_spaces_are_trimmed() {
		$value = ( new ValueCleaner() )->clean( "  hello\u{00A0}world  ", 'text' );

		$this->assertSame( 'hello world', $value->value() );
	}

	public function test_original_text_is_always_kept() {
		$value = ( new ValueCleaner() )->clean( '€1.200,50', 'money' );

		$this->assertSame( '€1.200,50', $value->text() );
	}
}
