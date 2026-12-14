<?php
/**
 * Theme engine tests.
 *
 * @package Cokama\Import\Tests\Unit
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Theme\Theme;
use PHPUnit\Framework\TestCase;

/**
 * The six family themes, their tokens and their contrast.
 */
final class ThemeTest extends TestCase {

	/**
	 * The six family themes, in picker order.
	 *
	 * @return void
	 */
	public function test_six_family_themes_in_order() {
		$this->assertSame( array( 'clean', 'minimal', 'striped', 'bold', 'dark', 'soft' ), Theme::ids() );
	}

	/**
	 * Every theme has a label, a dot and a full token set.
	 *
	 * @return void
	 */
	public function test_every_theme_is_complete() {
		$required = array( 'bg', 'surface', 'text', 'muted', 'line', 'row-alt', 'radius', 'space', 'shadow', 'header-bg', 'header-text', 'badge-bg', 'badge-text', 'border-width' );

		foreach ( Theme::ids() as $id ) {
			$theme = Theme::themes()[ $id ];
			$this->assertNotSame( '', (string) $theme['label'], $id . ' label' );
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', (string) $theme['dot'], $id . ' dot' );

			$tokens = Theme::tokens( $id, '#2271b1' );
			foreach ( $required as $key ) {
				$this->assertArrayHasKey( $key, $tokens, $id . ' token ' . $key );
				$this->assertNotSame( '', (string) $tokens[ $key ], $id . ' token ' . $key );
			}
			$this->assertSame( '#2271b1', $tokens['accent'], $id . ' accent' );
		}
	}

	/**
	 * Every theme passes AA with the default accent.
	 *
	 * @return void
	 */
	public function test_every_theme_passes_aa_with_the_default_accent() {
		foreach ( Theme::ids() as $id ) {
			$this->assertSame( '', Theme::warning( $id, Theme::DEFAULT_ACCENT ), $id . ' contrast' );
		}
	}

	/**
	 * A pale accent on white text fails the badge check.
	 *
	 * @return void
	 */
	public function test_pale_accent_produces_a_warning() {
		$this->assertNotSame( '', Theme::warning( 'clean', '#f7f7f7' ) );
	}

	/**
	 * An unknown theme falls back to clean.
	 *
	 * @return void
	 */
	public function test_unknown_theme_falls_back_to_clean() {
		$this->assertSame( 'clean', Theme::resolve( 'nonsense' ) );
		$this->assertSame( 'clean', Theme::resolve( '' ) );
		$this->assertSame( 'dark', Theme::resolve( 'dark' ) );
	}

	/**
	 * Accent tokens are resolved, including text on the accent.
	 *
	 * @return void
	 */
	public function test_accent_tokens_resolve() {
		$bold = Theme::tokens( 'bold', '#0a7c3f' );
		$this->assertSame( '#0a7c3f', $bold['header-bg'] );
		$this->assertSame( '#ffffff', $bold['header-text'] );
	}

	/**
	 * The accent-as-ink token stays readable on the page and on the surface,
	 * even when the accent is a pale yellow.
	 *
	 * @return void
	 */
	public function test_accent_ink_stays_readable_for_every_theme_and_accent() {
		foreach ( Theme::ids() as $id ) {
			foreach ( array( Theme::DEFAULT_ACCENT, '#ffe066' ) as $accent ) {
				$tokens  = Theme::tokens( $id, $accent );
				$page    = 'transparent' === $tokens['bg'] ? '#ffffff' : $tokens['bg'];
				$surface = 'transparent' === $tokens['surface'] ? $page : $tokens['surface'];
				$this->assertArrayHasKey( 'accent-ink', $tokens, $id . ' ' . $accent );
				$this->assertGreaterThanOrEqual( Theme::AA, Theme::contrast( $tokens['accent-ink'], $page ), $id . ' ' . $accent . ' page' );
				$this->assertGreaterThanOrEqual( Theme::AA, Theme::contrast( $tokens['accent-ink'], $surface ), $id . ' ' . $accent . ' surface' );
			}
		}
	}

	/**
	 * The CSS string is a style-attribute body with the custom prefix.
	 *
	 * @return void
	 */
	public function test_css_uses_the_given_prefix() {
		$css = Theme::css( 'dark', '#2271b1', '--cokama-tk' );
		$this->assertStringContainsString( '--cokama-tk-bg:#14181d;', $css );
		$this->assertStringContainsString( '--cokama-tk-accent:#2271b1;', $css );
		$this->assertStringNotContainsString( '--cokama-theme-', $css );
	}

	/**
	 * Contrast follows WCAG: black on white is 21.
	 *
	 * @return void
	 */
	public function test_contrast_maths() {
		$this->assertEqualsWithDelta( 21.0, Theme::contrast( '#000000', '#ffffff' ), 0.01 );
		$this->assertEqualsWithDelta( 1.0, Theme::contrast( '#777777', '#777777' ), 0.01 );
		$this->assertSame( '#ffffff', Theme::readable_on( '#0a3d62' ) );
		$this->assertSame( '#101010', Theme::readable_on( '#f5e6a8' ) );
	}

	/**
	 * Colour normalisation accepts 3 and 6 digit hex, rejects anything else.
	 *
	 * @return void
	 */
	public function test_colour_normalisation() {
		$this->assertSame( '#aabbcc', Theme::colour( '#ABC' ) );
		$this->assertSame( '#aabbcc', Theme::colour( ' #aabbcc ' ) );
		$this->assertSame( '', Theme::colour( 'red' ) );
		$this->assertSame( '', Theme::colour( '' ) );
	}
}
