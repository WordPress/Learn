<?php

namespace WPOrg_Learn\Sensei;

use WP_Post;
use Sensei_Course, Sensei_Course_Enrolment, Sensei_Lesson, Sensei_Reports_Overview_Service_Courses, WooThemes_Sensei_Certificates;
use Sensei\Admin\Content_Duplicators\Post_Duplicator;

defined( 'WPINC' ) || die();

/**
 * Actions and filters.
 */
add_filter( 'sensei_user_quiz_status', __NAMESPACE__ . '\quiz_status_message', 10, 2 );
add_action( 'template_redirect', __NAMESPACE__ . '\course_autoenrollment_from_quiz' );
add_action( 'sensei_single_course_content_inside_after', __NAMESPACE__ . '\remove_single_course_lessons_title', 1 );
add_filter( 'sensei_load_default_supported_theme_wrappers', '__return_false' );
add_action( 'sensei_before_main_content', __NAMESPACE__ . '\theme_wrapper_start' );
add_action( 'sensei_after_main_content', __NAMESPACE__ . '\theme_wrapper_end' );
add_action( 'init', __NAMESPACE__ . '\wporg_correct_sensei_slugs', 9 );
add_action( 'template_redirect', __NAMESPACE__ . '\restrict_my_courses_page_access' );
add_filter( 'sensei_login_url', __NAMESPACE__ . '\sensei_login_url', 20, 2 );
add_filter( 'sensei_registration_url', __NAMESPACE__ . '\sensei_registration_url', 20, 2 );
// Disable the Sensei user register page, use the WordPress registration page, see 'sensei_registration_url' filter.
add_filter( 'sensei_use_wp_register_link', '__return_true' );
// Repalce the Sensei login/register form contents.
add_action( 'sensei_login_form_before', __NAMESPACE__ . '\sensei_login_form_before' );
add_action( 'sensei_register_form_start', __NAMESPACE__ . '\sensei_register_form_start' );
// Disable Sensei user login & creation.
add_filter( 'init', __NAMESPACE__ . '\block_login_register_actions', 1 );

// Don't create certificate reservations for non-templated certificates.
add_action( 'init', __NAMESPACE__ . '\disable_certificate_reservations' );

// Give duplicated lessons their own quiz questions instead of sharing the original's.
add_action( 'added_post_meta', __NAMESPACE__ . '\unshare_duplicated_quiz_question', 10, 4 );
add_filter( 'sensei_duplicate_post_ignore_meta', __NAMESPACE__ . '\detach_duplicated_lesson_from_course', 10, 3 );

// Compute course average grades in the background, since the query can take tens of seconds.
add_action( 'wporg_learn_update_course_average_grades', __NAMESPACE__ . '\schedule_course_average_grade_updates' );
add_action( 'wporg_learn_update_course_average_grade', __NAMESPACE__ . '\update_course_average_grade' );
add_filter( 'sensei_duplicate_post_ignore_meta', __NAMESPACE__ . '\skip_duplicating_course_average_grade' );

// Let the lessons REST endpoint be filtered by course.
add_filter( 'rest_lesson_collection_params', __NAMESPACE__ . '\add_course_rest_param' );
add_filter( 'rest_lesson_query', __NAMESPACE__ . '\filter_rest_lessons_by_course', 10, 2 );

if ( ! wp_next_scheduled( 'wporg_learn_update_course_average_grades' ) ) {
	wp_schedule_event( time(), 'daily', 'wporg_learn_update_course_average_grades' );
}

/**
 * Slugs in Sensei are translatable, which won't work for our site and the language switcher.
 *
 * This resets all slugs to their default values, regardless of what the translation comes up with.
 *
 * @return void
 */
