<?php
/**
 * Public read route.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Rest;

use Cokama\Import\Storage\Cache;
use Cokama\Import\Support\Strings;

/**
 * Registers /{prefix}/v1/source/{id} for published tables.
 *
 * The response is the cached TableData plus a human "last updated" line and
 * a stale flag. Secrets never reach this output: the payload is exactly what
 * the cache holds. ETag and Last-Modified let a browser poll cheaply.
 */
final class Routes {

	/**
	 * Cache.
	 *
	 * @var Cache
	 */
	private $cache;

	/**
	 * Build the routes.
	 *
	 * @param Cache $cache Cache.
	 */
	public function __construct( Cache $cache ) {
		$this->cache = $cache;
	}

	/**
	 * Register the route.
	 *
	 * @param string        $prefix    Plugin prefix (route namespace).
	 * @param callable|null $is_public Receives a source id, returns whether the table is published.
	 * @return void
	 */
	public function register( $prefix, $is_public = null ) {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			$prefix . '/v1',
			'/source/(?P<id>[A-Za-z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => function ( $request ) {
					return $this->respond( $request );
				},
				'permission_callback' => function ( $request ) use ( $is_public ) {
					$id = isset( $request['id'] ) ? (string) $request['id'] : '';
					if ( null !== $is_public && call_user_func( $is_public, $id ) ) {
						return true;
					}

					return new \WP_Error(
						'cokama_import_forbidden',
						Strings::get( 'This table is not published.' ),
						array( 'status' => 403 )
					);
				},
			)
		);
	}

	/**
	 * Respond to a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function respond( $request ) {
		$id = isset( $request['id'] ) ? (string) $request['id'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id ) ) {
			return new \WP_Error( 'cokama_import_bad_id', Strings::get( 'Unknown table.' ), array( 'status' => 404 ) );
		}

		$record = $this->cache->get( $id );
		if ( null === $record || empty( $record['data'] ) ) {
			return new \WP_Error( 'cokama_import_not_found', Strings::get( 'Unknown table.' ), array( 'status' => 404 ) );
		}

		$etag          = '"' . md5( (string) $record['hash'] ) . '"';
		$last_modified = strtotime( $record['updated_at'] );
		$headers       = array(
			'ETag'          => $etag,
			'Last-Modified' => gmdate( 'D, d M Y H:i:s', $last_modified ) . ' GMT',
			'Cache-Control' => 'public, max-age=60',
		);

		$if_none_match = (string) $request->get_header( 'if_none_match' );
		$if_modified   = (string) $request->get_header( 'if_modified_since' );

		if ( '' !== $if_none_match && false !== strpos( $if_none_match, $etag ) ) {
			return new \WP_REST_Response( null, 304, $headers );
		}

		if ( '' !== $if_modified && false !== $last_modified ) {
			$since = strtotime( $if_modified );
			if ( false !== $since && $since >= $last_modified ) {
				return new \WP_REST_Response( null, 304, $headers );
			}
		}

		$payload                      = $record['data'];
		$payload['last_updated']      = $record['updated_at'];
		$payload['last_updated_text'] = $this->display_time( $last_modified );
		$payload['stale']             = ! empty( $record['stale'] );

		return new \WP_REST_Response( $payload, 200, $headers );
	}

	/**
	 * Site-formatted time for the "last updated" line.
	 *
	 * @param int|false $timestamp UTC timestamp.
	 * @return string
	 */
	private function display_time( $timestamp ) {
		if ( false === $timestamp ) {
			return '';
		}

		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( (string) get_option( 'time_format', 'H:i' ), $timestamp );
		}

		return gmdate( 'H:i', $timestamp );
	}
}
