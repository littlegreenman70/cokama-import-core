<?php
/**
 * CSV text sniffing.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Reader;

/**
 * Encoding and delimiter detection for text-based sources.
 */
final class TextSniffer {

	/**
	 * Candidate delimiters, in tie-break order.
	 *
	 * @var array<mixed>
	 */
	const DELIMITERS = array( ',', ';', "\t", '|' );

	/**
	 * Convert bytes of unknown encoding to UTF-8.
	 *
	 * Handles a UTF-8 byte-order mark, UTF-16 with a BOM, Windows-1252 and
	 * ISO-8859-1 (including files that are already UTF-8).
	 *
	 * @param string $bytes Raw text bytes.
	 * @return string UTF-8 text.
	 */
	public static function to_utf8( $bytes ) {
		$bytes = (string) $bytes;

		if ( 0 === strncmp( $bytes, "\xEF\xBB\xBF", 3 ) ) {
			return (string) substr( $bytes, 3 );
		}

		if ( 0 === strncmp( $bytes, "\xFF\xFE", 2 ) ) {
			return self::convert( substr( $bytes, 2 ), 'UTF-16LE' );
		}

		if ( 0 === strncmp( $bytes, "\xFE\xFF", 2 ) ) {
			return self::convert( substr( $bytes, 2 ), 'UTF-16BE' );
		}

		if ( self::is_utf8( $bytes ) ) {
			return $bytes;
		}

		// 0x80-0x9F are printable only in Windows-1252, which is what Excel
		// writes; ISO-8859-1 files never use them.
		$source = preg_match( '/[\x80-\x9F]/', $bytes ) ? 'Windows-1252' : 'ISO-8859-1';

		return self::convert( $bytes, $source );
	}

	/**
	 * Whether bytes are valid UTF-8.
	 *
	 * @param string $bytes Bytes.
	 * @return bool
	 */
	public static function is_utf8( $bytes ) {
		if ( function_exists( 'mb_check_encoding' ) ) {
			return mb_check_encoding( (string) $bytes, 'UTF-8' );
		}

		return 1 === preg_match( '//u', (string) $bytes );
	}

	/**
	 * Convert bytes from a named encoding, or return null when unsupported.
	 *
	 * @param string $bytes    Bytes.
	 * @param string $encoding Requested encoding (for example Windows-1252).
	 * @return string|null
	 */
	public static function from_encoding( $bytes, $encoding ) {
		$encoding = (string) $encoding;
		if ( '' === $encoding ) {
			return null;
		}

		if ( function_exists( 'mb_list_encodings' ) ) {
			$known = array_map( 'strtolower', mb_list_encodings() );
			if ( ! in_array( strtolower( $encoding ), $known, true ) ) {
				return null;
			}
		}

		return self::convert( $bytes, $encoding );
	}

	/**
	 * Convert from one encoding to UTF-8.
	 *
	 * @param string $bytes  Bytes.
	 * @param string $source Source encoding.
	 * @return string
	 */
	private static function convert( $bytes, $source ) {
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$converted = mb_convert_encoding( (string) $bytes, 'UTF-8', $source );
			if ( is_string( $converted ) ) {
				return $converted;
			}
		}

		if ( function_exists( 'iconv' ) ) {
			$converted = iconv( $source, 'UTF-8//IGNORE', (string) $bytes );
			if ( false !== $converted ) {
				return (string) $converted;
			}
		}

		return (string) $bytes;
	}

	/**
	 * Pick the delimiter used by a text file.
	 *
	 * Counts candidate characters outside quoted sections across the first
	 * rows and prefers the delimiter that appears on the most lines.
	 *
	 * @param string $text UTF-8 text.
	 * @return string One character.
	 */
	public static function delimiter( $text ) {
		$lines = preg_split( '/\r\n|\n|\r/', (string) $text );
		$lines = is_array( $lines ) ? array_slice( $lines, 0, 20 ) : array();

		$best       = ',';
		$best_score = 0;
		$best_lines = 0;

		foreach ( self::DELIMITERS as $candidate ) {
			$total = 0;
			$used  = 0;
			foreach ( $lines as $line ) {
				if ( '' === trim( $line ) ) {
					continue;
				}
				$count  = self::count_outside_quotes( $line, $candidate );
				$total += $count;
				if ( $count > 0 ) {
					++$used;
				}
			}

			if ( $total > 0 && ( $used > $best_lines || ( $used === $best_lines && $total > $best_score ) ) ) {
				$best       = $candidate;
				$best_score = $total;
				$best_lines = $used;
			}
		}

		return $best;
	}

	/**
	 * Count a separator outside double-quoted sections of one line.
	 *
	 * @param string $line      One line.
	 * @param string $separator One character.
	 * @return int
	 */
	private static function count_outside_quotes( $line, $separator ) {
		$count    = 0;
		$in_quote = false;
		$length   = strlen( $line );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $line[ $i ];
			if ( '"' === $char ) {
				// A doubled quote inside a quoted section is an escaped quote.
				if ( $in_quote && $i + 1 < $length && '"' === $line[ $i + 1 ] ) {
					++$i;
					continue;
				}
				$in_quote = ! $in_quote;
				continue;
			}
			if ( ! $in_quote && $char === $separator ) {
				++$count;
			}
		}

		return $count;
	}
}