function wporg_correct_sensei_slugs() {
	add_filter( 'sensei_course_slug', function () {
		return 'course';
	} );
	add_filter( 'sensei_lesson_slug', function () {
		return 'lesson';
	} );
	add_filter( 'sensei_quiz_slug', function () {
		return 'quiz';
	} );
	add_filter( 'sensei_question_slug', function () {
		return 'question';
	} );
	add_filter( 'sensei_multiple_question_slug', function () {
		return 'multiple_question';
	} );
	add_filter( 'sensei_messages_slug', function () {
		return 'messages';
	} );
	add_filter( 'sensei_course_category_slug', function () {
		return 'course-category';
	} );
	add_filter( 'sensei_quiz_type_slug', function () {
		return 'quiz-type';
	} );
	add_filter( 'sensei_question_type_slug', function () {
		return 'question-type';
	} );
	add_filter( 'sensei_question_category_slug', function () {
		return 'question-category';
	} );
	add_filter( 'sensei_lesson_tag_slug', function () {
		return 'lesson-tag';
	} );
}

/**
 * Modify the status message so that logging in takes precedence over enrolling in the course.
 *
 * This sets the stage for auto-enrolling in a course when a quiz page is visited while logged in.
 *
 * @param array $status
 * @param int   $lesson_id
 *
 * @return array
 */
function quiz_status_message( $status, $lesson_id ) {
	if ( ! is_user_logged_in() ) {
		$quiz_id = Sensei()->lesson->lesson_quizzes( $lesson_id );

		$status = array(
			'status' => 'login_required',
			'box_class' => 'info',
			'message' => sprintf(
				__( 'You must be <a href="%s">logged in</a> to take this quiz.', 'wporg-learn' ),
				wp_login_url( apply_filters( 'the_permalink', get_permalink( $quiz_id ), $quiz_id ) )
			),
			'extra' => '',
		);
	}

	return $status;
}

/**
 * Enroll a logged-in user in a course when they visit a quiz page.
 *
 * Applies the same enrollment policy as Sensei's own "Take Course" handler
 * (Sensei_Frontend::sensei_course_start()), so a quiz URL can't enroll users
 * the course page would turn away.
 *
 * @return void
 */
function course_autoenrollment_from_quiz() {
	if ( is_single() && 'quiz' === get_post_type() && is_user_logged_in() ) {
		$quiz = get_post();
		$lesson = get_post( $quiz->post_parent );
		$course_id = intval( $lesson->_lesson_course );
		$user_id = get_current_user_id();

		if (
			! $course_id
			|| ! Sensei_Course::can_current_user_manually_enrol( $course_id )
			|| ! Sensei_Course::is_prerequisite_complete( $course_id )
			|| post_password_required( $course_id )
			// Learners an admin removed must re-enroll deliberately from the course page.
			|| Sensei_Course_Enrolment::get_course_instance( $course_id )->is_learner_removed( $user_id )
		) {
			return;
		}

		/** This filter is documented in wp-content/plugins/sensei-lms/includes/class-sensei-frontend.php */
		$enrol = apply_filters(
			'sensei_frontend_learner_enrolment_handler',
			array( Sensei()->frontend, 'manually_enrol_learner' ),
			$user_id,
			$course_id
		);

		if ( is_callable( $enrol ) ) {
			call_user_func( $enrol, $user_id, $course_id );
		}
	}
}

/**
 * Remove the "Lessons" heading on a single course page.
 *
 * @return void
 */
function remove_single_course_lessons_title() {
	if ( is_singular( 'course' ) ) {
		remove_action( 'sensei_single_course_content_inside_after', array( 'Sensei_Course', 'the_course_lessons_title' ), 9 );
	}
}

/**
 * Define a content wrapper opening for frontend Sensei views.
 */
function theme_wrapper_start() {
	?>
	<main id="main" class="site-main type-page" role="main">
	<?php get_template_part( 'template-parts/component', 'breadcrumbs' ); ?>
		<div id="main-content">
	<?php
}

/**
 * Define a content wrapper closing for frontend Sensei views.
 */
function theme_wrapper_end() {
	?>
		</div>
	</main>
	<?php
}

/**
 * Remove header spacing in Learning Mode UI
 */
