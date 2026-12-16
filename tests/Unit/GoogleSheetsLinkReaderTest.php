<?php
/**
 * Google Sheets share-link reader tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\GoogleSheetsLinkReader;
use Cokama\Import\Tests\Unit\Fakes\FakeSequenceHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class GoogleSheetsLinkReaderTest extends TestCase {

	/**
	 * Valid link shapes.
	 *
	 * @return array<string,array{0:string,1:string,2:string|null}>
	 */
	public function link_shapes() {
		$id = '1AbCdEfGhIjKlMnOpQrStUvWxYz_12345';
		return array(
			'edit with gid fragment'   => array( 'https://docs.google.com/spreadsheets/d/' . $id . '/edit#gid=0', $id, '0' ),
			'edit sharing fragment'    => array( 'https://docs.google.com/spreadsheets/d/' . $id . '/edit?usp=sharing#gid=12345', $id, '12345' ),
			'edit with query gid'      => array( 'https://docs.google.com/spreadsheets/d/' . $id . '/edit?gid=987', $id, '987' ),
			'view only'                => array( 'https://docs.google.com/spreadsheets/d/' . $id . '/view', $id, null ),
			'copy link'                => array( 'https://docs.google.com/spreadsheets/d/' . $id . '/copy', $id, null ),
			'u zero account'           => array( 'https://docs.google.com/spreadsheets/u/0/d/' . $id . '/edit#gid=0', $id, '0' ),
			'u one account'            => array( 'https://docs.google.com/spreadsheets/u/1/d/' . $id . '/edit', $id, null ),
			'htmlview'                 => array( 'https://docs.google.com/spreadsheets/d/' . $id . '/htmlview', $id, null ),
			'gid in query and fragment'=> array( 'https://docs.google.com/spreadsheets/d/' . $id . '/edit?gid=55#gid=66', $id, '55' ),
			'id with hyphen'           => array( 'https://docs.google.com/spreadsheets/d/AbCdEfGhIjKlMnOpQrStUv-', 'AbCdEfGhIjKlMnOpQrStUv-', null ),
			'export link form'         => array( 'https://docs.google.com/spreadsheets/d/' . $id . '/export?format=xlsx', $id, null ),
		);
	}

	/**
	 * @dataProvider link_shapes
	 * @param string      $url URL.
	 * @param string      $id  Expected id.
	 * @param string|null $gid Expected gid.
	 */
	public function test_parse_link_shapes( $url, $id, $gid ) {
		$parsed = GoogleSheetsLinkReader::parse_link( $url );
		$this->assertSame( $id, $parsed['id'] );
		$this->assertSame( $gid, $parsed['gid'] );
	}

	public function test_export_urls_are_built() {
		$parsed = GoogleSheetsLinkReader::parse_link( 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/edit#gid=423' );
		$this->assertSame( 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/export?format=csv&gid=423', $parsed['export_csv'] );
		$this->assertSame( 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/export?format=xlsx', $parsed['export_xlsx'] );
	}

	public function test_bad_host_is_refused() {
		$this->expectException( ImportException::class );
		GoogleSheetsLinkReader::parse_link( 'https://example.com/spreadsheets/d/ABC123456789012345/edit' );
	}

	public function test_non_spreadsheet_path_is_refused() {
		$this->expectException( ImportException::class );
		GoogleSheetsLinkReader::parse_link( 'https://docs.google.com/document/d/ABC123456789012345/edit' );
	}

	public function test_csv_export_link_is_fetched_and_read() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, "Name,Price\nTea,1.50\nCoffee,2.00\n" );
		$source = new Source(
			array(
				'id'    => 'sheet',
				'type'  => Source::TYPE_GOOGLE_SHEETS,
				'name'  => 'Prices',
				'url'   => 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/edit#gid=7',
				'options' => array( 'format' => 'csv' ),
			)
		);
		$table = ( new GoogleSheetsLinkReader( $client ) )->read( $source, new ReadOptions() );
		$this->assertSame( 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/export?format=csv&gid=7', $client->gets[0]['url'] );
		$this->assertSame( 3, $table->row_count() );
		$this->assertSame( 'Tea', $table->rows()[1][0]['v'] );
	}

	public function test_tabs_are_listed_from_xlsx_export() {
		$bytes  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/tests/fixtures/classes-timetable.xlsx' );
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, $bytes );
		$tabs = GoogleSheetsLinkReader::tabs( 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/edit', $client );
		$this->assertNotEmpty( $tabs );
		$this->assertStringContainsString( 'format=xlsx', $client->gets[0]['url'] );
	}

	public function test_private_sheet_explains_sharing() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 403, '<html><body>Sign in</body></html>' );
		$source = new Source(
			array(
				'id'   => 'sheet',
				'type' => Source::TYPE_GOOGLE_SHEETS,
				'url'  => 'https://docs.google.com/spreadsheets/d/ABC1234567890123456789/edit',
			)
		);
		try {
			( new GoogleSheetsLinkReader( $client ) )->read( $source, new ReadOptions() );
			$this->fail( 'Expected private sheet refusal.' );
		} catch ( ImportException $exception ) {
			$this->assertStringContainsString( 'Anyone with the link can view', $exception->getMessage() );
		}
	}
}
