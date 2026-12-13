<?php
/**
 * Google Sheets reader stub.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\NotImplementedException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reserved for the Google Sheets sync engine.
 *
 * A published "Publish to web as CSV" link already works through UrlReader.
 */
final class GoogleSheetsReader implements ReaderInterface {

	/**
	 * Not implemented yet.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws NotImplementedException Always.
	 */
	public function read( Source $source, ReadOptions $options ): TableData {
		throw new NotImplementedException( 'Google Sheets sync is not implemented in import core 1.2.21. Use the sheet\'s published CSV link with the URL source instead.' );
	}
}
