<?php
/**
 * Shared visual themes for the Cokama plugin family.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Theme;

use Cokama\Import\Support\Strings;

/**
 * One family of themes for every Cokama plugin.
 *
 * A theme is a small set of CSS custom properties (colours, lines, radius,
 * spacing, shadow, header and badge style) plus an accent colour the site
 * owner picks. Each plugin maps the variables onto its own markup, so the same
 * theme name looks like the same theme everywhere.
 *
 * All six themes are free in every plugin. An add-on can add more through the
 * `cokama_import_themes` filter, but the six below are always present.
 */
final class Theme {

	/**
	 * Accent used when nothing else is chosen.
	 *
	 * @var string
	 */
	const DEFAULT_ACCENT = '#2271b1';

	/**
	 * Minimum contrast ratio for normal text (WCAG 2.1 AA).
	 *
	 * @var float
	 */
	const AA = 4.5;

	/**
	 * Every theme, in picker order.
	 *
	 * Each entry carries a label, a dot colour for the picker, and the tokens
	 * that become CSS custom properties. Accent-derived values are filled in
	 * by tokens(), because they depend on the accent colour chosen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function themes() {
		$themes = array(
			'clean'   => array(
				'label'  => Strings::get( 'Clean' ),
				'dot'    => '#2271b1',
				'tokens' => array(
					'sheet'          => '#ffffff',
					'bg'             => '#ffffff',
					'surface'        => '#ffffff',
					'text'           => '#1d2327',
					'muted'          => '#4a5560',
					'line'           => '#dfe3e8',
					'row-alt'        => '#f7f9fb',
					'radius'         => '0.5rem',
					'space'          => '0.9rem',
					'shadow'         => '0 1px 2px rgba(0, 0, 0, 0.06)',
					'header-bg'      => 'transparent',
					'header-text'    => '#1d2327',
					'header-band'    => '3px',
					'header-rule'    => 'accent',
					'heading'        => 'accent',
					'badge-bg'       => '#eef2f7',
					'badge-text'     => '#26323d',
					'button-bg'      => '#ffffff',
					'button-border'  => '#dfe3e8',
					'strong-weight'  => '700',
					'font-scale'     => '1',
					'border-width'   => '1px',
					'session-accent' => '3px',
				),
			),
			'minimal' => array(
				'label'  => Strings::get( 'Minimal' ),
				'dot'    => '#f6f7f7',
				'tokens' => array(
					'sheet'          => '#ffffff',
					'bg'             => 'transparent',
					'surface'        => 'transparent',
					'text'           => '#1d2327',
					'muted'          => '#4a5560',
					'line'           => 'transparent',
					'row-alt'        => 'transparent',
					'radius'         => '0',
					'space'          => '1.4rem',
					'shadow'         => 'none',
					'header-bg'      => 'transparent',
					'header-text'    => '#1d2327',
					'header-band'    => '0',
					'header-rule'    => 'none',
					'heading'        => 'text',
					'badge-bg'       => 'transparent',
					'badge-text'     => '#4a5560',
					'button-bg'      => 'transparent',
					'button-border'  => 'transparent',
					'strong-weight'  => '600',
					'font-scale'     => '1',
					'border-width'   => '0',
					'session-accent' => '0',
				),
			),
			'striped' => array(
				'label'  => Strings::get( 'Striped' ),
				'dot'    => '#eef2f7',
				'tokens' => array(
					'sheet'          => '#ffffff',
					'bg'             => '#ffffff',
					'surface'        => '#ffffff',
					'text'           => '#1d2327',
					'muted'          => '#4a5560',
					'line'           => '#e2e7ee',
					'row-alt'        => '#f1f5fa',
					'radius'         => '0.25rem',
					'space'          => '0.9rem',
					'shadow'         => 'none',
					'header-bg'      => '#f1f5fa',
					'header-text'    => '#1d2327',
					'header-band'    => '0',
					'header-rule'    => 'accent',
					'heading'        => 'accent',
					'badge-bg'       => '#e3ebf5',
					'badge-text'     => '#26323d',
					'button-bg'      => '#ffffff',
					'button-border'  => '#e2e7ee',
					'strong-weight'  => '700',
					'font-scale'     => '1',
					'border-width'   => '1px',
					'session-accent' => '0',
				),
			),
			'bold'    => array(
				'label'  => Strings::get( 'Bold' ),
				'dot'    => '#1d2327',
				'tokens' => array(
					'sheet'          => '#ffffff',
					'bg'             => '#ffffff',
					'surface'        => '#ffffff',
					'text'           => '#14171a',
					'muted'          => '#3d4650',
					'line'           => '#cfd6df',
					'row-alt'        => '#f4f6f9',
					'radius'         => '0.375rem',
					'space'          => '1.1rem',
					'shadow'         => 'none',
					'header-bg'      => 'accent',
					'header-text'    => 'accent-text',
					'header-band'    => '0',
					'header-rule'    => 'none',
					'badge-bg'       => '#1d2327',
					'badge-text'     => '#ffffff',
					'button-bg'      => '#ffffff',
					'button-border'  => '#1d2327',
					'strong-weight'  => '800',
					'font-scale'     => '1.06',
					'border-width'   => '2px',
					'session-accent' => '4px',
					'header-pad'     => '0.55rem 0.85rem',
				),
			),
			'dark'    => array(
				'label'  => Strings::get( 'Dark' ),
				'dot'    => '#14181d',
				'tokens' => array(
					'sheet'          => '#14181d',
					'bg'             => '#14181d',
					'surface'        => '#1b2129',
					'text'           => '#f2f4f7',
					'muted'          => '#c3ccd6',
					'line'           => '#39424d',
					'row-alt'        => '#1b2129',
					'radius'         => '0.5rem',
					'space'          => '0.9rem',
					'shadow'         => 'none',
					'header-bg'      => '#1b2129',
					'header-text'    => '#f2f4f7',
					'header-band'    => '3px',
					'header-rule'    => 'accent',
					'heading'        => 'text',
					'badge-bg'       => '#2a323c',
					'badge-text'     => '#eef2f7',
					'button-bg'      => '#232b34',
					'button-border'  => '#39424d',
					'strong-weight'  => '700',
					'font-scale'     => '1',
					'border-width'   => '1px',
					'session-accent' => '3px',
				),
			),
			'soft'    => array(
				'label'  => Strings::get( 'Soft cards' ),
				'dot'    => '#eaf1f8',
				'tokens' => array(
					'sheet'          => '#ffffff',
					'bg'             => 'transparent',
					'surface'        => '#f7fafd',
					'text'           => '#1d2327',
					'muted'          => '#48525c',
					'line'           => '#e3eaf2',
					'row-alt'        => '#eef4fa',
					'radius'         => '1rem',
					'space'          => '1rem',
					'shadow'         => '0 3px 12px rgba(16, 32, 56, 0.08)',
					'header-bg'      => 'transparent',
					'header-text'    => '#1d2327',
					'header-band'    => '3px',
					'header-rule'    => 'accent',
					'heading'        => 'accent',
					'badge-bg'       => '#e5eef8',
					'badge-text'     => '#25313c',
					'button-bg'      => '#ffffff',
					'button-border'  => '#e3eaf2',
					'strong-weight'  => '700',
					'font-scale'     => '1',
					'border-width'   => '1px',
					'session-accent' => '0',
				),
			),
		);

		/**
		 * Filter the themes offered by every plugin.
		 *
		 * The six family themes are always present. An add-on can add a key
		 * with the same shape to extend the picker.
		 *
		 * @param array<string,array<string,mixed>> $themes Themes keyed by id.
		 */
		if ( function_exists( 'apply_filters' ) ) {
			$themes = apply_filters( 'cokama_import_themes', $themes );
		}

