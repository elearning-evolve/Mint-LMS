<?php
declare(strict_types=1);

namespace MintLMS\Tests\Integration;

use MintLMS\Infrastructure\Database\PermanentDeleteCleanup;
use MintLMS\Infrastructure\Database\Schema;
use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Infrastructure\Progress\ContentStatusProgressSync;

/**
 * Permanent delete cleanup against a real WordPress database.
 *
 * @group integration
 */
final class PermanentDeleteCleanupTest extends IntegrationTestCase {

	/** @var list<int> */
	private array $createdPosts = array();

	protected function setUp(): void {
		parent::setUp();
		( new PermanentDeleteCleanup() )->register();
	}

	protected function tearDown(): void {
		foreach ( $this->createdPosts as $postId ) {
			if ( get_post( $postId ) instanceof \WP_Post ) {
				wp_delete_post( $postId, true );
			}
		}
		$this->createdPosts = array();
		parent::tearDown();
	}

	public function test_permanent_course_delete_removes_its_rows_and_leaves_the_other_course(): void {
		$keep   = $this->seedCourse( 'Keep course' );
		$remove = $this->seedCourse( 'Remove course' );

		wp_delete_post( $remove['course'], true );

		$this->assertNull( get_post( $remove['course'] ) );
		$this->assertNull( get_post( $remove['lesson'] ) );
		$this->assertNull( get_post( $remove['quiz'] ) );
		$this->assertNull( get_post( $remove['question'] ) );
		$this->assertSame( 0, $this->countRows( Schema::sectionsTable( $this->prefix() ), 'course_id', $remove['course'] ) );
		$this->assertSame( 0, $this->countRows( Schema::enrollmentsTable( $this->prefix() ), 'course_id', $remove['course'] ) );
		$this->assertSame( 0, $this->countRows( Schema::progressTable( $this->prefix() ), 'course_id', $remove['course'] ) );
		$this->assertSame( 0, $this->countRows( Schema::progressSummaryTable( $this->prefix() ), 'course_id', $remove['course'] ) );
		$this->assertSame( 0, $this->countRows( Schema::quizAttemptsTable( $this->prefix() ), 'quiz_id', $remove['quiz'] ) );
		$this->assertSame( 0, $this->countRows( Schema::essaySubmissionsTable( $this->prefix() ), 'quiz_id', $remove['quiz'] ) );
		$this->assertSame( 0, $this->countRows( Schema::quizQuestionsTable( $this->prefix() ), 'quiz_id', $remove['quiz'] ) );
		$this->assertFalse( get_option( ContentStatusProgressSync::DIRTY_OPTION_PREFIX . $remove['course'], false ) );

		$this->assertInstanceOf( \WP_Post::class, get_post( $keep['course'] ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $keep['lesson'] ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $keep['quiz'] ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $keep['question'] ) );
		$this->assertSame( 1, $this->countRows( Schema::sectionsTable( $this->prefix() ), 'course_id', $keep['course'] ) );
		$this->assertSame( 1, $this->countRows( Schema::enrollmentsTable( $this->prefix() ), 'course_id', $keep['course'] ) );
		$this->assertSame( 1, $this->countRows( Schema::progressTable( $this->prefix() ), 'course_id', $keep['course'] ) );
		$this->assertSame( 1, $this->countRows( Schema::progressSummaryTable( $this->prefix() ), 'course_id', $keep['course'] ) );
		$this->assertSame( 1, $this->countRows( Schema::quizAttemptsTable( $this->prefix() ), 'quiz_id', $keep['quiz'] ) );
		$this->assertSame( 1, $this->countRows( Schema::essaySubmissionsTable( $this->prefix() ), 'quiz_id', $keep['quiz'] ) );
		$this->assertSame( 1, $this->countRows( Schema::quizQuestionsTable( $this->prefix() ), 'quiz_id', $keep['quiz'] ) );
	}

