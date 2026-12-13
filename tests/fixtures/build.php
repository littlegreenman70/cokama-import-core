<?php
/**
 * Build the committed test fixtures.
 *
 * Run: php tests/fixtures/build.php
 *
 * @package Cokama\Import\Tests
 */

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$fixtures = __DIR__;

/**
 * Styled workbook: two sheets, merges, fills, borders, money, dates,
 * a hyperlink and a formula with a cached value.
 */
$book = new Spreadsheet();
$sheet = $book->getActiveSheet();
$sheet->setTitle( 'Prices' );

$sheet->mergeCells( 'A1:E1' );
$sheet->setCellValue( 'A1', 'Cokama price list' );
$sheet->getStyle( 'A1' )->getFont()->setBold( true )->setSize( 16 );
$sheet->getStyle( 'A1' )->getFont()->getColor()->setARGB( 'FFFFFFFF' );
$sheet->getStyle( 'A1' )->getFill()->setFillType( Fill::FILL_SOLID )->getStartColor()->setARGB( 'FF1F4E79' );
$sheet->getStyle( 'A1' )->getAlignment()->setHorizontal( Alignment::HORIZONTAL_CENTER );
$sheet->getRowDimension( 1 )->setRowHeight( 30 );

$headers = array( 'Product', 'Price', 'From date', 'Website', 'Total' );
foreach ( $headers as $index => $label ) {
	$coordinate = chr( 65 + $index ) . '2';
	$sheet->setCellValue( $coordinate, $label );
	$sheet->getStyle( $coordinate )->getFont()->setBold( true );
	$sheet->getStyle( $coordinate )->getFill()->setFillType( Fill::FILL_SOLID )->getStartColor()->setARGB( 'FFDDEBF7' );
	$sheet->getStyle( $coordinate )->getBorders()->getAllBorders()->setBorderStyle( Border::BORDER_THIN );
	$sheet->getStyle( $coordinate )->getBorders()->getAllBorders()->getColor()->setARGB( 'FF808080' );
}

$sheet->setCellValue( 'A3', '  Church hall  ' );
$sheet->setCellValue( 'B3', 1200.5 );
$sheet->setCellValue( 'C3', \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel( new DateTime( '2026-03-01' ) ) );
$sheet->setCellValue( 'D3', 'Book now' );
$sheet->getCell( 'D3' )->getHyperlink()->setUrl( 'https://cokama.com/' );
$sheet->setCellValue( 'E3', '=SUM(B3:B4)' );

$sheet->setCellValue( 'A4', 'Second item' );
$sheet->setCellValue( 'B4', 999.99 );
$sheet->setCellValue( 'C4', \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel( new DateTime( '2026-04-15' ) ) );

$sheet->getStyle( 'B3:B4' )->getNumberFormat()->setFormatCode( '"€"#,##0.00' );
$sheet->getStyle( 'C3:C4' )->getNumberFormat()->setFormatCode( 'DD/MM/YYYY' );
$sheet->getStyle( 'B3:B4' )->getAlignment()->setHorizontal( Alignment::HORIZONTAL_RIGHT );
$sheet->getColumnDimension( 'B' )->setWidth( 30 );
$sheet->getColumnDimension( 'A' )->setWidth( 22 );

$notes = $book->createSheet();
$notes->setTitle( 'Notes' );
$notes->setCellValue( 'A1', 'Made for tests' );
$notes->setCellValue( 'A2', 42 );

$writer = new Xlsx( $book );
$writer->save( $fixtures . '/styled.xlsx' );
$book->disconnectWorksheets();

/**
 * Messy classes timetable: many day and time spellings.
 */
