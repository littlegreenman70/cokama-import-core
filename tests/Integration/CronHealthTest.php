<?php
/**
 * Cron health integration tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Integration;

use Cokama\Import\Schedule\CronHealth;
use Cokama\Import\Storage\Store;
use WP_UnitTestCase;

/**
 * @group integration
 */
final class CronHealthTest extends WP_UnitTestCase {

	private function health() {
		return new CronHealth( new Store( 'kic_cron_' ) );
	}

	public function test_heartbeat_is_recorded() {
		$health = $this->health();
		$health->beat();

		$this->assertNotNull( $health->last_run() );
	}

	public function test_report_starts_without_a_run() {
		$report = $this->health()->report();

		$this->assertNull( $report['last_run'] );
	}

	public function test_recent_heartbeat_looks_healthy() {
		$health = $this->health();
		$health->beat();

		$this->assertTrue( $health->report()['looks_ok'] );
	}

	public function test_cron_url_points_at_wp_cron() {
		$this->assertStringContainsString( 'wp-cron.php', $this->health()->cron_url() );
	}

	public function test_crontab_line_contains_curl() {
		$this->assertStringContainsString( 'curl -s', $this->health()->crontab_line( '*/5 * * * *' ) );
	}

	public function test_report_has_plain_english_message() {
		$this->assertNotSame( '', $this->health()->report()['message'] );
	}
}
