<?php
/**
 * Cron health.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Schedule;

use Cokama\Import\Storage\Store;
use Cokama\Import\Support\Strings;

/**
 * Reports whether imports are actually being run.
 *
 * WordPress only runs wp-cron.php when a page is loaded, so a quiet site never
 * fetches. This class records each engine cron run (heartbeat) and explains
 * the server cron line needed for intervals under 15 minutes.
 */
final class CronHealth {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Build the reporter.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Record that a cron run reached the engine.
	 *
	 * @return void
	 */
	public function beat() {
		$this->store->update_option( 'cron_last_run', time() );
	}

	/**
	 * Last engine cron run.
	 *
	 * @return int|null
	 */
	public function last_run() {
		$last = $this->store->get_option( 'cron_last_run' );

		return is_numeric( $last ) ? (int) $last : null;
	}

	/**
	 * Full plain-English health report.
	 *
	 * @return array<mixed>
	 */
	public function report() {
		$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$last     = $this->last_run();
		$age      = null === $last ? null : max( 0, time() - $last );
		$recent   = null !== $age && $age < 900;

		if ( $disabled && $recent ) {
			$message = Strings::get( 'WP-Cron is off and a server cron is reaching the imports.' );
		} elseif ( $disabled ) {
			$message = Strings::get( 'WP-Cron is off and no server cron has reached the imports yet. Add the server cron line below.' );
		} elseif ( $recent ) {
			$message = Strings::get( 'Imports are running through WP-Cron.' );
		} elseif ( null === $last ) {
			$message = Strings::get( 'No import has run yet. WP-Cron only runs when the site gets a page view; add a server cron for reliability.' );
		} else {
			$message = Strings::get( 'WP-Cron has not run an import recently. Low-traffic sites should add the server cron line below.' );
		}

		return array(
			'disable_wp_cron' => $disabled,
			'last_run'        => $last,
			'age'             => $age,
			'looks_ok'        => $recent,
			'message'         => $message,
			'curl_command'    => 'curl -s ' . $this->cron_url() . ' > /dev/null 2>&1',
			'wget_command'    => 'wget -q -O - ' . $this->cron_url() . ' > /dev/null 2>&1',
		);
	}

	/**
	 * Public wp-cron URL.
	 *
	 * @return string
	 */
	public function cron_url() {
		$url = function_exists( 'site_url' ) ? site_url( 'wp-cron.php' ) : '';

		return '' !== $url ? $url : 'https://example.com/wp-cron.php';
	}

	/**
	 * One-line server cron command for the site.
	 *
	 * @param string $schedule Five-field cron schedule, e.g. every five minutes.
	 * @return string
	 */
	public function crontab_line( $schedule = '*/5 * * * *' ) {
		return $schedule . ' curl -s ' . $this->cron_url() . ' > /dev/null 2>&1';
	}
}
