<?php
/**
 * Asset path resolution tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Frontend\Assets;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class AssetsPathTest extends TestCase {

	public function test_path_inside_the_plugin() {
		$this->assertSame(
			'vendor-prefixed/cokama/import-core/assets/js/cokama-live.js',
			Assets::relative_path( '/var/www/wp-content/plugins/my-plugin', '/var/www/wp-content/plugins/my-plugin/vendor-prefixed/cokama/import-core/assets/js/cokama-live.js' )
		);
	}

	public function test_path_outside_the_plugin_returns_null() {
		$this->assertNull( Assets::relative_path( '/var/www/wp-content/plugins/my-plugin', '/var/www/elsewhere/assets/js/cokama-live.js' ) );
	}

	public function test_similar_prefix_is_not_treated_as_inside() {
		$this->assertNull( Assets::relative_path( '/var/www/plugins/my', '/var/www/plugins/my-other/file.js' ) );
	}

	public function test_trailing_slash_is_ignored() {
		$this->assertSame( 'assets/js/cokama-live.js', Assets::relative_path( '/var/www/plugin/', '/var/www/plugin/assets/js/cokama-live.js' ) );
	}
}
