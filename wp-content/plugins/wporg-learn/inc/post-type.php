<?php

namespace WPOrg_Learn\Post_Type;

use function WordPressdotorg\Locales\get_locale_name_from_code;

defined( 'WPINC' ) || die();

/**
 * Actions and filters.
 */
add_action( 'init', __NAMESPACE__ . '\register' );
add_filter( 'jetpack_copy_post_post_types', __NAMESPACE__ . '\jetpack_copy_post_post_types' );
add_filter( 'jetpack_sitemap_post_types', __NAMESPACE__ . '\jetpack_sitemap_post_types' );
add_filter( 'jetpack_page_sitemap_other_urls', __NAMESPACE__ . '\jetpack_page_sitemap_other_urls' );
add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\store_workshop_bracket_references_as_parentheses', 10, 2 );

/**
 * Store numeric character references for square brackets in tutorial content as parentheses.
 *
 * Runs on every save of a tutorial, whatever wrote it, so the normalisation that
 * `sanitize_application_text()` applies to form submissions is not undone by a later write that
 * carries the reference form. Only references are touched: a literal bracket is left alone, so
 * notice shortcodes and block markup are unaffected.
 *
 * @param array $data    Slashed post data about to be written.
 * @param array $postarr Slashed, sanitized post data as passed to wp_insert_post().
 *
 * @return array
 */
function store_workshop_bracket_references_as_parentheses( $data, $postarr ) {
	$post_type = $data['post_type'] ?? '';

	// An update that passes an ID without a post_type arrives here typed as 'post'; look up the stored type.
	if ( 'wporg_workshop' !== $post_type && ! empty( $postarr['ID'] ) ) {
		$post_type = get_post_type( $postarr['ID'] );
	}

	if ( 'wporg_workshop' !== $post_type ) {
		return $data;
	}

	foreach ( array( 'post_content', 'post_excerpt' ) as $field ) {
		if ( empty( $data[ $field ] ) ) {
			continue;
		}

		$data[ $field ] = preg_replace(
			array( '/&#0*91;|&#[xX]0*5[bB];/', '/&#0*93;|&#[xX]0*5[dD];/' ),
			array( '(', ')' ),
			$data[ $field ]
		);
	}

	return $data;
}

/**
 * Register all post types.
 */
function register() {
	register_lesson_plan();
	register_workshop();
	register_activity_kit();
}

/**
 * Register a Lesson Plan post type.
 */
