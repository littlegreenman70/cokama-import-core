<?php
/**
 * Cleaned cell value.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Model;

/**
 * Result of cleaning one raw value against a column type.
 *
 * The original text is always kept so the UI can show exactly what the sheet
 * contained, even when cleaning fails.
 */
final class CleanedValue {

	/**
	 * Cleaned JSON-safe scalar (string, number, bool or null).
	 *
	 * @var mixed
	 */
	private $value;

	/**
	 * Original text as shown in the source.
	 *
	 * @var string
	 */
	private $text;

	/**
	 * Whether the value matched the requested type.
	 *
	 * @var bool
	 */
	private $valid;

	/**
	 * Currency code for money values.
	 *
	 * @var string|null
	 */
	private $currency;

	/**
	 * Structured extras (days for day/time, end time for ranges).
	 *
	 * @var array<mixed>
	 */
	private $extras;

	/**
	 * Build a cleaned value.
	 *
	 * @param mixed        $value    Cleaned value.
	 * @param string       $text     Original text.
	 * @param bool         $valid    Whether cleaning succeeded.
	 * @param string|null  $currency Currency code.
	 * @param array<mixed> $extras   Structured extras.
	 */
	public function __construct( $value, $text, $valid = true, $currency = null, array $extras = array() ) {
		$this->value    = $value;
		$this->text     = (string) $text;
		$this->valid    = (bool) $valid;
		$this->currency = $currency;
		$this->extras   = $extras;
	}

	/**
	 * Cleaned value.
	 *
	 * @return mixed
	 */
	public function value() {
		return $this->value;
	}

	/**
	 * Original text.
	 *
	 * @return string
	 */
	public function text() {
		return $this->text;
	}

	/**
	 * Whether cleaning succeeded.
	 *
	 * @return bool
	 */
	public function is_valid() {
		return $this->valid;
	}

	/**
	 * Currency code.
	 *
	 * @return string|null
	 */
	public function currency() {
		return $this->currency;
	}

	/**
	 * Structured extras.
	 *
	 * @return array<mixed>
	 */
	public function extras() {
		return $this->extras;
	}
}
