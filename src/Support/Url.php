<?php
/**
 * URL helpers.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Support;

/**
 * Works with or without WordPress loaded.
 */
final class Url {

	/**
	 * Parse a URL into parts.
	 *
	 * @param string $url URL.
	 * @return array<mixed>|false
	 */
	public static function parts( $url ) {
		if ( function_exists( 'wp_parse_url' ) ) {
			return wp_parse_url( $url );
		}

		return parse_url( $url );
	}
}
