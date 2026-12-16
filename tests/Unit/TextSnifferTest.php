<?php
/**
 * CSV sniffing tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Reader\TextSniffer;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class TextSnifferTest extends TestCase {

	public function test_utf8_bom_is_removed() {
		$this->assertSame( 'Name,Price', TextSniffer::to_utf8( "\xEF\xBB\xBFName,Price" ) );
	}

	public function test_windows_1252_euro_becomes_utf8() {
		$bytes = mb_convert_encoding( '€1.200,50', 'Windows-1252', 'UTF-8' );

		$this->assertSame( '€1.200,50', TextSniffer::to_utf8( $bytes ) );
	}

	public function test_iso_8859_1_accent_is_converted() {
		$this->assertSame( 'Café', TextSniffer::to_utf8( "Caf\xE9" ) );
	}

	public function test_comma_delimiter() {
		$this->assertSame( ',', TextSniffer::delimiter( "a,b,c\n1,2,3\n" ) );
	}

	public function test_semicolon_delimiter() {
		$this->assertSame( ';', TextSniffer::delimiter( "a;b;c\n1;2;3\n" ) );
	}

	public function test_tab_delimiter() {
		$this->assertSame( "\t", TextSniffer::delimiter( "a\tb\tc\n1\t2\t3\n" ) );
	}

	public function test_pipe_delimiter() {
		$this->assertSame( '|', TextSniffer::delimiter( "a|b|c\n1|2|3\n" ) );
	}

	public function test_quoted_delimiters_are_ignored() {
		$this->assertSame( ';', TextSniffer::delimiter( "\"one, two\";\"three, four\"\n" ) );
	}

	public function test_utf16le_bom_is_converted() {
		$bytes = "\xFF\xFE" . mb_convert_encoding( 'Name,Price', 'UTF-16LE', 'UTF-8' );

		$this->assertSame( 'Name,Price', TextSniffer::to_utf8( $bytes ) );
	}
}
