<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Progress;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Progress\ProgressService;
use MintLMS\Infrastructure\PostType\PostTypes;

/**
 * Recalculate learner progress when lesson, quiz, or question status changes.
 */
final class ContentStatusProgressSync {

	public const CRON_HOOK = 'mintlms_refresh_progress_batch';

	public const BATCH_SIZE = 50;

	public function __construct(
		private ProgressService $progressService,
	) {
	}

	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'onStatusChange' ), 10, 3 );
		add_action( self::CRON_HOOK, array( $this, 'processScheduledBatch' ), 10, 2 );
	}

	public function onStatusChange( string $newStatus, string $oldStatus, \WP_Post $post ): void {
		if ( $newStatus === $oldStatus ) {
			return;
		}

		if ( ! in_array( $post->post_type, array( PostTypes::LESSON, PostTypes::QUIZ, PostTypes::QUESTION ), true ) ) {
			return;
		}

		$courseId = $this->courseIdForPost( $post );
		if ( $courseId <= 0 ) {
			return;
		}

		$this->queueCourseRefresh( $courseId );
	}

	/**
	 * Small courses refresh in this request. Larger courses schedule one event per batch.
	 */
	public function queueCourseRefresh( int $courseId ): void {
		if ( $courseId <= 0 ) {
			return;
		}

		$total = $this->progressService->countCourseEnrollments( $courseId );

		if ( $total <= self::BATCH_SIZE ) {
			$this->progressService->refreshLearnersAfterContentChange( $courseId );
			return;
		}

		for ( $offset = 0; $offset < $total; $offset += self::BATCH_SIZE ) {
			$args = array( $courseId, $offset );
			if ( ! wp_next_scheduled( self::CRON_HOOK, $args ) ) {
				wp_schedule_single_event( time() + 1, self::CRON_HOOK, $args );
			}
		}
	}

	public function processScheduledBatch( int $courseId, int $offset ): void {
		$this->progressService->refreshLearnersBatch( $courseId, $offset );
	}

	private function courseIdForPost( \WP_Post $post ): int {
		$courseId = (int) get_post_meta( $post->ID, PostTypes::META_COURSE_ID, true );
		if ( $courseId > 0 ) {
			return $courseId;
		}

		$lessonId = (int) get_post_meta( $post->ID, PostTypes::META_LESSON_ID, true );
		if ( $lessonId <= 0 && PostTypes::QUESTION === $post->post_type ) {
			$lessonId = $this->lessonIdForQuestion( (int) $post->ID );
		}

		if ( $lessonId <= 0 ) {
			return 0;
		}

		return (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true );
	}

	private function lessonIdForQuestion( int $questionId ): int {
		$wpdb = mintlms_wpdb();
		if ( null === $wpdb ) {
			return 0;
		}

		$junction = \MintLMS\Infrastructure\Database\Schema::validateTable(
			\MintLMS\Infrastructure\Database\Schema::quizQuestionsTable( $wpdb->prefix ),
			$wpdb->prefix
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$quizId = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT quiz_id FROM %i WHERE question_id = %d LIMIT 1',
				$junction,
				$questionId
			)
		);

		if ( $quizId <= 0 ) {
			return 0;
		}

		return (int) get_post_meta( $quizId, PostTypes::META_LESSON_ID, true );
	}
}
