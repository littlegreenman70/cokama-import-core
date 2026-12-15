<?php
/**
 * Queue-based fake HTTP client for link, service account and REST tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit\Fakes;

use Cokama\Import\Reader\HttpClientInterface;

/**
 * Returns queued responses and records every get and post request.
 */
final class FakeSequenceHttpClient implements HttpClientInterface {

	/**
	 * Queued GET responses.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $get_responses = array();

	/**
	 * Queued POST responses.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $post_responses = array();

	/**
	 * Recorded GET requests.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $gets = array();

	/**
	 * Recorded POST requests.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $posts = array();

	/**
	 * Add a GET response.
	 *
	 * @param int                 $code    Status.
	 * @param string              $body    Body.
	 * @param array<string,mixed> $headers Headers.
	 * @return void
	 */
	public function queue_get( $code, $body, array $headers = array() ) {
		$this->get_responses[] = array(
			'code'    => $code,
			'body'    => $body,
			'headers' => $headers,
		);
	}

	/**
	 * Add a POST response.
	 *
	 * @param int    $code Status.
	 * @param string $body Body.
	 * @return void
	 */
	public function queue_post( $code, $body ) {
		$this->post_responses[] = array(
			'code'    => $code,
			'body'    => $body,
			'headers' => array(),
		);
	}

	/**
	 * Record and respond.
	 *
	 * @param string       $url  URL.
	 * @param array<mixed> $args Arguments.
	 * @return array<string,mixed>
	 */
	public function get( $url, array $args ) {
		$this->gets[] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( ! empty( $this->get_responses ) ) {
			return array_shift( $this->get_responses );
		}

		return array(
			'code'    => 200,
			'body'    => '',
			'headers' => array(),
		);
	}

	/**
	 * Record and respond to a POST.
	 *
	 * @param string       $url  URL.
	 * @param array<mixed> $args Arguments.
	 * @return array<string,mixed>
	 */
	public function post( $url, array $args ) {
		$this->posts[] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( ! empty( $this->post_responses ) ) {
			return array_shift( $this->post_responses );
		}

		return array(
			'code'    => 200,
			'body'    => '{}',
			'headers' => array(),
		);
	}
}
