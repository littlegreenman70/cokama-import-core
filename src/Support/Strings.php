<?php
/**
 * Runtime text domain helper.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Support;

/**
 * Translates engine strings in the consuming plugin's text domain.
 *
 * A library cannot own a text domain. Each plugin calls set_text_domain()
 * once during boot; until then (and in unit tests) the English string is
 * returned unchanged. Strings are written so `wp i18n make-pot` can find
 * them in vendor-prefixed copies.
 */
final class Strings {

	/**
	 * Text domain supplied by the consuming plugin.
	 *
	 * @var string|null
	 */
	private static $text_domain = null;

	/**
	 * Set the consuming plugin's text domain.
	 *
	 * @param string $text_domain Plugin text domain (plugin slug).
	 * @return void
	 */
	public static function set_text_domain( $text_domain ) {
		self::$text_domain = is_string( $text_domain ) && '' !== $text_domain ? $text_domain : null;
	}

	/**
	 * Translate an English string.
	 *
	 * @param string $text English source string.
	 * @return string
	 */
	public static function get( $text ) {
		if ( null !== self::$text_domain && function_exists( 'translate' ) ) {
			return translate( $text, self::$text_domain );
		}

		return $text;
	}

	/**
	 * Translate and substitute placeholders such as %s or %d.
	 *
	 * @param string $text English source string.
	 * @param mixed  ...$args Values for sprintf().
	 * @return string
	 */
	public static function format( $text, ...$args ) {
		return vsprintf( self::get( $text ), $args );
	}
}
