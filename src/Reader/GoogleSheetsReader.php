<?php
/**
 * Google Sheets reader.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reads Google Sheets from a share link, or through a service account when one is supplied.
 */
final class GoogleSheetsReader implements ReaderInterface {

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
	 * Read the sheet.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		$account = $source->option( 'service_account', null );
		if ( ! empty( $account ) ) {
			return ( new GoogleSheetsServiceAccountReader( $this->client ) )->read( $source, $options );
		}

		return ( new GoogleSheetsLinkReader( $this->client ) )->read( $source, $options );
	}
}
