<?php
/**
 * Column type guessing.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Text;

/**
 * Suggests a column type from the first non-empty values.
 *
 * The guess is a suggestion for the mapping screen, never a silent decision.
 * Confidence is the share of sampled values that cleaned as the chosen type;
 * plain text reports 0 because no typed rule matched.
 */
final class TypeGuesser {

	/**
	 * How many values to sample.
	 *
	 * @var int
	 */
	const SAMPLE = 50;

	/**
	 * Cleaner used to test candidates.
	 *
	 * @var ValueCleaner
	 */
	private $cleaner;

	/**
	 * Build a guesser.
	 *
	 * @param ValueCleaner|null $cleaner Cleaner.
	 */
	public function __construct( ?ValueCleaner $cleaner = null ) {
		$this->cleaner = null !== $cleaner ? $cleaner : new ValueCleaner();
	}

	/**
	 * Guess a column's type.
	 *
	 * @param array<mixed> $values Raw values.
	 * @return array{type:string,confidence:float}
	 */
	public function guess( array $values ) {
		$sample = array();
		foreach ( $values as $value ) {
			if ( is_bool( $value ) || ( is_string( $value ) && '' === trim( Text::normalise( $value ) ) ) || null === $value ) {
				continue;
			}
			$sample[] = $value;
			if ( count( $sample ) >= self::SAMPLE ) {
				break;
			}
		}

		if ( empty( $sample ) ) {
			return array(
				'type'       => ColumnTypes::TEXT,
				'confidence' => 0.0,
			);
		}

		$order = array(
			ColumnTypes::EMAIL,
			ColumnTypes::URL,
			ColumnTypes::PERCENT,
			ColumnTypes::MONEY,
			ColumnTypes::DATE,
			ColumnTypes::TIME,
			ColumnTypes::DAY_TIME,
			ColumnTypes::DURATION,
			ColumnTypes::PHONE,
			ColumnTypes::NUMBER,
			ColumnTypes::BOOLEAN,
		);

		foreach ( $order as $type ) {
			if ( ! $this->plausible( $type, $sample ) ) {
				continue;
			}

			$matched = 0;
			foreach ( $sample as $value ) {
				if ( $this->cleaner->clean( $value, $type )->is_valid() ) {
					++$matched;
				}
			}

			$confidence = $matched / count( $sample );
			if ( $confidence >= 0.8 ) {
				return array(
					'type'       => $type,
					'confidence' => round( $confidence, 2 ),
				);
			}
		}

		return array(
			'type'       => ColumnTypes::TEXT,
			'confidence' => 0.0,
		);
	}

	/**
	 * Guess every column of a table from its data rows.
	 *
	 * @param TableData $data Table.
	 * @return array<mixed> Column key to guess.
	 */
	public function guess_table( TableData $data ) {
		$guesses = array();
		foreach ( $data->columns() as $index => $column ) {
			$values = array();
			foreach ( $data->data_rows() as $row ) {
				if ( isset( $row[ $index ] ) ) {
					$values[] = $row[ $index ]['v'];
				}
				if ( count( $values ) >= self::SAMPLE ) {
					break;
				}
			}
			$guesses[ $column['key'] ] = $this->guess( $values );
		}

		return $guesses;
	}

	/**
	 * Whether a sample could plausibly be a typed column.
	 *
	 * Cheap shape checks stop numbers being guessed as dates and so on.
	 *
	 * @param string       $type   Type.
	 * @param array<mixed> $sample Values.
	 * @return bool
	 */
	private function plausible( $type, array $sample ) {
		$has = function ( $pattern ) use ( $sample ) {
			foreach ( $sample as $value ) {
				if ( is_string( $value ) && preg_match( $pattern, $value ) ) {
					return true;
				}
			}

			return false;
		};

		switch ( $type ) {
			case ColumnTypes::EMAIL:
				return $has( '/@/u' );
			case ColumnTypes::URL:
				return $has( '#^[a-z][a-z0-9+.-]*://#iu' );
			case ColumnTypes::PERCENT:
				return $has( '/%/u' );
			case ColumnTypes::MONEY:
				return $has( '/[€£$¥₹]|\b(?:EUR|GBP|USD|CHF|JPY|INR)\b/iu' );
			case ColumnTypes::DATE:
				return $has( '/[\/-]/u' ) || $has( '/[A-Za-z]{3}/u' );
			case ColumnTypes::TIME:
				return $has( '/[:.]/u' ) || $has( '/(?:am|pm)\b/iu' );
			case ColumnTypes::DAY_TIME:
				return $has( '/[A-Za-z]/u' );
			case ColumnTypes::DURATION:
				return $has( '/\b(?:h|hr|hrs|hour|hours|m|min|mins|minute|minutes|s|sec|secs|second|seconds)\b/iu' ) || $has( '/^\d{1,4}:[0-5]\d/' );
			case ColumnTypes::PHONE:
				foreach ( $sample as $value ) {
					if ( is_string( $value ) && preg_match( '/^\+/', $value ) ) {
						return true;
					}
					if ( is_string( $value ) && preg_match( '/[ ()-]/', $value ) && preg_match( '/^\d[\d ()-]+$/', $value ) ) {
						return true;
					}
				}

				return false;
			case ColumnTypes::BOOLEAN:
			case ColumnTypes::NUMBER:
			default:
				return true;
		}
	}
}
