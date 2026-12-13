<?php
/**
 * Sanitiser tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Mapping\Sanitiser;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class SanitiserTest extends TestCase {

	public function test_tags_are_stripped_from_plain_text() {
		$this->assertSame( 'hello', Sanitiser::text( '<b>hello</b>' ) );
	}

	public function test_control_characters_are_removed() {
		$this->assertSame( 'hello', Sanitiser::text( "he\x00ll\x07o" ) );
	}

	public function test_non_breaking_space_is_normalised() {
		$this->assertSame( 'a b', Sanitiser::text( "a\u{00A0}b" ) );
	}

	public function test_long_text_keeps_basic_tags() {
		$this->assertSame( '<b>hello</b>', Sanitiser::html( '<b>hello</b>' ) );
	}

	public function test_long_text_drops_scripts() {
		$this->assertSame( 'alert(1)', Sanitiser::html( '<script>alert(1)</script>' ) );
	}

	public function test_https_link_is_allowed() {
		$this->assertSame( 'https://cokama.com/', Sanitiser::link( 'https://cokama.com/' ) );
	}

	public function test_mailto_link_is_allowed() {
		$this->assertSame( 'mailto:a@b.ie', Sanitiser::link( 'mailto:a@b.ie' ) );
	}

	public function test_javascript_link_is_refused() {
		$this->assertNull( Sanitiser::link( 'javascript:alert(1)' ) );
	}

	public function test_relative_link_is_refused() {
		$this->assertNull( Sanitiser::link( '/somewhere' ) );
	}

	public function test_link_with_whitespace_is_refused() {
		$this->assertNull( Sanitiser::link( 'https://cokama.com/a b' ) );
	}
}
