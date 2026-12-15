<?php
/**
 * Shared-link Google Sheets reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Url;
use Cokama\Import\Support\Strings;

/**
 * Reads a Google Sheet from a normal share link.
 *
 * The link is converted to Google's export URL: CSV with a gid for one tab,
 * or XLSX for all tabs (which also lets the UI list the tab names).
 */
final class GoogleSheetsLinkReader implements ReaderInterface {

	const HOST = 'docs.google.com';

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface
	 */
	private $client;

	/**
	 * Spreadsheet reader.
	 *
	 * @var SpreadsheetReader|null
	 */
	private $spreadsheets;

	/**
	 * Build the reader.
	 *
	 * @param HttpClientInterface|null $client       HTTP client.
	 * @param SpreadsheetReader|null   $spreadsheets Spreadsheet reader.
	 */
	public function __construct( ?HttpClientInterface $client = null, ?SpreadsheetReader $spreadsheets = null ) {
		$this->client       = null !== $client ? $client : new WpHttpClient();
		$this->spreadsheets = $spreadsheets;
	}

	/**
	 * Parse a Google Sheets share link.
	 *
	 * @param string $url Link.
	 * @throws ImportException When it is not a Google Sheets link.
	 * @return array<string,mixed> id, gid, url, export_csv, export_xlsx
	 */
	public static function parse_link( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			throw new ImportException( Strings::get( 'Paste the Google Sheet link.' ) );
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		$parts = Url::parts( $url );
		if ( ! is_array( $parts ) ) {
			throw new ImportException( Strings::get( 'That does not look like a Google Sheets link.' ) );
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		if ( 'https' !== $scheme || self::HOST !== $host ) {
			throw new ImportException( Strings::get( 'That is not a docs.google.com Google Sheets link.' ) );
		}
		if ( ! preg_match( '#^/spreadsheets/(?:u/[0-9]+/)?d/([A-Za-z0-9_-]{10,})#', $path, $matches ) ) {
			throw new ImportException( Strings::get( 'That link does not point to a Google Sheet. Copy the address from the browser bar while the sheet is open.' ) );
		}
		$id  = $matches[1];
		$gid = null;
		if ( ! empty( $parts['query'] ) ) {
			$query = array();
			parse_str( (string) $parts['query'], $query );
			if ( isset( $query['gid'] ) && preg_match( '/^[0-9]+$/', (string) $query['gid'] ) ) {
				$gid = (string) $query['gid'];
			}
		}
		if ( null === $gid && ! empty( $parts['fragment'] ) && preg_match( '/(?:^|[&#])gid=([0-9]+)/', (string) $parts['fragment'], $gid_match ) ) {
			$gid = $gid_match[1];
		}

		return array(
			'id'          => $id,
			'gid'         => $gid,
			'url'         => $url,
			'export_csv'  => self::export_url( $id, 'csv', $gid ),
			'export_xlsx' => self::export_url( $id, 'xlsx' ),
		);
	}

	/**
	 * Build a Google export URL.
	 *
	 * @param string      $id     Spreadsheet id.
	 * @param string      $format csv or xlsx.
	 * @param string|null $gid    Optional tab gid for CSV.
	 * @return string
	 */
	public static function export_url( $id, $format = 'csv', $gid = null ) {
		$url = 'https://' . self::HOST . '/spreadsheets/d/' . rawurlencode( (string) $id ) . '/export?format=' . ( 'xlsx' === $format ? 'xlsx' : 'csv' );
		if ( 'csv' === $format && null !== $gid && preg_match( '/^[0-9]+$/', (string) $gid ) ) {
			$url .= '&gid=' . $gid;
		}

		return $url;
	}

	/**
	 * List tab names from the XLSX export.
	 *
	 * @param string                   $url     Share link.
	 * @param HttpClientInterface|null $client Optional client.
	 * @param ReadOptions|null         $options Options.
	 * @throws ImportException When the tabs cannot be listed.
	 * @return array<int,string>
	 */
	public static function tabs( $url, ?HttpClientInterface $client = null, ?ReadOptions $options = null ) {
		$parsed = self::parse_link( $url );
		$client = null !== $client ? $client : new WpHttpClient();
		$reader = new self( $client );
		$body   = $reader->fetch_export( $parsed['export_xlsx'], null !== $options ? $options : new ReadOptions(), $parsed );
		$source = new Source(
			array(
				'id'      => 'google_tabs',
				'type'    => Source::TYPE_XLSX,
				'name'    => 'google-sheet.xlsx',
				'content' => $body,
			)
		);
		$source->set_bytes( strlen( $body ) );

		return ( new SpreadsheetReader() )->sheet_names( $source );
	}

	/**
	 * Read the sheet.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the sheet cannot be read.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$url    = (string) $source->url();
		$parsed = self::parse_link( $url );
		$gid    = $source->option( 'gid', null );
		if ( null === $gid || '' === (string) $gid ) {
			$gid = $parsed['gid'];
		}
		$format = strtolower( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $source->option( 'format', '' ) ) ) );
		$sheet  = (string) $source->sheet();
		if ( 'csv' !== $format && 'xlsx' !== $format ) {
			if ( '' !== $sheet || null === $gid ) {
				$format = 'xlsx';
			} else {
				$format = 'csv';
			}
		}
		if ( '' !== $sheet ) {
			$format = 'xlsx';
		}

		$export = 'xlsx' === $format ? $parsed['export_xlsx'] : self::export_url( $parsed['id'], 'csv', $gid );
		$body   = $this->fetch_export( $export, $options, $parsed );

		$type    = 'xlsx' === $format ? Source::TYPE_XLSX : Source::TYPE_CSV;
		$name    = 'xlsx' === $format ? 'google-sheet.xlsx' : 'google-sheet.csv';
		$handoff = new Source(
			array(
				'id'      => $source->id(),
				'type'    => $type,
				'name'    => $name,
				'content' => $body,
				'sheet'   => '' !== $sheet ? $sheet : null,
				'range'   => $source->range(),
				'options' => $source->options(),
			)
		);
		$handoff->set_bytes( strlen( $body ) );

		return $this->spreadsheet_reader()->read( $handoff, $options );
	}

	/**
	 * Fetch one export URL.
	 *
	 * @param string              $url    Export URL.
	 * @param ReadOptions         $options Options.
	 * @param array<string,mixed> $parsed Parsed link.
	 * @throws ImportException When it fails or needs sharing.
	 * @return string
	 */
	private function fetch_export( $url, ReadOptions $options, array $parsed ) {
		( new UrlReader( $this->client ) )->validate_url( $url, $options );
		$max_bytes = $options->get( 'max_bytes' );
		$max_bytes = null === $max_bytes ? SpreadsheetReader::DEFAULT_MAX_BYTES : (int) $max_bytes;
		$timeout   = $options->get( 'timeout' );
		$timeout   = null === $timeout ? UrlReader::TIMEOUT : (int) $timeout;
		$response  = $this->client->get(
			$url,
			array(
				'timeout'             => max( 1, $timeout ),
				'redirection'         => 3,
				'limit_response_size' => $max_bytes + 1,
				'headers'             => array(
					'Accept' => 'text/csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, */*',
				),
			)
		);
		$code      = (int) $response['code'];
		$body      = (string) $response['body'];
		if ( 401 === $code || 403 === $code || $this->looks_like_sign_in( $body ) ) {
			throw new ImportException( Strings::get( 'This Google Sheet is private. Set sharing to "Anyone with the link can view", or add a Google service account.' ) );
		}
		if ( $code < 200 || $code > 299 ) {
			throw new ImportException( Strings::format( 'Google Sheets answered with HTTP %s.', $code ) );
		}
		if ( strlen( $body ) > $max_bytes ) {
			throw new ImportException( Strings::format( 'This Google Sheet is larger than the %s MB import limit.', round( $max_bytes / 1048576, 1 ) ) );
		}
		if ( '' === trim( $body ) ) {
			throw new ImportException( Strings::get( 'The Google Sheet returned an empty file.' ) );
		}

		return $body;
	}

	/**
	 * Whether a response looks like a Google sign-in HTML page.
	 *
	 * @param string $body Body.
	 * @return bool
	 */
	private function looks_like_sign_in( $body ) {
		$head = strtolower( substr( ltrim( $body ), 0, 400 ) );
		if ( 0 !== strpos( $head, '<!doctype html' ) && 0 !== strpos( $head, '<html' ) ) {
			return false;
		}

		return false !== strpos( strtolower( $body ), 'sign in' ) || false !== strpos( strtolower( $body ), 'accounts.google.com' );
	}

	/**
	 * Spreadsheet reader.
	 *
	 * @return SpreadsheetReader
	 */
	private function spreadsheet_reader() {
		if ( null === $this->spreadsheets ) {
			$this->spreadsheets = new SpreadsheetReader();
		}

		return $this->spreadsheets;
	}
}