		return is_array( $themes ) ? $themes : array();
	}

	/**
	 * Theme ids in picker order.
	 *
	 * @return array<int,string>
	 */
	public static function ids() {
		return array_keys( self::themes() );
	}

	/**
	 * Whether a theme id exists.
	 *
	 * @param string $id Theme id.
	 * @return bool
	 */
	public static function is_theme( $id ) {
		return array_key_exists( (string) $id, self::themes() );
	}

	/**
	 * A valid theme id, falling back to clean.
	 *
	 * @param string $id Theme id.
	 * @return string
	 */
	public static function resolve( $id ) {
		$id = (string) $id;

		return self::is_theme( $id ) ? $id : 'clean';
	}

	/**
	 * Label for a theme id.
	 *
	 * @param string $id Theme id.
	 * @return string
	 */
	public static function label( $id ) {
		$themes = self::themes();
		$id     = self::resolve( $id );

		return isset( $themes[ $id ]['label'] ) ? (string) $themes[ $id ]['label'] : $id;
	}

	/**
	 * Dot colour for a theme id.
	 *
	 * @param string $id Theme id.
	 * @return string
	 */
	public static function dot( $id ) {
		$themes = self::themes();
		$id     = self::resolve( $id );

		return isset( $themes[ $id ]['dot'] ) ? (string) $themes[ $id ]['dot'] : '#ffffff';
	}

	/**
	 * Resolved token map for one theme and accent.
	 *
	 * @param string $id     Theme id.
	 * @param string $accent Accent colour.
	 * @return array<string,string>
	 */
	public static function tokens( $id, $accent = '' ) {
		$themes = self::themes();
		$id     = self::resolve( $id );
		$accent = self::colour( $accent );
		if ( '' === $accent ) {
			$accent = self::DEFAULT_ACCENT;
		}

		$tokens = array();
		if ( isset( $themes[ $id ]['tokens'] ) && is_array( $themes[ $id ]['tokens'] ) ) {
			foreach ( $themes[ $id ]['tokens'] as $key => $value ) {
				$tokens[ (string) $key ] = (string) $value;
			}
		}

		$tokens['accent']      = $accent;
		$tokens['accent-text'] = self::readable_on( $accent );

		// Accent used as ink must stay readable on the theme's page and
		// surface. A pale accent falls back to the body text colour.
		$page_bg = isset( $tokens['bg'] ) && 'transparent' !== $tokens['bg'] ? $tokens['bg'] : '#ffffff';
		$surface = isset( $tokens['surface'] ) && 'transparent' !== $tokens['surface'] ? $tokens['surface'] : $page_bg;
		$ink     = $accent;
		if ( self::contrast( $accent, $page_bg ) < self::AA || self::contrast( $accent, $surface ) < self::AA ) {
			$ink = isset( $tokens['text'] ) ? $tokens['text'] : '#1d2327';
		}
		$tokens['accent-ink'] = $ink;

		// A token may point at the accent, the text on it, or the body text.
		foreach ( $tokens as $key => $value ) {
			if ( 'accent' === $value ) {
				$tokens[ $key ] = 'heading' === $key ? $ink : $accent;
			} elseif ( 'accent-text' === $value ) {
				$tokens[ $key ] = $tokens['accent-text'];
			} elseif ( 'text' === $value && 'text' !== $key && isset( $tokens['text'] ) ) {
				$tokens[ $key ] = $tokens['text'];
			}
		}

		return $tokens;
	}

	/**
	 * CSS custom properties for one theme, ready to go in a style attribute.
	 *
	 * @param string $id      Theme id.
	 * @param string $accent  Accent colour.
	 * @param string $prefix  Variable prefix, for example "--cokama-tt".
	 * @param bool   $include_border Whether to set the border shorthand variable.
	 * @return string
	 */
	public static function css( $id, $accent = '', $prefix = '--cokama-theme', $include_border = false ) {
		$prefix = preg_replace( '/[^A-Za-z0-9-]/', '', (string) $prefix );
		if ( '' === $prefix ) {
			$prefix = '--cokama-theme';
		}

		$declarations = array();
		foreach ( self::tokens( $id, $accent ) as $key => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$declarations[] = $prefix . '-' . $key . ':' . $value;
		}

		if ( $include_border ) {
			$tokens         = self::tokens( $id, $accent );
			$declarations[] = $prefix . '-border:' . $tokens['border-width'] . ' solid ' . $tokens['line'];
		}

		return implode( ';', $declarations ) . ';';
	}

	/**
	 * Normalise a hex colour.
	 *
	 * @param string $colour Colour.
	 * @return string #rrggbb or an empty string.
	 */
	public static function colour( $colour ) {
		$colour = strtolower( trim( (string) $colour ) );
		if ( preg_match( '/^#([0-9a-f]{3})$/', $colour, $matches ) ) {
			return '#' . $matches[1][0] . $matches[1][0] . $matches[1][1] . $matches[1][1] . $matches[1][2] . $matches[1][2];
		}
		if ( preg_match( '/^#([0-9a-f]{6})$/', $colour, $matches ) ) {
			return '#' . $matches[1];
		}

		return '';
	}

	/**
	 * Relative luminance of a colour, 0 to 1.
	 *
	 * @param string $colour #rrggbb.
	 * @return float
	 */
	public static function luminance( $colour ) {
		$hex = self::colour( $colour );
		if ( '' === $hex ) {
			return 0.0;
		}

		$channels = array();
		foreach ( array( 1, 3, 5 ) as $offset ) {
			$value      = hexdec( substr( $hex, $offset, 2 ) ) / 255;
			$channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * Contrast ratio between two colours, 1 to 21.
	 *
	 * @param string $a First colour.
	 * @param string $b Second colour.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$light = self::luminance( $a );
		$dark  = self::luminance( $b );
		if ( $light < $dark ) {
			$swap  = $light;
			$light = $dark;
			$dark  = $swap;
		}

		return ( $light + 0.05 ) / ( $dark + 0.05 );
	}

	/**
	 * Black or white text that is readable on a background.
	 *
	 * @param string $background Background colour.
	 * @return string
	 */
	public static function readable_on( $background ) {
		return self::contrast( $background, '#ffffff' ) >= self::contrast( $background, '#101010' ) ? '#ffffff' : '#101010';
	}

	/**
	 * Plain-English contrast warning for a theme, or an empty string.
	 *
	 * Checks body text, muted text, badge text, header text and the accent
	 * used behind white or dark text.
	 *
	 * @param string $id     Theme id.
	 * @param string $accent Accent colour.
	 * @return string
	 */
	public static function warning( $id, $accent = '' ) {
		$tokens = self::tokens( $id, $accent );
		$pairs  = array(
			'text'        => array( 'text', 'bg' ),
			'muted'       => array( 'muted', 'bg' ),
			'badge'       => array( 'badge-text', 'badge-bg' ),
			'header'      => array( 'header-text', 'header-bg' ),
			'accent text' => array( 'accent-text', 'accent' ),
		);

		foreach ( $pairs as $label => $pair ) {
			list( $foreground, $background ) = $pair;
			$fg                              = isset( $tokens[ $foreground ] ) ? $tokens[ $foreground ] : '';
			$bg                              = isset( $tokens[ $background ] ) ? $tokens[ $background ] : '';
			if ( '' === $fg || '' === $bg ) {
				continue;
			}
			// A transparent surface shows the page, which is white by default.
			if ( 'transparent' === $bg ) {
				$bg = '#ffffff';
			}
			if ( 'transparent' === $fg ) {
				$fg = '#1d2327';
			}
			if ( self::contrast( $fg, $bg ) < self::AA ) {
				return sprintf(
					/* translators: 1: colour pair name, 2: theme name. */
					Strings::get( 'The %1$s in the %2$s theme is hard to read. Choose a darker or lighter accent colour.' ),
					$label,
					self::label( $id )
				);
			}
		}

		// Headings written in the accent colour must be readable on the page.
		$themes = self::themes();
		$raw    = self::resolve( $id );
		$uses   = isset( $themes[ $raw ]['tokens']['heading'] ) ? (string) $themes[ $raw ]['tokens']['heading'] : 'text';
		if ( 'accent' === $uses ) {
			$bg = 'transparent' === $tokens['bg'] ? '#ffffff' : $tokens['bg'];
			if ( self::contrast( $tokens['accent'], $bg ) < self::AA ) {
				return sprintf(
					/* translators: 1: theme name. */
					Strings::get( 'The accent colour is too pale to read as a heading in the %s theme. Choose a darker colour.' ),
					self::label( $id )
				);
			}
		}

		return '';
	}

	/**
	 * Accent colour to start from: the site theme's primary colour, else blue.
	 *
	 * @param string $fallback Fallback colour.
	 * @return string
	 */
	public static function theme_accent( $fallback = self::DEFAULT_ACCENT ) {
		$fallback = self::colour( $fallback );
		if ( '' === $fallback ) {
			$fallback = self::DEFAULT_ACCENT;
		}

		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return $fallback;
		}

		$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
		if ( ! is_array( $palette ) ) {
			return $fallback;
		}

		foreach ( array( 'primary', 'accent', 'link', 'contrast', 'foreground', 'text' ) as $want ) {
			foreach ( $palette as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['color'] ) || empty( $entry['slug'] ) ) {
					continue;
				}
				if ( false === strpos( (string) $entry['slug'], $want ) ) {
					continue;
				}
				$hex = self::colour( (string) $entry['color'] );
				if ( '' !== $hex ) {
					return $hex;
				}
			}
		}

		foreach ( $palette as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['color'] ) ) {
				$hex = self::colour( (string) $entry['color'] );
				if ( '' !== $hex ) {
					return $hex;
				}
			}
		}

		return $fallback;
	}
}
