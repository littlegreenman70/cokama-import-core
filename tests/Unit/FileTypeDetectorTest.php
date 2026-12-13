<?php
/**
 * File type detection tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\FileTypeDetector;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class FileTypeDetectorTest extends TestCase {

	private function bytes( $name ) {
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/' . $name );
	}

	public function test_xlsx_is_detected_by_content() {
		$this->assertSame( Source::TYPE_XLSX, FileTypeDetector::detect( $this->bytes( 'styled.xlsx' ) ) );
	}

	public function test_ods_is_detected_by_content() {
		$this->assertSame( Source::TYPE_ODS, FileTypeDetector::detect( $this->bytes( 'ods-sample.ods' ) ) );
	}

	public function test_xls_is_detected_by_ole_header() {
		$this->assertSame( Source::TYPE_XLS, FileTypeDetector::detect( $this->bytes( 'legacy.xls' ) ) );
	}

	public function test_csv_text_is_detected() {
		$this->assertSame( Source::TYPE_CSV, FileTypeDetector::detect( $this->bytes( 'prices.csv' ) ) );
	}

	public function test_json_text_is_detected() {
		$this->assertSame( Source::TYPE_JSON, FileTypeDetector::detect( $this->bytes( 'stocks.json' ) ) );
	}

	public function test_binary_file_is_rejected_despite_its_name() {
		$this->expectException( ImportException::class );
		FileTypeDetector::detect( $this->bytes( 'bad.xlsx' ), 'bad.xlsx' );
	}

	public function test_other_zip_archives_are_rejected() {
		$path = sys_get_temp_dir() . '/cokama-not-a-spreadsheet-' . uniqid( '', false ) . '.zip';
		$zip  = new \ZipArchive();
		$zip->open( $path, \ZipArchive::CREATE );
		$zip->addFromString( 'hello.txt', 'hello' );
		$zip->close();

		$bytes = (string) file_get_contents( $path );
		unlink( $path );

		$this->expectException( ImportException::class );
		FileTypeDetector::detect( $bytes );
	}
}