	public function test_trash_keeps_course_rows_and_posts(): void {
		$course = $this->seedCourse( 'Trash course' );

		wp_trash_post( $course['course'] );

		$this->assertSame( 'trash', get_post_status( $course['course'] ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $course['lesson'] ) );
		$this->assertSame( 1, $this->countRows( Schema::enrollmentsTable( $this->prefix() ), 'course_id', $course['course'] ) );
		$this->assertSame( 1, $this->countRows( Schema::progressTable( $this->prefix() ), 'lesson_id', $course['lesson'] ) );
		$this->assertSame( 1, $this->countRows( Schema::quizAttemptsTable( $this->prefix() ), 'quiz_id', $course['quiz'] ) );
		$this->assertSame( 1, $this->countRows( Schema::quizQuestionsTable( $this->prefix() ), 'quiz_id', $course['quiz'] ) );
		$this->assertSame( 1, $this->countRows( Schema::sectionsTable( $this->prefix() ), 'course_id', $course['course'] ) );
	}

	public function test_deleting_one_lesson_removes_only_its_rows_and_updates_the_summary(): void {
		$course = $this->seedCourse( 'Lesson delete course', 2 );
		$other  = $this->seedCourse( 'Other lesson course' );

		wp_delete_post( $course['lesson'], true );

		$this->assertNull( get_post( $course['lesson'] ) );
		$this->assertNull( get_post( $course['quiz'] ) );
		$this->assertSame( 0, $this->countRows( Schema::progressTable( $this->prefix() ), 'lesson_id', $course['lesson'] ) );
		$this->assertSame( 1, $this->countRows( Schema::progressTable( $this->prefix() ), 'lesson_id', $course['lesson_two'] ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $other['lesson'] ) );
		$this->assertSame( 1, $this->countRows( Schema::progressTable( $this->prefix() ), 'lesson_id', $other['lesson'] ) );

		$summary = $this->summary( $course['course'] );
		$this->assertNotNull( $summary );
		$this->assertSame( 1, (int) $summary->lessons_total );
	}

	public function test_deleting_one_quiz_removes_only_its_rows_and_updates_the_summary(): void {
		$course = $this->seedCourse( 'Quiz delete course' );
		$other  = $this->seedCourse( 'Other quiz course' );

		wp_delete_post( $course['quiz'], true );

		$this->assertNull( get_post( $course['quiz'] ) );
		$this->assertNull( get_post( $course['question'] ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $course['lesson'] ) );
		$this->assertSame( 0, $this->countRows( Schema::quizAttemptsTable( $this->prefix() ), 'quiz_id', $course['quiz'] ) );
		$this->assertSame( 0, $this->countRows( Schema::essaySubmissionsTable( $this->prefix() ), 'quiz_id', $course['quiz'] ) );
		$this->assertSame( 0, $this->countRows( Schema::quizQuestionsTable( $this->prefix() ), 'quiz_id', $course['quiz'] ) );
		$this->assertSame( 1, $this->countRows( Schema::quizAttemptsTable( $this->prefix() ), 'quiz_id', $other['quiz'] ) );
		$this->assertSame( 1, $this->countRows( Schema::progressTable( $this->prefix() ), 'lesson_id', $course['lesson'] ) );
		$this->assertNotNull( $this->summary( $course['course'] ) );
	}

	/**
	 * @return array{course:int, lesson:int, lesson_two:int, quiz:int, question:int, section:int}
	 */
	private function seedCourse( string $title, int $lessons = 1 ): array {
		$courseId = $this->insertPost( PostTypes::COURSE, $title );
		$section  = $this->insertSection( $courseId );
		$lessonId = $this->insertLesson( $courseId, $section, $title . ' lesson' );
		$lessonTwo = 0;
		if ( $lessons > 1 ) {
			$lessonTwo = $this->insertLesson( $courseId, $section, $title . ' lesson two' );
		}
		$quizId     = $this->insertQuiz( $courseId, $lessonId, $title . ' quiz' );
		$questionId = $this->insertQuestion( $quizId, $title . ' question' );
		$userId     = 1;

		$this->insertEnrollment( $userId, $courseId );
		$this->insertProgress( $userId, $lessonId, $courseId );
		if ( $lessonTwo > 0 ) {
			$this->insertProgress( $userId, $lessonTwo, $courseId );
		}
		$this->insertSummary( $userId, $courseId, $lessons, $lessons );
		$this->insertAttempt( $userId, $quizId );
		$this->insertEssay( $userId, $quizId, $questionId );
		update_option( ContentStatusProgressSync::DIRTY_OPTION_PREFIX . $courseId, 1, false );

		return array(
			'course'     => $courseId,
			'lesson'     => $lessonId,
			'lesson_two' => $lessonTwo,
			'quiz'       => $quizId,
			'question'   => $questionId,
			'section'    => $section,
		);
	}

