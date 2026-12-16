<?php
/**
 * Value cleaning.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

use Cokama\Import\Model\CleanedValue;
use Cokama\Import\Support\Filters;
use Cokama\Import\Support\Text;
use Cokama\Import\Support\Url;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Turns messy spreadsheet text into typed values.
 *
 * Every method keeps the original text. Money keeps its currency separately.
 * Percentages are stored as the number before the sign. Dates use Irish/UK
 * order (d/m/Y) unless the date_order option says otherwise. Excel serial
 * dates are accepted. Day names and short forms become ISO day numbers.
 */
final class ValueCleaner {

	/**
	 * Day name map.
	 *
	 * @var array<mixed>
	 */
	const DAYS = array(
		'mon'        => 1,
		'monday'     => 1,
		'mondays'    => 1,
		'tue'        => 2,
		'tues'       => 2,
		'tuesday'    => 2,
		'tuesdays'   => 2,
		'wed'        => 3,
		'weds'       => 3,
		'wednesday'  => 3,
		'wednesdays' => 3,
		'thu'        => 4,
		'thur'       => 4,
		'thurs'      => 4,
		'thursday'   => 4,
		'thursdays'  => 4,
		'fri'        => 5,
		'friday'     => 5,
		'fridays'    => 5,
		'sat'        => 6,
		'saturday'   => 6,
		'saturdays'  => 6,
		'sun'        => 7,
		'sunday'     => 7,
		'sundays'    => 7,
	);

	/**
	 * Currency symbol to code map.
	 *
	 * @var array<string, string>
	 */
	const CURRENCIES = array(
		'€'   => 'EUR',
		'£'   => 'GBP',
		'$'   => 'USD',
		'¥'   => 'JPY',
		'₹'   => 'INR',
		'CHF' => 'CHF',
		'EUR' => 'EUR',
		'GBP' => 'GBP',
		'USD' => 'USD',
		'JPY' => 'JPY',
		'INR' => 'INR',
		'AUD' => 'AUD',
		'CAD' => 'CAD',
		'NZD' => 'NZD',
		'SEK' => 'SEK',
		'NOK' => 'NOK',
		'DKK' => 'DKK',
		'PLN' => 'PLN',
	);

	/**
	 * Date order: dmy or mdy.
	 *
	 * @var string
	 */
	private $date_order;

	/**
	 * Build a cleaner.
	 *
	 * @param string|null $date_order dmy or mdy; null uses the filter default.
	 */
	public function __construct( $date_order = null ) {
		$date_order = null === $date_order ? Filters::value( 'date_order', 'dmy' ) : $date_order;
		$date_order = strtolower( (string) $date_order );

		$this->date_order = in_array( $date_order, array( 'dmy', 'mdy' ), true ) ? $date_order : 'dmy';
	}

	/**
	 * Clean a raw value against a column type.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Column type.
	 * @return CleanedValue
	 */
	public function clean( $value, $type ) {
		$type = ColumnTypes::normalise( $type );
		$text = is_bool( $value ) ? ( $value ? 'TRUE' : 'FALSE' ) : ( null === $value ? '' : (string) $value );

		switch ( $type ) {
			case ColumnTypes::NUMBER:
				return $this->numeric( $value, $text, false );
			case ColumnTypes::MONEY:
				return $this->numeric( $value, $text, true );
			case ColumnTypes::PERCENT:
				return $this->percent( $value, $text );
			case ColumnTypes::DATE:
				$date = $this->parse_date( $value );

				return null === $date ? $this->invalid( $text ) : new CleanedValue( $date, $text );
			case ColumnTypes::TIME:
				$time = $this->parse_time( $value );

				return null === $time ? $this->invalid( $text ) : new CleanedValue( $time, $text );
			case ColumnTypes::DAY_TIME:
				return $this->day_time( $text );
			case ColumnTypes::DURATION:
				$seconds = $this->parse_duration( $text );

				return null === $seconds ? $this->invalid( $text ) : new CleanedValue( $seconds, $text );
			case ColumnTypes::PHONE:
				$phone = $this->parse_phone( $text );

				return null === $phone ? $this->invalid( $text ) : new CleanedValue( $phone, $text );
			case ColumnTypes::EMAIL:
				$email = $this->parse_email( $text );

				return null === $email ? $this->invalid( $text ) : new CleanedValue( $email, $text );
			case ColumnTypes::URL:
				$url = $this->parse_url( $text );

				return null === $url ? $this->invalid( $text ) : new CleanedValue( $url, $text );
			case ColumnTypes::BOOLEAN:
				$bool = $this->parse_boolean( $value );

				return null === $bool ? $this->invalid( $text ) : new CleanedValue( $bool, $text );
			case ColumnTypes::LONG_TEXT:
				return new CleanedValue( Sanitiser::html( $value ), $text );
			case ColumnTypes::TEXT:
			default:
				return new CleanedValue( Sanitiser::text( $value ), $text );
		}
	}

