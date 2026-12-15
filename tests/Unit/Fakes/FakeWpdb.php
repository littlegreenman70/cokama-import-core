<?php
/**
 * Fake wpdb for MySqlReader tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit\Fakes;

/**
 * Minimal wpdb double recording SQL.
 */
final class FakeWpdb {

	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Last error.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * SQL sent to query().
	 *
	 * @var array<int,string>
	 */
	public $queries = array();

	/**
	 * SQL sent to get_results().
	 *
	 * @var array<int,string>
	 */
	public $selects = array();

	/**
	 * Tables returned by SHOW TABLES.
	 *
	 * @var array<int,string>
	 */
	public $tables = array( 'wp_posts', 'wp_options', 'custom_orders' );

	/**
	 * Columns by table.
	 *
	 * @var array<string,array<int,string>>
	 */
	public $columns = array(
		'wp_posts'      => array( 'ID', 'post_title', 'post_status' ),
		'wp_options'    => array( 'option_id', 'option_name', 'option_value' ),
		'custom_orders' => array( 'id', 'customer', 'total' ),
	);

	/**
	 * Rows returned by SELECT queries.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $result_rows = array();

	/**
	 * Server version string.
	 *
	 * @var string
	 */
	public $version = '8.0.36';

	/**
	 * Next get_results call returns an error.
	 *
	 * @var bool
	 */
	public $fail_next = false;

	/**
	 * SQL extracted from the last server-side PREPARE.
	 *
	 * @var string
	 */
	public $prepared_sql = '';

	/**
	 * Record query() call.
	 *
	 * @param string $sql SQL.
	 * @return int|bool
	 */
	public function query( $sql ) {
		$sql             = (string) $sql;
		$this->queries[] = $sql;
		if ( preg_match( '/^PREPARE cokama_import_read FROM (.*)$/s', $sql, $m ) ) {
			$this->prepared_sql = trim( $m[1], "'" );
		}

		return 1;
	}


	/**
	 * Minimal placeholder substitution for tests.
	 *
	 * @param string       $query Template.
	 * @param mixed|array  $args  Arguments.
	 * @return string
	 */
	public function prepare( $query, $args = array() ) {
		if ( ! is_array( $args ) ) {
			$args = array( $args );
		}
		$args = array_values( $args );
		$out  = '';
		$len  = strlen( (string) $query );
		$next = 0;
		for ( $i = 0; $i < $len; $i++ ) {
			$char = $query[ $i ];
			if ( '%' !== $char ) {
				$out .= $char;
				continue;
			}
			$type = $i + 1 < $len ? $query[ $i + 1 ] : '';
			if ( '%' === $type ) {
				$out .= '%';
				++$i;
				continue;
			}
			if ( 'i' === $type || 'd' === $type || 's' === $type ) {
				$value = isset( $args[ $next ] ) ? $args[ $next ] : '';
				++$next;
				if ( 'i' === $type ) {
					$out .= '`' . str_replace( '`', '``', (string) $value ) . '`';
				} elseif ( 'd' === $type ) {
					$out .= (string) (int) $value;
				} else {
					$out .= (string) $value;
				}
				++$i;
				continue;
			}
			$out .= $char;
		}

		return $out;
	}

	/**
	 * Return version.
	 *
	 * @param string $sql SQL.
	 * @return string
	 */
	public function get_var( $sql ) {
		if ( false !== stripos( (string) $sql, 'VERSION()' ) ) {
			return $this->version;
		}

		return null;
	}

	/**
	 * Return tables.
	 *
	 * @param string $sql SQL.
	 * @return array<int,string>
	 */
	public function get_col( $sql ) {
		if ( false !== stripos( (string) $sql, 'SHOW TABLES' ) ) {
			return $this->tables;
		}

		return array();
	}

	/**
	 * Return columns or configured rows.
	 *
	 * @param string $sql    SQL.
	 * @param string $output Output type.
	 * @return array<int,mixed>
	 */
	public function get_results( $sql, $output = 'OBJECT' ) {
		$this->selects[] = (string) $sql;
		if ( 'EXECUTE cokama_import_read' === trim( (string) $sql ) ) {
			if ( $this->fail_next ) {
				$this->fail_next = false;
				$this->last_error = 'Unknown table';
				return array();
			}
			$this->last_error = '';

			return $this->result_rows;
		}
		if ( $this->fail_next ) {
			$this->fail_next = false;
			$this->last_error = 'Unknown table';
			return array();
		}
		$this->last_error = '';
		if ( preg_match( '/^SHOW COLUMNS FROM `([^`]+)`$/i', trim( (string) $sql ), $m ) ) {
			$columns = isset( $this->columns[ $m[1] ] ) ? $this->columns[ $m[1] ] : array();
			$rows    = array();
			foreach ( $columns as $column ) {
				$rows[] = array( 'Field' => $column );
			}
			return $rows;
		}

		return $this->result_rows;
	}
}
