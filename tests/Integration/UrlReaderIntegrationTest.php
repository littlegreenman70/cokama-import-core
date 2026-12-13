<?php
/**
 * URL reader integration tests against a local HTTP server.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Integration;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\UrlReader;
use WP_UnitTestCase;

/**
 * @group integration
 */
final class UrlReaderIntegrationTest extends WP_UnitTestCase {

	/**
	 * Server process.
	 *
	 * @var resource|null
	 */
	private $process;

	/**
	 * Server port.
	 *
	 * @var int
	 */
	private $port = 0;

	/**
	 * Server log path.
	 *
	 * @var string
	 */
	private $log = '';

	protected function tearDown(): void {
		remove_filter( 'http_request_host_is_external', '__return_true' );
		remove_filter( 'cokama_import_allow_private_hosts', '__return_true' );
		remove_filter( 'http_allowed_safe_ports', array( $this, 'allow_port' ) );

		if ( is_resource( $this->process ) ) {
			proc_terminate( $this->process );
			proc_close( $this->process );
		}
		if ( '' !== $this->log && file_exists( $this->log ) ) {
			unlink( $this->log );
		}

		parent::tearDown();
	}

	private function start_server() {
		$fixtures = dirname( __DIR__ ) . '/fixtures';
		$socket   = stream_socket_server( 'tcp://127.0.0.1:0', $errno, $error );
		if ( false === $socket ) {
			$this->fail( 'Could not reserve a port: ' . $error );
		}
		$name       = stream_socket_get_name( $socket, false );
		$this->port = (int) substr( $name, strrpos( $name, ':' ) + 1 );
		fclose( $socket );

		$this->log = sys_get_temp_dir() . '/kic-server-' . uniqid( '', false ) . '.log';
		$descriptor = array(
			0 => array( 'file', '/dev/null', 'r' ),
			1 => array( 'file', $this->log, 'a' ),
			2 => array( 'file', $this->log, 'a' ),
		);
		$this->process = proc_open(
			array( PHP_BINARY, '-S', '127.0.0.1:' . $this->port, '-t', $fixtures ),
			$descriptor,
			$pipes
		);

		for ( $attempt = 0; $attempt < 50; $attempt++ ) {
			$connection = @fsockopen( '127.0.0.1', $this->port, $errno, $error, 0.2 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Probe while the test server boots.
			if ( is_resource( $connection ) ) {
				fclose( $connection );
				return;
			}
			usleep( 100000 );
		}

		$this->fail( 'Local test server did not start.' );
	}

	public function test_csv_is_read_from_a_local_server() {
		$this->start_server();
		add_filter( 'http_request_host_is_external', '__return_true' );
		add_filter( 'cokama_import_allow_private_hosts', '__return_true' );
		add_filter( 'http_allowed_safe_ports', array( $this, 'allow_port' ) );

		$source = new Source(
			array(
				'id'   => 'local',
				'type' => 'url',
				'name' => 'prices.csv',
				'url'  => 'http://127.0.0.1:' . $this->port . '/prices.csv',
			)
		);
		$table = ( new UrlReader() )->read( $source, new ReadOptions( array( 'allow_http' => true ) ) );

		$this->assertSame( 3, $table->row_count() );
	}

	/**
	 * Allow the random local test port through WordPress's safe-port list.
	 *
	 * @param array $ports Allowed ports.
	 * @return array
	 */
	public function allow_port( $ports ) {
		$ports[] = $this->port;

		return $ports;
	}

	public function test_private_address_is_refused_without_the_filter() {
		$this->expectException( ImportException::class );
		( new UrlReader() )->validate_url( 'https://127.0.0.1/feed.csv', new ReadOptions() );
	}
}