	/**
	 * Invalid result carrying the original text.
	 *
	 * @param string $text Original text.
	 * @return CleanedValue
	 */
	private function invalid( $text ) {
		return new CleanedValue( $text, $text, false );
	}

	/**
	 * Clean a number or money value.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $text  Raw text.
	 * @param bool   $money Whether money formatting is allowed.
	 * @return CleanedValue
	 */
	private function numeric( $value, $text, $money ) {
		$currency = $money ? $this->detect_currency( $text ) : null;

		if ( is_int( $value ) || is_float( $value ) ) {
			return new CleanedValue( self::tidy_number( (float) $value ), $text, true, $currency );
		}

		if ( ! $money && preg_match( '/[%€£$¥₹]|[A-Za-z]{2,}/u', $text ) ) {
			return $this->invalid( $text );
		}

		$number = $this->parse_number( $text );
		if ( null === $number ) {
			return $this->invalid( $text );
		}

		if ( $money && null === $currency ) {
			$currency = $this->detect_currency( $text );
		}

		return new CleanedValue( self::tidy_number( $number ), $text, true, $currency );
	}

	/**
	 * Clean a percentage.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $text  Raw text.
	 * @return CleanedValue
	 */
	private function percent( $value, $text ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return new CleanedValue( self::tidy_number( (float) $value ), $text, true, null, array( 'unit' => 'percent' ) );
		}

		$number = $this->parse_number( str_replace( '%', '', $text ) );
		if ( null === $number ) {
			return $this->invalid( $text );
		}

