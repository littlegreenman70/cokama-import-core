<?php
/**
 * Style de-duplication tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Style\StyleRegistry;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class StyleRegistryTest extends TestCase {

	public function test_identical_styles_share_an_id() {
		$book  = new Spreadsheet();
		$sheet = $book->getActiveSheet();
		$sheet->setCellValue( 'A1', 'one' );
		$sheet->setCellValue( 'A2', 'two' );
		$sheet->getStyle( 'A1' )->getFont()->setBold( true );
		$sheet->getStyle( 'A2' )->getFont()->setBold( true );

		$registry = new StyleRegistry();
		$first    = $registry->register( $sheet, $sheet->getCell( 'A1' ) );
		$second   = $registry->register( $sheet, $sheet->getCell( 'A2' ) );

		$this->assertSame( $first, $second );
	}

	public function test_a_plain_cell_has_no_style() {
		$book  = new Spreadsheet();
		$sheet = $book->getActiveSheet();
		$sheet->setCellValue( 'A1', 'plain' );

		$registry = new StyleRegistry();

		$this->assertNull( $registry->register( $sheet, $sheet->getCell( 'A1' ) ) );
	}

	public function test_distinct_styles_get_distinct_ids() {
		$book  = new Spreadsheet();
		$sheet = $book->getActiveSheet();
		$sheet->setCellValue( 'A1', 'one' );
		$sheet->setCellValue( 'A2', 'two' );
		$sheet->getStyle( 'A1' )->getFont()->setBold( true );
		$sheet->getStyle( 'A2' )->getFill()->setFillType( Fill::FILL_SOLID )->getStartColor()->setARGB( 'FFFF0000' );

		$registry = new StyleRegistry();
		$first    = $registry->register( $sheet, $sheet->getCell( 'A1' ) );
		$second   = $registry->register( $sheet, $sheet->getCell( 'A2' ) );

		$this->assertNotSame( $first, $second );
	}

	public function test_style_cap_is_reported() {
		$book  = new Spreadsheet();
		$sheet = $book->getActiveSheet();
		$registry = new StyleRegistry( 1 );

		$sheet->setCellValue( 'A1', 'one' );
		$sheet->getStyle( 'A1' )->getFont()->setBold( true );
		$registry->register( $sheet, $sheet->getCell( 'A1' ) );

		$sheet->setCellValue( 'A2', 'two' );
		$sheet->getStyle( 'A2' )->getFont()->setItalic( true );

		$this->expectException( ImportException::class );
		$registry->register( $sheet, $sheet->getCell( 'A2' ) );
	}

	public function test_argb_is_converted_to_css_hex() {
		$this->assertSame( '#1F4E79', StyleRegistry::argb_to_hex( 'FF1F4E79' ) );
	}

	public function test_style_contains_resolved_font_and_fill() {
		$book  = new Spreadsheet();
		$sheet = $book->getActiveSheet();
		$sheet->setCellValue( 'A1', 'styled' );
		$sheet->getStyle( 'A1' )->getFont()->setBold( true )->setSize( 14 );
		$sheet->getStyle( 'A1' )->getFont()->getColor()->setARGB( 'FFFF0000' );
		$sheet->getStyle( 'A1' )->getFill()->setFillType( Fill::FILL_SOLID )->getStartColor()->setARGB( 'FFFFFF00' );
		$sheet->getStyle( 'A1' )->getAlignment()->setHorizontal( 'center' );

		$registry = new StyleRegistry();
		$id       = $registry->register( $sheet, $sheet->getCell( 'A1' ) );
		$styles   = $registry->styles();

		$this->assertSame(
			array(
				'font'       => array(
					'size'   => 14.0,
					'bold'   => true,
					'colour' => '#FF0000',
				),
				'background' => '#FFFF00',
				'align'      => array( 'horizontal' => 'center' ),
			),
			$styles[ $id ]
		);
	}
}
