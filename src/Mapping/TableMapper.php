<?php
/**
 * Mapping pipeline.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Mapping;

use Cokama\Import\Model\TableData;

/**
 * Runs a field map and an optional row filter in order.
 */
final class TableMapper {

	/**
	 * Field map.
	 *
	 * @var FieldMap
	 */
	private $map;

	/**
	 * Row filter.
	 *
	 * @var RowFilter|null
	 */
	private $filter;

	/**
	 * Cleaner.
	 *
	 * @var ValueCleaner
	 */
	private $cleaner;

	/**
	 * Build the pipeline.
	 *
	 * @param FieldMap          $map     Field map.
	 * @param RowFilter|null    $filter  Row filter.
	 * @param ValueCleaner|null $cleaner Cleaner.
	 */
	public function __construct( FieldMap $map, ?RowFilter $filter = null, ?ValueCleaner $cleaner = null ) {
		$this->map     = $map;
		$this->filter  = $filter;
		$this->cleaner = null !== $cleaner ? $cleaner : new ValueCleaner();
	}

	/**
	 * Map and filter a reader table.
	 *
	 * @param TableData $data Reader table.
	 * @return TableData
	 */
	public function apply( TableData $data ) {
		$mapped = $this->map->apply( $data, $this->cleaner );

		return null !== $this->filter ? $this->filter->apply( $mapped ) : $mapped;
	}
}
