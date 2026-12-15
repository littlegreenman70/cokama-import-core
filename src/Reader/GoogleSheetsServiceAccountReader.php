<?php
/**
 * Google Sheets service-account reader.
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
 * Reads a private Google Sheet through the Sheets API using a service account.
 *
 * The JWT is signed with OpenSSL RS256, no Google SDK is bundled, and the
 * access token is cached only until shortly before it expires. The service
 * account key and tokens are never written to errors, output or logs.
 */
final class GoogleSheetsServiceAccountReader implements ReaderInterface {

	const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	const SCOPE     = 'https://www.googleapis.com/auth/spreadsheets.readonly';
	const API_BASE  = 'https://sheets.googleapis.com/v4/spreadsheets/';

	/**
	 * In-memory token cache for environments without transients.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static $cache = array();

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface
	 */
	private $client;

	/**
	 * Build the reader.
	 *
	 * @param HttpClientInterface|null $client HTTP client with get and post.
	 */
	public function __construct( ?HttpClientInterface $client = null ) {
		$this->client = null !== $client ? $client : new WpHttpClient();
	}

	/**
	 * Clear the in-memory token cache (tests).
	 *
	 * @return void
	 */
	public static function reset_cache() {
		self::$cache = array();
	}

	/**
	 * Build an RS256 JWT assertion.
	 *
	 * @param array<string,mixed> $account Parsed service account JSON.
	 * @param int                 $now     Issue time.
	 * @throws ImportException When the key is not usable.
	 * @return string
	 */
	public static function jwt( array $account, $now = 0 ) {
		$now = $now > 0 ? (int) $now : time();
		if ( empty( $account['client_email'] ) || empty( $account['private_key'] ) ) {
			throw new ImportException( Strings::get( 'The Google service account key needs client_email and private_key.' ) );
		}
		$private_key = openssl_pkey_get_private( (string) $account['private_key'] );
		if ( false === $private_key ) {
			throw new ImportException( Strings::get( 'The Google service account private key could not be read.' ) );
		}
		$header    = array(
			'alg' => 'RS256',
			'typ' => 'JWT',
		);
		$claims    = array(
			'iss'   => (string) $account['client_email'],
			'scope' => self::SCOPE,
			'aud'   => self::TOKEN_URL,
			'iat'   => $now,
			'exp'   => $now + 3600,
		);
		$segments  = array(
			self::base64url( (string) json_encode( $header ) ),
			self::base64url( (string) json_encode( $claims ) ),
		);
		$unsigned  = implode( '.', $segments );
		$signature = '';
		if ( ! openssl_sign( $unsigned, $signature, $private_key, OPENSSL_ALGO_SHA256 ) ) {
			throw new ImportException( Strings::get( 'The Google service account JWT could not be signed.' ) );
		}

		return $unsigned . '.' . self::base64url( $signature );
	}

