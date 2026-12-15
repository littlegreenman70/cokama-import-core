<?php
/**
 * Temporary file helper.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Support;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Strings;

/**
 * Creates and removes temporary files for readers.
 *
 * PhpSpreadsheet readers need a path, and ZIP sniffing needs a path too, so
 * uploaded bytes are written to the system temp directory. Callers must
 * always delete the file, including when reading throws.
 */
final class TempFile {

	/**
	 * Write bytes to a new temporary file.
	 *
	 * @param string $bytes Bytes.
	 * @throws ImportException When the file cannot be written.
	 * @return string Path.
	 */
	public static function create( $bytes ) {
		$path = tempnam( sys_get_temp_dir(), 'cokama-import-' );
		if ( false === $path ) {
			throw new ImportException( Strings::get( 'Could not create a temporary file for the upload.' ) );
		}

		if ( false === file_put_contents( $path, $bytes ) ) {
			self::delete( $path );
			throw new ImportException( Strings::get( 'Could not write the temporary upload file.' ) );
		}

		return $path;
	}

	/**
	 * Delete a temporary file if it exists.
	 *
	 * @param string $path Path.
	 * @return void
	 */
	public static function delete( $path ) {
		if ( '' === $path || ! is_file( $path ) ) {
			return;
		}

		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $path );
			return;
		}

		unlink( $path );
	}
}