	private function insertPost( string $type, string $title ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => $type,
				'post_title'  => $title,
				'post_status' => 'publish',
			),
			true
		);
		$this->assertIsInt( $id );
		$this->createdPosts[] = $id;
		return $id;
	}

	private function insertLesson( int $courseId, int $sectionId, string $title ): int {
		$id = $this->insertPost( PostTypes::LESSON, $title );
		update_post_meta( $id, PostTypes::META_COURSE_ID, $courseId );
		update_post_meta( $id, PostTypes::META_SECTION_ID, $sectionId );
		return $id;
	}

	private function insertQuiz( int $courseId, int $lessonId, string $title ): int {
		$id = $this->insertPost( PostTypes::QUIZ, $title );
		update_post_meta( $id, PostTypes::META_COURSE_ID, $courseId );
		update_post_meta( $id, PostTypes::META_LESSON_ID, $lessonId );
		return $id;
	}

	private function insertQuestion( int $quizId, string $title ): int {
		global $wpdb;
		$id = $this->insertPost( PostTypes::QUESTION, $title );
		$wpdb->insert(
			Schema::quizQuestionsTable( $this->prefix() ),
			array(
				'quiz_id'     => $quizId,
				'question_id' => $id,
				'sort_order'  => 0,
			),
			array( '%d', '%d', '%d' )
		);
		$wpdb->insert(
			Schema::questionDataTable( $this->prefix() ),
			array(
				'post_id'        => $id,
				'question_type'  => 'mcq',
				'correct_answer' => 'a',
				'points'         => 1,
				'created_at'     => current_time( 'mysql' ),
				'updated_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);
		return $id;
	}

	private function insertSection( int $courseId ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::sectionsTable( $this->prefix() ),
			array(
				'course_id'  => $courseId,
				'title'      => 'Group',
				'sort_order' => 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	private function insertEnrollment( int $userId, int $courseId ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::enrollmentsTable( $this->prefix() ),
			array(
				'user_id'     => $userId,
				'course_id'   => $courseId,
				'status'      => 'active',
				'enrolled_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s' )
		);
	}

	private function insertProgress( int $userId, int $lessonId, int $courseId ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::progressTable( $this->prefix() ),
			array(
				'user_id'      => $userId,
				'lesson_id'    => $lessonId,
				'course_id'    => $courseId,
				'status'       => 'completed',
				'completed_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);
	}

	private function insertSummary( int $userId, int $courseId, int $completed, int $total ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::progressSummaryTable( $this->prefix() ),
			array(
				'user_id'           => $userId,
				'course_id'         => $courseId,
				'lessons_done'      => $completed,
				'lessons_total'     => $total,
				'pct_complete'      => 100,
				'updated_at'        => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%d', '%s' )
		);
	}

	private function insertAttempt( int $userId, int $quizId ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::quizAttemptsTable( $this->prefix() ),
			array(
				'user_id'       => $userId,
				'quiz_id'       => $quizId,
				'score_percent' => 100,
				'passed'        => 1,
				'answers_json'  => '{}',
				'completed_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%f', '%d', '%s', '%s' )
		);
	}

	private function insertEssay( int $userId, int $quizId, int $questionId ): void {
		global $wpdb;
		$attemptId = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE quiz_id = %d ORDER BY id DESC LIMIT 1',
				Schema::quizAttemptsTable( $this->prefix() ),
				$quizId
			)
		);
		$wpdb->insert(
			Schema::essaySubmissionsTable( $this->prefix() ),
			array(
				'attempt_id'      => $attemptId,
				'question_id'     => $questionId,
				'user_id'         => $userId,
				'quiz_id'         => $quizId,
				'status'          => 'pending',
				'points_possible' => 1,
				'created_at'      => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
		);
	}

	private function countRows( string $table, string $column, int $value ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE %i = %d',
				$table,
				$column,
				$value
			)
		);
	}

	private function summary( int $courseId ): ?object {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE course_id = %d AND user_id = %d',
				Schema::progressSummaryTable( $this->prefix() ),
				$courseId,
				1
			)
		);
		return is_object( $row ) ? $row : null;
	}

	private function prefix(): string {
		global $wpdb;
		return $wpdb->prefix;
	}
}
