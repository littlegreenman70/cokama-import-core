<?php
/**
 * This site's database reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Strings;

/**
 * Reads tables or read-only SELECT queries from this WordPress site's database.
 *
 * Query mode only accepts one SELECT or WITH ... SELECT with no comments,
 * semicolons, INTO or locking clauses. It runs inside a read-only transaction
 * with a row cap and, where supported, MAX_EXECUTION_TIME. It can be switched
 * off completely with define( 'COKAMA_ST_DISABLE_SQL', true ).
 */
final class MySqlReader implements ReaderInterface {

	const DEFAULT_LIMIT = 5000;
	const MAX_LIMIT     = 5000;
	const EXEC_TIMEOUT  = 10000;

	/**
	 * WordPress database object or fake in tests.
	 *
	 * @var \wpdb|null
	 */
	private $wpdb;

	/**
	 * Build the reader.
	 *
	 * @param \wpdb|null $wpdb Optional wpdb instance (tests).
	 */
	public function __construct( $wpdb = null ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * Whether site SQL is switched off.
	 *
	 * @return bool
	 */
	public static function is_disabled() {
		$disabled = defined( 'COKAMA_ST_DISABLE_SQL' ) && COKAMA_ST_DISABLE_SQL;
		if ( function_exists( 'apply_filters' ) ) {
			$disabled = (bool) apply_filters( 'cokama_import_disable_sql', $disabled );
		}

		return (bool) $disabled;
	}

	/**
	 * Validate a read-only query and return it trimmed.
	 *
	 * @param string $sql SQL.
	 * @throws ImportException When the query is not a safe single SELECT/WITH.
	 * @return string
	 */
	public static function validate_query( $sql ) {
		$sql = trim( (string) $sql );
		if ( '' === $sql ) {
			throw new ImportException( Strings::get( 'Enter a SELECT query.' ) );
		}
		if ( false !== strpos( $sql, "\0" ) ) {
			throw new ImportException( Strings::get( 'The query contains an invalid character.' ) );
		}
		if ( false !== strpos( $sql, ';' ) ) {
			throw new ImportException( Strings::get( 'Semicolons are not allowed in a database query.' ) );
		}
		$masked = self::mask( $sql );
		$masked = trim( $masked );
		if ( ! preg_match( '/^(?:select|with)\b/i', $masked ) ) {
			throw new ImportException( Strings::get( 'Only a single SELECT or WITH ... SELECT query is allowed.' ) );
		}
		if ( preg_match( '/^with\b/i', $masked ) && ! preg_match( '/\bselect\b/i', $masked ) ) {
			throw new ImportException( Strings::get( 'A WITH query must contain a SELECT.' ) );
		}
		$forbidden = array(
			'/\binto\b/i'         => Strings::get( 'INTO is not allowed in a read-only query.' ),
			'/\bfor\s+update\b/i' => Strings::get( 'FOR UPDATE is not allowed in a read-only query.' ),
			'/\bfor\s+share\b/i'  => Strings::get( 'FOR SHARE is not allowed in a read-only query.' ),
			'/\block\b/i'         => Strings::get( 'LOCK is not allowed in a read-only query.' ),
			'/\boutfile\b/i'      => Strings::get( 'OUTFILE is not allowed in a read-only query.' ),
			'/\bdumpfile\b/i'     => Strings::get( 'DUMPFILE is not allowed in a read-only query.' ),
			'/\binsert\b/i'       => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bupdate\b/i'       => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bdelete\b/i'       => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bdrop\b/i'         => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\balter\b/i'        => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bcreate\b/i'       => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\btruncate\b/i'     => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\breplace\b/i'      => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\brename\b/i'       => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bgrant\b/i'        => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\brevoke\b/i'       => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bcall\b/i'         => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bexec\b/i'         => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bexecute\b/i'      => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bhandler\b/i'      => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bdo\b/i'           => Strings::get( 'Only SELECT queries are allowed.' ),
			'/\bload_file\b/i'    => Strings::get( 'LOAD_FILE is not allowed.' ),
			'/\bsleep\b/i'        => Strings::get( 'SLEEP is not allowed.' ),
			'/\bbenchmark\b/i'    => Strings::get( 'BENCHMARK is not allowed.' ),
			'/\bget_lock\b/i'     => Strings::get( 'GET_LOCK is not allowed.' ),
			'/\brelease_lock\b/i' => Strings::get( 'RELEASE_LOCK is not allowed.' ),
			'/\bprepare\b/i'      => Strings::get( 'PREPARE is not allowed.' ),
		);
		foreach ( $forbidden as $pattern => $message ) {
			if ( preg_match( $pattern, $masked ) ) {
				throw new ImportException( $message );
			}
		}

		return $sql;
	}

	/**
	 * Replace the {prefix} placeholder with the site table prefix.
	 *
	 * @param string $sql    SQL.
	 * @param string $prefix Table prefix.
	 * @throws ImportException When the prefix contains unsafe characters.
	 * @return string
	 */
	public static function apply_prefix( $sql, $prefix ) {
		$prefix = (string) $prefix;
		if ( '' !== $prefix && ! preg_match( '/^[A-Za-z0-9_$]+$/', $prefix ) ) {
			throw new ImportException( Strings::get( 'The site database prefix contains unexpected characters.' ) );
		}

		return str_replace( '{prefix}', $prefix, (string) $sql );
	}

	/**
	 * Apply a hard row limit, keeping a smaller existing LIMIT.
	 *
	 * @param string $sql   SQL.
	 * @param int    $limit Row limit (clamped to 5000).
	 * @return string
	 */
	public static function apply_limit( $sql, $limit = self::DEFAULT_LIMIT ) {
		$limit = max( 1, min( self::MAX_LIMIT, (int) $limit ) );
		$sql   = rtrim( trim( (string) $sql ), ';' );
		$pos   = self::top_level_limit_position( $sql );
		if ( null === $pos ) {
			return $sql . ' LIMIT ' . $limit;
		}
		$head = substr( $sql, 0, $pos );
		$tail = substr( $sql, $pos );
		if ( preg_match( '/^limit\s+(\d+)\s*,\s*(\d+)(.*)$/is', $tail, $m ) ) {
			$count = min( (int) $m[2], $limit );

			return $head . 'LIMIT ' . (int) $m[1] . ', ' . $count . $m[3];
		}
		if ( preg_match( '/^limit\s+(\d+)(\s+offset\s+\d+)?(.*)$/is', $tail, $m ) ) {
			$count = min( (int) $m[1], $limit );

			return $head . 'LIMIT ' . $count . $m[2] . $m[3];
		}

		return $sql . ' LIMIT ' . $limit;
	}

	/**
	 * List this site's database tables, including non-WordPress tables.
	 *
	 * @throws ImportException When the database is unavailable.
	 * @return array<int,string>
	 */
	public function tables() {
		$wpdb = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live admin-only table listing, not cacheable.
		$rows = $wpdb->get_col( 'SHOW TABLES' );
		if ( ! is_array( $rows ) ) {
			throw new ImportException( Strings::get( 'The site database tables could not be listed.' ) );
		}

		return array_values( array_map( 'strval', $rows ) );
	}

	/**
	 * List columns for one site table.
	 *
	 * @param string $table Table.
	 * @throws ImportException When the table does not exist.
	 * @return array<int,string>
	 */
	public function columns( $table ) {
		$table = (string) $table;
		$all   = $this->tables();
		if ( ! in_array( $table, $all, true ) ) {
			throw new ImportException( Strings::get( 'That table is not in this site\'s database.' ) );
		}
		$wpdb = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live admin-only schema lookup, not cacheable.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), self::array_a() );
		if ( ! is_array( $rows ) ) {
			throw new ImportException( Strings::get( 'The table columns could not be read.' ) );
		}
		$columns = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['Field'] ) ) {
				$columns[] = (string) $row['Field'];
			}
		}

		return $columns;
	}

	/**
	 * Read a table or query from this site's database.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When disabled, refused or the query fails.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$trusted = (bool) $options->get( 'trusted_internal', false );
		if ( ! $trusted && function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
			throw new ImportException( Strings::get( 'Only site administrators can read the site database.' ) );
		}
		if ( self::is_disabled() ) {
			throw new ImportException( Strings::get( 'Database SQL sources are switched off on this site.' ) );
		}
		$wpdb  = $this->db();
		$mode  = strtolower( (string) $this->setting( $source, $options, 'mode', '' ) );
		$limit = $this->setting( $source, $options, 'row_limit', $this->setting( $source, $options, 'limit', self::DEFAULT_LIMIT ) );
		$limit = max( 1, min( self::MAX_LIMIT, (int) $limit ) );

		if ( '' === $mode ) {
			$mode = '' !== (string) $this->setting( $source, $options, 'query', '' ) ? 'query' : 'table';
		}
		if ( 'query' === $mode ) {
			$query  = (string) $this->setting( $source, $options, 'query', '' );
			$prefix = (string) $wpdb->prefix;
			$query  = self::apply_prefix( $query, $prefix );
			$query  = self::validate_query( $query );
			$query  = self::apply_limit( $query, $limit );
			$rows   = $this->run_read_only( $query );
			$name   = 'query';

			return $this->table_from_rows( $source, $rows, $options, $name );
		}

		$table = (string) $this->setting( $source, $options, 'table', '' );
		if ( '' === $table ) {
			throw new ImportException( Strings::get( 'Choose a table from this site\'s database.' ) );
		}
		$tables = $this->tables();
		if ( ! in_array( $table, $tables, true ) ) {
			throw new ImportException( Strings::get( 'That table is not in this site\'s database.' ) );
		}
		$available = $this->columns( $table );
		$chosen    = $this->setting( $source, $options, 'columns', array() );
		if ( is_string( $chosen ) ) {
			$chosen = array_filter(
				array_map( 'trim', explode( ',', $chosen ) ),
				function ( $column ) {
					return '' !== $column;
				}
			);
		}
		$chosen = is_array( $chosen ) ? array_values( array_map( 'strval', $chosen ) ) : array();
		if ( empty( $chosen ) ) {
			$chosen = $available;
		}
		foreach ( $chosen as $column ) {
			if ( ! in_array( $column, $available, true ) ) {
				throw new ImportException( Strings::format( 'The column "%s" is not in that table.', $column ) );
			}
		}
		$list  = implode( ', ', array_map( array( __CLASS__, 'quote_identifier' ), $chosen ) );
		$query = 'SELECT ' . $list . ' FROM ' . self::quote_identifier( $table ) . ' LIMIT ' . $limit;
		$rows  = $this->run_read_only( $query );

		return $this->table_from_rows( $source, $rows, $options, $table, $chosen );
	}

	/**
	 * Run a read query inside START TRANSACTION READ ONLY.
	 *
	 * The validated SQL is sent as a value to a server-side PREPARE so every
	 * dynamic value passed to wpdb goes through $wpdb->prepare(). A read-only
	 * transaction still prevents writes on the server (verified in MySQL).
	 *
	 * @param string $sql Validated single read query.
	 * @throws ImportException When the query fails.
	 * @return array<int,array<string,mixed>>
	 */
	private function run_read_only( $sql ) {
		$wpdb     = $this->db();
		$prepared = false;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only transaction boundary for admin SQL sources.
		$wpdb->query( 'START TRANSACTION READ ONLY' );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Server version check for MAX_EXECUTION_TIME support.
			$version = (string) $wpdb->get_var( 'SELECT VERSION()' );
			if ( false === stripos( $version, 'mariadb' ) && '' !== $version ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session read timeout for admin SQL sources.
				$wpdb->query( 'SET SESSION MAX_EXECUTION_TIME=10000' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Server-side prepared statement for admin-entered read-only SQL.
			$wpdb->query( $wpdb->prepare( 'PREPARE cokama_import_read FROM %s', $sql ) );
			if ( ! empty( $wpdb->last_error ) ) {
				$error = (string) $wpdb->last_error;
				throw new ImportException( Strings::format( 'The database query failed: %s', $error ) );
			}
			$prepared = true;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Executes the prepared read-only statement; live data is never cached.
			$rows = $wpdb->get_results( 'EXECUTE cokama_import_read', self::array_a() );
			if ( ! empty( $wpdb->last_error ) ) {
				$error = (string) $wpdb->last_error;
				throw new ImportException( Strings::format( 'The database query failed: %s', $error ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the server-side prepared statement.
			$wpdb->query( 'DEALLOCATE PREPARE cokama_import_read' );
			$prepared = false;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Close the read-only transaction on success.
			$wpdb->query( 'COMMIT' );
		} catch ( ImportException $exception ) {
			if ( $prepared ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the server-side prepared statement on failure.
				$wpdb->query( 'DEALLOCATE PREPARE cokama_import_read' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back the read-only transaction on failure.
			$wpdb->query( 'ROLLBACK' );
			throw $exception;
		} catch ( \Exception $exception ) {
			if ( $prepared ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the server-side prepared statement on failure.
				$wpdb->query( 'DEALLOCATE PREPARE cokama_import_read' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back the read-only transaction after an exception.
			$wpdb->query( 'ROLLBACK' );
			throw new ImportException( Strings::get( 'The database query failed.' ) );
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Convert database rows to TableData.
	 *
	 * @param Source            $source  Source.
	 * @param array<int,mixed>  $rows    Rows.
	 * @param ReadOptions       $options Options.
	 * @param string            $name    Source name.
	 * @param array<int,string> $columns Explicit columns.
	 * @return TableData
	 */
	private function table_from_rows( Source $source, array $rows, ReadOptions $options, $name, array $columns = array() ) {
		if ( empty( $rows ) ) {
			return MatrixBuilder::from_matrix(
				$source,
				array(),
				array(
					'type' => Source::TYPE_DATABASE,
					'name' => $name,
				)
			);
		}
		$first = reset( $rows );
		if ( ! is_array( $first ) ) {
			$first = array();
		}
		if ( empty( $columns ) ) {
			$columns = array_map( 'strval', array_keys( $first ) );
		}
		$matrix = array( $columns );
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( $columns as $column ) {
				$value  = is_array( $row ) && array_key_exists( $column, $row ) ? $row[ $column ] : '';
				$line[] = is_scalar( $value ) || null === $value ? $value : '';
			}
			$matrix[] = $line;
		}
		$header_rows = $options->get( 'header_rows' );
		$header_rows = null === $header_rows || (int) $header_rows < 1 ? 1 : (int) $header_rows;

		return MatrixBuilder::from_matrix(
			$source,
			$matrix,
			array(
				'type'         => Source::TYPE_DATABASE,
				'header_rows'  => $header_rows,
				'column_types' => $options->get( 'column_types', array() ),
				'name'         => $name,
			)
		);
	}

	/**
	 * Database object.
	 *
	 * @throws ImportException When WordPress database is unavailable.
	 * @return \wpdb
	 */
	private function db() {
		if ( is_object( $this->wpdb ) ) {
			return $this->wpdb;
		}
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			return $GLOBALS['wpdb'];
		}
		throw new ImportException( Strings::get( 'The site database is not available.' ) );
	}

	/**
	 * Read a setting from options then source options.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @param string      $key     Key.
	 * @param mixed       $fallback Default.
	 * @return mixed
	 */
	private function setting( Source $source, ReadOptions $options, $key, $fallback = null ) {
		$value = $options->get( $key, null );
		if ( null !== $value ) {
			return $value;
		}

		return $source->option( $key, $fallback );
	}

	/**
	 * Quote a validated identifier with backticks.
	 *
	 * @param string $identifier Identifier.
	 * @return string
	 */
	private static function quote_identifier( $identifier ) {
		return '`' . str_replace( '`', '``', (string) $identifier ) . '`';
	}

	/**
	 * ARRAY_A output constant without requiring WordPress.
	 *
	 * @return string
	 */
	private static function array_a() {
		return defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A';
	}

	/**
	 * Replace quoted strings/identifiers with placeholders, and reject comments and semicolons.
	 *
	 * @param string $sql SQL.
	 * @throws ImportException When a comment or semicolon is present.
	 * @return string Masked SQL for keyword checks.
	 */
	private static function mask( $sql ) {
		$out      = '';
		$length   = strlen( $sql );
		$in_quote = '';
		$escaped  = false;
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $sql[ $i ];
			if ( '' !== $in_quote ) {
				if ( $escaped ) {
					$escaped = false;
					continue;
				}
				if ( '\\' === $char && "'" !== $in_quote ) {
					$escaped = true;
					continue;
				}
				if ( "'" === $in_quote && '\\' === $char ) {
					$escaped = true;
					continue;
				}
				if ( $char === $in_quote ) {
					if ( $i + 1 < $length && $sql[ $i + 1 ] === $in_quote ) {
						++$i;
						continue;
					}
					$in_quote = '';
					$out     .= ' ';
				}
				continue;
			}
			if ( "'" === $char || '"' === $char || '`' === $char ) {
				$in_quote = $char;
				continue;
			}
			if ( ';' === $char ) {
				throw new ImportException( Strings::get( 'Semicolons are not allowed in a database query.' ) );
			}
			if ( '#' === $char ) {
				throw new ImportException( Strings::get( 'Comments are not allowed in a database query.' ) );
			}
			if ( '-' === $char && $i + 1 < $length && '-' === $sql[ $i + 1 ] ) {
				throw new ImportException( Strings::get( 'Comments are not allowed in a database query.' ) );
			}
			if ( '/' === $char && $i + 1 < $length && '*' === $sql[ $i + 1 ] ) {
				throw new ImportException( Strings::get( 'Comments are not allowed in a database query.' ) );
			}
			$out .= $char;
		}
		if ( '' !== $in_quote ) {
			throw new ImportException( Strings::get( 'The query has an unclosed quote.' ) );
		}

		return $out;
	}

	/**
	 * Find a top-level LIMIT keyword position.
	 *
	 * @param string $sql SQL.
	 * @return int|null
	 */
	private static function top_level_limit_position( $sql ) {
		$masked = self::mask( $sql );
		$length = strlen( $masked );
		$depth  = 0;
		$pos    = null;
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $masked[ $i ];
			if ( '(' === $char ) {
				++$depth;
				continue;
			}
			if ( ')' === $char ) {
				$depth = max( 0, $depth - 1 );
				continue;
			}
			if ( 0 === $depth && ( 'l' === $char || 'L' === $char ) && 0 === strcasecmp( substr( $masked, $i, 5 ), 'limit' ) ) {
				$before = $i > 0 ? $masked[ $i - 1 ] : ' ';
				$after  = $i + 5 < $length ? $masked[ $i + 5 ] : ' ';
				if ( ! preg_match( '/[A-Za-z0-9_]/', $before ) && ! preg_match( '/[A-Za-z0-9_]/', $after ) ) {
					$pos = $i;
				}
			}
		}

		return $pos;
	}
}
