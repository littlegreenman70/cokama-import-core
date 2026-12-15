<?php
/**
 * Fetch scheduling.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Schedule;

use Cokama\Import\Storage\Store;
use Cokama\Import\Support\Strings;

/**
 * Registers cron intervals and one event per source.
 *
 * Intervals are custom schedules carrying the plugin prefix, so two Cokama
 * Import plugins never collide. A short lock stops two runs fetching the same
 * source at once. Deactivation must call Scheduler::unschedule_all( $prefix ).
 */
final class Scheduler {

	/**
	 * Offered intervals, key to [display, seconds].
	 *
	 * @var array<mixed>
	 */
	const INTERVALS = array(
		'1'      => array( 'Every minute', 60 ),
		'2'      => array( 'Every 2 minutes', 120 ),
		'5'      => array( 'Every 5 minutes', 300 ),
		'15'     => array( 'Every 15 minutes', 900 ),
		'30'     => array( 'Every 30 minutes', 1800 ),
		'hourly' => array( 'Hourly', 3600 ),
		'daily'  => array( 'Daily', 86400 ),
	);

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Lock token held by this instance.
	 *
	 * @var string|null
	 */
	private $lock_token = null;

	/**
	 * Build a scheduler.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Offered intervals for a UI.
	 *
	 * @return array<mixed>
	 */
	public static function intervals() {
		$labels    = array(
			'1'      => Strings::get( 'Every minute' ),
			'2'      => Strings::get( 'Every 2 minutes' ),
			'5'      => Strings::get( 'Every 5 minutes' ),
			'15'     => Strings::get( 'Every 15 minutes' ),
			'30'     => Strings::get( 'Every 30 minutes' ),
			'hourly' => Strings::get( 'Hourly' ),
			'daily'  => Strings::get( 'Daily' ),
		);
		$intervals = array();
		foreach ( self::INTERVALS as $key => $details ) {
			$intervals[ $key ] = array(
				'label'   => isset( $labels[ $key ] ) ? $labels[ $key ] : $details[0],
				'seconds' => $details[1],
			);
		}

		return $intervals;
	}

	/**
	 * Cron hook for this plugin prefix.
	 *
	 * @return string
	 */
	public function hook() {
		return $this->store->prefix() . 'fetch';
	}

	/**
	 * Register custom schedules. Call on the cron_schedules filter.
	 *
	 * @return void
	 */
	public function register_intervals() {
		add_filter( 'cron_schedules', array( $this, 'add_intervals' ) );
	}

	/**
	 * Cron schedules filter callback.
	 *
	 * @param array<mixed> $schedules Existing schedules.
	 * @return array<mixed>
	 */
	public function add_intervals( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}

		foreach ( self::INTERVALS as $key => $details ) {
			$name               = $this->interval_name( $key );
			$schedules[ $name ] = array(
				'interval' => $details[1],
				'display'  => 'Cokama: ' . $details[0],
			);
		}

