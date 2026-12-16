<?php
/**
 * Reader contract.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Every source type implements this one method.
 */
interface ReaderInterface {

	/**
	 * Read a source into the table data contract.
	 *
	 * @param Source      $source  Source definition.
	 * @param ReadOptions $options Read options.
	 * @throws ImportException When the source cannot be read.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options );
}