function wporg_fix_learning_mode_header_space() {
	wp_register_style( 'learning-mode-header-fix', false, array(), '1.0' );
	wp_enqueue_style( 'learning-mode-header-fix' );

	$custom_styles = '
		html {
			--wp-global-header-height: 0 !important;
		}
	';

	wp_add_inline_style( 'learning-mode-header-fix', $custom_styles );
}
add_action( 'sensei_course_learning_mode_load_theme', __NAMESPACE__ . '\wporg_fix_learning_mode_header_space' );

/**
 * Format a date query var into a DateTime object.
 */
function wporg_learn_get_date( $query_var ) {
	$date = sanitize_text_field( $_GET[ $query_var ] ?? '' );

	return \DateTime::createFromFormat( 'Y-m-d', $date ?? '', new \DateTimeZone( 'UTC' ) );
}

/**
 * Get the number of unique learners between two dates.
 *
 * @param \DateTime $from_date
 * @param \DateTime $to_date
 *
 * @return int
 */
function wporg_learn_get_student_count( $from_date, $to_date ) {

	if ( ! $from_date || ! $to_date ) {
		return 0;
	}

	global $wpdb;

	return $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT user_id) FROM $wpdb->comments as c
            INNER JOIN $wpdb->commentmeta AS cm ON c.comment_ID = cm.comment_id
			WHERE c.comment_type = 'sensei_course_status'
            AND cm.meta_key = 'start'
            AND cm.meta_value >= %s
            AND cm.meta_value <= %s",
			array(
				$from_date->format( 'Y-m-d H:i:s' ),
				$to_date->format( 'Y-m-d H:i:s' ),
			)
		)
	);
}

/**
 * Add script to count unique learners
 */
function wporg_learn_add_student_count_to_reports( $type ) {
	if ( 'users' !== $type ) {
		return; // Only show the count on the students report screen.
	}

	$from_date = wporg_learn_get_date( 'from_date' );
	$to_date   = wporg_learn_get_date( 'to_date' );

	$student_count = wporg_learn_get_student_count( $from_date, $to_date );

	?>
	<div class="actions bulkactions">
		<label><?php esc_html_e( 'Total number of students', 'wporg-learn' ); ?></label>
		<input
				class="sensei-date-picker"
				name="from_date"
				type="text"
				autocomplete="off"
				placeholder="<?php echo esc_attr( __( 'From Date', 'wporg-learn' ) ); ?>"
				value="<?php echo esc_attr( $from_date ? $from_date->format( 'Y-m-d' ) : '' ); ?>"
		/>
		<input
				class="sensei-date-picker"
				name="to_date"
				type="text"
				autocomplete="off"
				placeholder="<?php echo esc_attr( __( 'To Date', 'wporg-learn' ) ); ?>"
				value="<?php echo esc_attr( $to_date ? $to_date->format( 'Y-m-d' ) : '' ); ?>"
		/>
		<label>: <?php echo (int) $student_count; ?></label>
	</div>
	<br>
	<?php
}
add_action( 'sensei_reports_overview_before_top_filters', __NAMESPACE__ . '\wporg_learn_add_student_count_to_reports' );

/**
 * Redirect requests for the "My Courses" page to the login page and back, if logged out.
 */
function restrict_my_courses_page_access() {
	if ( ! function_exists( 'Sensei' ) ) {
		return;
	}
	if ( ! is_user_logged_in() && is_page( Sensei()->settings->get_my_courses_page_id() ) ) {
		$redirect_to = wp_unslash( $_GET['redirect_to'] ?? '' ) ?: sensei_get_current_page_url();

		wp_safe_redirect( wp_login_url( $redirect_to ) );
		exit;
	}
}

/**
 * Don't use the Sensei My Courses page as the login page.
 */
function sensei_login_url( $url, $redirect = '' ) {
	return wp_login_url( $redirect );
}

/**
 * Don't use the Sensei My Courses page as the registration page, but equally don't use the register page.
 *
 * Sensei uses the registration page for all logged out users, and the login page for all logged in users.
 * This is a poor user experience, as it means that the 'Take Course' links will direct to the registration page, rather than the login page.
 * For that reason, we're filtering the registration location to the login page.
 */
