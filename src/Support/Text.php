<?php
/**
 * Text helpers.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Support;

/**
 * Whitespace and key normalisation shared by readers, cleaners and filters.
 */
final class Text {

	/**
	 * Remove invisible characters and normalise whitespace.
	 *
	 * Handles non-breaking spaces, thin and hair spaces, zero-width spaces,
	 * joins and marks, the byte-order mark, and C0/C1 control characters other
	 * than tab and newline. The original value is kept elsewhere by the caller.
	 *
	 * @param mixed $value Raw cell value.
	 * @return string
	 */
	public static function normalise( $value ) {
		if ( null === $value ) {
			return '';
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		$text = (string) $value;

		$invisible = array(
			"\xC2\xA0"     => ' ',  // Non-breaking space.
			"\xE2\x80\x80" => ' ', // En quad.
			"\xE2\x80\x81" => ' ', // Em quad.
			"\xE2\x80\x82" => ' ', // En space.
			"\xE2\x80\x83" => ' ', // Em space.
			"\xE2\x80\x84" => ' ', // Three-per-em space.
			"\xE2\x80\x85" => ' ', // Four-per-em space.
			"\xE2\x80\x86" => ' ', // Six-per-em space.
			"\xE2\x80\x87" => ' ', // Figure space.
			"\xE2\x80\x88" => ' ', // Punctuation space.
			"\xE2\x80\x89" => ' ', // Thin space.
			"\xE2\x80\x8A" => ' ', // Hair space.
			"\xE2\x80\x8B" => '',  // Zero-width space.
			"\xE2\x80\x8C" => '',  // Zero-width non-joiner.
			"\xE2\x80\x8D" => '',  // Zero-width joiner.
			"\xE2\x80\x8E" => '',  // Left-to-right mark.
			"\xE2\x80\x8F" => '',  // Right-to-left mark.
			"\xEF\xBB\xBF" => '',  // UTF-8 BOM.
		);
		$text      = str_replace( array_keys( $invisible ), array_values( $invisible ), $text );

		// Control characters except tab (09) and newline (0A).
		$text = preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/', '', $text );
		// C1 control block in UTF-8.
		$text = preg_replace( '/\xC2[\x80-\x9F]/', '', (string) $text );

		return trim( (string) $text );
	}

	/**
	 * Collapse runs of whitespace into single spaces.
	 *
	 * @param string $text Input text.
	 * @return string
	 */
	public static function collapse( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	/**
	 * Build a stable ASCII column key from a label.
	 *
	 * @param string $label Human label.
	 * @return string
	 */
	public static function slug( $label ) {
		$label = self::normalise( $label );
		if ( function_exists( 'iconv' ) ) {
			$converted = iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $label );
			if ( false !== $converted ) {
				$label = $converted;
			}
		}
		$label = strtolower( (string) $label );
		$label = preg_replace( '/[^a-z0-9]+/', '_', $label );

		return trim( (string) $label, '_' );
	}

	/**
	 * Lowercase a string using the best available implementation.
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function lower( $text ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( (string) $text, 'UTF-8' );
		}

		return strtolower( (string) $text );
	}

	/**
	 * Case-insensitive substring search that works without mbstring.
	 *
	 * @param string $haystack Text to search.
	 * @param string $needle   Text to find.
	 * @return bool
	 */
	public static function contains_text( $haystack, $needle ) {
		$haystack = self::lower( $haystack );
		$needle   = self::lower( $needle );
		if ( '' === $needle ) {
			return true;
		}

		return false !== strpos( $haystack, $needle );
	}

	/**
	 * Escape text for safe plain-text storage (no HTML).
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function plain( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $text ) ) );
	}
}
