<?php
/**
 * REST reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reads GET-only JSON APIs with optional key header and pagination.
 */
final class RestReader implements ReaderInterface {

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface|null
	 */
	private $client;

	/**
	 * Build the reader.
	 *
	 * @param HttpClientInterface|null $client HTTP client.
	 */
	public function __construct( ?HttpClientInterface $client = null ) {
		$this->client = $client;
	}

	/**
	 * Read the API.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		return ( new RestJsonReader( $this->client ) )->read( $source, $options );
	}
}
