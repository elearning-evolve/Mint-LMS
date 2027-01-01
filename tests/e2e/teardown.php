<?php
/**
 * Remove Mint LMS E2E AUTO content and the three e2e users.
 *
 * Run with: wp eval-file tests/e2e/teardown.php
 *
 * @package MintLMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "WordPress is not loaded.\n" );
	exit( 1 );
}

/**
 * @return list<int>
 */
function mintlms_e2e_ids_by_title_prefix( string $post_type ): array {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- E2E cleanup of prefixed test posts only.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s",
			$post_type,
			$wpdb->esc_like( 'E2E AUTO' ) . '%'
		)
	);

	return array_map( 'intval', is_array( $ids ) ? $ids : array() );
}

/**
 * @param list<int> $ids Post IDs.
 */
function mintlms_e2e_in_list( array $ids ): string {
	$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
	if ( array() === $ids ) {
		return '0';
	}

	return implode( ',', $ids );
}

$report   = array();
$leftover = array();

$course_ids   = mintlms_e2e_ids_by_title_prefix( 'mint-course' );
$lesson_ids   = mintlms_e2e_ids_by_title_prefix( 'mint-lesson' );
$quiz_ids     = mintlms_e2e_ids_by_title_prefix( 'mint-quiz' );
$question_ids = mintlms_e2e_ids_by_title_prefix( 'mint-question' );

global $wpdb;
$prefix = $wpdb->prefix;

$course_in   = mintlms_e2e_in_list( $course_ids );
$lesson_in   = mintlms_e2e_in_list( $lesson_ids );
$quiz_in     = mintlms_e2e_in_list( $quiz_ids );
$question_in = mintlms_e2e_in_list( $question_ids );

$attachment_ids = array();
if ( array() !== $quiz_ids || array() !== $question_ids ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are integers from the title-prefix query.
	$attachment_ids = $wpdb->get_col(
		"SELECT attachment_id FROM {$prefix}mintlms_essay_submissions WHERE attachment_id IS NOT NULL AND attachment_id > 0 AND (quiz_id IN ({$quiz_in}) OR question_id IN ({$question_in}))"
	);
	$attachment_ids = array_map( 'intval', is_array( $attachment_ids ) ? $attachment_ids : array() );
}

$deletes = array();
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- E2E cleanup checks whether the certificates table exists.
$certificates_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $prefix . 'mintlms_certificates' ) );
if ( $prefix . 'mintlms_certificates' === $certificates_table ) {
	$deletes[] = "DELETE FROM {$prefix}mintlms_certificates WHERE course_id IN ({$course_in})";
}
$deletes = array_merge(
	$deletes,
	array(
	"DELETE FROM {$prefix}mintlms_essay_submissions WHERE quiz_id IN ({$quiz_in}) OR question_id IN ({$question_in})",
	"DELETE FROM {$prefix}mintlms_quiz_attempts WHERE quiz_id IN ({$quiz_in})",
	"DELETE FROM {$prefix}mintlms_quiz_questions WHERE quiz_id IN ({$quiz_in}) OR question_id IN ({$question_in})",
	"DELETE FROM {$prefix}mintlms_question_data WHERE post_id IN ({$question_in})",
	"DELETE FROM {$prefix}mintlms_progress WHERE course_id IN ({$course_in}) OR lesson_id IN ({$lesson_in})",
	"DELETE FROM {$prefix}mintlms_progress_summary WHERE course_id IN ({$course_in})",
	"DELETE FROM {$prefix}mintlms_enrollments WHERE course_id IN ({$course_in})",
	"DELETE FROM {$prefix}mintlms_sections WHERE course_id IN ({$course_in})",
	"DELETE FROM {$prefix}mintlms_lessons WHERE course_id IN ({$course_in}) OR id IN ({$lesson_in})",
	"DELETE FROM {$prefix}mintlms_quizzes WHERE id IN ({$quiz_in}) OR course_id IN ({$course_in})",
	"DELETE FROM {$prefix}mintlms_courses WHERE id IN ({$course_in})",
	)
);

foreach ( $deletes as $sql ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Integer ID lists only; tables are Mint LMS tables.
	$wpdb->query( $sql );
}

$post_ids = array_merge( $question_ids, $quiz_ids, $lesson_ids, $course_ids );
foreach ( $post_ids as $post_id ) {
	$title = get_the_title( $post_id );
	if ( ! is_string( $title ) || ! str_starts_with( $title, 'E2E AUTO' ) ) {
		$leftover[] = 'Skipped post ' . $post_id . ' because the title is not E2E AUTO.';
		continue;
	}
	$deleted = wp_delete_post( $post_id, true );
	if ( ! $deleted ) {
		$leftover[] = 'Could not delete post ' . $post_id . '.';
	}
}

foreach ( $attachment_ids as $attachment_id ) {
	$author = (int) get_post_field( 'post_author', $attachment_id );
	$user   = $author > 0 ? get_userdata( $author ) : false;
	$login  = $user instanceof WP_User ? (string) $user->user_login : '';
	if ( ! in_array( $login, array( 'e2e-admin', 'e2e-student-new', 'e2e-student-done' ), true ) ) {
		continue;
	}
	$deleted = wp_delete_attachment( $attachment_id, true );
	if ( ! $deleted ) {
		$leftover[] = 'Could not delete essay attachment ' . $attachment_id . '.';
	}
}

$logins = array( 'e2e-admin', 'e2e-student-new', 'e2e-student-done' );
foreach ( $logins as $login ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user instanceof WP_User ) {
		continue;
	}
	if ( (string) $user->user_login !== $login ) {
		$leftover[] = 'Skipped user because the login did not match.';
		continue;
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$deleted = wp_delete_user( (int) $user->ID );
	if ( ! $deleted ) {
		$leftover[] = 'Could not delete user ' . $login . '.';
	}
}

$remaining_posts = array_merge(
	mintlms_e2e_ids_by_title_prefix( 'mint-course' ),
	mintlms_e2e_ids_by_title_prefix( 'mint-lesson' ),
	mintlms_e2e_ids_by_title_prefix( 'mint-quiz' ),
	mintlms_e2e_ids_by_title_prefix( 'mint-question' )
);
foreach ( $remaining_posts as $post_id ) {
	$leftover[] = 'E2E AUTO post still present: ' . $post_id;
}
foreach ( $logins as $login ) {
	if ( get_user_by( 'login', $login ) instanceof WP_User ) {
		$leftover[] = 'E2E user still present: ' . $login;
	}
}

if ( array() === $leftover ) {
	echo "TEARDOWN_OK\n";
	exit( 0 );
}

echo "TEARDOWN_LEFTOVERS\n";
foreach ( $leftover as $line ) {
	echo $line . "\n";
}
exit( 1 );
