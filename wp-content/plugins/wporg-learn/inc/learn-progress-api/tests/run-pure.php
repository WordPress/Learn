<?php
/**
 * Run every pure unit test suite for Learn Progress API in its own PHP process.
 *
 * Runs without WordPress:
 *   php learn/learn-progress-api/tests/run-pure.php
 *
 * @package WPOrg_Learn\Learn_Progress
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$suites = array(
	'test-dates.php',
	'test-reader-pure.php',
	'test-response-pure.php',
	'test-tokens-pure.php',
	'test-compare-storage-pure.php',
);

$results       = array();
$total_checks  = 0;
$failed_suites = array();

echo "Running pure Learn Progress API test suites...\n\n";

foreach ( $suites as $suite ) {
	$suite_path = __DIR__ . DIRECTORY_SEPARATOR . $suite;
	if ( ! is_file( $suite_path ) ) {
		$results[] = array(
			'suite'  => $suite,
			'status' => 'FAIL',
			'checks' => 0,
			'detail' => 'Missing file',
		);
		$failed_suites[] = $suite;
		continue;
	}

	$command   = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $suite_path ) . ' 2>&1';
	$lines     = array();
	$exit_code = 0;
	exec( $command, $lines, $exit_code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- CLI test runner spawning isolated PHP processes.

	$output = implode( "\n", $lines );
	$checks = 0;
	$detail = '';

	if ( preg_match( '/ALL PASS \((\d+) checks\)/', $output, $matches ) ) {
		$checks = (int) $matches[1];
	} elseif ( preg_match( '/FAILED \((\d+) of (\d+) checks failed\)/', $output, $matches ) ) {
		$checks = (int) $matches[2];
		$detail = $matches[1] . ' failed';
	} else {
		$detail = 'Exit code ' . $exit_code;
	}

	$passed        = ( 0 === $exit_code ) && ( '' === $detail );
	$total_checks += $checks;

	if ( ! $passed ) {
		$failed_suites[] = $suite;
	}

	$results[] = array(
		'suite'  => $suite,
		'status' => $passed ? 'PASS' : 'FAIL',
		'checks' => $checks,
		'detail' => $detail,
		'output' => $output,
	);
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI test runner output, not HTML.
printf( "%-32s %-6s %8s  %s\n", 'Suite', 'Status', 'Checks', 'Detail' );
echo str_repeat( '-', 64 ) . "\n";

foreach ( $results as $row ) {
	printf(
		"%-32s %-6s %8d  %s\n",
		$row['suite'],
		$row['status'],
		$row['checks'],
		$row['detail']
	);
}

foreach ( $results as $row ) {
	if ( 'FAIL' === $row['status'] && ! empty( $row['output'] ) ) {
		echo "\n--- Output from {$row['suite']} ---\n";
		echo $row['output'] . "\n";
	}
}
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

$suite_count = count( $suites );
echo "\n";

if ( empty( $failed_suites ) ) {
	echo "ALL PASS ({$suite_count} suites, {$total_checks} checks)\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	exit( 0 );
}

$failed_count = count( $failed_suites );
$failed_list  = implode( ', ', $failed_suites );
echo "FAILED ({$failed_count} of {$suite_count} suites failed: {$failed_list}; {$total_checks} checks)\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
exit( 1 );
