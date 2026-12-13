<?php
/**
 * OneDrive reader stub.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\NotImplementedException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;

/**
 * Reserved for the OneDrive sync engine.
 */
final class OneDriveReader implements ReaderInterface {

	/**
	 * Not implemented yet.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws NotImplementedException Always.
	 */
	public function read( Source $source, ReadOptions $options ): TableData {
		throw new NotImplementedException( 'OneDrive sync is not implemented in import core 1.2.21. Download the file and upload it instead.' );
	}
}
