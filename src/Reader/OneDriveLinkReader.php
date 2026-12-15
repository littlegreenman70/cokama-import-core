<?php
/**
 * OneDrive and SharePoint share-link reader.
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
 * Reads a OneDrive or SharePoint share link as XLSX or CSV.
 *
 * The share link is converted to a direct download by adding download=1,
 * and a shares API URL is also offered as a helper. Private links explain
 * in plain English how to share the file publicly or export a CSV.
 */
final class OneDriveLinkReader implements ReaderInterface {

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
	 * Parse a OneDrive or SharePoint share link.
	 *
	 * @param string $url Share link.
	 * @throws ImportException When the host is not supported.
	 * @return array<string,string> kind, host, direct, shares
	 */
	public static function parse_link( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			throw new ImportException( Strings::get( 'Paste the OneDrive or SharePoint link.' ) );
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		$parts = Url::parts( $url );
		if ( ! is_array( $parts ) ) {
			throw new ImportException( Strings::get( 'That does not look like a OneDrive or SharePoint link.' ) );
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( 'https' !== $scheme || '' === $host ) {
			throw new ImportException( Strings::get( 'Use the https:// OneDrive or SharePoint link.' ) );
		}
		$kind = '';
		if ( '1drv.ms' === $host || '.1drv.ms' === substr( $host, -8 ) ) {
			$kind = 'short';
		} elseif ( 'onedrive.live.com' === $host || 'www.onedrive.live.com' === $host || 'onedrive.com' === $host || 'www.onedrive.com' === $host ) {
			$kind = 'onedrive';
		} elseif ( '.sharepoint.com' === substr( $host, -15 ) || '.sharepoint.cn' === substr( $host, -14 ) ) {
			$kind = 'sharepoint';
		}
		if ( '' === $kind ) {
			throw new ImportException( Strings::get( 'Only 1drv.ms, onedrive.live.com and SharePoint links are accepted.' ) );
		}

		return array(
			'kind'   => $kind,
			'host'   => $host,
			'direct' => self::direct_url( $url ),
			'shares' => self::shares_url( $url ),
			'url'    => $url,
		);
	}

	/**
	 * Convert a share link to a direct download link.
	 *
	 * @param string $url Share link.
	 * @return string
	 */
	public static function direct_url( $url ) {
		$url   = preg_replace( '/#.*$/', '', trim( (string) $url ) );
		$url   = (string) $url;
		$parts = Url::parts( $url );
		$query = is_array( $parts ) && isset( $parts['query'] ) ? (string) $parts['query'] : '';
		$query = preg_replace( '/(^|&)download=[^&]*/i', '', $query );
		$query = trim( (string) $query, '&' );
		$base  = preg_replace( '/\?.*$/', '', $url );

		return (string) $base . '?' . ( '' !== $query ? $query . '&' : '' ) . 'download=1';
	}

	/**
	 * Build the shares API URL pattern for a share link.
	 *
	 * @param string $url Share link.
	 * @return string
	 */
	public static function shares_url( $url ) {
		$encoded = rtrim( strtr( base64_encode( (string) $url ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- OneDrive shares API token encoding, not obfuscation.

		return 'https://api.onedrive.com/v1.0/shares/u!' . $encoded . '/root/content';
	}

	/**
	 * Read the file.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the link is private or unreadable.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$parsed = self::parse_link( (string) $source->url() );
		$direct = (string) $source->option( 'direct_url', '' );
		$url    = '' !== $direct ? $direct : $parsed['direct'];

		( new UrlReader( $this->client ) )->validate_url( $url, $options );
		$max_bytes = $options->get( 'max_bytes' );
		$max_bytes = null === $max_bytes ? SpreadsheetReader::DEFAULT_MAX_BYTES : (int) $max_bytes;
		$timeout   = $options->get( 'timeout' );
		$timeout   = null === $timeout ? UrlReader::TIMEOUT : (int) $timeout;
		$response  = $this->client->get(
			$url,
			array(
				'timeout'             => max( 1, $timeout ),
				'redirection'         => 5,
				'limit_response_size' => $max_bytes + 1,
				'headers'             => array(
					'Accept' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, text/csv, */*',
				),
			)
		);
		$code      = (int) $response['code'];
		$body      = (string) $response['body'];
		if ( 401 === $code || 403 === $code || $this->looks_like_sign_in( $body, $response ) ) {
			throw new ImportException( Strings::get( "This link needs a Microsoft sign-in. Set the file to 'Anyone with the link can view', or use a CSV export." ) );
		}
		if ( $code < 200 || $code > 299 ) {
			throw new ImportException( Strings::format( 'OneDrive answered with HTTP %s.', $code ) );
		}
		if ( strlen( $body ) > $max_bytes ) {
			throw new ImportException( Strings::format( 'This file is larger than the %s MB import limit.', round( $max_bytes / 1048576, 1 ) ) );
		}
		if ( '' === trim( $body ) ) {
			throw new ImportException( Strings::get( 'The OneDrive link returned an empty file.' ) );
		}

		$path = Url::parts( $url );
		$name = is_array( $path ) && isset( $path['path'] ) ? basename( (string) $path['path'] ) : '';
		$type = FileTypeDetector::detect( $body, $name );
		if ( Source::TYPE_CSV !== $type && Source::TYPE_XLSX !== $type && Source::TYPE_XLS !== $type && Source::TYPE_ODS !== $type ) {
			throw new ImportException( Strings::get( "This link needs a Microsoft sign-in. Set the file to 'Anyone with the link can view', or use a CSV export." ) );
		}
		if ( '' === $name || '.' === $name || preg_replace( '/\.[A-Za-z0-9]+$/', '', $name ) === $name ) {
			$name = 'onedrive-file.' . $type;
		}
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
		$source->set_bytes( strlen( $body ) );

		return $this->spreadsheet_reader()->read( $handoff, $options );
	}

	/**
	 * Whether the response looks like a Microsoft sign-in page.
	 *
	 * @param string              $body     Body.
	 * @param array<string,mixed> $response Response.
	 * @return bool
	 */
	private function looks_like_sign_in( $body, array $response ) {
		if ( 0 === strpos( $body, 'PK' ) || false === stripos( ltrim( $body ), '<' ) ) {
			return false;
		}
		$headers = isset( $response['headers'] ) && is_array( $response['headers'] ) ? $response['headers'] : array();
		foreach ( $headers as $name => $value ) {
			if ( 'content-type' === strtolower( (string) $name ) && false !== stripos( (string) ( is_array( $value ) ? implode( ' ', $value ) : $value ), 'text/html' ) ) {
				return true;
			}
		}
		$lower = strtolower( $body );

		return false !== strpos( $lower, 'login.live.com' )
			|| false !== strpos( $lower, 'login.microsoftonline.com' )
			|| false !== strpos( $lower, 'sign in to your account' )
			|| false !== strpos( $lower, 'microsoft account' );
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