		return new CleanedValue( self::tidy_number( $number ), $text, true, null, array( 'unit' => 'percent' ) );
	}

	/**
	 * Detect a currency code in text.
	 *
	 * @param string $text Text.
	 * @return string|null
	 */
	public function detect_currency( $text ) {
		foreach ( self::CURRENCIES as $needle => $code ) {
			if ( preg_match( '/' . preg_quote( (string) $needle, '/' ) . '/iu', $text ) ) {
				return $code;
			}
		}

		return null;
	}

	/**
	 * Parse a decimal using Irish/European conventions.
	 *
	 * Handles 1,200.50, 1.200,50, (1,200), -€5 and plain numbers.
	 *
	 * @param string $text Text.
	 * @return float|null
	 */
	public function parse_number( $text ) {
		$text = Text::normalise( $text );
		$text = str_replace( array( ' ', "\u{00A0}", '_' ), '', $text );

		$negative = false;
		if ( preg_match( '/^\((.*)\)$/u', $text, $matches ) ) {
			$negative = true;
			$text     = $matches[1];
		}

		// Remove currency symbols and codes.
		foreach ( array_keys( self::CURRENCIES ) as $needle ) {
			$text = preg_replace( '/' . preg_quote( (string) $needle, '/' ) . '/u', '', $text );
		}
		$text = preg_replace( '/[^\d,.\-+]/', '', (string) $text );
		$text = (string) $text;

		if ( '' === $text || ! preg_match( '/\d/', $text ) ) {
			return null;
		}

		if ( '-' === substr( $text, 0, 1 ) ) {
			$negative = true;
			$text     = substr( $text, 1 );
		}
		$text = str_replace( array( '+', '-' ), '', $text );

		$last_comma = strrpos( $text, ',' );
		$last_dot   = strrpos( $text, '.' );
		$integer    = preg_replace( '/[.,].*$/', '', $text );

		if ( false !== $last_comma && false !== $last_dot ) {
			if ( $last_comma > $last_dot ) {
				$text = str_replace( '.', '', $text );
				$text = str_replace( ',', '.', $text );
			} else {
				$text = str_replace( ',', '', $text );
			}
		} elseif ( false !== $last_comma ) {
			$text = $this->resolve_single_separator( $text, ',', $integer );
		} elseif ( false !== $last_dot ) {
			$text = $this->resolve_single_separator( $text, '.', $integer );
		}

		if ( ! is_numeric( $text ) ) {
			return null;
		}

		$number = (float) $text;

		return $negative ? -$number : $number;
	}

	/**
	 * Decide whether a single separator is decimal or thousands.
	 *
	 * @param string $text    Number text.
	 * @param string $separator Separator.
	 * @param string $integer Integer part before the separator.
	 * @return string
	 */
	private function resolve_single_separator( $text, $separator, $integer ) {
		$parts = explode( $separator, $text );
		if ( count( $parts ) > 2 ) {
			return str_replace( $separator, '', $text );
		}

		$decimals = strlen( $parts[1] );
		$integer  = ltrim( $integer, '0' );

		// 1.200 and 1,200 are thousands (Irish/European default); 0.125 is
		// not, and neither is 12.5.
		if ( 3 === $decimals && '' !== $integer && strlen( $integer ) <= 3 ) {
			return str_replace( $separator, '', $text );
		}

		return ',' === $separator ? str_replace( ',', '.', $text ) : $text;
	}

	/**
	 * Round a float to an int when it is a whole number.
	 *
	 * @param float $number Number.
	 * @return int|float
	 */
	public static function tidy_number( $number ) {
		$number = (float) $number;
		if ( abs( $number - round( $number ) ) < 0.0000001 && abs( $number ) < 9007199254740992 ) {
			return (int) round( $number );
		}

		return round( $number, 10 );
	}

	/**
	 * Parse a date into Y-m-d.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	public function parse_date( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $this->excel_date( (float) $value );
		}

		$text = trim( Text::normalise( $value ) );
		if ( '' === $text ) {
			return null;
		}

		if ( preg_match( '/^\d+(\.\d+)?$/', $text ) && strpos( $text, '/' ) === false && strpos( $text, '-' ) === false ) {
			return $this->excel_date( (float) $text );
		}

		$text = preg_replace( '/(\d)(st|nd|rd|th)\b/i', '$1', $text );
		$text = preg_replace( '/\s+/', ' ', (string) $text );

		$numeric = array( 'j/n/Y', 'j-n-Y', 'j.n.Y' );
		if ( 'mdy' === $this->date_order ) {
			$numeric = array( 'n/j/Y', 'n-j-Y', 'n.j.Y' );
		}
		$numeric[] = 'Y-m-d';
		$numeric[] = 'Y/m/d';
		$numeric[] = 'j/n/y';
		$numeric[] = 'j-n-y';
		$numeric[] = 'n/j/Y';
		$numeric[] = 'n-j-Y';
		$numeric[] = 'n/j/y';

		foreach ( $numeric as $format ) {
			$date = $this->create_date( $format, $text );
			if ( null !== $date ) {
				return $date;
			}
		}

		foreach ( array( 'j M Y', 'j F Y', 'j M y', 'j F y', 'M j, Y', 'F j, Y', 'M j Y', 'F j Y', 'M j, y', 'F j, y' ) as $format ) {
			$date = $this->create_date( $format, $text );
			if ( null !== $date ) {
				return $date;
			}
		}

		return null;
	}

	/**
	 * Create a date strictly, rejecting impossible dates.
	 *
	 * @param string $format DateTime format.
	 * @param string $text   Text.
	 * @return string|null
	 */
	private function create_date( $format, $text ) {
		$date = \DateTime::createFromFormat( '!' . $format, $text );
		if ( false === $date ) {
			return null;
		}

		$errors = \DateTime::getLastErrors();
		if ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) {
			return null;
		}

		return $date->format( 'Y-m-d' );
	}

	/**
	 * Convert an Excel serial date to Y-m-d.
	 *
	 * @param float $serial Serial.
	 * @return string|null
	 */
	private function excel_date( $serial ) {
		if ( $serial <= 0 || $serial >= 2958466 ) {
			return null;
		}

		if ( ! class_exists( '\\PhpOffice\\PhpSpreadsheet\\Shared\\Date' ) ) {
			return null;
		}

		try {
			$date = ExcelDate::excelToDateTimeObject( $serial );
		} catch ( \Exception $exception ) {
			return null;
		}

		return $date->format( 'Y-m-d' );
	}

	/**
	 * Parse a clock time into H:i.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	public function parse_time( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $this->excel_time( (float) $value );
		}

		$text = strtolower( trim( Text::normalise( $value ) ) );
		$text = str_replace( array( ' ', "\u{00A0}" ), '', $text );

		if ( '' === $text ) {
			return null;
		}

		if ( preg_match( '/^(\d{1,2})[.:](\d{2})(?::(\d{2}))?(am|pm)?$/', $text, $matches ) ) {
			$hour   = (int) $matches[1];
			$minute = (int) $matches[2];
			$suffix = isset( $matches[4] ) ? $matches[4] : '';
		} elseif ( preg_match( '/^(\d{1,2})(am|pm)$/', $text, $matches ) ) {
			$hour   = (int) $matches[1];
			$minute = 0;
			$suffix = $matches[2];
		} elseif ( preg_match( '/^(\d{1,2})$/', $text, $matches ) ) {
			$hour   = (int) $matches[1];
			$minute = 0;
			$suffix = '';
		} else {
			return null;
		}

		if ( 'am' === $suffix || 'pm' === $suffix ) {
			if ( $hour < 1 || $hour > 12 ) {
				return null;
			}
			$hour = 12 === $hour ? 0 : $hour;
			if ( 'pm' === $suffix ) {
				$hour += 12;
			}
		}

		if ( $hour > 23 || $minute > 59 ) {
			return null;
		}

		return sprintf( '%02d:%02d', $hour, $minute );
	}

	/**
	 * Convert an Excel time fraction to H:i.
	 *
	 * @param float $serial Fraction of a day, or a full serial with a time part.
	 * @return string|null
	 */
	private function excel_time( $serial ) {
		if ( $serial < 0 || $serial >= 2958466 ) {
			return null;
		}

		$fraction = $serial >= 1 ? $serial - floor( $serial ) : $serial;
		$minutes  = (int) round( $fraction * 1440 );
		if ( 1440 === $minutes ) {
			$minutes = 0;
		}

		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Parse day names into ISO day numbers.
	 *
	 * @param string $text Text.
	 * @return array<int, int> Sorted unique ISO day numbers (1 = Monday).
	 */
	public function parse_days( $text ) {
		$text = strtolower( Text::normalise( $text ) );
		if ( '' === $text ) {
			return array();
		}

		$text = preg_replace( '/\b(every|each|all)\b/', ' ', (string) $text );
		$text = str_replace( array( '&', ' and ', '/', ' to ', '–', '—' ), ',', (string) $text );
		$text = str_replace( ' ', ',', trim( (string) $text, " ,\t" ) );

		$days = array();
		foreach ( explode( ',', $text ) as $token ) {
			$token = trim( $token, ' .,;:' );
			if ( '' === $token ) {
				continue;
			}

			if ( 'weekdays' === $token || 'weekday' === $token ) {
				$days = array_merge( $days, array( 1, 2, 3, 4, 5 ) );
				continue;
			}
			if ( 'weekends' === $token || 'weekend' === $token ) {
				$days = array_merge( $days, array( 6, 7 ) );
				continue;
			}

			if ( preg_match( '/^([a-z.]+)-([a-z.]+)$/', $token, $matches ) ) {
				$from = $this->day_number( $matches[1] );
				$to   = $this->day_number( $matches[2] );
				if ( null !== $from && null !== $to ) {
					for ( $day = $from; ; $day = 7 === $day ? 1 : $day + 1 ) {
						$days[] = $day;
						if ( $day === $to || count( $days ) > 7 ) {
							break;
						}
					}
					continue;
				}
			}

			$day = $this->day_number( $token );
			if ( null !== $day ) {
				$days[] = $day;
			}
		}

		$days = array_values( array_unique( $days ) );
		sort( $days );

		return $days;
	}

	/**
	 * One day token to its ISO number.
	 *
	 * @param string $token Token.
	 * @return int|null
	 */
	private function day_number( $token ) {
		$token = rtrim( strtolower( trim( $token ) ), '.' );

		return isset( self::DAYS[ $token ] ) ? self::DAYS[ $token ] : null;
	}

	/**
	 * Parse a day and time cell.
	 *
	 * Value is "1 10:00-12:00" (or "1,3 10:00"): ISO days, start and end.
	 *
	 * @param string $text Text.
	 * @return CleanedValue
	 */
	private function day_time( $text ) {
		$remaining = $text;
		$start     = null;
		$end       = null;

		if ( preg_match( '/(\d{1,2}(?:[.:]\d{2})?\s*(?:am|pm)?)\s*(?:-|–|—|to)\s*(\d{1,2}(?:[.:]\d{2})?\s*(?:am|pm)?)/i', $text, $matches ) ) {
			$start     = $this->parse_time( $matches[1] );
			$end       = $this->parse_time( $matches[2] );
			$remaining = str_replace( $matches[0], ' ', $text );
		} elseif ( preg_match( '/(\d{1,2}(?:[.:]\d{2})?\s*(?:am|pm)?)/i', $text, $matches ) ) {
			$start     = $this->parse_time( $matches[1] );
			$remaining = str_replace( $matches[0], ' ', $text );
		}

		$days = $this->parse_days( $remaining );
		if ( null === $start && null === $end && empty( $days ) ) {
			return $this->invalid( $text );
		}

		$value = array();
		if ( ! empty( $days ) ) {
			$value[] = implode( ',', $days );
		}
		if ( null !== $start ) {
			$value[] = null === $end ? $start : $start . '-' . $end;
		}
		if ( null !== $end && null === $start ) {
			$value[] = $end;
		}

		return new CleanedValue(
			implode( ' ', $value ),
			$text,
			true,
			null,
			array(
				'days'  => $days,
				'start' => $start,
				'end'   => $end,
			)
		);
	}

	/**
	 * Parse a duration into seconds.
	 *
	 * @param string $text Text.
	 * @return int|null
	 */
	public function parse_duration( $text ) {
		$text = strtolower( trim( Text::normalise( $text ) ) );
		if ( '' === $text ) {
			return null;
		}

		if ( preg_match( '/^(\d{1,4}):([0-5]\d)(?::([0-5]\d))?$/', $text, $matches ) ) {
			$hours   = (int) $matches[1];
			$minutes = (int) $matches[2];
			$seconds = isset( $matches[3] ) ? (int) $matches[3] : 0;

			return ( $hours * 3600 ) + ( $minutes * 60 ) + $seconds;
		}

		if ( preg_match_all( '/(\d+(?:[.,]\d+)?)\s*(hours?|hrs?|h|minutes?|mins?|m|seconds?|secs?|s)\b/', $text, $matches, PREG_SET_ORDER ) ) {
			$seconds = 0;
			foreach ( $matches as $match ) {
				$amount = (float) str_replace( ',', '.', $match[1] );
				$unit   = $match[2];
				if ( in_array( $unit, array( 'hour', 'hours', 'hr', 'hrs', 'h' ), true ) ) {
					$seconds += (int) round( $amount * 3600 );
				} elseif ( in_array( $unit, array( 'minute', 'minutes', 'min', 'mins', 'm' ), true ) ) {
					$seconds += (int) round( $amount * 60 );
				} else {
					$seconds += (int) round( $amount );
				}
			}

			return $seconds > 0 ? $seconds : null;
		}

		return null;
	}

	/**
	 * Parse a phone number into digits with an optional leading +.
	 *
	 * @param string $text Text.
	 * @return string|null
	 */
	public function parse_phone( $text ) {
		$text   = Text::normalise( $text );
		$plus   = '+' === substr( $text, 0, 1 );
		$digits = preg_replace( '/\D/', '', $text );
		$digits = (string) $digits;

		if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			return null;
		}

		return $plus ? '+' . $digits : $digits;
	}

	/**
	 * Parse an email address.
	 *
	 * @param string $text Text.
	 * @return string|null
	 */
	public function parse_email( $text ) {
		$text = trim( Text::normalise( $text ) );
		if ( '' === $text || strlen( $text ) > 254 ) {
			return null;
		}

		return false !== filter_var( $text, FILTER_VALIDATE_EMAIL ) ? $text : null;
	}

	/**
	 * Parse a web link, http or https only.
	 *
	 * @param string $text Text.
	 * @return string|null
	 */
	public function parse_url( $text ) {
		$text = trim( Text::normalise( $text ) );
		$link = Sanitiser::link( $text );
		if ( null === $link ) {
			return null;
		}

		$parts = Url::parts( $link );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';

		return in_array( $scheme, array( 'http', 'https' ), true ) ? $link : null;
	}

	/**
	 * Parse a yes/no value.
	 *
	 * @param mixed $value Raw value.
	 * @return bool|null
	 */
	public function parse_boolean( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( 1 === $value || 1.0 === $value ) {
			return true;
		}
		if ( 0 === $value || 0.0 === $value ) {
			return false;
		}

		$text = strtolower( trim( Text::normalise( $value ) ) );
		$yes  = array( 'yes', 'y', 'true', 't', 'on', '1' );
		$no   = array( 'no', 'n', 'false', 'f', 'off', '0' );

		if ( in_array( $text, $yes, true ) ) {
			return true;
		}
		if ( in_array( $text, $no, true ) ) {
			return false;
		}

		return null;
	}
}
