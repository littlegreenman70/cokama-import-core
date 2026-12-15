<?php
/**
 * Content-based file type detection.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\Source;
use Cokama\Import\Support\TempFile;
use Cokama\Import\Support\Strings;

/**
 * Detects the real file type from bytes, never from the extension.
 *
 * XLSX and ODS are ZIP containers; XLS is an OLE compound file; CSV and JSON
 * are text. Anything else is refused with a plain-English message.
 */
final class FileTypeDetector {

	/**
	 * OLE compound file header.
	 *
	 * @var string
	 */
	const OLE_HEADER = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

	/**
	 * Detect a source type.
	 *
	 * @param string      $bytes Raw bytes.
	 * @param string|null $name  Original name, used only in the error message.
	 * @throws ImportException When the type cannot be identified.
	 * @return string One of the Source::TYPE_* values.
	 */
	public static function detect( $bytes, $name = null ) {
		$bytes = (string) $bytes;
		if ( '' === $bytes ) {
			throw new ImportException( Strings::get( 'The file is empty.' ) );
		}

		$label = null !== $name && '' !== $name ? ' "' . $name . '"' : '';
		$head  = substr( $bytes, 0, 4096 );

		if ( 0 === strpos( $head, "PK\x03\x04" ) ) {
			$type = self::zip_type( $bytes );
			if ( null === $type ) {
				throw new ImportException( Strings::format( 'The file%s is a ZIP archive but not a spreadsheet. Upload an XLSX or ODS file.', $label ) );
			}

			return $type;
		}

		if ( 0 === strpos( $head, self::OLE_HEADER ) ) {
			return Source::TYPE_XLS;
		}

		if ( false !== strpos( $head, "\x00" ) ) {
			throw new ImportException( Strings::format( 'The file%s is not a spreadsheet, CSV or JSON file.', $label ) );
		}

		$text = ltrim( TextSniffer::to_utf8( $head ) );
		if ( '' === $text ) {
			throw new ImportException( Strings::format( 'The file%s is empty.', $label ) );
		}

		$first = substr( $text, 0, 1 );
		if ( '{' === $first || '[' === $first ) {
			return Source::TYPE_JSON;
		}

		return Source::TYPE_CSV;
	}

	/**
	 * Decide which spreadsheet format a ZIP archive holds.
	 *
	 * @param string $bytes ZIP bytes.
	 * @return string|null
	 */
	private static function zip_type( $bytes ) {
		$temp = TempFile::create( $bytes );
		$zip  = new \ZipArchive();
		$open = $zip->open( $temp );
		if ( true !== $open ) {
			TempFile::delete( $temp );
			return null;
		}

		$mimetype     = strtolower( (string) $zip->getFromName( 'mimetype' ) );
		$has_workbook = false !== $zip->locateName( 'xl/workbook.xml' );
		$has_content  = false !== $zip->locateName( 'content.xml' );
		$has_manifest = false !== $zip->locateName( 'META-INF/manifest.xml' );
		$has_types    = false !== $zip->locateName( '[Content_Types].xml' );

		$zip->close();
		TempFile::delete( $temp );

		if ( $has_workbook && $has_types ) {
			return Source::TYPE_XLSX;
		}

		if ( $has_content && ( false !== strpos( $mimetype, 'opendocument.spreadsheet' ) || $has_manifest ) ) {
			return Source::TYPE_ODS;
		}

		return null;
	}
}
