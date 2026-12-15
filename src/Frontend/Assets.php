<?php
/**
 * Front-end assets.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Frontend;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Strings;
use Cokama\Import\Version;

/**
 * Enqueues the polling script and its styles from inside a prefixed copy.
 *
 * After Strauss the library sits in the plugin's vendor-prefixed folder, so
 * URLs are resolved from the real file path rather than a hard-coded folder.
 * Callers pass the plugin's main file to make that resolution reliable on
 * sites where plugins are symlinked.
 */
final class Assets {

	/**
	 * Enqueue the live-refresh assets.
	 *
	 * @param string       $plugin_file Main plugin file.
	 * @param string       $prefix      Plugin prefix, used for the handle.
	 * @param array<mixed> $config      Optional: interval, rest_url, labels.
	 * @return string Script handle.
	 * @throws ImportException When the asset URL cannot be resolved.
	 */
	public static function enqueue( $plugin_file, $prefix, array $config = array() ) {
		$handle = $prefix . '-live';
		$js     = self::url( 'assets/js/cokama-live.js', $plugin_file );
		$css    = self::url( 'assets/css/cokama-live.css', $plugin_file );

		wp_enqueue_style( $handle . '-css', $css, array(), Version::VERSION );
		wp_enqueue_script( $handle, $js, array(), Version::VERSION, true );

		$defaults = array(
			'interval' => 60,
			'restUrl'  => function_exists( 'rest_url' ) ? rest_url( $prefix . '/v1/source/' ) : '',
			'labels'   => array(
				'updated' => Strings::get( 'Last updated %s' ),
				'error'   => Strings::get( 'Could not refresh this table.' ),
				'stale'   => Strings::get( 'Showing the last good data.' ),
				'up'      => Strings::get( 'Up' ),
				'down'    => Strings::get( 'Down' ),
			),
		);

		wp_add_inline_script(
			$handle,
			'window.cokamaLiveDefaults = ' . wp_json_encode( array_merge( $defaults, $config ) ) . ';',
			'before'
		);

		return $handle;
	}

	/**
	 * Resolve an asset URL.
	 *
	 * @param string      $relative    Path inside the library, e.g. assets/js/cokama-live.js.
	 * @param string|null $plugin_file Plugin main file.
	 * @throws ImportException When the file is missing or outside known roots.
	 * @return string
	 */
	public static function url( $relative, $plugin_file = null ) {
		$root     = dirname( __DIR__, 2 );
		$absolute = realpath( $root . '/' . ltrim( (string) $relative, '/' ) );
		if ( false === $absolute ) {
			throw new ImportException( Strings::format( 'Front-end asset not found: %s', $relative ) );
		}

		if ( null !== $plugin_file && '' !== $plugin_file ) {
			$plugin_dir = realpath( dirname( $plugin_file ) );
			if ( false !== $plugin_dir ) {
				$relative_to_plugin = self::relative_path( $plugin_dir, $absolute );
				if ( null !== $relative_to_plugin ) {
					return plugins_url( $relative_to_plugin, $plugin_file );
				}
			}
		}

		foreach ( array(
			'WP_PLUGIN_DIR'   => 'plugins',
			'WPMU_PLUGIN_DIR' => 'mu-plugins',
		) as $constant => $folder ) {
			if ( ! defined( $constant ) ) {
				continue;
			}
			$base = realpath( constant( $constant ) );
			if ( false === $base ) {
				continue;
			}
			$relative_to_base = self::relative_path( $base, $absolute );
			if ( null !== $relative_to_base && function_exists( 'content_url' ) ) {
				return content_url( $folder . '/' . $relative_to_base );
			}
		}

		throw new ImportException( Strings::get( 'Could not build the front-end asset URL. Pass the plugin main file to Assets::enqueue().' ) );
	}

	/**
	 * Relative path from one directory to a file.
	 *
	 * @param string $from Directory.
	 * @param string $to   File.
	 * @return string|null Null when the file is outside the directory.
	 */
	public static function relative_path( $from, $to ) {
		$from = rtrim( str_replace( '\\', '/', (string) $from ), '/' );
		$to   = str_replace( '\\', '/', (string) $to );
		if ( '' === $from || strlen( $to ) <= strlen( $from ) + 1 ) {
			return null;
		}
		if ( 0 !== strpos( $to, $from . '/' ) ) {
			return null;
		}

		return substr( $to, strlen( $from ) + 1 );
	}
}
