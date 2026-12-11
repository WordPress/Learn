<?php
/**
 * Learn Progress API: a learner's own course progress, read-only, for the WordPress Credits program.
 *
 * Loads the module's files, in dependency order. The module is never activated, so it has no
 * plugin header and no activation hook: after deploying, run `wp rewrite flush` once, or
 * /learn-link/authorize/ answers 404 until the rewrite rules are flushed.
 *
 * Nothing here answers a request until the `learn_progress_clients` filter registers a client.
 *
 * @package WPOrg_Learn\Learn_Progress
 */

namespace WPOrg_Learn\Learn_Progress;

defined( 'WPINC' ) || die();

load_files();

/**
 * Load the module's files.
 */
function load_files() {
	$files = array(
		'dates',
		'reader',
		'clients',
		'grants',
		'tokens',
		'response',
		'context',
		'rate',
		'rest',
		'exchange',
		'authorize',
		'privacy',
		'connections',
	);

	foreach ( $files as $file ) {
		require_once __DIR__ . '/inc/' . $file . '.php';
	}
}
