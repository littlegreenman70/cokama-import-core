<?php
/**
 * WordPress HTTP client.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Strings;

/**
 * Fetches URLs through wp_safe_remote_get().
 *
 * Safe requests refuse private and local addresses, and re-check every
 * redirect hop. Nothing about the request (especially auth headers) is logged.
 */
final class WpHttpClient implements HttpClientInterface {

	/**
	 * Perform a safe GET.
	 *
	 * @param string       $url  URL.
	 * @param array<mixed> $args Request arguments.
	 * @throws ImportException When WordPress HTTP is unavailable or the request fails.
	 * @return array{code:int,body:string}
	 */
	public function get( $url, array $args ) {
		if ( ! function_exists( 'wp_safe_remote_get' ) ) {
			throw new ImportException( Strings::get( 'The URL reader needs WordPress to be loaded.' ) );
		}

		$response = wp_safe_remote_get( $url, $args );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			throw new ImportException( Strings::format( 'The feed could not be reached: %s', $response->get_error_message() ) );
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$body    = (string) wp_remote_retrieve_body( $response );
		$headers = wp_remote_retrieve_headers( $response );
		$headers = is_object( $headers ) && method_exists( $headers, 'getAll' ) ? $headers->getAll() : (array) $headers;

		return array(
			'code'    => $code,
			'body'    => $body,
			'headers' => $headers,
		);
	}

	/**
	 * Perform a safe POST (used only for OAuth token exchange).
	 *
	 * @param string       $url  URL.
	 * @param array<mixed> $args Request arguments.
	 * @throws ImportException When WordPress HTTP is unavailable or the request fails.
	 * @return array{code:int,body:string,headers:array<mixed>}
	 */
	public function post( $url, array $args ) {
		if ( ! function_exists( 'wp_safe_remote_post' ) ) {
			throw new ImportException( Strings::get( 'The REST reader needs WordPress to be loaded.' ) );
		}

		$response = wp_safe_remote_post( $url, $args );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			throw new ImportException( Strings::get( 'The sign-in service could not be reached.' ) );
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$body    = (string) wp_remote_retrieve_body( $response );
		$headers = wp_remote_retrieve_headers( $response );
		$headers = is_object( $headers ) && method_exists( $headers, 'getAll' ) ? $headers->getAll() : (array) $headers;

		return array(
			'code'    => $code,
			'body'    => $body,
			'headers' => $headers,
		);
	}
}
