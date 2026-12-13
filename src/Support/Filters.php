<?php
/**
 * WordPress filter access without a hard dependency.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Support;

/**
 * Reads filterable defaults.
 *
 * The library is testable outside WordPress, so every call is guarded. Inside
 * WordPress the filters listed in docs/filters.md let a plugin tune limits.
 */
final class Filters {

	/**
	 * Apply a filter when WordPress is loaded, otherwise return the default.
	 *
	 * @param string $name    Filter name without the cokama_import_ prefix.
	 * @param mixed  $fallback Default value.
	 * @return mixed
	 */
	public static function value( $name, $fallback ) {
		if ( function_exists( 'apply_filters' ) ) {
			return apply_filters( 'cokama_import_' . $name, $fallback );
		}

		return $fallback;
	}
}
