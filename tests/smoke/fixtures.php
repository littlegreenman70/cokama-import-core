<?php
/**
 * Fixture smoke checks, run with wp eval-file.
 *
 * @package CokamaSmoke
 */

$failures = array();
$report   = array();

foreach ( array( 'One' => 'one', 'Two' => 'two' ) as $class_suffix => $label ) {
	$class = 'CokamaSmoke\\' . $class_suffix . '\\Smoke';
	$data  = $class::fixtures();
	$html  = $class::render();

	$report[ $label ] = $data;

	if ( empty( $data['styled.xlsx']['rows'] ) || empty( $data['classes-timetable.xlsx']['rows'] ) ) {
		$failures[] = $label . ': spreadsheet fixtures produced no rows';
	}
	if ( '' === $data['styled.xlsx']['text'] ) {
		$failures[] = $label . ': styled.xlsx has no formatted text';
	}
	if ( 0 !== strpos( $data['bad.xlsx'], 'refused:' ) ) {
		$failures[] = $label . ': bad.xlsx was not refused';
	}
	if ( 0 !== strpos( $data['big.csv'], 'refused:' ) ) {
		$failures[] = $label . ': big.csv was not refused';
	}
	if ( false === strpos( $html, '<table>' ) || false === strpos( $html, '</table>' ) ) {
		$failures[] = $label . ': render produced no table';
	}
	if ( '' === $data['html'] || false !== strpos( $data['html'], '<b>' ) ) {
		$failures[] = $label . ': sanitiser left markup';
	}
	if ( "'" !== substr( $data['csv'], 0, 1 ) ) {
		$failures[] = $label . ': CSV guard did not prefix the cell';
	}
}

echo wp_json_encode(
	array(
		'ok'     => empty( $failures ),
		'errors' => $failures,
		'report' => $report,
	)
), "\n";

if ( ! empty( $failures ) ) {
	exit( 1 );
}
