<?php
/**
 * REST/JSON API reader.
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
use Cokama\Import\Support\Strings;

/**
 * Reads records from a GET-only JSON API with optional key header and pagination.
 *
 * Pagination supports a page number parameter, offset/limit parameters, a
 * next URL in the body, or a Link: rel="next" response header, capped at 20
 * pages. Every URL (including pagination links) goes through the engine's
 * https-only and private-host URL checks. Keys and auth headers are never
 * included in errors or logs.
 */
final class RestJsonReader implements ReaderInterface {

	const DEFAULT_PAGE_CAP = 20;
	const DEFAULT_LIMIT    = 100;
	const DEFAULT_TIMEOUT  = 15;
	const MAX_RECORDS      = 5000;

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface
	 */
	private $client;

	/**
	 * URL rules.
	 *
	 * @var UrlReader
	 */
	private $urls;

	/**
	 * Build the reader.
	 *
	 * @param HttpClientInterface|null $client HTTP client.
	 */
	public function __construct( ?HttpClientInterface $client = null ) {
		$this->client = null !== $client ? $client : new WpHttpClient();
		$this->urls   = new UrlReader( $this->client );
	}

	/**
	 * Read records from the API.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the request or JSON fails or is unsafe.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$base_url = trim( (string) $source->url() );
		if ( '' === $base_url ) {
			$base_url = trim( (string) $this->setting( $source, $options, 'url', '' ) );
		}
		if ( '' === $base_url ) {
			throw new ImportException( Strings::get( 'Enter the API URL.' ) );
		}
		$pagination = strtolower( (string) $this->setting( $source, $options, 'pagination', 'none' ) );
		if ( ! in_array( $pagination, array( 'none', 'page', 'offset', 'next_url', 'link' ), true ) ) {
			throw new ImportException( Strings::get( 'Choose a supported pagination mode.' ) );
		}
		$max_pages          = (int) $this->setting( $source, $options, 'max_pages', self::DEFAULT_PAGE_CAP );
		$max_pages          = max( 1, min( self::DEFAULT_PAGE_CAP, $max_pages ) );
		$explicit_page_size = null !== $this->setting( $source, $options, 'page_size', null )
			|| null !== $this->setting( $source, $options, 'per_page', null )
			|| ( 'offset' !== $pagination && null !== $this->setting( $source, $options, 'limit', null ) );
		$page_size          = (int) $this->setting( $source, $options, 'page_size', $this->setting( $source, $options, 'per_page', $this->setting( $source, $options, 'limit', self::DEFAULT_LIMIT ) ) );
		$page_size          = max( 1, min( 1000, $page_size ) );
		$path               = (string) $this->setting( $source, $options, 'json_path', '' );
		if ( '' === $path ) {
			$path = (string) $options->json_path();
		}
		$fields = $this->setting( $source, $options, 'fields', array() );
		if ( is_string( $fields ) ) {
			$fields = array_values(
				array_filter(
					array_map( 'trim', explode( ',', $fields ) ),
					function ( $field ) {
						return '' !== $field;
					}
				)
			);
		}
		$fields = is_array( $fields ) ? array_values( array_map( 'strval', $fields ) ) : array();

		$headers   = $this->request_headers( $source, $options );
		$timeout   = $options->get( 'timeout' );
		$timeout   = null === $timeout ? (int) Filters::value( 'fetch_timeout', self::DEFAULT_TIMEOUT ) : (int) $timeout;
		$timeout   = max( 1, $timeout );
		$max_bytes = $options->get( 'max_bytes' );
		$max_bytes = null === $max_bytes ? (int) Filters::value( 'max_source_bytes', SpreadsheetReader::DEFAULT_MAX_BYTES ) : (int) $max_bytes;
		$max_bytes = max( 1024, $max_bytes );
		$redirects = $options->get( 'redirects' );
		$redirects = null === $redirects ? (int) Filters::value( 'fetch_redirects', UrlReader::REDIRECTS ) : (int) $redirects;

		$records     = array();
		$total_bytes = 0;
		$current_url = $base_url;
		$page        = max( 1, (int) $this->setting( $source, $options, 'start_page', 1 ) );
		$offset      = max( 0, (int) $this->setting( $source, $options, 'start_offset', 0 ) );
		$seen_bodies = array();

		$page_param   = (string) $this->setting( $source, $options, 'page_param', 'page' );
		$offset_param = (string) $this->setting( $source, $options, 'offset_param', 'offset' );
		$limit_param  = (string) $this->setting( $source, $options, 'limit_param', 'limit' );
		$next_path    = (string) $this->setting( $source, $options, 'next_path', 'next' );

		for ( $request = 1; $request <= $max_pages; $request++ ) {
			$request_url = $current_url;
			if ( 'page' === $pagination ) {
				$request_url = self::add_query_param( $base_url, $page_param, (string) $page );
			} elseif ( 'offset' === $pagination ) {
				$request_url = self::add_query_param( self::add_query_param( $base_url, $offset_param, (string) $offset ), $limit_param, (string) $page_size );
			}
			$this->urls->validate_url( $request_url, $options );
			$response     = $this->fetch( $request_url, $headers, $timeout, $redirects, $max_bytes );
			$body         = (string) $response['body'];
			$total_bytes += strlen( $body );
			if ( $total_bytes > $max_bytes * $max_pages ) {
				throw new ImportException( Strings::get( 'The API response is larger than the import limit.' ) );
			}
			$decoded = json_decode( $body, true, 64, JSON_BIGINT_AS_STRING );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				throw new ImportException( Strings::get( 'The API did not return valid JSON.' ) );
			}
			if ( ! is_array( $decoded ) ) {
				throw new ImportException( Strings::get( 'The API returned JSON that is not a list of records.' ) );
			}

			$selected  = self::select_path( $decoded, $path );
			$page_rows = array();
			if ( is_array( $selected ) ) {
				if ( self::is_list( $selected ) ) {
					$page_rows = $selected;
				} else {
					$page_rows = array( $selected );
				}
			}
			$page_count = 0;
			foreach ( $page_rows as $item ) {
				if ( ! is_array( $item ) ) {
					$item = array( 'value' => $item );
				}
				$records[] = $item;
				++$page_count;
				if ( count( $records ) > self::MAX_RECORDS ) {
					throw new ImportException( Strings::format( 'The API returned more than %d records; narrow the query.', self::MAX_RECORDS ) );
				}
			}

			if ( 'none' === $pagination ) {
				break;
			}
			if ( 0 === $page_count ) {
				break;
			}
			$hash = md5( $body );
			if ( isset( $seen_bodies[ $hash ] ) ) {
				break;
			}
			$seen_bodies[ $hash ] = true;

			if ( 'page' === $pagination ) {
				if ( $explicit_page_size && $page_count < $page_size ) {
					break;
				}
				++$page;
				continue;
			}
			if ( 'offset' === $pagination ) {
				if ( $page_count < $page_size ) {
					break;
				}
				$offset += $page_size;
				continue;
			}
			if ( 'next_url' === $pagination ) {
				$next = self::select_path( $decoded, $next_path, false );
				if ( is_array( $next ) && isset( $next['url'] ) ) {
					$next = $next['url'];
				} elseif ( is_array( $next ) && isset( $next['href'] ) ) {
					$next = $next['href'];
				}
				if ( ! is_string( $next ) || '' === trim( $next ) ) {
					break;
				}
				$current_url = self::resolve_url( $base_url, trim( $next ) );
				continue;
			}
			if ( 'link' === $pagination ) {
				$next = self::link_next( isset( $response['headers'] ) ? $response['headers'] : array() );
				if ( null === $next ) {
					break;
				}
				$current_url = self::resolve_url( $base_url, $next );
			}
		}

		$table = MatrixBuilder::from_records(
			$source,
			$records,
			array(
				'type'         => Source::TYPE_REST,
				'fields'       => $fields,
				'column_types' => $options->get( 'column_types', array() ),
				'name'         => $source->name(),
			)
		);
		$source->set_bytes( $total_bytes );

		return $table;
	}

	/**
	 * Fetch one page.
	 *
	 * @param string              $url       URL.
	 * @param array<string,mixed> $headers   Headers.
	 * @param int                 $timeout   Timeout.
	 * @param int                 $redirects Redirect limit.
	 * @param int                 $max_bytes Size limit.
	 * @throws ImportException When the request fails.
	 * @return array<string,mixed>
	 */
	private function fetch( $url, array $headers, $timeout, $redirects, $max_bytes ) {
		$headers['Accept'] = isset( $headers['Accept'] ) ? $headers['Accept'] : 'application/json';
		$response          = $this->client->get(
			$url,
			array(
				'timeout'             => $timeout,
				'redirection'         => max( 0, $redirects ),
				'headers'             => $headers,
				'limit_response_size' => $max_bytes + 1,
			)
		);
		$code              = (int) $response['code'];
		$body              = (string) $response['body'];
		if ( $code < 200 || $code > 299 ) {
			throw new ImportException( Strings::format( 'The API answered with HTTP %s.', $code ) );
		}
		if ( strlen( $body ) > $max_bytes ) {
			throw new ImportException( Strings::format( 'The API response is larger than the %s MB import limit.', round( $max_bytes / 1048576, 1 ) ) );
		}
		if ( '' === trim( $body ) ) {
			throw new ImportException( Strings::get( 'The API returned an empty response.' ) );
		}

		return $response;
	}

