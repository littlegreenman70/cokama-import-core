<?php
/**
 * Fake HTTP client for URL reader tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit\Fakes;

use Cokama\Import\Reader\HttpClientInterface;

/**
 * Fake HTTP client that records the last request.
 */
final class FakeHttpClient implements HttpClientInterface {

	/**
	 * Last request arguments.
	 *
	 * @var array|null
	 */
	public $args = null;

	/**
	 * Response to return.
	 *
	 * @var array
	 */
	private $response;

	/**
	 * Build the fake.
	 *
	 * @param int    $code HTTP code.
	 * @param string $body Body.
	 */
	public function __construct( $code = 200, $body = '' ) {
		$this->response = array(
			'code' => $code,
			'body' => $body,
		);
	}

	/**
	 * Record and respond.
	 *
	 * @param string $url  URL.
	 * @param array  $args Arguments.
	 * @return array
	 */
	public function get( $url, array $args ) {
		$this->args = $args;

		return $this->response;
	}
}

