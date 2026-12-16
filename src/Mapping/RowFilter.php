<?php
/**
 * Row filtering.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Text;
use Cokama\Import\Support\Strings;

/**
 * Filters rows with AND/OR groups.
 *
 * Shape: array( 'match' => 'and', 'rules' => array( rule, group, ... ) ).
 * A rule is array( 'column' => key, 'operator' => ..., 'value' => ... ).
 * A bare list of rules is treated as one AND group.
 */
final class RowFilter {

	/**
	 * Allowed operators.
	 *
	 * @var array<mixed>
	 */
	const OPERATORS = array(
		'equals',
		'not_equals',
		'one_of',
		'contains',
		'starts_with',
		'greater_than',
		'less_than',
		'between',
		'is_empty',
		'not_empty',
	);

	/**
	 * Filter configuration.
	 *
	 * @var array<mixed>
	 */
	private $config;

	/**
	 * Build a filter.
	 *
	 * @param array<mixed> $config Configuration.
	 * @throws ImportException When the configuration is invalid.
	 */
	public function __construct( array $config = array() ) {
		$this->config = self::normalise_group( $config );
	}

	/**
	 * Build from stored configuration.
	 *
	 * @param array<mixed> $config Configuration.
	 * @return RowFilter
	 */
	public static function from_array( array $config ) {
		return new self( $config );
	}

	/**
	 * Whether the filter lets everything through.
	 *
	 * @return bool
	 */
	public function is_empty() {
		return empty( $this->config['rules'] );
	}

	/**
	 * Apply the filter to a table.
	 *
	 * Header rows are kept as-is; only data rows are tested.
	 *
	 * @param TableData $data Table.
	 * @return TableData
	 */
	public function apply( TableData $data ) {
		if ( $this->is_empty() ) {
			return $data;
		}

		$index = array();
		foreach ( $data->columns() as $position => $column ) {
			$index[ $column['key'] ] = $position;
		}

		$rows   = $data->rows();
		$header = $data->header_rows();
		$kept   = array();

		foreach ( $rows as $position => $row ) {
			if ( $position < $header ) {
				$kept[] = $row;
				continue;
			}
			if ( $this->evaluate( $this->config, $row, $index ) ) {
				$kept[] = $row;
			}
		}

		$copy         = $data->to_array();
		$copy['rows'] = $kept;

		return new TableData( $copy, $data->limits() );
	}

	/**
	 * Whether one row passes.
	 *
	 * @param array<mixed> $row   Row by column position.
	 * @param array<mixed> $index Column key to position.
	 * @return bool
	 */
	public function matches_row( array $row, array $index ) {
		if ( $this->is_empty() ) {
			return true;
		}

		return $this->evaluate( $this->config, $row, $index );
	}

	/**
	 * Evaluate a group.
	 *
	 * @param array<mixed> $group Group.
	 * @param array<mixed> $row   Row.
	 * @param array<mixed> $index Column key to position.
	 * @return bool
	 */
	private function evaluate( array $group, array $row, array $index ) {
		$match = 'or' === $group['match'];

		foreach ( $group['rules'] as $rule ) {
			$result = isset( $rule['rules'] ) ? $this->evaluate( $rule, $row, $index ) : $this->match_rule( $rule, $row, $index );
			if ( $match && $result ) {
				return true;
			}
			if ( ! $match && ! $result ) {
				return false;
			}
		}

		return ! $match;
	}

	/**
	 * Evaluate one rule.
	 *
	 * @param array<mixed> $rule  Rule.
	 * @param array<mixed> $row   Row.
	 * @param array<mixed> $index Column key to position.
	 * @return bool
	 */
	private function match_rule( array $rule, array $row, array $index ) {
		if ( ! isset( $index[ $rule['column'] ] ) ) {
			return false;
		}

		$cell  = isset( $row[ $index[ $rule['column'] ] ] ) ? $row[ $index[ $rule['column'] ] ] : array();
		$value = isset( $cell['v'] ) ? $cell['v'] : null;
		$text  = is_bool( $value ) ? ( $value ? 'TRUE' : 'FALSE' ) : ( null === $value ? '' : (string) $value );

		switch ( $rule['operator'] ) {
			case 'equals':
				return $this->loose_equals( $value, $rule['value'] );
			case 'not_equals':
				return ! $this->loose_equals( $value, $rule['value'] );
			case 'one_of':
				$choices = is_array( $rule['value'] ) ? $rule['value'] : array( $rule['value'] );
				foreach ( $choices as $choice ) {
					if ( $this->loose_equals( $value, $choice ) ) {
						return true;
					}
				}

				return false;
			case 'contains':
				return Text::contains_text( Sanitiser::text( $text ), Sanitiser::text( $rule['value'] ) );
			case 'starts_with':
				$needle = Text::lower( Sanitiser::text( $rule['value'] ) );

				return 0 === strpos( Text::lower( Sanitiser::text( $text ) ), $needle );
			case 'greater_than':
				return $this->compare( $value, $rule['value'] ) > 0;
			case 'less_than':
				return $this->compare( $value, $rule['value'] ) < 0;
			case 'between':
				$range = is_array( $rule['value'] ) ? array_values( $rule['value'] ) : array();
				if ( count( $range ) < 2 ) {
					return false;
				}

				return $this->compare( $value, $range[0] ) >= 0 && $this->compare( $value, $range[1] ) <= 0;
			case 'is_empty':
				return $this->empty_value( $value );
			case 'not_empty':
				return ! $this->empty_value( $value );
			default:
				return false;
		}
	}

