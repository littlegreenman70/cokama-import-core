<?php
/**
 * Database reader stub.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\NotImplementedException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reserved for the MySQL source engine.
 */
final class DatabaseReader implements ReaderInterface {

	/**
	 * Not implemented yet.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws NotImplementedException Always.
	 */
	public function read( Source $source, ReadOptions $options ): TableData {
		throw new NotImplementedException( 'MySQL sources are not implemented in import core 1.2.21.' );
	}
}