function sensei_registration_url( $url, $redirect = '' ) {
	return wp_login_url( $redirect );
}

/**
 * Replace the Sensei My Courses login form with a call to action to WordPress.org.
 */
function sensei_login_form_before() {
	// Start an output buffer, we'll remove the form content in the post-login-form filter.
	ob_start();

	add_action( 'sensei_login_form_after', function () {
		$html = ob_get_clean();

		/*
		 * Use the provided redirect_to, or the current page failing that.
		 * This differs from Sensei which doesn't respect the redirect_to parameter.
		 * Validation will occur by the login redirection code.
		 */
		$redirect_to = wp_unslash( $_GET['redirect_to'] ?? '' ) ?: sensei_get_current_page_url();

		// Replace the form with a call to action to WordPress.org.
		$html = preg_replace(
			'!<form.+</form>!is',
			sprintf(
				'<div class="wp-block-button"><a href="%s" class="wp-block-button__link wp-element-button button button-primary">%s</a></div>',
				esc_url( wp_login_url( $redirect_to ) ),
				__( 'Log In', 'wporg-learn' ),
			),
			$html
		);

		echo wp_kses_post( $html );
	} );
}

/**
 * Replace the Sensei registration form with a call to action to WordPress.org.
 */
function sensei_register_form_start() {
	// Start an output buffer, we'll replace the form content in the post-login-form filter.
	ob_start();

	add_action( 'sensei_register_form_end', function () {
		// We don't need any of the output buffer contents, since we're just in the <form> tag.
		ob_end_clean();

		// Output a registration button.
		printf(
			'<div class="wp-block-button"><a href="%s" class="wp-block-button__link wp-element-button button button-secondary">%s</a></div>',
			esc_url( wp_registration_url() ),
			esc_html__( 'Register', 'wporg-learn' ),
		);

		/*
		 * Add some custom styles for the My Courses page to remove the registation form border.
		 *
		 * This styles it to match the login section beside it.
		 */
		echo '<style>#my-courses #customer_login form { border: unset; margin: unset; padding: unset; } </style>';
	} );
}

/**
 * Forcibly disable Sensei user login & creation.
 *
 * Even if registrations are disabled, sensei still processes the form, for security we don't want this.
 */