	/**
	 * Get an access token, using the cache until expiry.
	 *
	 * @param array<string,mixed> $account Parsed service account.
	 * @param int                 $now     Current timestamp.
	 * @param bool                $force   Ignore the cache.
	 * @throws ImportException When Google refuses the assertion.
	 * @return string
	 */
	public function token( array $account, $now = 0, $force = false ) {
		$now = $now > 0 ? (int) $now : time();
		if ( empty( $account['client_email'] ) || empty( $account['private_key'] ) ) {
			throw new ImportException( Strings::get( 'The Google service account key needs client_email and private_key.' ) );
		}
		$key = self::cache_key( (string) $account['client_email'], (string) $account['private_key'] );
		if ( ! $force ) {
			$cached = self::cache_get( $key );
			if ( is_array( $cached ) && ! empty( $cached['token'] ) && (int) $cached['expires_at'] > $now ) {
				return (string) $cached['token'];
			}
		}

		$jwt = self::jwt( $account, $now );
		if ( ! method_exists( $this->client, 'post' ) ) {
			throw new ImportException( Strings::get( 'The HTTP client cannot request a Google access token.' ) );
		}
		$response = $this->client->post(
			self::TOKEN_URL,
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
					'Accept'       => 'application/json',
				),
				'body'    => http_build_query(
					array(
						'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
						'assertion'  => $jwt,
					)
				),
			)
		);
		$code     = (int) $response['code'];
		$body     = (string) $response['body'];
		if ( $code < 200 || $code > 299 ) {
			throw new ImportException( Strings::get( 'Google refused the service account key. Check that the key is active and the Sheets API is enabled.' ) );
		}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || empty( $data['access_token'] ) ) {
			throw new ImportException( Strings::get( 'Google did not return an access token for this service account.' ) );
		}
		$expires_in = isset( $data['expires_in'] ) ? max( 60, (int) $data['expires_in'] ) : 3600;
		$entry      = array(
			'token'      => (string) $data['access_token'],
			'expires_at' => $now + $expires_in - 60,
		);
		self::cache_set( $key, $entry );

		return $entry['token'];
	}

	/**
	 * Read the private sheet.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When reading fails.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$account = $source->option( 'service_account', null );
		if ( is_string( $account ) ) {
			$account = json_decode( $account, true );
		}
		if ( ! is_array( $account ) || empty( $account['client_email'] ) || empty( $account['private_key'] ) ) {
			throw new ImportException( Strings::get( 'Paste the full Google service account JSON key.' ) );
		}
		$id = (string) $source->option( 'spreadsheet_id', '' );
		if ( '' === $id && '' !== (string) $source->url() ) {
			$parsed = GoogleSheetsLinkReader::parse_link( (string) $source->url() );
			$id     = (string) $parsed['id'];
		}
		if ( '' === $id || ! preg_match( '/^[A-Za-z0-9_-]{10,}$/', $id ) ) {
			throw new ImportException( Strings::get( 'Paste the Google Sheet link or its spreadsheet id.' ) );
		}
		$sheet = (string) $source->sheet();
		if ( '' === $sheet ) {
			$sheet = (string) $source->option( 'sheet', 'Sheet1' );
		}
		$range = (string) $source->range();
		if ( '' === $range ) {
			$range = (string) $source->option( 'range', '' );
		}
		if ( '' !== $range && false === strpos( $range, '!' ) ) {
			$range = self::quote_sheet( $sheet ) . '!' . $range;
		} elseif ( '' === $range ) {
			$range = self::quote_sheet( $sheet );
		}
		$url = self::API_BASE . rawurlencode( $id ) . '/values/' . rawurlencode( $range ) . '?majorDimension=ROWS&valueRenderOption=FORMATTED_VALUE';

		( new UrlReader() )->validate_url( $url, $options );
		$token    = $this->token( $account, 0, false );
		$response = $this->request( $url, $token, $options );
		if ( 401 === (int) $response['code'] ) {
			$token    = $this->token( $account, 0, true );
			$response = $this->request( $url, $token, $options );
		}
		$code = (int) $response['code'];
		if ( 403 === $code || 404 === $code ) {
			throw new ImportException( Strings::format( 'This Google Sheet was not shared with the service account. Share it as Viewer with %s.', (string) $account['client_email'] ) );
		}
		if ( $code < 200 || $code > 299 ) {
			throw new ImportException( Strings::format( 'Google Sheets answered with HTTP %s.', $code ) );
		}
		$data = json_decode( isset( $response['body'] ) ? (string) $response['body'] : '', true );
		if ( ! is_array( $data ) || ! isset( $data['values'] ) || ! is_array( $data['values'] ) ) {
			throw new ImportException( Strings::get( 'The Google Sheet returned no rows for that tab and range.' ) );
		}
		$matrix = array();
		foreach ( $data['values'] as $row ) {
			$matrix[] = is_array( $row ) ? $row : array( $row );
		}
		$header_rows = $options->get( 'header_rows' );
		$result      = MatrixBuilder::from_matrix(
			$source,
			$matrix,
			array(
				'type'         => Source::TYPE_GOOGLE_SHEETS,
				'header_rows'  => null === $header_rows ? 1 : (int) $header_rows,
				'column_types' => $options->get( 'column_types', array() ),
				'sheet'        => $sheet,
				'range'        => $range,
			)
		);
		$source->set_bytes( strlen( isset( $response['body'] ) ? (string) $response['body'] : '' ) );

		return $result;
	}

	/**
	 * One values.get request.
	 *
	 * @param string      $url     URL.
	 * @param string      $token   Access token.
	 * @param ReadOptions $options Options.
	 * @return array<string,mixed>
	 */
	private function request( $url, $token, ReadOptions $options ) {
		$timeout = $options->get( 'timeout' );
		$timeout = null === $timeout ? UrlReader::TIMEOUT : (int) $timeout;

		return $this->client->get(
			$url,
			array(
				'timeout'     => max( 1, $timeout ),
				'redirection' => 3,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			)
		);
	}

	/**
	 * Quote a sheet name for A1 notation.
	 *
	 * @param string $sheet Sheet title.
	 * @return string
	 */
	private static function quote_sheet( $sheet ) {
		$sheet = str_replace( "'", "''", (string) $sheet );

		return "'" . $sheet . "'";
	}

	/**
	 * Cache key that does not reveal the key material.
	 *
	 * @param string $email Email.
	 * @param string $key   Private key.
	 * @return string
	 */
	private static function cache_key( $email, $key ) {
		return hash( 'sha256', strtolower( $email ) . '|' . $key );
	}

	/**
	 * Read a cached token.
	 *
	 * @param string $key Cache key.
	 * @return array<string,mixed>|null
	 */
	private static function cache_get( $key ) {
		if ( function_exists( 'get_transient' ) ) {
			$stored = get_transient( 'cokama_import_gs_token_' . substr( $key, 0, 32 ) );

			return is_array( $stored ) ? $stored : null;
		}

		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	/**
	 * Store a token.
	 *
	 * @param string              $key   Cache key.
	 * @param array<string,mixed> $entry Entry.
	 * @return void
	 */
	private static function cache_set( $key, array $entry ) {
		if ( function_exists( 'set_transient' ) ) {
			$ttl = max( 30, (int) $entry['expires_at'] - time() );
			set_transient( 'cokama_import_gs_token_' . substr( $key, 0, 32 ), $entry, $ttl );

			return;
		}
		self::$cache[ $key ] = $entry;
	}

	/**
	 * Base64url encoding without padding.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function base64url( $data ) {
		return rtrim( strtr( base64_encode( (string) $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT segment encoding, not obfuscation.
	}
}