	/**
	 * Compare two values, numerically when both look numeric.
	 *
	 * @param mixed $left  Left.
	 * @param mixed $right Right.
	 * @return int
	 */
	private function compare( $left, $right ) {
		$left_number  = $this->numeric_value( $left );
		$right_number = $this->numeric_value( $right );
		if ( null !== $left_number && null !== $right_number ) {
			return $left_number <=> $right_number;
		}

		return strcmp( Text::lower( Text::normalise( $left ) ), Text::lower( Text::normalise( $right ) ) );
	}

	/**
	 * Numeric interpretation of a value, or null.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	private function numeric_value( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}
		if ( is_string( $value ) && '' !== trim( $value ) && is_numeric( trim( $value ) ) ) {
			return (float) trim( $value );
		}

		return null;
	}

	/**
	 * Case-insensitive equality for text, numeric equality for numbers.
	 *
	 * @param mixed $left  Left.
	 * @param mixed $right Right.
	 * @return bool
	 */
	private function loose_equals( $left, $right ) {
		$left_number  = $this->numeric_value( $left );
		$right_number = $this->numeric_value( $right );
		if ( null !== $left_number && null !== $right_number ) {
			return abs( $left_number - $right_number ) < 0.0000001;
		}

		return Text::lower( Text::normalise( $left ) ) === Text::lower( Text::normalise( $right ) );
	}

	/**
	 * Whether a value counts as empty.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function empty_value( $value ) {
		if ( null === $value || false === $value ) {
			return true;
		}

		return '' === trim( (string) $value );
	}

	/**
	 * Validate and normalise a group.
	 *
	 * @param array<mixed> $group Group.
	 * @throws ImportException When a rule is invalid.
	 * @return array<mixed>
	 */
	private static function normalise_group( array $group ) {
		if ( isset( $group['rules'] ) && is_array( $group['rules'] ) ) {
			$match = isset( $group['match'] ) && 'or' === strtolower( (string) $group['match'] ) ? 'or' : 'and';
			$rules = array();
			foreach ( $group['rules'] as $rule ) {
				if ( is_array( $rule ) && isset( $rule['rules'] ) ) {
					$rules[] = self::normalise_group( $rule );
					continue;
				}
				$rules[] = self::normalise_rule( $rule );
			}

			return array(
				'match' => $match,
				'rules' => $rules,
			);
		}

		$rules = array();
		foreach ( $group as $rule ) {
			if ( is_array( $rule ) && isset( $rule['rules'] ) ) {
				$rules[] = self::normalise_group( $rule );
				continue;
			}
			$rules[] = self::normalise_rule( $rule );
		}

		return array(
			'match' => 'and',
			'rules' => $rules,
		);
	}

	/**
	 * Validate one rule.
	 *
	 * @param mixed $rule Rule.
	 * @throws ImportException When the rule is invalid.
	 * @return array<mixed>
	 */
	private static function normalise_rule( $rule ) {
		if ( ! is_array( $rule ) || ! isset( $rule['column'] ) || ! isset( $rule['operator'] ) ) {
			throw new ImportException( Strings::get( 'Every filter rule needs a column and an operator.' ) );
		}

		$operator = strtolower( (string) $rule['operator'] );
		if ( ! in_array( $operator, self::OPERATORS, true ) ) {
			throw new ImportException( Strings::format( 'Unknown filter operator: %s', $operator ) );
		}

		return array(
			'column'   => (string) $rule['column'],
			'operator' => $operator,
			'value'    => array_key_exists( 'value', $rule ) ? $rule['value'] : null,
		);
	}
}
