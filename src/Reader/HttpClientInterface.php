<?php
/**
 * HTTP client contract.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;

/**
 * Minimal HTTP GET used by UrlReader.
 *
 * The WordPress implementation is the only one shipped, but tests inject a
 * fake client so URL handling can be proved without network access.
 */
interface HttpClientInterface {

	/**
	 * Perform a GET request.
	 *
	 * @param string       $url  URL.
	 * @param array<mixed> $args timeout, redirection, headers, limit_response_size.
	 * @throws ImportException When the request fails.
	 * @return array{code:int,body:string}
	 */
	public function get( $url, array $args );
}
