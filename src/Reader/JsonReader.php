<?php
/**
 * JSON reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Mapping\ColumnTypes;
use Cokama\Import\Mapping\Sanitiser;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Json;
use Cokama\Import\Support\Text;
use Cokama\Import\Support\Strings;

/**
 * Reads a JSON array of objects, or one object holding one.
 *
 * A path option such as data.items selects the array. Object values are
 * flattened one level (price.amount) so a UI can offer each field as a column.
 */
final class JsonReader implements ReaderInterface {

	/**
	 * Read a JSON source.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the JSON cannot be used.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$rows = $this->rows( $this->decode( $this->bytes( $source ), $options ) );

		$columns = array();
		foreach ( $rows as $row ) {
			foreach ( array_keys( $row ) as $key ) {
				if ( ! in_array( $key, $columns, true ) ) {
					$columns[] = $key;
				}
			}
		}

		$type_map = $options->get( 'column_types', array() );
		$type_map = is_array( $type_map ) ? $type_map : array();

		$output_columns = array();
		foreach ( $columns as $index => $key ) {
			$output_columns[] = array(
				'key'    => $key,
				'label'  => $key,
				'type'   => ColumnTypes::normalise( isset( $type_map[ $key ] ) ? $type_map[ $key ] : ( isset( $type_map[ $index ] ) ? $type_map[ $index ] : ColumnTypes::TEXT ) ),
				'width'  => null,
				'hidden' => false,
			);
		}

		$output_rows = array();
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( $columns as $key ) {
				$value   = array_key_exists( $key, $row ) ? $row[ $key ] : null;
				$cells[] = array(
					'v' => $this->scalar_value( $value ),
					'f' => $this->formatted( $value ),
					's' => null,
				);
			}
			$output_rows[] = $cells;
		}

		return new TableData(
			array(
				'schema'      => TableData::SCHEMA,
				'source'      => array(
					'type'        => Source::TYPE_JSON,
					'name'        => $source->name(),
					'sheet'       => null,
					'range'       => null,
					'imported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
				'columns'     => $output_columns,
				'rows'        => $output_rows,
				'header_rows' => 0,
			)
		);
	}

	/**
	 * Field keys found in a source, for a field picker.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the JSON cannot be used.
	 * @return array<mixed>
	 */
	public function fields( Source $source, ReadOptions $options ) {
		$rows = $this->rows( $this->decode( $this->bytes( $source ), $options ) );

		$fields = array();
		foreach ( $rows as $row ) {
			foreach ( array_keys( $row ) as $key ) {
				$fields[ $key ] = true;
			}
		}

		return array_keys( $fields );
	}

	/**
	 * Raw bytes.
	 *
	 * @param Source $source Source.
	 * @throws ImportException When there is no body.
	 * @return string
	 */
	private function bytes( Source $source ) {
		if ( null !== $source->content() ) {
			return $source->content();
		}

		if ( null !== $source->path() && is_readable( $source->path() ) ) {
			return (string) file_get_contents( $source->path() );
		}

		throw new ImportException( Strings::get( 'This JSON source has no content.' ) );
	}

	/**
	 * Decode JSON into an array.
	 *
	 * @param string      $bytes   Bytes.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the JSON is invalid.
	 * @return array<mixed>
	 */
	private function decode( $bytes, ReadOptions $options ) {
		$decoded = json_decode( (string) $bytes, true, 64, JSON_BIGINT_AS_STRING );
		if ( JSON_ERROR_NONE !== json_last_error() && function_exists( 'json_last_error_msg' ) ) {
			throw new ImportException( Strings::format( 'This feed is not valid JSON: %s', json_last_error_msg() ) );
		}

		if ( null === $decoded ) {
			throw new ImportException( Strings::get( 'This feed is empty JSON.' ) );
		}

		$path = $options->json_path();
		if ( null !== $path ) {
			foreach ( explode( '.', $path ) as $segment ) {
				if ( ! is_array( $decoded ) || ! array_key_exists( $segment, $decoded ) ) {
					throw new ImportException( Strings::format( 'The JSON path "%s" was not found in the feed.', $path ) );
				}
				$decoded = $decoded[ $segment ];
			}
		}

		if ( ! is_array( $decoded ) ) {
			throw new ImportException( Strings::get( 'The selected JSON value must be an object or a list.' ) );
		}

		return $decoded;
	}

	/**
	 * Turn decoded JSON into rows.
	 *
	 * @param array<mixed> $decoded Decoded JSON.
	 * @return array<mixed>
	 */
	private function rows( array $decoded ) {
		if ( empty( $decoded ) ) {
			return array();
		}

		if ( $this->is_list( $decoded ) ) {
			if ( $this->is_scalar_list( $decoded ) ) {
				$rows = array();
				foreach ( $decoded as $value ) {
					$rows[] = array( 'value' => $value );
				}

				return $rows;
			}

			$rows = array();
			foreach ( $decoded as $item ) {
				if ( ! is_array( $item ) ) {
					$rows[] = array( 'value' => $item );
					continue;
				}
				$rows[] = $this->flatten( $item );
			}

			return $rows;
		}

		return array( $this->flatten( $decoded ) );
	}

	/**
	 * Flatten one object one level deep.
	 *
	 * @param array<mixed> $item Object.
	 * @return array<mixed>
	 */
	private function flatten( array $item ) {
		$flat = array();
		foreach ( $item as $key => $value ) {
			$key = (string) $key;
			if ( is_array( $value ) && ! $this->is_list( $value ) ) {
				foreach ( $value as $child => $child_value ) {
					$flat[ $key . '.' . $child ] = $child_value;
				}
				continue;
			}
			$flat[ $key ] = $value;
		}

		return $flat;
	}

	/**
	 * Whether an array is a list.
	 *
	 * @param array<mixed> $value Value.
	 * @return bool
	 */
	private function is_list( array $value ) {
		$index = 0;
		foreach ( array_keys( $value ) as $key ) {
			if ( $key !== $index ) {
				return false;
			}
			++$index;
		}

		return true;
	}

	/**
	 * Whether a list contains only scalar values.
	 *
	 * @param array<mixed> $value Value.
	 * @return bool
	 */
	private function is_scalar_list( array $value ) {
		foreach ( $value as $item ) {
			if ( is_array( $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * JSON-safe cell value.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private function scalar_value( $value ) {
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return Sanitiser::text( $value );
		}

		$encoded = Json::encode( $value );

		return false === $encoded ? '' : $encoded;
	}

	/**
	 * Display text for a JSON value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function formatted( $value ) {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'TRUE' : 'FALSE';
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		$encoded = Json::encode( $value );

		return false === $encoded ? '' : $encoded;
	}
}
