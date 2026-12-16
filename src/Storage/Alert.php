<?php
/**
 * Failure alerts.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Storage;

use Cokama\Import\Support\Filters;
use Cokama\Import\Support\Strings;

/**
 * Sends one email and one admin notice when a source breaks, and one
 * "recovered" message when it comes back.
 *
 * Repeated failures stay silent. The state lives in one option per plugin
 * prefix so a source that fails on every cron run cannot flood an inbox.
 */
final class Alert {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Build the alert service.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Check a fetch result and notify only on a state change.
	 *
	 * @param string       $source_id Source id.
	 * @param bool         $ok        Whether the fetch succeeded.
	 * @param string       $message   Short message for the site owner.
	 * @param array<mixed> $context   Optional: name.
	 * @return string|null failing, recovered or null.
	 */
	public function check( $source_id, $ok, $message = '', array $context = array() ) {
		$states  = $this->store->get_option( 'alert_state', array() );
		$states  = is_array( $states ) ? $states : array();
		$current = isset( $states[ $source_id ] ) ? (string) $states[ $source_id ] : 'ok';

		if ( $ok ) {
			if ( 'failing' !== $current ) {
				return null;
			}
			$states[ $source_id ] = 'ok';
			$this->store->update_option( 'alert_state', $states );

			$this->notice( 'recovered', $source_id, $context, $message );
			$this->email( 'recovered', $source_id, $context, $message );

			return 'recovered';
		}

		if ( 'failing' === $current ) {
			return null;
		}

		$states[ $source_id ] = 'failing';
		$this->store->update_option( 'alert_state', $states );

		$this->notice( 'failing', $source_id, $context, $message );
		$this->email( 'failing', $source_id, $context, $message );

		return 'failing';
	}

	/**
	 * Pending admin notices, newest first.
	 *
	 * @return array<mixed>
	 */
	public function notices() {
		$notices = $this->store->get_option( 'alert_notices', array() );
		if ( ! is_array( $notices ) ) {
			return array();
		}

		return array_values( $notices );
	}

	/**
	 * Remove every pending notice.
	 *
	 * @return void
	 */
	public function clear_notices() {
		$this->store->delete_option( 'alert_notices' );
	}

	/**
	 * Current state of a source.
	 *
	 * @param string $source_id Source id.
	 * @return string ok or failing.
	 */
	public function state( $source_id ) {
		$states = $this->store->get_option( 'alert_state', array() );
		if ( is_array( $states ) && isset( $states[ $source_id ] ) && 'failing' === $states[ $source_id ] ) {
			return 'failing';
		}

		return 'ok';
	}

	/**
	 * Queue an admin notice.
	 *
	 * @param string       $level     failing or recovered.
	 * @param string       $source_id Source id.
	 * @param array<mixed> $context   Context.
	 * @param string       $message   Message.
	 * @return void
	 */
	private function notice( $level, $source_id, array $context, $message ) {
		$notices = $this->notices();
		$name    = isset( $context['name'] ) && '' !== $context['name'] ? (string) $context['name'] : $source_id;

		array_unshift(
			$notices,
			array(
				'time'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'source_id' => $source_id,
				'name'      => $name,
				'level'     => $level,
				'message'   => (string) $message,
			)
		);

		$this->store->update_option( 'alert_notices', array_slice( $notices, 0, 10 ) );
	}

	/**
	 * Send one email.
	 *
	 * @param string       $level     failing or recovered.
	 * @param string       $source_id Source id.
	 * @param array<mixed> $context   Context.
	 * @param string       $message   Message.
	 * @return bool
	 */
	private function email( $level, $source_id, array $context, $message ) {
		if ( ! function_exists( 'wp_mail' ) ) {
			return false;
		}

		$name      = isset( $context['name'] ) && '' !== $context['name'] ? (string) $context['name'] : $source_id;
		$recipient = Filters::value( 'alert_recipient', get_option( 'admin_email' ) );
		if ( ! is_string( $recipient ) || '' === $recipient ) {
			return false;
		}

		if ( 'recovered' === $level ) {
			$subject = Strings::format( 'Import recovered: %s', $name );
			$body    = Strings::format( "The import \"%1\$s\" is working again.\n\n%2\$s\n", $name, (string) $message );
		} else {
			$subject = Strings::format( 'Import failed: %s', $name );
			$body    = Strings::format( "The import \"%1\$s\" has stopped working. The last good data is still on the site.\n\n%2\$s\n", $name, (string) $message );
		}

		$subject = (string) Filters::value( 'alert_subject', $subject );

		return (bool) wp_mail( $recipient, $subject, $body );
	}
}