$book = new Spreadsheet();
$sheet = $book->getActiveSheet();
$sheet->setTitle( 'Classes' );
$sheet->fromArray(
	array(
		array( 'Activity', 'Day', 'Time', 'Room', 'Contact phone', 'Email' ),
		array( 'Yoga', 'Mon', '10am-12', 'Hall', '086 123 4567', 'yoga@example.ie' ),
		array( 'Pilates', 'Mondays', '7.30pm', 'Studio', '087-123-4567', 'pilates@example.ie' ),
		array( 'Badminton', 'Every Tuesday', '19:30 - 21:00', 'Sports hall', '+353 86 000 1111', 'badminton@example.ie' ),
		array( 'Art', 'Wed & Fri', '9:30 - 11:00', 'Room 2', '01 234 5678', 'art@example.ie' ),
		array( 'Choir', 'MON.', '8pm', 'Church', '085 555 0123', 'choir@example.ie' ),
		array( 'Drama', 'Thursdays 7pm', '19:00', 'Stage', '085 555 0456', 'drama@example.ie' ),
	),
	null,
	'A1'
);
$writer = new Xlsx( $book );
$writer->save( $fixtures . '/classes-timetable.xlsx' );
$book->disconnectWorksheets();

/**
 * ODS and legacy XLS samples.
 */
$book = new Spreadsheet();
$sheet = $book->getActiveSheet();
$sheet->fromArray( array( array( 'Item', 'Cost' ), array( 'Hall hire', 150 ), array( 'Tea', 12.5 ) ), null, 'A1' );
( new Ods( $book ) )->save( $fixtures . '/ods-sample.ods' );
$book->disconnectWorksheets();

$book = new Spreadsheet();
$sheet = $book->getActiveSheet();
$sheet->fromArray( array( array( 'Name', 'Score' ), array( 'Aoife', 10 ), array( 'Brian', 12 ) ), null, 'A1' );
( new Xls( $book ) )->save( $fixtures . '/legacy.xls' );
$book->disconnectWorksheets();

/**
 * Windows-1252, semicolon, European money.
 */
$csv = "Product;Price;Notes\n\"Hall hire\";\"€1.200,50\";Cork\nTea;\"€12,00\";\"Milk, please\"\n";
file_put_contents( $fixtures . '/prices.csv', mb_convert_encoding( $csv, 'Windows-1252', 'UTF-8' ) );

/**
 * UTF-8 BOM with quoted newlines and doubled quotes.
 */
$csv = "\xEF\xBB\xBFName,Note\r\n\"Aoife\",\"Line one\r\nLine two\"\r\n\"Brian\",\"Says \"\"hello\"\"\"\r\n";
file_put_contents( $fixtures . '/utf8-bom.csv', $csv );

/**
 * 600 rows by 101 columns = 60,600 cells, over the 50,000 default.
 */
$handle = fopen( $fixtures . '/big.csv', 'w' );
$header = array( 'id' );
for ( $col = 1; $col <= 100; $col++ ) {
	$header[] = 'c' . $col;
}
fputcsv( $handle, $header, ',', '"', '' );
for ( $row = 1; $row <= 600; $row++ ) {
	$line = array( $row );
	for ( $col = 1; $col <= 100; $col++ ) {
		$line[] = 'v' . $row . '_' . $col;
	}
	fputcsv( $handle, $line, ',', '"', '' );
}
fclose( $handle );

/**
 * Nested JSON with a data.quotes path.
 */
$stocks = array(
	'generated' => '2026-12-13T15:00:00Z',
	'data'      => array(
		'quotes' => array(
			array(
				'symbol' => 'AAPL',
				'price'  => array(
					'amount'   => 189.12,
					'currency' => 'USD',
				),
				'change' => '+1.2%',
				'volume' => 1200345,
			),
			array(
				'symbol' => 'TSLA',
				'price'  => array(
					'amount'   => 245.5,
					'currency' => 'USD',
				),
				'change' => '-0.8%',
				'volume' => 998877,
			),
			array(
				'symbol' => 'CRH',
				'price'  => array(
					'amount'   => 61.04,
					'currency' => 'EUR',
				),
				'change' => '+0.1%',
				'volume' => 445566,
			),
		),
	),
);
file_put_contents( $fixtures . '/stocks.json', json_encode( $stocks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );

/**
 * A renamed executable: must be refused by content sniffing.
 */
file_put_contents( $fixtures . '/bad.xlsx', "MZ\x90\x00\x03\x00\x00\x00" . random_bytes( 256 ) );

echo "Fixtures built in {$fixtures}\n";
