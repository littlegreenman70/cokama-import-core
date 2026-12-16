<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cokama\Import\Tests
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$kic_suite = getenv( 'KIC_TESTSUITE' );
if ( ! $kic_suite ) {
	$kic_suite = 'unit';
}

if ( 'integration' === $kic_suite ) {
	$kic_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $kic_wp_tests ) {
		$kic_wp_tests = dirname( __DIR__ ) . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $kic_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$kic_wp_tests}. Run bin/install-wp-tests.sh first.\n" );
		exit( 1 );
	}

	require_once $kic_wp_tests . '/includes/functions.php';
	require_once $kic_wp_tests . '/includes/bootstrap.php';
}
