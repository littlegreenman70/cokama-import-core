<?php
/**
 * Value sanitising.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

use Cokama\Import\Support\Text;

/**
 * Sanitises strings before they are stored.
 *
 * Escaping for output stays the renderer's job. This layer only guarantees
 * that stored values contain no control characters, no scripting links and no
 * unexpected HTML.
 */
final class Sanitiser {

	/**
	 * Allowed HTML tags when WordPress's kses is unavailable.
	 *
	 * @var string
	 */
	const HTML_ALLOWLIST = '<a><b><strong><em><i><u><br><p><ul><ol><li><blockquote><code><table><thead><tbody><tr><th><td>';

	/**
	 * Sanitise plain text: no HTML, no control characters.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function text( $value ) {
		return Text::plain( Text::normalise( $value ) );
	}

	/**
	 * Sanitise long text that may contain basic HTML.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function html( $value ) {
		$value = Text::normalise( $value );
		if ( function_exists( 'wp_kses_post' ) ) {
			return trim( (string) wp_kses_post( $value ) );
		}

		return trim( strip_tags( $value, self::HTML_ALLOWLIST ) );
	}

	/**
	 * Return a link only when its scheme is safe.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	public static function link( $value ) {
		$value = trim( Text::normalise( $value ) );
		if ( '' === $value || preg_match( '/[\x00-\x20]/', $value ) ) {
			return null;
		}

		if ( ! preg_match( '#^([a-z][a-z0-9+.-]*):#i', $value, $matches ) ) {
			return null;
		}

		$scheme = strtolower( $matches[1] );
		if ( ! in_array( $scheme, array( 'http', 'https', 'mailto', 'tel' ), true ) ) {
			return null;
		}

		return $value;
	}
}
