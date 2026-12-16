<?php
/**
 * Plugin Name: Cokama smoke two
 * Description: Throwaway smoke test for the prefixed cokama/import-core copy.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * Author: iWorks Ireland
 * License: GPL-2.0-or-later
 *
 * @package CokamaSmoke\Two
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/vendor-prefixed/autoload.php';
require_once __DIR__ . '/src/Smoke.php';

add_filter(
	'cokama_import_allow_private_hosts',
	static function () {
		return true;
	}
);
add_filter(
	'cokama_import_allow_http',
	static function () {
		return true;
	}
);

// The smoke fixture server is a private address in Docker and on the test host.
add_filter( 'http_request_host_is_external', '__return_true' );

add_action( 'cokama_smoke_two_fetch', array( 'CokamaSmoke\Two\Smoke', 'cron_fetch' ) );

// Custom cron intervals must be registered on every load, not only on activation.
CokamaSmoke\Two\Smoke::activate();

register_activation_hook(
	__FILE__,
	static function () {
		CokamaSmoke\Two\Smoke::activate();
	}
);
register_deactivation_hook(
	__FILE__,
	static function () {
		CokamaSmoke\Two\Smoke::deactivate();
	}
);