function register_lesson_plan() {
	$labels = array(
		'name'                  => _x( 'Lesson Plans', 'Post Type General Name', 'wporg_learn' ),
		'singular_name'         => _x( 'Lesson Plan', 'Post Type Singular Name', 'wporg_learn' ),
		'menu_name'             => __( 'Lesson Plans', 'wporg_learn' ),
		'name_admin_bar'        => __( 'Lesson Plan', 'wporg_learn' ),
		'archives'              => __( 'Lesson Plan Archives', 'wporg_learn' ),
		'attributes'            => __( 'Lesson Plan Attributes', 'wporg_learn' ),
		'parent_item_colon'     => __( 'Parent Lesson Plan:', 'wporg_learn' ),
		'all_items'             => __( 'All Lesson Plans', 'wporg_learn' ),
		'add_new_item'          => __( 'Add New Lesson Plan', 'wporg_learn' ),
		'add_new'               => __( 'Add New', 'wporg_learn' ),
		'new_item'              => __( 'New Lesson Plan', 'wporg_learn' ),
		'edit_item'             => __( 'Edit Lesson Plan', 'wporg_learn' ),
		'update_item'           => __( 'Update Lesson Plan', 'wporg_learn' ),
		'view_item'             => __( 'View Lesson Plan', 'wporg_learn' ),
		'view_items'            => __( 'View Lesson Plans', 'wporg_learn' ),
		'search_items'          => __( 'Search Lesson Plans', 'wporg_learn' ),
		'not_found'             => __( 'No lesson plans found.', 'wporg_learn' ),
		'not_found_in_trash'    => __( 'No lesson plans found in Trash.', 'wporg_learn' ),
		'featured_image'        => __( 'Featured image', 'wporg_learn' ),
		'set_featured_image'    => __( 'Set featured image', 'wporg_learn' ),
		'remove_featured_image' => __( 'Remove featured image', 'wporg_learn' ),
		'use_featured_image'    => __( 'Use as featured image', 'wporg_learn' ),
		'insert_into_item'      => __( 'Insert into lesson plan', 'wporg_learn' ),
		'uploaded_to_this_item' => __( 'Uploaded to this lesson plan', 'wporg_learn' ),
		'items_list'            => __( 'Lesson plans list', 'wporg_learn' ),
		'items_list_navigation' => __( 'Lesson plans list navigation', 'wporg_learn' ),
		'filter_items_list'     => __( 'Filter lesson plans list', 'wporg_learn' ),
	);

	$args   = array(
		'label'               => __( 'Lesson Plan', 'wporg_learn' ),
		'description'         => __( 'WordPress.org Training Lesson Plan', 'wporg_learn' ),
		'labels'              => $labels,
		'supports'            => array( 'title', 'editor', 'comments', 'revisions', 'custom-fields', 'author' ),
		'taxonomies'          => array( 'duration', 'level', 'audience', 'instruction_type' ),
		'hierarchical'        => true,
		'public'              => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'menu_position'       => 5,
		'menu_icon'           => 'dashicons-clipboard',
		'show_in_admin_bar'   => true,
		'show_in_nav_menus'   => true,
		'can_export'          => true,
		'has_archive'         => 'lesson-plans',
		'exclude_from_search' => false,
		'publicly_queryable'  => true,
		'capability_type'     => array( 'lesson_plan', 'lesson_plans' ),
		'map_meta_cap'        => true,
		'show_in_rest'        => true,
	);

	register_post_type( 'lesson-plan', $args );
}

/**
 * Register a Tutorial post type.
 */
function register_workshop() {
	$labels = array(
		'name'                  => _x( 'Tutorials', 'Post Type General Name', 'wporg_learn' ),
		'singular_name'         => _x( 'Tutorial', 'Post Type Singular Name', 'wporg_learn' ),
		'menu_name'             => __( 'Tutorials', 'wporg_learn' ),
		'name_admin_bar'        => __( 'Tutorial', 'wporg_learn' ),
		'archives'              => __( 'Tutorial Archives', 'wporg_learn' ),
		'attributes'            => __( 'Tutorial Attributes', 'wporg_learn' ),
		'parent_item_colon'     => __( 'Parent Tutorial:', 'wporg_learn' ),
		'all_items'             => __( 'All Tutorials', 'wporg_learn' ),
		'add_new_item'          => __( 'Add New Tutorial', 'wporg_learn' ),
		'add_new'               => __( 'Add New', 'wporg_learn' ),
		'new_item'              => __( 'New Tutorial', 'wporg_learn' ),
		'edit_item'             => __( 'Edit Tutorial', 'wporg_learn' ),
		'update_item'           => __( 'Update Tutorial', 'wporg_learn' ),
		'view_item'             => __( 'View Tutorial', 'wporg_learn' ),
		'view_items'            => __( 'View Tutorials', 'wporg_learn' ),
		'search_items'          => __( 'Search Tutorials', 'wporg_learn' ),
		'not_found'             => __( 'No tutorials found.', 'wporg_learn' ),
		'not_found_in_trash'    => __( 'No tutorials found in Trash.', 'wporg_learn' ),
		'featured_image'        => __( 'Featured image', 'wporg_learn' ),
		'set_featured_image'    => __( 'Set featured image', 'wporg_learn' ),
		'remove_featured_image' => __( 'Remove featured image', 'wporg_learn' ),
		'use_featured_image'    => __( 'Use as featured image', 'wporg_learn' ),
		'insert_into_item'      => __( 'Insert into tutorial', 'wporg_learn' ),
		'uploaded_to_this_item' => __( 'Uploaded to this tutorial', 'wporg_learn' ),
		'items_list'            => __( 'Tutorials list', 'wporg_learn' ),
		'items_list_navigation' => __( 'Tutorials list navigation', 'wporg_learn' ),
		'filter_items_list'     => __( 'Filter tutorials list', 'wporg_learn' ),
	);

	$supports = array(
		'comments',
		'custom-fields',
		'editor',
		'excerpt',
		'revisions',
		'thumbnail',
		'title',
		'wporg-internal-notes',
		'author',
	);

	$args = array(
		'label'               => __( 'Tutorial', 'wporg_learn' ),
		'description'         => __( 'WordPress.org Training Tutorial', 'wporg_learn' ),
		'labels'              => $labels,
		'supports'            => $supports,
		'taxonomies'          => array( 'topic' ),
		'hierarchical'        => true,
		'public'              => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'has_archive'         => 'tutorials',
		'menu_position'       => 6,
		'menu_icon'           => 'dashicons-desktop',
		'show_in_admin_bar'   => true,
		'show_in_nav_menus'   => true,
		'can_export'          => true,
		'exclude_from_search' => false,
		'publicly_queryable'  => true,
		'capability_type'     => array( 'tutorial', 'tutorials' ),
		'map_meta_cap'        => true,
		'show_in_rest'        => true,
		'rewrite'             => array( 'slug' => 'tutorial' ),
		'template'            => generate_workshop_template_structure(),
	);

	register_post_type( 'wporg_workshop', $args );
}