	/**
	 * Build request headers, including optional API key header.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @return array<string,string>
	 */
	private function request_headers( Source $source, ReadOptions $options ) {
		$headers = array();
		foreach ( $options->headers() as $name => $value ) {
			if ( is_string( $name ) && is_scalar( $value ) ) {
				$headers[ $name ] = (string) $value;
			}
		}
		$source_headers = $source->option( 'headers', array() );
		if ( is_array( $source_headers ) ) {
			foreach ( $source_headers as $name => $value ) {
				if ( is_string( $name ) && is_scalar( $value ) ) {
					$headers[ $name ] = (string) $value;
				}
			}
		}
		$header_name  = (string) $this->setting( $source, $options, 'header_name', '' );
		$header_value = (string) $this->setting( $source, $options, 'header_value', '' );
		if ( '' !== $header_name && '' !== $header_value ) {
			$headers[ $header_name ] = $header_value;
		}
		$api_key = (string) $this->setting( $source, $options, 'api_key', '' );
		if ( '' !== $api_key ) {
			$key_header = (string) $this->setting( $source, $options, 'api_key_header', 'Authorization' );
			$key_value  = $api_key;
			if ( 'authorization' === strtolower( $key_header ) && false === strpos( $api_key, ' ' ) ) {
				$key_value = 'Bearer ' . $api_key;
			}
			$headers[ $key_header ] = $key_value;
		}

		return $headers;
	}