function block_login_register_actions() {
	if ( function_exists( 'Sensei' ) ) {
		remove_action( 'init', array( Sensei()->frontend ?? false, 'sensei_process_registration' ), 2 );
		remove_filter( 'init', array( Sensei()->frontend ?? false, 'sensei_handle_login_request' ), 10 ); // Yes, Sensei calls it a filter.
	}

	// We're also going to forcefully disable the POST'd fields, incase the above action names change.

	// By unsetting this, it forces Sensei not to be able to create a user.
	unset( $_REQUEST['sensei_reg_password'], $_POST['sensei_reg_password'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

	// By unsetting these, sensei can't process a login.
	if ( 'sensei-login' == ( $_REQUEST['form'] ?? '' ) ) {
		unset( $_REQUEST['_wpnonce'], $_REQUEST['log'], $_REQUEST['pwd'], $_POST['log'], $_POST['pwd'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}
}

/**
 * Check if a lesson has a published course.
 *
 * @param int $lesson_id The ID of the lesson.
 * @return bool True if the lesson has a published course, false otherwise.
 */
function get_lesson_has_published_course( $lesson_id ) {
	$course_id = get_post_meta( $lesson_id, '_lesson_course', true );
	$course_status = get_post_status( $course_id );

	return ! empty( $course_id ) && 'publish' === $course_status;
}

/**
 * Disable certificate reservations for non-templated certificates.
 */
function disable_certificate_reservations() {
	if ( ! class_exists( 'WooThemes_Sensei_Certificates' ) ) {
		return;
	}

	$instance = WooThemes_Sensei_Certificates::instance();

	remove_action( 'sensei_course_status_updated', array( $instance, 'handle_course_completed' ), 9, 3 );

	add_action( 'sensei_course_status_updated', static function ( $status, $user_id, $course_id ) use ( $instance ) {
		/*
		 * WPORG: Only generate certificates for templated certificates.
		 *
		 * The default behavior is to reserve a certificate hash and clutters the database.
		 */
		$template_id = get_post_meta( $course_id, '_course_certificate_template', true );
		if (
			! $template_id ||
			! in_array( get_post_status( $template_id ), array( 'publish', 'private' ) ) || // Exclude draft templates.
			empty( get_post( $template_id )->post_author ?? 0 ) // System-generated default templates not edited by someone.
		) {
			return;
		}

		// Call the original handler.
		$instance->handle_course_completed( $status, $user_id, $course_id );
	}, 9, 3 );
}

/**
 * Replace a question Sensei attached to a duplicated quiz with a copy of it.
 *
 * When duplicating a lesson, Sensei creates a new quiz but attaches the original
 * question posts to it. Editing those questions in the copy (e.g. to translate
 * it) then overwrites the original lesson's quiz.
 *
 * See https://github.com/WordPress/Learn/issues/2805
 * See https://github.com/Automattic/sensei/issues/7674
 *
 * @param int    $meta_id     ID of the added metadata entry.
 * @param int    $question_id ID of the post the metadata was added to.
 * @param string $meta_key    Metadata key.
 * @param mixed  $quiz_id     Metadata value.
 * @return void
 */
function unshare_duplicated_quiz_question( int $meta_id, int $question_id, string $meta_key, $quiz_id ): void {
	if ( '_quiz_id' !== $meta_key ) {
		return;
	}

	if ( ! doing_action( 'admin_action_duplicate_lesson' ) && ! doing_action( 'admin_action_duplicate_course_with_lessons' ) ) {
		return;
	}

	$question = get_post( $question_id );
	if ( ! $question instanceof WP_Post || ! in_array( $question->post_type, array( 'question', 'multiple_question' ), true ) ) {
		return;
	}

	$quiz_id = (int) $quiz_id;

	// Copies only belong to the new quiz, which also keeps this from acting on them.
	if ( array( $quiz_id ) === array_map( 'intval', get_post_meta( $question_id, '_quiz_id' ) ) ) {
		return;
	}

	$order_key = '_quiz_question_order' . $quiz_id;
	$order     = get_post_meta( $question_id, $order_key, true );

	$ignore_order_meta = static function ( array $ignore_meta ) use ( $question_id ): array {
		$order_keys = preg_grep( '/^_quiz_question_order\d+$/', array_keys( get_post_custom( $question_id ) ) );

		return array_merge( $ignore_meta, $order_keys );
	};
	$keep_status       = static function ( array $args ) use ( $question ): array {
		$args['post_status'] = $question->post_status;

		return $args;
	};

	add_filter( 'sensei_duplicate_post_ignore_meta', $ignore_order_meta );
	add_filter( 'sensei_duplicate_post_args', $keep_status );
	$copy = ( new Post_Duplicator() )->duplicate( $question, '' );
	remove_filter( 'sensei_duplicate_post_ignore_meta', $ignore_order_meta );
	remove_filter( 'sensei_duplicate_post_args', $keep_status );

	if ( ! $copy ) {
		return;
	}

	add_post_meta( $copy->ID, $order_key, $order );
	add_post_meta( $copy->ID, '_quiz_id', $quiz_id );

	// Sensei diffs against this list on save to find removed questions.
	$question_order = get_post_meta( $quiz_id, '_question_order', true );
	if ( is_array( $question_order ) ) {
		$question_order = array_map(
			static fn( $id ) => (int) $id === $question_id ? (string) $copy->ID : $id,
			$question_order
		);
		update_post_meta( $quiz_id, '_question_order', $question_order );
	}

	delete_post_meta( $question_id, '_quiz_id', $quiz_id );
	delete_post_meta( $question_id, $order_key );
}

/**
 * Keep a duplicated lesson out of the original lesson's course.
 *
 * Duplicated lessons are mostly translations, and courses are per locale, so a
 * copy left in the original course would show up there once published.
 *
 * See https://github.com/WordPress/Learn/issues/2805
 *
 * @param array   $ignore_meta Meta keys not copied to the duplicate.
 * @param array   $new_post    Arguments the duplicate is created with.
 * @param WP_Post $post        Post being duplicated.
 * @return array
 */
function detach_duplicated_lesson_from_course( array $ignore_meta, array $new_post, WP_Post $post ): array {
	if ( 'lesson' !== $post->post_type || ! doing_action( 'admin_action_duplicate_lesson' ) ) {
		return $ignore_meta;
	}

	$order_keys = preg_grep( '/^_order_\d+$/', array_keys( get_post_custom( $post->ID ) ) );

	return array_merge( $ignore_meta, array( '_lesson_course' ), $order_keys );
}

/**
 * Get a course's average final grade from the value stored by the background update.
 *
 * Schedules an update when the course has no stored value yet.
 *
 * @param int $course_id The course ID.
 *
 * @return int|false The rounded average grade, or false when it has not been computed yet.
 */
function get_course_average_grade( int $course_id ) {
	$average_grade = get_post_meta( $course_id, '_wporg_learn_average_grade', true );

	if ( '' === $average_grade ) {
		if ( ! wp_next_scheduled( 'wporg_learn_update_course_average_grade', array( $course_id ) ) ) {
			wp_schedule_single_event( time(), 'wporg_learn_update_course_average_grade', array( $course_id ) );
		}

		return false;
	}

	return (int) $average_grade;
}

/**
 * Schedule an average grade update for each published course.
 *
 * Each course gets its own event so one slow query does not hold up the rest.
 */
function schedule_course_average_grade_updates() {
	$course_ids = get_posts(
		array(
			'post_type'      => 'course',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	foreach ( $course_ids as $index => $course_id ) {
		if ( ! wp_next_scheduled( 'wporg_learn_update_course_average_grade', array( $course_id ) ) ) {
			wp_schedule_single_event( time() + $index * MINUTE_IN_SECONDS, 'wporg_learn_update_course_average_grade', array( $course_id ) );
		}
	}
}

/**
 * Compute a course's average final grade and store it on the course.
 *
 * @param int $course_id The course ID.
 */
function update_course_average_grade( $course_id ) {
	if ( ! class_exists( 'Sensei_Reports_Overview_Service_Courses' ) ) {
		return;
	}

	$course_service = new Sensei_Reports_Overview_Service_Courses();
	$average_grade  = round( $course_service->get_courses_average_grade( array( (int) $course_id ) ), 0 );

	update_post_meta( (int) $course_id, '_wporg_learn_average_grade', (int) $average_grade );
}

/**
 * Keep a duplicated course from inheriting the original's stored average grade.
 *
 * @param array $ignore_meta Meta keys not copied to the duplicate.
 * @return array
 */
function skip_duplicating_course_average_grade( array $ignore_meta ): array {
	$ignore_meta[] = '_wporg_learn_average_grade';

	return $ignore_meta;
}

/**
 * Add a `course` parameter to the lessons REST endpoint.
 *
 * @param array $params The collection parameters.
 * @return array
 */
function add_course_rest_param( array $params ): array {
	$params['course'] = array(
		'description' => __( 'Limit result set to lessons in a specific course.', 'wporg-learn' ),
		'type'        => 'integer',
		'minimum'     => 1,
	);

	return $params;
}

/**
 * Limit the lessons REST query to the requested course.
 *
 * @param array           $args    The query arguments.
 * @param WP_REST_Request $request The REST request.
 * @return array
 */
function filter_rest_lessons_by_course( array $args, $request ): array {
	if ( empty( $request['course'] ) ) {
		return $args;
	}

	$meta_query   = $args['meta_query'] ?? array();
	$meta_query[] = array(
		'key'   => '_lesson_course',
		'value' => (int) $request['course'],
	);

	$args['meta_query'] = $meta_query;

	return $args;
}