/**
 * Register an Activity Kit post type.
 */
function register_activity_kit() {
	$labels = array(
		'name'                  => _x( 'Activity Kits', 'Post Type General Name', 'wporg_learn' ),
		'singular_name'         => _x( 'Activity Kit', 'Post Type Singular Name', 'wporg_learn' ),
		'menu_name'             => __( 'Activity Kits', 'wporg_learn' ),
		'name_admin_bar'        => __( 'Activity Kit', 'wporg_learn' ),
		'archives'              => __( 'Activity Kit Archives', 'wporg_learn' ),
		'attributes'            => __( 'Activity Kit Attributes', 'wporg_learn' ),
		'parent_item_colon'     => __( 'Parent Activity Kit:', 'wporg_learn' ),
		'all_items'             => __( 'All Activity Kits', 'wporg_learn' ),
		'add_new_item'          => __( 'Add Activity Kit', 'wporg_learn' ),
		'add_new'               => __( 'Add Activity Kit', 'wporg_learn' ),
		'new_item'              => __( 'New Activity Kit', 'wporg_learn' ),
		'edit_item'             => __( 'Edit Activity Kit', 'wporg_learn' ),
		'update_item'           => __( 'Update Activity Kit', 'wporg_learn' ),
		'view_item'             => __( 'View Activity Kit', 'wporg_learn' ),
		'view_items'            => __( 'View Activity Kits', 'wporg_learn' ),
		'search_items'          => __( 'Search Activity Kits', 'wporg_learn' ),
		'not_found'             => __( 'No activity kits found.', 'wporg_learn' ),
		'not_found_in_trash'    => __( 'No activity kits found in Trash.', 'wporg_learn' ),
		'featured_image'        => __( 'Featured image', 'wporg_learn' ),
		'set_featured_image'    => __( 'Set featured image', 'wporg_learn' ),
		'remove_featured_image' => __( 'Remove featured image', 'wporg_learn' ),
		'use_featured_image'    => __( 'Use as featured image', 'wporg_learn' ),
		'insert_into_item'      => __( 'Insert into activity kit', 'wporg_learn' ),
		'uploaded_to_this_item' => __( 'Uploaded to this activity kit', 'wporg_learn' ),
		'items_list'            => __( 'Activity kits list', 'wporg_learn' ),
		'items_list_navigation' => __( 'Activity kits list navigation', 'wporg_learn' ),
		'filter_items_list'     => __( 'Filter activity kits list', 'wporg_learn' ),
	);

	$args = array(
		'label'               => __( 'Activity Kit', 'wporg_learn' ),
		'description'         => __( 'WordPress.org Training Activity Kit', 'wporg_learn' ),
		'labels'              => $labels,
		'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'author' ),
		'hierarchical'        => false,
		'public'              => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'menu_position'       => 7,
		'menu_icon'           => 'dashicons-clipboard',
		'show_in_admin_bar'   => true,
		'show_in_nav_menus'   => true,
		'can_export'          => true,
		'has_archive'         => 'activity-library',
		'exclude_from_search' => false,
		'publicly_queryable'  => true,
		'capability_type'     => array( 'activity_kit', 'activity_kits' ),
		'map_meta_cap'        => true,
		'show_in_rest'        => true,
		'rewrite'             => array(
			'slug'       => 'activity-library',
			'with_front' => false,
		),
	);

	register_post_type( 'activity_kit', $args );
}

