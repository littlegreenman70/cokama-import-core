<?php
/**
 * Column types.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

use Cokama\Import\Support\Strings;

/**
 * The closed list of column types a mapped table can use.
 */
final class ColumnTypes {

	/**
	 * Plain text.
	 *
	 * @var string
	 */
	const TEXT = 'text';

	/**
	 * Number.
	 *
	 * @var string
	 */
	const NUMBER = 'number';

	/**
	 * Money amount with an optional currency code.
	 *
	 * @var string
	 */
	const MONEY = 'money';

	/**
	 * Percentage as the number before the sign.
	 *
	 * @var string
	 */
	const PERCENT = 'percent';

	/**
	 * Calendar date stored as Y-m-d.
	 *
	 * @var string
	 */
	const DATE = 'date';

	/**
	 * Clock time stored as H:i.
	 *
	 * @var string
	 */
	const TIME = 'time';

	/**
	 * Day plus time, e.g. Mon 09:30 or Tue 10:00-12:00.
	 *
	 * @var string
	 */
	const DAY_TIME = 'day_time';

	/**
	 * Duration in seconds.
	 *
	 * @var string
	 */
	const DURATION = 'duration';

	/**
	 * Phone number, digits with an optional leading +.
	 *
	 * @var string
	 */
	const PHONE = 'phone';

	/**
	 * Email address.
	 *
	 * @var string
	 */
	const EMAIL = 'email';

	/**
	 * Web link, http or https only.
	 *
	 * @var string
	 */
	const URL = 'url';

	/**
	 * Long text that may contain basic HTML.
	 *
	 * @var string
	 */
	const LONG_TEXT = 'long_text';

	/**
	 * Yes/no value.
	 *
	 * @var string
	 */
	const BOOLEAN = 'boolean';

	/**
	 * Every type, in menu order.
	 *
	 * @return array<mixed>
	 */
	public static function all() {
		return array(
			self::TEXT,
			self::NUMBER,
			self::MONEY,
			self::PERCENT,
			self::DATE,
			self::TIME,
			self::DAY_TIME,
			self::DURATION,
			self::PHONE,
			self::EMAIL,
			self::URL,
			self::LONG_TEXT,
			self::BOOLEAN,
		);
	}

	/**
	 * Normalise a type name.
	 *
	 * @param string $type Type.
	 * @return string A valid type, defaulting to text.
	 */
	public static function normalise( $type ) {
		$type = strtolower( trim( (string) $type ) );
		$type = str_replace( array( '-', ' ' ), '_', $type );

		return in_array( $type, self::all(), true ) ? $type : self::TEXT;
	}

	/**
	 * Human label for a type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function label( $type ) {
		$labels = array(
			self::TEXT      => Strings::get( 'Text' ),
			self::NUMBER    => Strings::get( 'Number' ),
			self::MONEY     => Strings::get( 'Money' ),
			self::PERCENT   => Strings::get( 'Percentage' ),
			self::DATE      => Strings::get( 'Date' ),
			self::TIME      => Strings::get( 'Time' ),
			self::DAY_TIME  => Strings::get( 'Day and time' ),
			self::DURATION  => Strings::get( 'Duration' ),
			self::PHONE     => Strings::get( 'Phone' ),
			self::EMAIL     => Strings::get( 'Email' ),
			self::URL       => Strings::get( 'Link' ),
			self::LONG_TEXT => Strings::get( 'Long text' ),
			self::BOOLEAN   => Strings::get( 'Yes or no' ),
		);

		$type = self::normalise( $type );

		return $labels[ $type ];
	}

	/**
	 * Whether a type is numeric for sorting.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public static function is_numeric( $type ) {
		return in_array( self::normalise( $type ), array( self::NUMBER, self::MONEY, self::PERCENT, self::DURATION ), true );
	}
}
