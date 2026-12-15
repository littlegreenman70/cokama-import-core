<?php
/**
 * OneDrive reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reads OneDrive and SharePoint share links as XLSX or CSV.
 */
final class OneDriveReader implements ReaderInterface {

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
	 * Read the file.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		return ( new OneDriveLinkReader( $this->client ) )->read( $source, $options );
	}
}