/**
 * Create an array representation of a workshop's content template.
 *
 * ⚠️ Note that if this template structure changes, the content in views/content-workshop.php
 * will also need to be updated.
 *
 * @return array
 */
function generate_workshop_template_structure() {
	$template = array(
		// Description
		array(
			'core/paragraph',
			array(
				'placeholder' => __( 'Describe what the tutorial is about.', 'wporg-learn' ),
			),
		),

		// Learning outcomes
		array(
			'core/heading',
			array(
				'level'   => '2',
				'content' => __( 'Learning outcomes', 'wporg-learn' ),
			),
		),
		array(
			'core/list',
			array(
				'className' => 'workshop-page_list',
				'ordered'   => true,
			),
		),

		// Comprehension questions
		array(
			'core/heading',
			array(
				'level'   => '2',
				'content' => __( 'Comprehension questions', 'wporg-learn' ),
			),
		),
		array(
			'core/list',
			array(
				'className' => 'workshop-page_list',
				'ordered'   => true,
			),
		),

		// Transcript
		array(
			'core/heading',
			array(
				'className' => 'transcript',
				'anchor'    => 'transcript',
				'level'     => '2',
				'content'   => __( 'Transcript', 'wporg-learn' ),
			),
		),
		array(
			'core/paragraph',
			array(
				'placeholder' => __( 'Copy the transcript from Otter. See handbook for instructions.', 'wporg-learn' ),
			),
		),
	);

	return $template;
}

/**
 * Enable Jetpack's Copy Post module for more post types.
 *
 * @param array $post_types
 *
 * @return mixed
 */
function jetpack_copy_post_post_types( $post_types ) {
	$post_types[] = 'lesson-plan';
	$post_types[] = 'wporg_workshop';
	$post_types[] = 'activity_kit';

	return $post_types;
}

/**
 * Register our post types with Jetpack Sitemaps.
 *
 * @link https://developer.jetpack.com/hooks/jetpack_sitemap_post_types/
 *
 * @param array $post_types
 * @return array
 */
function jetpack_sitemap_post_types( $post_types ) {
	$post_types[] = 'course';
	$post_types[] = 'lesson-plan';
	$post_types[] = 'wporg_workshop';
	// The "lesson" has been excluded in Sensei LMS, but it is needed in Learn.
	// See https://github.com/Automattic/sensei/blob/trunk/includes/class-sensei-posttypes.php#L25.
	$post_types[] = 'lesson';
	$post_types[] = 'activity_kit';

	return $post_types;
}

/**
 * Register our post type archives with Jetpack Sitemaps.
 *
 * @link https://developer.jetpack.com/hooks/jetpack_page_sitemap_other_urls/
 *
 * @param array $urls
 * @return array
 */
function jetpack_page_sitemap_other_urls( $urls ) {
	foreach ( array( 'wporg_workshop', 'lesson-plan', 'activity_kit' ) as $post_type ) {
		$url = get_post_type_archive_link( $post_type );
		if ( ! $url ) {
			continue;
		}

		$latest_post = get_posts( array(
			'post_type'   => $post_type,
			'numberposts' => 1,
			'orderby'     => 'date',
			'order'       => 'DESC',
		) );
		if ( ! $latest_post ) {
			continue;
		}

		$urls[] = array(
			'loc'     => $url,
			'lastmod' => gmdate(
				'Y-m-d\TH:i:s\Z',
				strtotime( $latest_post[0]->post_modified_gmt )
			),
		);
	}

	return $urls;
}
