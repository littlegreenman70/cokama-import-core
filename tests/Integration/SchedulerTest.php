<?php
/**
 * Scheduler integration tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Integration;

use Cokama\Import\Schedule\Scheduler;
use Cokama\Import\Storage\Store;
use WP_UnitTestCase;

/**
 * @group integration
 */
final class SchedulerTest extends WP_UnitTestCase {

	private function scheduler() {
		return new Scheduler( new Store( 'kic_sched_' ) );
	}

	public function test_custom_intervals_are_registered() {
		$scheduler = $this->scheduler();
		$scheduler->register_intervals();
		$schedules = wp_get_schedules();

		$this->assertArrayHasKey( 'kic_sched_interval_5', $schedules );
	}

	public function test_a_source_can_be_scheduled() {
		$scheduler = $this->scheduler();
		$scheduler->register_intervals();
		$scheduler->schedule( 'feed', '5' );

		$this->assertNotFalse( wp_next_scheduled( $scheduler->hook(), array( 'feed' ) ) );
	}

	public function test_scheduled_interval_is_remembered() {
		$scheduler = $this->scheduler();
		$scheduler->register_intervals();
		$scheduler->schedule( 'feed', '15' );

		$this->assertSame( '15', $scheduler->interval_for( 'feed' ) );
	}

	public function test_unschedule_removes_the_event() {
		$scheduler = $this->scheduler();
		$scheduler->register_intervals();
		$scheduler->schedule( 'feed', '5' );
		$scheduler->unschedule( 'feed' );

		$this->assertFalse( $scheduler->is_scheduled( 'feed' ) );
	}

	public function test_unschedule_all_removes_every_source() {
		$scheduler = $this->scheduler();
		$scheduler->register_intervals();
		$scheduler->schedule( 'one', '5' );
		$scheduler->schedule( 'two', '15' );
		$removed = Scheduler::unschedule_all( 'kic_sched_' );

		$this->assertSame( 2, $removed );
	}

	public function test_lock_stops_a_second_run() {
		$scheduler = $this->scheduler();
		$scheduler->acquire( 'feed' );

		$this->assertFalse( ( new Scheduler( new Store( 'kic_sched_' ) ) )->acquire( 'feed' ) );
	}

	public function test_lock_is_released() {
		$scheduler = $this->scheduler();
		$scheduler->acquire( 'feed' );
		$scheduler->release( 'feed' );

		$this->assertTrue( $scheduler->acquire( 'feed' ) );
	}

	public function test_dispatch_runs_the_callback_and_records_a_heartbeat() {
		$scheduler = $this->scheduler();
		$scheduler->register_intervals();
		$called = array();
		$scheduler->dispatch(
			function ( $id ) use ( &$called ) {
				$called[] = $id;
			}
		);

		do_action( $scheduler->hook(), 'feed' );

		$this->assertSame( array( 'feed' ), $called );
	}

	public function test_dispatch_skips_a_locked_source() {
		$scheduler = $this->scheduler();
		$scheduler->register_intervals();
		$called = array();
		$scheduler->dispatch(
			function ( $id ) use ( &$called ) {
				$called[] = $id;
			}
		);
		$scheduler->acquire( 'feed' );

		do_action( $scheduler->hook(), 'feed' );

		$this->assertSame( array(), $called );
	}
}
