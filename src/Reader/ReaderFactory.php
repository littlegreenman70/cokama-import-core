<?php
/**
 * Reader selection.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Model\TableData;
use Cokama\Import\Support\Strings;

/**
 * Picks the reader for a source type.
 */
final class ReaderFactory {

	/**
	 * Readers by source type.
	 *
	 * @var array<mixed>
	 */
	private $readers = array();

	/**
	 * Build the factory.
	 *
	 * @param array<mixed> $readers Optional overrides keyed by source type.
	 */
	public function __construct( array $readers = array() ) {
		$spreadsheets = new SpreadsheetReader();

		$this->readers = array_merge(
			array(
				Source::TYPE_XLSX          => $spreadsheets,
				Source::TYPE_XLS           => $spreadsheets,
				Source::TYPE_ODS           => $spreadsheets,
				Source::TYPE_CSV           => $spreadsheets,
				Source::TYPE_URL           => new UrlReader(),
				Source::TYPE_JSON          => new JsonReader(),
				Source::TYPE_GOOGLE_SHEETS => new GoogleSheetsReader(),
				Source::TYPE_ONEDRIVE      => new OneDriveReader(),
				Source::TYPE_DATABASE      => new DatabaseReader(),
				Source::TYPE_REST          => new RestReader(),
			),
			$readers
		);
	}

	/**
	 * Reader for a source.
	 *
	 * @param Source $source Source.
	 * @throws ImportException When the type has no reader.
	 * @return ReaderInterface
	 */
	public function reader( Source $source ) {
		$type = strtolower( $source->type() );
		if ( ! isset( $this->readers[ $type ] ) ) {
			throw new ImportException( Strings::format( 'There is no reader for the source type "%s".', $type ) );
		}

		return $this->readers[ $type ];
	}

	/**
	 * Read a source.
	 *
	 * @param Source      $source  Source.
	 * @param ReadOptions $options Options.
	 * @throws ImportException When the source cannot be read.
	 * @return TableData
	 */
	public function read( Source $source, ReadOptions $options ) {
		return $this->reader( $source )->read( $source, $options );
	}
}
