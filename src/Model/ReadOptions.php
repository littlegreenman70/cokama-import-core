<?php
/**
 * Read options.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Model;

/**
 * Per-request reader options.
 *
 * Options are deliberately an array so plugins can add new keys without a new
 * engine release. Unknown keys are ignored by the engine. See
 * docs/table-data-format.md for the documented keys and defaults.
 */
final class ReadOptions {

	/**
	 * Provided options, merged over the documented defaults.
	 *
	 * @var array<mixed>
	 */
	private $options;

	/**
	 * Build options.
	 *
	 * @param array<mixed> $options Option overrides.
	 */
	public function __construct( array $options = array() ) {
		$this->options = $options;
	}

	/**
	 * Documented defaults.
	 *
	 * @return array<mixed>
	 */
	public static function defaults() {
		return array(
			'keep_styles'   => true,
			'header_rows'   => null,
			'max_bytes'     => null,
			'max_cells'     => null,
			'max_columns'   => null,
			'max_styles'    => null,
			'date_order'    => null,
			'csv_delimiter' => null,
			'csv_encoding'  => null,
			'json_path'     => null,
			'allow_http'    => false,
			'timeout'       => null,
			'redirects'     => null,
			'headers'       => array(),
			'headers_first' => false,
			'column_types'  => array(),
		);
	}

	/**
	 * Read one option with a fallback.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		return array_key_exists( $key, $this->options ) ? $this->options[ $key ] : $fallback;
	}

	/**
	 * Copy with overrides.
	 *
	 * @param array<mixed> $options Overrides.
	 * @return ReadOptions
	 */
	public function with( array $options ) {
		return new self( array_merge( $this->options, $options ) );
	}

	/**
	 * Every provided option.
	 *
	 * @return array<mixed>
	 */
	public function to_array() {
		return $this->options;
	}

	/**
	 * Whether styles should be read.
	 *
	 * @return bool
	 */
	public function keep_styles() {
		return (bool) $this->get( 'keep_styles', true );
	}

	/**
	 * Auth headers for remote fetches. Never logged.
	 *
	 * @return array<mixed>
	 */
	public function headers() {
		$headers = $this->get( 'headers', array() );

		return is_array( $headers ) ? $headers : array();
	}

	/**
	 * JSON path, e.g. data.items.
	 *
	 * @return string|null
	 */
	public function json_path() {
		$path = $this->get( 'json_path' );

		return is_string( $path ) && '' !== $path ? $path : null;
	}
}
