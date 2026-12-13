<?php
/**
 * Authenticated REST reader stub.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\NotImplementedException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reserved for authenticated REST sources.
 *
 * Anonymous CSV, XLSX and JSON URLs already work through UrlReader.
 */
final class RestReader implements ReaderInterface {

	/**
	 * Not implemented yet.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws NotImplementedException Always.
	 */
	public function read( Source $source, ReadOptions $options ): TableData {
		throw new NotImplementedException( 'Authenticated REST sources are not implemented in import core 1.2.21.' );
	}
}
