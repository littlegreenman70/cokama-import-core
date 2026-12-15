<?php
/**
 * Style de-duplication.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Style;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Json;
use PhpOffice\PhpSpreadsheet\Cell\Cell as SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Cokama\Import\Support\Strings;

/**
 * Turns cell styling into a small, de-duplicated style dictionary.
 *
 * Only values that differ from a spreadsheet's defaults are kept, so a plain
 * table gets no style ids at all. PhpSpreadsheet already resolves XLSX theme
 * colours and tints to ARGB before we see them; alpha is dropped because the
 * front end works in #RRGGBB.
 */
final class StyleRegistry {

	/**
	 * Border width in pixels by border style name.
	 *
	 * @var array<mixed>
	 */
	const BORDER_WIDTHS = array(
		'hair'             => 1,
		'thin'             => 1,
		'medium'           => 2,
		'dashed'           => 1,
		'dotted'           => 1,
		'thick'            => 3,
		'double'           => 3,
		'hairThick'        => 1,
		'mediumDashed'     => 2,
		'dashDot'          => 1,
		'mediumDashDot'    => 2,
		'dashDotDot'       => 1,
		'mediumDashDotDot' => 2,
		'slantDashDot'     => 2,
	);

	/**
	 * Styles seen so far.
	 *
	 * @var array<mixed>
	 */
	private $styles = array();

	/**
	 * Hash to style id map.
	 *
	 * @var array<mixed>
	 */
	private $index = array();

	/**
	 * Distinct style cap.
	 *
	 * @var int
	 */
	private $max_styles;

	/**
	 * Build a registry.
	 *
	 * @param int $max_styles Distinct style cap.
	 */
	public function __construct( $max_styles = 255 ) {
		$this->max_styles = max( 1, (int) $max_styles );
	}

	/**
	 * Register a cell style and return its id, or null for a plain cell.
	 *
	 * @param Worksheet       $sheet Worksheet.
	 * @param SpreadsheetCell $cell  Cell.
	 * @throws ImportException When the style cap is exceeded.
	 * @return string|null
	 */
	public function register( Worksheet $sheet, SpreadsheetCell $cell ) {
		$style = $this->describe( $sheet, $cell );
		if ( empty( $style ) ) {
			return null;
		}

		$key = (string) Json::encode( $style );
		if ( isset( $this->index[ $key ] ) ) {
			return $this->index[ $key ];
		}

		if ( count( $this->styles ) >= $this->max_styles ) {
			throw new ImportException(
				Strings::format(
					'This sheet uses more than %d distinct cell styles. Turn off "keep styles" to import it.',
					$this->max_styles
				)
			);
		}

		$id                  = 's' . ( count( $this->styles ) + 1 );
		$this->styles[ $id ] = $style;
		$this->index[ $key ] = $id;

		return $id;
	}

	/**
	 * Every style registered so far.
	 *
	 * @return array<mixed>
	 */
	public function styles() {
		return $this->styles;
	}

	/**
	 * Describe one cell's style using the contract's keys.
	 *
	 * @param Worksheet       $sheet Worksheet.
	 * @param SpreadsheetCell $cell  Cell.
	 * @return array<mixed>
	 */
	private function describe( Worksheet $sheet, SpreadsheetCell $cell ) {
		$style = $cell->getStyle();

		$font     = $style->getFont();
		$font_out = array();

		$family = (string) $font->getName();
		if ( '' !== $family && 'Calibri' !== $family ) {
			$font_out['family'] = $family;
		}

		$size = (float) $font->getSize();
		if ( $size > 0 && abs( $size - 11.0 ) > 0.01 ) {
			$font_out['size'] = round( $size, 2 );
		}

		if ( $font->getBold() ) {
			$font_out['bold'] = true;
		}
		if ( $font->getItalic() ) {
			$font_out['italic'] = true;
		}
		$underline = $font->getUnderline();
		if ( '' !== (string) $underline && 'none' !== $underline ) {
			$font_out['underline'] = 'double' === $underline ? 'double' : 'single';
		}
		if ( $font->getStrikethrough() ) {
			$font_out['strike'] = true;
		}

		$font_colour = self::argb_to_hex( $font->getColor()->getARGB() );
		if ( null !== $font_colour && '#000000' !== $font_colour ) {
			$font_out['colour'] = $font_colour;
		}

		$out = array();
		if ( ! empty( $font_out ) ) {
			$out['font'] = $font_out;
		}

		$fill = $style->getFill();
		if ( 'none' !== (string) $fill->getFillType() ) {
			$background = self::argb_to_hex( $fill->getStartColor()->getARGB() );
			if ( null !== $background ) {
				$out['background'] = $background;
			}
		}

		$alignment  = $style->getAlignment();
		$align      = array();
		$horizontal = (string) $alignment->getHorizontal();
		if ( '' !== $horizontal && 'general' !== $horizontal ) {
			$align['horizontal'] = 'centerContinuous' === $horizontal ? 'center' : $horizontal;
		}
		$vertical = (string) $alignment->getVertical();
		if ( '' !== $vertical && 'bottom' !== $vertical ) {
			$align['vertical'] = $vertical;
		}
		if ( $alignment->getWrapText() ) {
			$align['wrap'] = true;
		}
		$indent = (int) $alignment->getIndent();
		if ( $indent > 0 ) {
			$align['indent'] = $indent;
		}
		if ( ! empty( $align ) ) {
			$out['align'] = $align;
		}

		$borders_object = $style->getBorders();
		$sides          = array(
			'top'    => $borders_object->getTop(),
			'right'  => $borders_object->getRight(),
			'bottom' => $borders_object->getBottom(),
			'left'   => $borders_object->getLeft(),
		);
		$borders        = array();
		foreach ( $sides as $side => $border ) {
			$border_style = (string) $border->getBorderStyle();
			if ( '' === $border_style || 'none' === $border_style ) {
				continue;
			}
			$border_colour    = self::argb_to_hex( $border->getColor()->getARGB() );
			$borders[ $side ] = array(
				'style'  => $border_style,
				'width'  => isset( self::BORDER_WIDTHS[ $border_style ] ) ? self::BORDER_WIDTHS[ $border_style ] : 1,
				'colour' => $border_colour,
			);
		}
		if ( ! empty( $borders ) ) {
			$out['borders'] = $borders;
		}

		return $out;
	}

	/**
	 * Convert an ARGB colour to #RRGGBB.
	 *
	 * @param mixed $argb ARGB string.
	 * @return string|null
	 */
	public static function argb_to_hex( $argb ) {
		if ( ! is_string( $argb ) || '' === $argb ) {
			return null;
		}

		$argb = strtoupper( $argb );
		if ( 8 === strlen( $argb ) ) {
			$argb = substr( $argb, 2 );
		}
		if ( ! preg_match( '/^[0-9A-F]{6}$/', $argb ) ) {
			return null;
		}

		return '#' . $argb;
	}
}
