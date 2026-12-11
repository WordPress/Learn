<?php
/**
 * Run every Learn Progress API integration suite and contract round-trip in its own WP-CLI process.
 *
 * Runs via WP-CLI on the local Learn site:
 *   studio wp eval-file wp-content/plugins/learn-progress-api/tests/run-all.php
 *
 * `compare-storage.php` is excluded because it requires a throwaway site.
 *
 * @package WPOrg_Learn\Learn_Progress
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WP_CLI' ) ) {
	exit( 1 );
}

$suites = array(
	'integration-reader.php',
	'integration-me.php',
	'integration-grants.php',
	'integration-authorize.php',
	'integration-token.php',
	'integration-bearer.php',
	'integration-connections.php',
	'integration-privacy.php',
	'contract-roundtrip.php',
);

$results       = array();
$total_checks  = 0;
$failed_suites = array();

echo "Running Learn Progress API integration suites...\n\n";

foreach ( $suites as $suite ) {
	$suite_path = __DIR__ . DIRECTORY_SEPARATOR . $suite;
	if ( ! is_file( $suite_path ) ) {
		$results[] = array(
			'suite'  => $suite,
			'status' => 'FAIL',
			'checks' => 0,
			'detail' => 'Missing file',
			'output' => '',
		);
		$failed_suites[] = $suite;
		continue;
	}

	$res = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( $suite_path ),
		array(
			'return'     => 'all',
			'exit_error' => false,
		)
	);

	$output    = trim( (string) $res->stdout . "\n" . (string) $res->stderr );
	$exit_code = (int) $res->return_code;
	$checks    = 0;
	$detail    = '';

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
	if ( 'FAIL' === $row['status'] && '' !== $row['output'] ) {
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
