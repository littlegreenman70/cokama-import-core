<?php
/**
 * Assert the live source state, run with wp eval-file.
 *
 * Environment:
 * - KIC_SMOKE_NS: one or two.
 * - KIC_EXPECT_STATUS, KIC_EXPECT_STALE, KIC_EXPECT_NOTICES, KIC_EXPECT_MODE.
 *
 * @package CokamaSmoke
 */

$namespace = 'One' === getenv( 'KIC_SMOKE_NS' ) ? 'One' : 'Two';
$class     = 'CokamaSmoke\\' . $namespace . '\\Smoke';
$state     = $class::state();

$expected = array(
	'status'  => (string) getenv( 'KIC_EXPECT_STATUS' ),
	'stale'   => '1' === (string) getenv( 'KIC_EXPECT_STALE' ),
	'notices' => (int) getenv( 'KIC_EXPECT_NOTICES' ),
	'mode'    => (string) getenv( 'KIC_EXPECT_MODE' ),
);

$failures = array();
if ( '' !== $expected['status'] && $state['result'] !== $expected['status'] ) {
	$failures[] = 'last result ' . $state['result'] . ' is not ' . $expected['status'];
}
if ( $state['stale'] !== $expected['stale'] ) {
	$failures[] = 'stale is ' . wp_json_encode( $state['stale'] ) . ' not ' . wp_json_encode( $expected['stale'] );
}
if ( $state['notices'] !== $expected['notices'] ) {
	$failures[] = 'notices is ' . $state['notices'] . ' not ' . $expected['notices'];
}
if ( '' !== $expected['mode'] && $state['state'] !== $expected['mode'] ) {
	$failures[] = 'alert state ' . $state['state'] . ' is not ' . $expected['mode'];
}

echo wp_json_encode(
	array(
		'ok'      => empty( $failures ),
		'errors'  => $failures,
		'state'   => $state,
		'expect'  => $expected,
	)
), "\n";

if ( ! empty( $failures ) ) {
	exit( 1 );
}
