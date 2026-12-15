<?php
/**
 * MySQL reader and SQL guard tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\MySqlReader;
use Cokama\Import\Tests\Unit\Fakes\FakeWpdb;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class MySqlReaderTest extends TestCase {

	/**
	 * Hostile or non-read-only queries that must be refused.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function refused_queries() {
		return array(
			'stacked drop'             => array( 'SELECT 1; DROP TABLE wp_posts' ),
			'trailing semicolon'       => array( 'SELECT * FROM wp_posts;' ),
			'semicolon in string'      => array( "SELECT ';' AS a" ),
			'drop first'               => array( 'DROP TABLE wp_posts' ),
			'delete first'             => array( 'DELETE FROM wp_posts' ),
			'update first'             => array( "UPDATE wp_users SET user_pass = 'x'" ),
			'insert first'             => array( 'INSERT INTO wp_options VALUES (1)' ),
			'replace first'            => array( 'REPLACE INTO wp_options VALUES (1)' ),
			'alter first'              => array( 'ALTER TABLE wp_posts ADD x INT' ),
			'create first'             => array( 'CREATE TABLE hacked (id INT)' ),
			'truncate first'           => array( 'TRUNCATE TABLE wp_posts' ),
			'grant first'              => array( "GRANT ALL ON *.* TO 'x'@'%'" ),
			'revoke first'             => array( 'REVOKE ALL ON *.* FROM x' ),
			'call first'               => array( 'CALL evil()' ),
			'exec first'               => array( 'EXEC sp' ),
			'execute first'            => array( 'EXECUTE stmt' ),
			'set first'                => array( 'SET @a = 1' ),
			'use first'                => array( 'USE mysql' ),
			'show first'               => array( 'SHOW TABLES' ),
			'describe first'           => array( 'DESCRIBE wp_users' ),
			'for update'               => array( 'SELECT * FROM wp_posts FOR UPDATE' ),
			'lock in share mode'       => array( 'SELECT * FROM wp_posts LOCK IN SHARE MODE' ),
			'for share'                => array( 'SELECT * FROM wp_posts FOR SHARE' ),
			'select into outfile'      => array( "SELECT * FROM wp_posts INTO OUTFILE '/tmp/x'" ),
			'select into dumpfile'     => array( "SELECT * FROM wp_posts INTO DUMPFILE '/tmp/x'" ),
			'select into variable'     => array( 'SELECT ID INTO @x FROM wp_posts LIMIT 1' ),
			'load_file'                => array( "SELECT LOAD_FILE('/etc/passwd')" ),
			'sleep'                    => array( 'SELECT SLEEP(5)' ),
			'benchmark'                => array( "SELECT BENCHMARK(1000000, MD5('x'))" ),
			'get_lock'                 => array( "SELECT GET_LOCK('x', 10)" ),
			'release_lock'             => array( "SELECT RELEASE_LOCK('x')" ),
			'dash comment'             => array( 'SELECT * FROM wp_posts -- comment' ),
			'hash comment'             => array( 'SELECT * FROM wp_posts # comment' ),
			'block comment'            => array( 'SELECT * FROM wp_posts /* comment */' ),
			'stacked union'            => array( 'SELECT 1 UNION SELECT 2; DROP TABLE wp_posts' ),
			'cte delete'               => array( 'WITH cte AS (DELETE FROM wp_posts) SELECT * FROM cte' ),
			'cte update'               => array( 'WITH cte AS (UPDATE wp_posts SET x=1) SELECT * FROM cte' ),
			'cte insert'               => array( 'WITH cte AS (INSERT INTO wp_posts VALUES (1)) SELECT * FROM cte' ),
			'cte delete outer'         => array( 'WITH cte AS (SELECT 1) DELETE FROM wp_posts' ),
			'prepare'                  => array( "PREPARE stmt FROM 'SELECT 1'" ),
			'handler'                  => array( 'HANDLER wp_posts OPEN' ),
			'load data'                => array( "LOAD DATA INFILE '/tmp/x' INTO TABLE wp_posts" ),
			'rename'                   => array( 'RENAME TABLE a TO b' ),
			'null byte'                => array( "SELECT * FROM wp_posts\0DROP TABLE x" ),
			'comment newline drop'     => array( "SELECT 1 --\nDROP TABLE wp_posts" ),
			'with no select'           => array( 'WITH cte' ),
			'empty'                    => array( '   ' ),
		);
	}

	/**
	 * @dataProvider refused_queries
	 * @param string $sql SQL.
	 */
	public function test_hostile_queries_are_refused( $sql ) {
		$this->expectException( ImportException::class );
		MySqlReader::validate_query( $sql );
	}

	/**
	 * Valid read-only queries.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function allowed_queries() {
		return array(
			'basic select'        => array( 'SELECT * FROM wp_posts' ),
			'placeholder'         => array( 'SELECT ID, post_title FROM {prefix}posts' ),
			'lowercase'           => array( 'select id from wp_options limit 10' ),
			'multi line'          => array( "SELECT ID\nFROM wp_posts\nWHERE post_status = 'publish'" ),
			'cte select'          => array( 'WITH totals AS (SELECT ID, post_title FROM wp_posts) SELECT * FROM totals' ),
			'recursive cte'       => array( 'WITH RECURSIVE nums AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM nums WHERE n < 5) SELECT * FROM nums' ),
			'keyword in string'   => array( "SELECT 'drop table update delete' AS label FROM wp_options" ),
			'keyword in backtick' => array( 'SELECT `into`, `lock` FROM wp_options' ),
			'subquery'            => array( 'SELECT * FROM wp_posts WHERE ID IN (SELECT ID FROM wp_options)' ),
			'join'                => array( 'SELECT p.ID, m.meta_value FROM wp_posts p LEFT JOIN wp_postmeta m ON m.post_id = p.ID' ),
			'aggregate'           => array( 'SELECT post_status, COUNT(*) AS total FROM wp_posts GROUP BY post_status ORDER BY total DESC' ),
		);
	}

	/**
	 * @dataProvider allowed_queries
	 * @param string $sql SQL.
	 */
	public function test_valid_select_and_with_queries_are_accepted( $sql ) {
		$this->assertSame( trim( $sql ), MySqlReader::validate_query( $sql ) );
	}

	public function test_prefix_placeholder_is_replaced() {
		$this->assertSame( 'SELECT * FROM wp_posts', MySqlReader::apply_prefix( 'SELECT * FROM {prefix}posts', 'wp_' ) );
	}

	public function test_unsafe_prefix_is_refused() {
		$this->expectException( ImportException::class );
		MySqlReader::apply_prefix( 'SELECT * FROM {prefix}posts', 'wp_`; DROP' );
	}

	public function test_limit_is_added_when_missing() {
		$this->assertSame( 'SELECT * FROM wp_posts LIMIT 5000', MySqlReader::apply_limit( 'SELECT * FROM wp_posts', 5000 ) );
	}

	public function test_smaller_limit_is_kept() {
		$this->assertSame( 'SELECT * FROM wp_posts LIMIT 10', MySqlReader::apply_limit( 'SELECT * FROM wp_posts LIMIT 10', 5000 ) );
	}

	public function test_larger_limit_is_clamped() {
		$this->assertSame( 'SELECT * FROM wp_posts LIMIT 5000', MySqlReader::apply_limit( 'SELECT * FROM wp_posts LIMIT 999999', 999999 ) );
	}

	public function test_limit_with_offset_is_clamped() {
		$this->assertSame( 'SELECT * FROM wp_posts LIMIT 5000 OFFSET 20', MySqlReader::apply_limit( 'SELECT * FROM wp_posts LIMIT 999999 OFFSET 20', 5000 ) );
		$this->assertSame( 'SELECT * FROM wp_posts LIMIT 5, 5000', MySqlReader::apply_limit( 'SELECT * FROM wp_posts LIMIT 5, 999999', 5000 ) );
	}

	public function test_query_runs_in_a_read_only_transaction_with_limit_and_timeout() {
		$db = new FakeWpdb();
		$db->result_rows = array(
			array( 'ID' => 1, 'post_title' => 'Hello' ),
			array( 'ID' => 2, 'post_title' => 'World' ),
		);
		$source = new Source(
			array(
				'id'      => 'db',
				'type'    => Source::TYPE_DATABASE,
				'name'    => 'posts',
				'options' => array(
					'mode'  => 'query',
					'query' => 'SELECT ID, post_title FROM {prefix}posts',
				),
			)
		);
		$table = ( new MySqlReader( $db ) )->read( $source, new ReadOptions( array( 'row_limit' => 5000 ) ) );
		$this->assertSame( 'START TRANSACTION READ ONLY', $db->queries[0] );
		$this->assertContains( 'SET SESSION MAX_EXECUTION_TIME=10000', $db->queries );
		$this->assertSame( 'SELECT ID, post_title FROM wp_posts LIMIT 5000', $db->prepared_sql );
		$this->assertContains( 'PREPARE cokama_import_read FROM SELECT ID, post_title FROM wp_posts LIMIT 5000', $db->queries );
		$this->assertSame( 'COMMIT', end( $db->queries ) );
		$this->assertSame( 3, $table->row_count() );
		$this->assertSame( 'Hello', $table->rows()[1][1]['v'] );
	}

	public function test_mariadb_skips_max_execution_time() {
		$db = new FakeWpdb();
		$db->version = '10.6.12-MariaDB';
		$source = new Source(
			array(
				'id'      => 'db',
				'type'    => Source::TYPE_DATABASE,
				'options' => array(
					'mode'  => 'query',
					'query' => 'SELECT 1 AS one',
				),
			)
		);
		$table = ( new MySqlReader( $db ) )->read( $source, new ReadOptions() );
		$this->assertNotContains( 'SET SESSION MAX_EXECUTION_TIME=10000', $db->queries );
		$this->assertSame( 'START TRANSACTION READ ONLY', $db->queries[0] );
		$this->assertSame( 0, $table->row_count() );
	}

	public function test_table_mode_lists_all_site_tables_and_reads_chosen_columns() {
		$db = new FakeWpdb();
		$db->result_rows = array(
			array( 'id' => 7, 'total' => '12.50' ),
		);
		$reader = new MySqlReader( $db );
		$this->assertSame( array( 'wp_posts', 'wp_options', 'custom_orders' ), $reader->tables() );
		$source = new Source(
			array(
				'id'      => 'db',
				'type'    => Source::TYPE_DATABASE,
				'name'    => 'orders',
				'options' => array(
					'mode'      => 'table',
					'table'     => 'custom_orders',
					'columns'   => array( 'id', 'total' ),
					'row_limit' => 25,
				),
			)
		);
		$table = $reader->read( $source, new ReadOptions() );
		$this->assertSame( 'SELECT `id`, `total` FROM `custom_orders` LIMIT 25', $db->prepared_sql );
		$this->assertSame( 2, $table->row_count() );
		$this->assertSame( '7', $table->rows()[1][0]['f'] );
	}

	public function test_table_mode_rejects_unknown_table_and_column() {
		$reader = new MySqlReader( new FakeWpdb() );
		$bad_table = new Source(
			array(
				'id'      => 'db',
				'type'    => Source::TYPE_DATABASE,
				'options' => array( 'mode' => 'table', 'table' => 'missing_table' ),
			)
		);
		try {
			$reader->read( $bad_table, new ReadOptions() );
			$this->fail( 'Expected unknown table refusal.' );
		} catch ( ImportException $exception ) {
			$this->assertStringContainsString( 'not in this site', $exception->getMessage() );
		}
		$bad_column = new Source(
			array(
				'id'      => 'db',
				'type'    => Source::TYPE_DATABASE,
				'options' => array( 'mode' => 'table', 'table' => 'wp_posts', 'columns' => array( 'nope' ) ),
			)
		);
		$this->expectException( ImportException::class );
		$reader->read( $bad_column, new ReadOptions() );
	}

	public function test_columns_are_listed_for_a_table() {
		$reader = new MySqlReader( new FakeWpdb() );
		$this->assertSame( array( 'ID', 'post_title', 'post_status' ), $reader->columns( 'wp_posts' ) );
	}

	public function test_failed_query_rolls_back() {
		$db = new FakeWpdb();
		$db->fail_next = true;
		$source = new Source(
			array(
				'id'      => 'db',
				'type'    => Source::TYPE_DATABASE,
				'options' => array( 'mode' => 'query', 'query' => 'SELECT * FROM missing' ),
			)
		);
		try {
			( new MySqlReader( $db ) )->read( $source, new ReadOptions() );
			$this->fail( 'Expected query failure.' );
		} catch ( ImportException $exception ) {
			$this->assertStringContainsString( 'database query failed', strtolower( $exception->getMessage() ) );
			$this->assertContains( 'ROLLBACK', $db->queries );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disable_constant_switches_sql_off() {
		define( 'COKAMA_ST_DISABLE_SQL', true );
		$this->assertTrue( MySqlReader::is_disabled() );
		$source = new Source(
			array(
				'id'      => 'db',
				'type'    => Source::TYPE_DATABASE,
				'options' => array( 'mode' => 'query', 'query' => 'SELECT 1' ),
			)
		);
		$this->expectException( ImportException::class );
		( new MySqlReader( new FakeWpdb() ) )->read( $source, new ReadOptions() );
	}
}
