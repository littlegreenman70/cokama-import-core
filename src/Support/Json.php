<?php
/**
 * JSON helpers.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Support;

/**
 * Works with or without WordPress loaded.
 */
final class Json {

	/**
	 * Encode a value to JSON.
	 *
	 * @param mixed $value Value.
	 * @param int   $flags json_encode flags.
	 * @return string|false
	 */
	public static function encode( $value, $flags = 0 ) {
		if ( function_exists( 'wp_json_encode' ) ) {
			return wp_json_encode( $value, $flags );
		}

		return json_encode( $value, $flags );
	}
}
