<?php
/**
 * Outdated comments check for the Learn Progress API reader (#73).
 *
 * Throwaway site only. Sensei must read progress from its tables: the tables storage,
 * synchronization and the tables repository all on. The check completes one lesson in
 * the tables only, so the comments are outdated on purpose, and expects the reader to
 * report the latest progress.
 *
 * In Sensei 4.26.4 to 4.28.0 the comments cannot fall behind on their own: Sensei reads
 * the tables only while synchronization is on, and every lesson save also goes to the
 * comments. This check stands in for a Sensei that reads the tables without it.
 *
 * Expected to fail while the reader takes lesson statuses from the comments through
 * Sensei_Utils::user_lesson_status() (decision record 006). Not part of run-all.php.
 * Results: learn/docs/sensei-storage.md, section 5.6.
 *
 * Runs via WP-CLI on the throwaway site:
 *   studio wp eval-file wp-content/plugins/learn-progress-api/tests/stale-comments.php --path="C:\Studio\learn-link-tables"
 *
 * @package WPOrg_Learn\Learn_Progress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/inc/dates.php';
require_once dirname( __DIR__ ) . '/inc/reader.php';
require_once __DIR__ . '/lib.php';

use Sensei\Internal\Student_Progress\Lesson_Progress\Repositories\Tables_Based_Lesson_Progress_Repository;
use WPOrg_Learn\Learn_Progress\Reader;

global $wpdb;

echo "LEARN LINK - OUTDATED COMMENTS CHECK (throwaway site only)\n\n";

// 1. The site must read progress from the tables.
$config = Sensei()->progress_storage_configuration;
$ready  = ck( 'Sensei reads progress from the tables', $config->is_table_reading_enabled(), true );
$ready  = ck( 'synchronization back to comments is on', $config->is_dual_write_enabled(), true ) && $ready;
if ( ! $ready ) {
	echo "Not a tables site. See learn/docs/sensei-storage.md, section 5.6.\n";
	test_summary();
}

// 2. An enrolled learner with no lesson activity, and a lesson without a quiz.
$user   = get_user_by( 'login', 'learnlink-learner-04' );
$course = get_page_by_path( 'learn-link-test-course', OBJECT, 'course' );
if ( ! ck( 'seeded learner 04 and the test course exist', $user && $course, true ) ) {
	test_summary();
}
$user_id   = (int) $user->ID;
$course_id = (int) $course->ID;

$lesson_id = 0;
foreach ( (array) Sensei()->course->course_lessons( $course_id, 'publish', 'ids' ) as $candidate ) {
	if ( ! Sensei_Lesson::lesson_quiz_has_questions( $candidate ) ) {
		$lesson_id = (int) $candidate;
		break;
	}
}
if ( ! ck( 'the course has a lesson without a quiz', $lesson_id > 0, true ) ) {
	test_summary();
}
if ( ! ck( 'learner 04 has no progress on that lesson yet', Sensei()->lesson_progress_repository->get( $lesson_id, $user_id ), null ) ) {
	test_summary();
}

// 3. Complete the lesson in the tables only: the comments are now outdated on purpose.
$tables   = new Tables_Based_Lesson_Progress_Repository( $wpdb );
$progress = $tables->create( $lesson_id, $user_id );
$progress->complete( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
$tables->save( $progress );

$latest = Sensei()->lesson_progress_repository->get( $lesson_id, $user_id );
ck( 'Sensei reports the lesson complete', $latest && $latest->is_complete(), true );
ck( 'the comments are outdated: no lesson status comment', empty( Sensei_Utils::user_lesson_status( $lesson_id, $user_id ) ), true );

// 4. Read the course, then clean up before any reader check, so the check can run again even
// when the reader fails.
$read = Reader\read_course( $user_id, $course_id );

$tables->delete( $progress );
ck( 'clean-up removed the tables row', $tables->get( $lesson_id, $user_id ), null );

// 5. The reader must report the latest progress. A WP_Error is not an array, so every check fails.
$row = null;
foreach ( is_array( $read ) ? $read['lessons'] : array() as $lesson ) {
	if ( (int) $lesson['lesson_id'] === $lesson_id ) {
		$row = $lesson;
	}
}
ck( 'the reader lists the lesson', null !== $row, true );
ck( 'the reader reports the lesson complete', $row['status'] ?? null, 'complete' );
ck( 'the reader gives the completion date', null !== ( $row['completed_at'] ?? null ), true );
ck( 'the reader reports the course in progress', is_array( $read ) ? ( $read['status'] ?? null ) : null, 'in-progress' );

test_summary();
