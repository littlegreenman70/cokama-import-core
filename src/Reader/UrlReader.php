<?php
/**
 * URL reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Filters;
use Cokama\Import\Support\Url;
use Cokama\Import\Version;
use Cokama\Import\Support\Strings;

/**
 * Fetches a CSV, XLSX or JSON file from a URL and hands it to the right reader.
 *
 * Only https is allowed unless a filter opts into http. Loopback, LAN and
 * private addresses are refused before the request is made, and the fetch is
 * capped by time, redirects and size.
 */
final class UrlReader implements ReaderInterface {

	/**
	 * Default timeout in seconds.
	 *
	 * @var int
	 */
	const TIMEOUT = 15;

	/**
	 * Default redirect limit.
	 *
	 * @var int
	 */
	const REDIRECTS = 3;

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface
	 */
	private $client;

	/**
	 * Spreadsheet reader.
	 *
	 * @var SpreadsheetReader
	 */
	private $spreadsheets;

	/**
	 * JSON reader.
	 *
	 * @var JsonReader
	 */
	private $json;

	/**
	 * Build the reader.
	 *
	 * @param HttpClientInterface|null $client       HTTP client.
	 * @param SpreadsheetReader|null   $spreadsheets Spreadsheet reader.
	 * @param JsonReader|null          $json         JSON reader.
	 */
	public function __construct( ?HttpClientInterface $client = null, ?SpreadsheetReader $spreadsheets = null, ?JsonReader $json = null ) {
		$this->client       = null !== $client ? $client : new WpHttpClient();
		$this->spreadsheets = $spreadsheets;
		$this->json         = null !== $json ? $json : new JsonReader();
	}

	/**
	 * Read a URL source.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the URL is unsafe or the body unusable.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$url = (string) $source->url();
		$this->validate_url( $url, $options );

		$max_bytes = $options->get( 'max_bytes' );
		$max_bytes = null === $max_bytes ? (int) Filters::value( 'max_source_bytes', SpreadsheetReader::DEFAULT_MAX_BYTES ) : (int) $max_bytes;

		$timeout   = $options->get( 'timeout' );
		$timeout   = null === $timeout ? (int) Filters::value( 'fetch_timeout', self::TIMEOUT ) : (int) $timeout;
		$redirects = $options->get( 'redirects' );
		$redirects = null === $redirects ? (int) Filters::value( 'fetch_redirects', self::REDIRECTS ) : (int) $redirects;

		$headers = array(
			'Accept'     => 'text/csv, application/json, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel, */*',
			'User-Agent' => 'Cokama-Import/' . Version::VERSION . ' (+https://cokama.com)',
		);
		foreach ( $options->headers() as $name => $value ) {
			if ( is_string( $name ) && is_scalar( $value ) ) {
				$headers[ $name ] = (string) $value;
			}
		}

		$response = $this->client->get(
			$url,
			array(
				'timeout'             => max( 1, $timeout ),
				'redirection'         => max( 0, $redirects ),
				'headers'             => $headers,
				'limit_response_size' => $max_bytes + 1,
			)
		);

		if ( $response['code'] < 200 || $response['code'] > 299 ) {
			throw new ImportException( Strings::format( 'The feed answered with HTTP %d.', (int) $response['code'] ) );
		}

		$body = $response['body'];
		$source->set_bytes( strlen( $body ) );
		if ( strlen( $body ) > $max_bytes ) {
			throw new ImportException( Strings::format( 'The feed is larger than the %s MB import limit.', round( $max_bytes / 1048576, 1 ) ) );
		}
		if ( '' === trim( $body ) ) {
			throw new ImportException( Strings::get( 'The feed returned an empty response.' ) );
		}

		$name = $source->name();
		if ( '' === $name || $name === $source->id() ) {
			$path = Url::parts( $url );
			$path = is_array( $path ) && isset( $path['path'] ) ? $path['path'] : null;
			$name = is_string( $path ) && '' !== $path ? basename( $path ) : $source->id();
		}

		$type    = FileTypeDetector::detect( $body, $name );
		$handoff = new Source(
			array(
				'id'      => $source->id(),
				'type'    => $type,
				'name'    => $name,
				'content' => $body,
				'sheet'   => $source->sheet(),
				'range'   => $source->range(),
				'options' => $source->options(),
			)
		);
		$handoff->set_bytes( strlen( $body ) );

		if ( Source::TYPE_JSON === $type ) {
			return $this->json->read( $handoff, $options );
		}

		return $this->spreadsheet_reader()->read( $handoff, $options );
	}

	/**
	 * Spreadsheet reader, created only when a spreadsheet is actually read.
	 *
	 * Keeps CSV and JSON feeds working in a plugin that does not bundle
	 * PhpSpreadsheet.
	 *
	 * @return SpreadsheetReader
	 */
	private function spreadsheet_reader() {
		if ( null === $this->spreadsheets ) {
			$this->spreadsheets = new SpreadsheetReader();
		}

		return $this->spreadsheets;
	}

	/**
	 * Validate a URL before fetching it.
	 *
	 * @param string      $url     URL.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the URL is unsafe.
	 * @return void
	 */
	public function validate_url( $url, ?ReadOptions $options = null ) {
		if ( '' === $url ) {
			throw new ImportException( Strings::get( 'This source has no URL.' ) );
		}

		$parts = Url::parts( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			throw new ImportException( Strings::get( 'That does not look like a web address.' ) );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			throw new ImportException( Strings::get( 'Web addresses with a username or password are not allowed.' ) );
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			throw new ImportException( Strings::get( 'Only http and https links can be imported.' ) );
		}

		$allow_http = null !== $options && (bool) $options->get( 'allow_http', false );
		if ( ! $allow_http ) {
			$allow_http = (bool) Filters::value( 'allow_http', false );
		}
		if ( 'https' !== $scheme && ! $allow_http ) {
			throw new ImportException( Strings::get( 'Use an https link. Plain http is refused unless the site allows it.' ) );
		}

		$host = strtolower( (string) $parts['host'] );
		$host = trim( $host, '[]' );
		if ( 'localhost' === $host || preg_match( '/\.(local|internal|lan|home|localhost)$/', $host ) ) {
			throw new ImportException( Strings::get( 'Private and local addresses cannot be imported.' ) );
		}

		// Deliberate opt-in for local fixture servers in tests and development.
		if ( (bool) Filters::value( 'allow_private_hosts', false ) ) {
			return;
		}

		$addresses = array();
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$addresses[] = $host;
		} elseif ( function_exists( 'gethostbynamel' ) ) {
			$resolved = gethostbynamel( $host );
			if ( is_array( $resolved ) ) {
				$addresses = $resolved;
			}
		}

		foreach ( $addresses as $address ) {
			if ( false === filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				throw new ImportException( Strings::get( 'Private and local addresses cannot be imported.' ) );
			}
		}
	}
}