	/**
	 * Select a dot path from decoded JSON.
	 *
	 * @param array<mixed> $data     Decoded JSON.
	 * @param string       $path     Path, empty for the root.
	 * @param bool         $required Whether a missing path is an error.
	 * @throws ImportException When the path is missing and required.
	 * @return mixed
	 */
	private static function select_path( array $data, $path, $required = true ) {
		$path = trim( (string) $path );
		if ( '' === $path || '$' === $path ) {
			return $data;
		}
		$path     = preg_replace( '/^\$\.?/', '', $path );
		$segments = preg_split( '/\.|\//', (string) $path );
		$value    = $data;
		foreach ( $segments as $segment ) {
			if ( '' === $segment ) {
				continue;
			}
			if ( preg_match( '/^(.+)\[(\d+)\]$/', $segment, $m ) ) {
				$segment = array( $m[1], $m[2] );
			} else {
				$segment = array( $segment );
			}
			foreach ( $segment as $key ) {
				if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
					if ( ! $required ) {
						return null;
					}
					throw new ImportException( Strings::format( 'The JSON path "%s" was not found in the API response.', $path ) );
				}
				$value = $value[ $key ];
			}
		}

		return $value;
	}


	/**
	 * Resolve an absolute, protocol-relative or root-relative URL.
	 *
	 * @param string $base Base URL.
	 * @param string $next Next URL.
	 * @return string
	 */
	private static function resolve_url( $base, $next ) {
		$next = trim( (string) $next );
		if ( preg_match( '#^https?://#i', $next ) ) {
			return $next;
		}
		$parts = Url::parts( $base );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $next;
		}
		$origin = strtolower( (string) $parts['scheme'] ) . '://' . (string) $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		if ( 0 === strpos( $next, '//' ) ) {
			return strtolower( (string) $parts['scheme'] ) . ':' . $next;
		}
		if ( 0 === strpos( $next, '/' ) ) {
			return $origin . $next;
		}
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$dir  = substr( $path, 0, (int) strrpos( $path, '/' ) + 1 );

		return $origin . $dir . $next;
	}

	/**
	 * Find rel="next" in a Link header.
	 *
	 * @param array<mixed> $headers Headers.
	 * @return string|null
	 */
	private static function link_next( array $headers ) {
		$link = null;
		foreach ( $headers as $name => $value ) {
			if ( 'link' === strtolower( (string) $name ) ) {
				$link = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
				break;
			}
		}
		if ( null === $link || '' === $link ) {
			return null;
		}
		foreach ( explode( ',', $link ) as $part ) {
			if ( preg_match( '/<([^>]+)>\s*;(.*)$/', trim( $part ), $m ) ) {
				if ( preg_match( '/rel\s*=\s*(?:"([^"]*)"|([^\s;,]+))/i', $m[2], $rel ) ) {
					$rels = preg_split( '/\s+/', strtolower( trim( '' !== $rel[1] ? $rel[1] : $rel[2] ) ) );
					if ( in_array( 'next', $rels, true ) ) {
						return trim( $m[1] );
					}
				}
			}
		}

		return null;
	}

	/**
	 * Add or replace a query parameter.
	 *
	 * @param string $url   URL.
	 * @param string $name  Parameter name.
	 * @param string $value Value.
	 * @return string
	 */
	private static function add_query_param( $url, $name, $value ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			$name = 'page';
		}
		$fragment = '';
		if ( false !== strpos( $url, '#' ) ) {
			list( $url, $fragment ) = explode( '#', $url, 2 );
			$fragment               = '#' . $fragment;
		}
		$parts = explode( '?', $url, 2 );
		$base  = $parts[0];
		$query = isset( $parts[1] ) ? $parts[1] : '';
		$pairs = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$key = explode( '=', $pair, 2 )[0];
			if ( urldecode( $key ) === $name ) {
				continue;
			}
			$pairs[] = $pair;
		}
		$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( (string) $value );

		return $base . '?' . implode( '&', $pairs ) . $fragment;
	}

	/**
	 * Whether an array is a list.
	 *
	 * @param array<mixed> $value Value.
	 * @return bool
	 */
	private static function is_list( array $value ) {
		if ( empty( $value ) ) {
			return true;
		}

		return array_keys( $value ) === range( 0, count( $value ) - 1 );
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
}
