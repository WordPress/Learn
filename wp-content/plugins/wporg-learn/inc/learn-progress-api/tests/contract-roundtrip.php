<?php
/**
 * Contract round-trip test (C-13): Response\build_body() -> WPCPM_Learn_Client::parse().
 *
 * Runs via WP-CLI on the local Learn site:
 *   studio wp eval-file wp-content/plugins/learn-progress-api/tests/contract-roundtrip.php
 *
 * Looks for the Dashboard client class three folders above `tests/`
 * (`dashboard/includes/modules/class-wpcpm-learn-client.php`), so it only runs
 * from a `learn-link` checkout linked into the Learn site. Without it, as in
 * `WordPress/Learn` (#77), it says so and exits with status 2, which
 * `run-all.php` counts as skipped.
 *
 * @package WPOrg_Learn\Learn_Progress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/lib.php';
require_once dirname( __DIR__ ) . '/inc/dates.php';
require_once dirname( __DIR__ ) . '/inc/reader.php';
require_once dirname( __DIR__ ) . '/inc/response.php';
require_once dirname( __DIR__ ) . '/inc/clients.php';

use WPOrg_Learn\Learn_Progress\Clients;
use WPOrg_Learn\Learn_Progress\Response;

$tests_real_dir = realpath( __DIR__ );
$client_file    = $tests_real_dir
	? dirname( $tests_real_dir, 3 ) . '/dashboard/includes/modules/class-wpcpm-learn-client.php'
	: '';

if ( ! $client_file || ! is_file( $client_file ) ) {
	echo "SKIP contract-roundtrip.php: the Dashboard client class was not found at: {$client_file}\n     Run it from a learn-link checkout linked into the Learn site.\n\nSKIPPED (0 checks)\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	exit( 2 );
}

require_once $client_file;

$client = Clients\get( 'wpcredits' );
if ( ! ck( 'C-13: wpcredits client is registered', is_array( $client ), true ) ) {
	test_summary();
}

$learner_numbers = array( 4, 7, 11, 14, 17 );

echo "Running C-13 contract round-trip tests...\n\n";

foreach ( $learner_numbers as $num ) {
	$login = sprintf( 'learnlink-learner-%02d', $num );
	$user  = get_user_by( 'login', $login );

	if ( ! ck( "C-13 {$login}: user exists", $user instanceof WP_User, true ) ) {
		continue;
	}

	$body = Response\build_body( $user, $client );
	if ( ! ck( "C-13 {$login}: build_body() succeeds", ! is_wp_error( $body ) && is_array( $body ), true ) ) {
		continue;
	}

	$parsed = WPCPM_Learn_Client::parse( $body );
	if ( ! ck( "C-13 {$login}: WPCPM_Learn_Client::parse() returns array (no WP_Error)", ! is_wp_error( $parsed ) && is_array( $parsed ), true ) ) {
		continue;
	}

	ck(
		"C-13 {$login}: username matches",
		$parsed['username'],
		$user->user_login
	);

	$expected_ids = array_map(
		static function ( $course ) {
			return (int) $course['course_id'];
		},
		$body['courses']
	);

	ck(
		"C-13 {$login}: parsed course IDs match response",
		array_keys( $parsed['courses'] ),
		$expected_ids
	);

	foreach ( $body['courses'] as $course ) {
		$course_id = (int) $course['course_id'];
		if ( ! isset( $parsed['courses'][ $course_id ] ) ) {
			ck( "C-13 {$login} course {$course_id}: present in parsed output", false, true );
			continue;
		}

		$parsed_course = $parsed['courses'][ $course_id ];

		ck(
			"C-13 {$login} course {$course_id}: status matches ({$course['status']})",
			$parsed_course['status'],
			$course['status']
		);

		ck(
			"C-13 {$login} course {$course_id}: percentage matches ({$course['progress_percent']})",
			$parsed_course['percent'],
			$course['progress_percent']
		);

		ck(
			"C-13 {$login} course {$course_id}: lesson count matches",
			count( $parsed_course['lessons'] ),
			count( $course['lessons'] )
		);
	}
}

test_summary();
