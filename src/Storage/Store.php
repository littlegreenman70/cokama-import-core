<?php
/**
 * Plugin-scoped storage names.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Storage;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Strings;

/**
 * Namespaces every option and table with the plugin's prefix.
 *
 * Each plugin passes its own prefix (for example cokama_st_) so two products
 * never read each other's cache. Options are never autoloaded.
 */
final class Store {

	/**
	 * Prefix for options, tables and transients.
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Build a store.
	 *
	 * @param string $prefix Plugin prefix.
	 * @throws ImportException When the prefix is unusable.
	 */
	public function __construct( $prefix ) {
		$prefix = strtolower( (string) $prefix );
		if ( '' === $prefix || strlen( $prefix ) > 40 || ! preg_match( '/^[a-z0-9_]+$/', $prefix ) ) {
			throw new ImportException( Strings::get( 'Storage prefixes may only contain lowercase letters, numbers and underscores (up to 40 characters).' ) );
		}

		$this->prefix = $prefix;
	}

	/**
	 * Prefix.
	 *
	 * @return string
	 */
	public function prefix() {
		return $this->prefix;
	}

	/**
	 * Option name for a suffix.
	 *
	 * @param string $suffix Suffix.
	 * @return string
	 */
	public function option_name( $suffix ) {
		return $this->prefix . $suffix;
	}

	/**
	 * Read an option.
	 *
	 * @param string $suffix  Suffix.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	public function get_option( $suffix, $fallback = null ) {
		return get_option( $this->option_name( $suffix ), $fallback );
	}

	/**
	 * Write an option without autoload.
	 *
	 * @param string $suffix Suffix.
	 * @param mixed  $value  Value.
	 * @return bool
	 */
	public function update_option( $suffix, $value ) {
		return (bool) update_option( $this->option_name( $suffix ), $value, false );
	}

	/**
	 * Delete an option.
	 *
	 * @param string $suffix Suffix.
	 * @return bool
	 */
	public function delete_option( $suffix ) {
		return (bool) delete_option( $this->option_name( $suffix ) );
	}

	/**
	 * Table name for a suffix.
	 *
	 * @param string $suffix Suffix.
	 * @return string
	 */
	public function table( $suffix ) {
		global $wpdb;

		return $wpdb->prefix . $this->prefix . $suffix;
	}

	/**
	 * Delete every option whose key starts with a suffix.
	 *
	 * Used by uninstall routines.
	 *
	 * @param string $suffix Suffix.
	 * @return void
	 */
	public function delete_options_like( $suffix ) {
		global $wpdb;

		$like = $wpdb->esc_like( $this->option_name( $suffix ) ) . '%';
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup; deleted options must not stay in the object cache.
	}
}