		return $schedules;
	}

	/**
	 * Schedule name for an interval key.
	 *
	 * @param string $interval Interval key.
	 * @return string
	 */
	public function interval_name( $interval ) {
		$interval = $this->valid_interval( $interval );

		return $this->store->prefix() . 'interval_' . $interval;
	}

	/**
	 * Schedule a source.
	 *
	 * @param string $source_id Source id.
	 * @param string $interval  Interval key.
	 * @return bool
	 */
	public function schedule( $source_id, $interval ) {
		$interval = $this->valid_interval( $interval );
		$seconds  = self::INTERVALS[ $interval ][1];

		$this->unschedule( $source_id );

		$scheduled = wp_schedule_event( time() + $seconds, $this->interval_name( $interval ), $this->hook(), array( $source_id ) );
		if ( false === $scheduled ) {
			return false;
		}

		$this->store->update_option( 'schedule_' . $source_id, $interval );

		return true;
	}

	/**
	 * Remove a source's event.
	 *
	 * @param string $source_id Source id.
	 * @return void
	 */
	public function unschedule( $source_id ) {
		wp_clear_scheduled_hook( $this->hook(), array( $source_id ) );
		$this->store->delete_option( 'schedule_' . $source_id );
	}

	/**
	 * Whether a source has an event.
	 *
	 * @param string $source_id Source id.
	 * @return bool
	 */
	public function is_scheduled( $source_id ) {
		return false !== wp_next_scheduled( $this->hook(), array( $source_id ) );
	}

	/**
	 * Stored interval for a source.
	 *
	 * @param string $source_id Source id.
	 * @return string|null
	 */
	public function interval_for( $source_id ) {
		$interval = $this->store->get_option( 'schedule_' . $source_id );

		return is_string( $interval ) && isset( self::INTERVALS[ $interval ] ) ? $interval : null;
	}

	/**
	 * Acquire the per-source lock.
	 *
	 * @param string   $source_id Source id.
	 * @param int|null $ttl       Lock lifetime in seconds.
	 * @return bool
	 */
	public function acquire( $source_id, $ttl = null ) {
		$ttl   = null === $ttl ? 300 : max( 30, (int) $ttl );
		$key   = $this->store->option_name( 'lock_' . $source_id );
		$token = uniqid( 'kic', true );
		$value = array(
			'token'  => $token,
			'expiry' => time() + $ttl,
		);

		if ( add_option( $key, $value, '', false ) ) {
			$this->lock_token = $token;

			return true;
		}

		$existing = get_option( $key );
		if ( is_array( $existing ) && isset( $existing['expiry'] ) && (int) $existing['expiry'] < time() ) {
			update_option( $key, $value, false );
			$this->lock_token = $token;

			return true;
		}

		return false;
	}

	/**
	 * Release the lock held by this instance.
	 *
	 * @param string $source_id Source id.
	 * @return void
	 */
	public function release( $source_id ) {
		$key      = $this->store->option_name( 'lock_' . $source_id );
		$existing = get_option( $key );
		if ( is_array( $existing ) && null !== $this->lock_token && isset( $existing['token'] ) && $existing['token'] === $this->lock_token ) {
			delete_option( $key );
		}

		$this->lock_token = null;
	}

	/**
	 * Wire the cron hook to a fetch callback with locking and a heartbeat.
	 *
	 * @param callable $callback Receives the source id.
	 * @return void
	 */
	public function dispatch( callable $callback ) {
		add_action(
			$this->hook(),
			function ( $source_id ) use ( $callback ) {
				$source_id = (string) $source_id;
				( new CronHealth( $this->store ) )->beat();

				$interval = $this->interval_for( $source_id );
				$seconds  = null !== $interval ? self::INTERVALS[ $interval ][1] : 300;
				if ( ! $this->acquire( $source_id, max( 60, $seconds ) * 2 ) ) {
					return;
				}

				try {
					call_user_func( $callback, $source_id );
				} finally {
					$this->release( $source_id );
				}
			},
			10,
			1
		);
	}

	/**
	 * Remove every event this prefix created.
	 *
	 * Called from a plugin's deactivation hook.
	 *
	 * @param string $prefix Plugin prefix.
	 * @return int Number of events removed.
	 */
	public static function unschedule_all( $prefix ) {
		$prefix = (string) $prefix;
		$hook   = $prefix . 'fetch';
		$cron   = _get_cron_array();
		$count  = 0;

		if ( is_array( $cron ) ) {
			foreach ( $cron as $timestamp => $hooks ) {
				if ( ! is_array( $hooks ) || ! isset( $hooks[ $hook ] ) || ! is_array( $hooks[ $hook ] ) ) {
					continue;
				}
				foreach ( $hooks[ $hook ] as $event ) {
					$args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array( '' );
					if ( wp_unschedule_event( $timestamp, $hook, $args ) ) {
						++$count;
					}
				}
			}
		}

		wp_clear_scheduled_hook( $hook );

		return $count;
	}

	/**
	 * Validate an interval key.
	 *
	 * @param string $interval Interval.
	 * @return string
	 */
	private function valid_interval( $interval ) {
		$interval = (string) $interval;

		return isset( self::INTERVALS[ $interval ] ) ? $interval : 'hourly';
	}
}
