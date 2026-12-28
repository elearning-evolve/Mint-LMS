<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Quiz\QuizTimerService;
use MintLMS\Infrastructure\Cache\WpObjectCache;
use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Infrastructure\Progress\ContentStatusProgressSync;
use MintLMS\Infrastructure\Progress\WpLessonVideoProgress;
use MintLMS\Plugin;

/**
 * Removes Mint rows and child posts when a course, lesson, quiz, or question is permanently deleted.
 *
 * Trash does not fire before_delete_post, so trashed content stays restorable.
 */
final class PermanentDeleteCleanup {

	private const BATCH = 200;

	/** @var array<int, true> */
	private static array $busy = array();

	/** @var array<int, true> */
	private static array $deletingCourses = array();

	/** @var array<int, int> Course id to refresh after a child post is gone, keyed by post id. */
	private static array $refreshAfter = array();

	public function register(): void {
		add_action( 'before_delete_post', array( $this, 'onBeforeDeletePost' ), 10, 2 );
		add_action( 'deleted_post', array( $this, 'onDeletedPost' ), 10, 2 );
	}

	/**
	 * @param int           $postId Post id.
	 * @param \WP_Post|null $post   Post being deleted.
	 */
	public function onBeforeDeletePost( int $postId, $post = null ): void {
		if ( $postId <= 0 || isset( self::$busy[ $postId ] ) ) {
			return;
		}

		if ( ! $post instanceof \WP_Post ) {
			$post = get_post( $postId );
		}

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$type = $post->post_type;
		if ( ! in_array( $type, array( PostTypes::COURSE, PostTypes::LESSON, PostTypes::QUIZ, PostTypes::QUESTION ), true ) ) {
			return;
		}

		self::$busy[ $postId ] = true;

		try {
			if ( PostTypes::COURSE === $type ) {
				$this->deleteCourse( $postId );
			} elseif ( PostTypes::LESSON === $type ) {
				$this->deleteLesson( $postId );
			} elseif ( PostTypes::QUIZ === $type ) {
				$this->deleteQuiz( $postId );
			} else {
				$this->deleteQuestion( $postId );
			}
		} finally {
			unset( self::$busy[ $postId ] );
		}
	}

	/**
	 * Recalculate the course summary after the deleted lesson, quiz, or question is gone.
	 *
	 * @param int           $postId Post id.
	 * @param \WP_Post|null $post   Deleted post.
	 */
	public function onDeletedPost( int $postId, $post = null ): void {
		if ( $post instanceof \WP_Post && ! in_array( $post->post_type, array( PostTypes::LESSON, PostTypes::QUIZ, PostTypes::QUESTION ), true ) ) {
			return;
		}

		if ( ! isset( self::$refreshAfter[ $postId ] ) ) {
			return;
		}

		$courseId = self::$refreshAfter[ $postId ];
		unset( self::$refreshAfter[ $postId ] );

		if ( $courseId <= 0 || isset( self::$deletingCourses[ $courseId ] ) ) {
			return;
		}

		if ( PostTypes::COURSE !== get_post_type( $courseId ) ) {
			return;
		}

		$this->refreshCourse( $courseId );
	}

	private function deleteCourse( int $courseId ): void {
		self::$deletingCourses[ $courseId ] = true;

		try {
			$this->deleteCourseContents( $courseId );
		} finally {
			unset( self::$deletingCourses[ $courseId ] );
		}
	}

	private function deleteCourseContents( int $courseId ): void {
		$lessonIds   = $this->postIdsByMeta( PostTypes::LESSON, PostTypes::META_COURSE_ID, $courseId );
		$quizIds     = $this->quizIdsForCourse( $courseId, $lessonIds );
		$questionIds = $this->exclusiveQuestionIds( $quizIds );

		$this->deleteQuestionRows( $questionIds );
		$this->deleteQuizRows( $quizIds );
		$this->deleteLessonRows( $lessonIds );
		$this->deleteCourseRows( $courseId );
		$this->deleteIdMap( array_merge( array( $courseId ), $lessonIds, $quizIds, $questionIds ) );
		$this->deleteUserMetaKeys( $this->userMetaKeysForCourse( $courseId, $lessonIds, $quizIds ) );
		$this->unlinkWooProducts( $courseId );
		$this->removeCoursePrerequisite( $courseId );
		foreach ( $quizIds as $quizId ) {
			$this->clearQuizPrerequisite( $quizId );
		}

		delete_option( ContentStatusProgressSync::DIRTY_OPTION_PREFIX . $courseId );
		$this->unscheduleCourseRefresh( $courseId );

		$this->deletePosts( $questionIds );
		$this->deletePosts( $quizIds );
		$this->deletePosts( $lessonIds );

		WpObjectCache::invalidateDashboard();
	}

	private function deleteLesson( int $lessonId ): void {
		$courseId = (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true );
		if ( $courseId > 0 && isset( self::$deletingCourses[ $courseId ] ) ) {
			$this->deleteLessonRows( array( $lessonId ) );
			return;
		}

		$quizIds = $this->quizIdsForLesson( $lessonId, $courseId );
		$this->deletePosts( $quizIds );
		$this->deleteLessonRows( array( $lessonId ) );
		$this->deleteIdMap( array( $lessonId ) );
		$this->deleteUserMetaKeys( array( WpLessonVideoProgress::USER_META_PREFIX . $lessonId ) );

		if ( $courseId > 0 ) {
			self::$refreshAfter[ $lessonId ] = $courseId;
		}
	}

	private function deleteQuiz( int $quizId ): void {
		$courseId = $this->courseIdForQuiz( $quizId );
		if ( $courseId > 0 && isset( self::$deletingCourses[ $courseId ] ) ) {
			$this->deleteQuizRows( array( $quizId ) );
			return;
		}

		$questionIds = $this->exclusiveQuestionIds( array( $quizId ) );
		$this->deleteQuestionRows( $questionIds );
		$this->deleteQuizRows( array( $quizId ) );
		$this->deleteIdMap( array( $quizId ) );
		$this->deleteUserMetaKeys( array( QuizTimerService::META_PREFIX . $quizId ) );
		$this->clearQuizPrerequisite( $quizId );
		$this->deletePosts( $questionIds );

		if ( $courseId > 0 ) {
			self::$refreshAfter[ $quizId ] = $courseId;
		}
	}

	private function deleteQuestion( int $questionId ): void {
		$courseId = $this->courseIdForQuestion( $questionId );
		if ( $courseId > 0 && isset( self::$deletingCourses[ $courseId ] ) ) {
			$this->deleteQuestionRows( array( $questionId ) );
			return;
		}

		$this->deleteQuestionRows( array( $questionId ) );
		$this->deleteIdMap( array( $questionId ) );

		if ( $courseId > 0 ) {
			self::$refreshAfter[ $questionId ] = $courseId;
		}
	}

	/**
	 * @param list<int> $lessonIds Lesson ids that belong to the course.
	 * @return list<int>
	 */
	private function quizIdsForCourse( int $courseId, array $lessonIds ): array {
		$byCourse = $this->postIdsByMeta( PostTypes::QUIZ, PostTypes::META_COURSE_ID, $courseId );
		$byLesson = array();

		foreach ( array_chunk( $lessonIds, self::BATCH ) as $chunk ) {
			$byLesson = array_merge( $byLesson, $this->quizIdsByLessonIds( $chunk ) );
		}

		$candidates = $this->uniqueIds( array_merge( $byCourse, $byLesson ) );
		$kept       = array();

		foreach ( $candidates as $quizId ) {
			$owner = $this->courseIdForQuiz( $quizId );
			if ( $owner === $courseId || ( 0 === $owner && in_array( $quizId, $byLesson, true ) ) ) {
				$kept[] = $quizId;
			}
		}

		return $kept;
	}

	/**
	 * @return list<int>
	 */
	private function quizIdsForLesson( int $lessonId, int $courseId ): array {
		$ids  = $this->quizIdsByLessonIds( array( $lessonId ) );
		$kept = array();

		foreach ( $ids as $quizId ) {
			$owner = $this->courseIdForQuiz( $quizId );
			if ( 0 === $courseId || 0 === $owner || $owner === $courseId ) {
				$kept[] = $quizId;
			}
		}

		return $kept;
	}

	private function courseIdForQuiz( int $quizId ): int {
		$courseId = (int) get_post_meta( $quizId, PostTypes::META_COURSE_ID, true );
		if ( $courseId > 0 ) {
			return $courseId;
		}

		$lessonId = (int) get_post_meta( $quizId, PostTypes::META_LESSON_ID, true );
		if ( $lessonId <= 0 ) {
			return 0;
		}

		return (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true );
	}

	private function courseIdForQuestion( int $questionId ): int {
		$quizId = $this->firstQuizIdForQuestion( $questionId );
		if ( $quizId <= 0 ) {
			return 0;
		}

		return $this->courseIdForQuiz( $quizId );
	}

	/**
	 * Questions linked only to the given quizzes.
	 *
	 * @param list<int> $quizIds Quiz ids.
	 * @return list<int>
	 */
	private function exclusiveQuestionIds( array $quizIds ): array {
		$quizIds = $this->uniqueIds( $quizIds );
		if ( array() === $quizIds || ! $this->tableExists( Schema::quizQuestionsTable( $this->prefix() ) ) ) {
			return array();
		}

		$wpdb     = $this->wpdb();
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $this->prefix() ), $this->prefix() );
		$linked   = array();

		foreach ( array_chunk( $quizIds, self::BATCH ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; prepared id list.
			$rows = $wpdb->get_col(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Spread values match the generated %d placeholders.
				$wpdb->prepare(
					'SELECT DISTINCT question_id FROM %i WHERE quiz_id IN (' . $placeholders . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are %d only.
					...array_merge( array( $junction ), $chunk )
				)
			);
			if ( is_array( $rows ) ) {
				$linked = array_merge( $linked, $rows );
			}
		}

		$linked    = $this->uniqueIds( $linked );
		$exclusive = array();

		foreach ( array_chunk( $linked, self::BATCH ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			$quizPlace    = implode( ', ', array_fill( 0, count( $quizIds ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; prepared id list.
			$shared = $wpdb->get_col(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Spread values match the generated %d placeholders.
				$wpdb->prepare(
					'SELECT DISTINCT question_id FROM %i WHERE question_id IN (' . $placeholders . ') AND quiz_id NOT IN (' . $quizPlace . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are %d only.
					...array_merge( array( $junction ), $chunk, $quizIds )
				)
			);
			$shared = is_array( $shared ) ? $this->uniqueIds( $shared ) : array();
			foreach ( $chunk as $questionId ) {
				if ( ! in_array( $questionId, $shared, true ) ) {
					$exclusive[] = $questionId;
				}
			}
		}

		return $exclusive;
	}

	private function firstQuizIdForQuestion( int $questionId ): int {
		if ( $questionId <= 0 || ! $this->tableExists( Schema::quizQuestionsTable( $this->prefix() ) ) ) {
			return 0;
		}

		$wpdb     = $this->wpdb();
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $this->prefix() ), $this->prefix() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$quizId = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT quiz_id FROM %i WHERE question_id = %d ORDER BY id ASC LIMIT 1',
				$junction,
				$questionId
			)
		);

		return (int) $quizId;
	}

	/**
	 * @param list<int> $questionIds Question ids.
	 */
	private function deleteQuestionRows( array $questionIds ): void {
		$questionIds = $this->uniqueIds( $questionIds );
		if ( array() === $questionIds ) {
			return;
		}

		$this->deleteWhereIn( Schema::quizQuestionsTable( $this->prefix() ), 'question_id', $questionIds );
		$this->deleteWhereIn( Schema::questionDataTable( $this->prefix() ), 'post_id', $questionIds );
		$this->deleteWhereIn( Schema::essaySubmissionsTable( $this->prefix() ), 'question_id', $questionIds );
	}

	/**
	 * @param list<int> $quizIds Quiz ids.
	 */
	private function deleteQuizRows( array $quizIds ): void {
		$quizIds = $this->uniqueIds( $quizIds );
		if ( array() === $quizIds ) {
			return;
		}

		$this->deleteWhereIn( Schema::quizQuestionsTable( $this->prefix() ), 'quiz_id', $quizIds );
		$this->deleteWhereIn( Schema::quizAttemptsTable( $this->prefix() ), 'quiz_id', $quizIds );
		$this->deleteWhereIn( Schema::essaySubmissionsTable( $this->prefix() ), 'quiz_id', $quizIds );
		$this->deleteWhereIn( Schema::quizQuestionsLegacyTable( $this->prefix() ), 'quiz_id', $quizIds );
		$this->deleteLegacyByMappedPosts( Schema::quizzesTable( $this->prefix() ), 'quiz', $quizIds );
	}

	/**
	 * @param list<int> $lessonIds Lesson ids.
	 */
	private function deleteLessonRows( array $lessonIds ): void {
		$lessonIds = $this->uniqueIds( $lessonIds );
		if ( array() === $lessonIds ) {
			return;
		}

		$this->deleteWhereIn( Schema::progressTable( $this->prefix() ), 'lesson_id', $lessonIds );
		$this->deleteLegacyByMappedPosts( Schema::lessonsTable( $this->prefix() ), 'lesson', $lessonIds );
	}

	private function deleteCourseRows( int $courseId ): void {
		$this->deleteWhereEquals( Schema::sectionsTable( $this->prefix() ), 'course_id', $courseId );
		$this->deleteWhereEquals( Schema::enrollmentsTable( $this->prefix() ), 'course_id', $courseId );
		$this->deleteWhereEquals( Schema::progressTable( $this->prefix() ), 'course_id', $courseId );
		$this->deleteWhereEquals( Schema::progressSummaryTable( $this->prefix() ), 'course_id', $courseId );
		$this->deleteLegacyByMappedPosts( Schema::coursesTable( $this->prefix() ), 'course', array( $courseId ) );
		$this->deleteLegacyCourseChildren( $courseId );
	}

	private function deleteLegacyCourseChildren( int $courseId ): void {
		$legacyId = $this->legacyIdForPost( 'course', $courseId );
		if ( $legacyId <= 0 ) {
			return;
		}

		$this->deleteWhereEquals( Schema::lessonsTable( $this->prefix() ), 'course_id', $legacyId );
		$this->deleteWhereEquals( Schema::quizzesTable( $this->prefix() ), 'course_id', $legacyId );
	}

	/**
	 * @param list<int> $postIds Post ids.
	 */
	private function deleteIdMap( array $postIds ): void {
		$this->deleteWhereIn( Schema::idMapTable( $this->prefix() ), 'post_id', $postIds );
	}

	/**
	 * @param list<int> $lessonIds Lesson ids.
	 * @param list<int> $quizIds   Quiz ids.
	 * @return list<string>
	 */
	private function userMetaKeysForCourse( int $courseId, array $lessonIds, array $quizIds ): array {
		$keys = array( '_mint_course_review_' . $courseId );

		foreach ( $lessonIds as $lessonId ) {
			$keys[] = WpLessonVideoProgress::USER_META_PREFIX . $lessonId;
		}

		foreach ( $quizIds as $quizId ) {
			$keys[] = QuizTimerService::META_PREFIX . $quizId;
		}

		return $keys;
	}

	/**
	 * @param list<string> $keys User meta keys.
	 */
	private function deleteUserMetaKeys( array $keys ): void {
		$wpdb = $this->wpdb();
		$keys = array_values( array_unique( array_filter( $keys ) ) );

		foreach ( array_chunk( $keys, self::BATCH ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch delete of known Mint user meta keys.
			$wpdb->query(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Spread values match the generated %s placeholders.
				$wpdb->prepare(
					'DELETE FROM %i WHERE meta_key IN (' . $placeholders . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are %s only.
					...array_merge( array( $wpdb->usermeta ), $chunk )
				)
			);
		}
	}

	/**
	 * @return list<int>
	 */
	private function postIdsByMeta( string $postType, string $metaKey, int $metaValue ): array {
		$wpdb   = $this->wpdb();
		$ids    = array();
		$lastId = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Includes trashed posts; request-scoped.
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT p.ID FROM %i AS p INNER JOIN %i AS pm ON pm.post_id = p.ID WHERE p.post_type = %s AND pm.meta_key = %s AND pm.meta_value = %s AND p.ID > %d ORDER BY p.ID ASC LIMIT %d',
					$wpdb->posts,
					$wpdb->postmeta,
					$postType,
					$metaKey,
					(string) $metaValue,
					$lastId,
					self::BATCH
				)
			);

			$rows = is_array( $rows ) ? $this->uniqueIds( $rows ) : array();
			if ( array() === $rows ) {
				break;
			}

			$ids    = array_merge( $ids, $rows );
			$lastId = $rows[ count( $rows ) - 1 ];
		} while ( count( $rows ) === self::BATCH );

		return $ids;
	}

	/**
	 * @param list<int> $lessonIds Lesson ids.
	 * @return list<int>
	 */
	private function quizIdsByLessonIds( array $lessonIds ): array {
		$lessonIds = $this->uniqueIds( $lessonIds );
		if ( array() === $lessonIds ) {
			return array();
		}

		$wpdb         = $this->wpdb();
		$placeholders = implode( ', ', array_fill( 0, count( $lessonIds ), '%s' ) );
		$values       = array_map( 'strval', $lessonIds );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Includes trashed quizzes; prepared id list.
		$rows = $wpdb->get_col(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Spread values match the generated %s placeholders.
			$wpdb->prepare(
				'SELECT p.ID FROM %i AS p INNER JOIN %i AS pm ON pm.post_id = p.ID WHERE p.post_type = %s AND pm.meta_key = %s AND pm.meta_value IN (' . $placeholders . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are %s only.
				...array_merge( array( $wpdb->posts, $wpdb->postmeta, PostTypes::QUIZ, PostTypes::META_LESSON_ID ), $values )
			)
		);

		return is_array( $rows ) ? $this->uniqueIds( $rows ) : array();
	}

	/**
	 * @param list<int> $ids Post ids.
	 */
	private function deletePosts( array $ids ): void {
		foreach ( $this->uniqueIds( $ids ) as $id ) {
			if ( get_post( $id ) instanceof \WP_Post ) {
				wp_delete_post( $id, true );
			}
		}
	}

	private function deleteWhereEquals( string $table, string $column, int $value ): void {
		if ( $value <= 0 || ! $this->tableExists( $table ) ) {
			return;
		}

		$wpdb  = $this->wpdb();
		$table = Schema::validateTable( $table, $this->prefix() );

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched delete on a validated custom table.
			$deleted = $wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE %i = %d LIMIT %d',
					$table,
					$column,
					$value,
					self::BATCH
				)
			);
		} while ( is_int( $deleted ) && $deleted >= self::BATCH );
	}

	/**
	 * @param list<int> $ids Row ids.
	 */
	private function deleteWhereIn( string $table, string $column, array $ids ): void {
		$ids = $this->uniqueIds( $ids );
		if ( array() === $ids || ! $this->tableExists( $table ) ) {
			return;
		}

		$wpdb  = $this->wpdb();
		$table = Schema::validateTable( $table, $this->prefix() );

		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched delete on a validated custom table.
			$wpdb->query(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Spread values match the generated %d placeholders.
				$wpdb->prepare(
					'DELETE FROM %i WHERE %i IN (' . $placeholders . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are %d only.
					...array_merge( array( $table, $column ), $chunk )
				)
			);
		}
	}

	/**
	 * @param list<int> $postIds Post ids.
	 */
	private function deleteLegacyByMappedPosts( string $table, string $entityType, array $postIds ): void {
		$postIds = $this->uniqueIds( $postIds );
		if ( array() === $postIds || ! $this->tableExists( $table ) || ! $this->tableExists( Schema::idMapTable( $this->prefix() ) ) ) {
			return;
		}

		$wpdb  = $this->wpdb();
		$table = Schema::validateTable( $table, $this->prefix() );
		$map   = Schema::validateTable( Schema::idMapTable( $this->prefix() ), $this->prefix() );

		foreach ( array_chunk( $postIds, self::BATCH ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Legacy table cleanup for mapped posts.
			$wpdb->query(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Spread values match the generated placeholders.
				$wpdb->prepare(
					'DELETE FROM %i WHERE id IN (SELECT legacy_id FROM %i WHERE entity_type = %s AND post_id IN (' . $placeholders . '))', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are %d only.
					...array_merge( array( $table, $map, $entityType ), $chunk )
				)
			);
		}
	}

	private function legacyIdForPost( string $entityType, int $postId ): int {
		if ( $postId <= 0 || ! $this->tableExists( Schema::idMapTable( $this->prefix() ) ) ) {
			return 0;
		}

		$wpdb = $this->wpdb();
		$map  = Schema::validateTable( Schema::idMapTable( $this->prefix() ), $this->prefix() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Id map lookup.
		$legacyId = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT legacy_id FROM %i WHERE entity_type = %s AND post_id = %d',
				$map,
				$entityType,
				$postId
			)
		);

		return (int) $legacyId;
	}

	private function unscheduleCourseRefresh( int $courseId ): void {
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			return;
		}

		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) || ! isset( $hooks[ ContentStatusProgressSync::CRON_HOOK ] ) || ! is_array( $hooks[ ContentStatusProgressSync::CRON_HOOK ] ) ) {
				continue;
			}

			foreach ( $hooks[ ContentStatusProgressSync::CRON_HOOK ] as $event ) {
				if ( ! is_array( $event ) || ! isset( $event['args'] ) || ! is_array( $event['args'] ) ) {
					continue;
				}

				if ( (int) ( $event['args'][0] ?? 0 ) !== $courseId ) {
					continue;
				}

				wp_unschedule_event( (int) $timestamp, ContentStatusProgressSync::CRON_HOOK, $event['args'] );
			}
		}
	}

	private function refreshCourse( int $courseId ): void {
		if ( ! did_action( 'plugins_loaded' ) ) {
			return;
		}

		try {
			$sync = new ContentStatusProgressSync( Plugin::progressService() );
		} catch ( \RuntimeException ) {
			return;
		}

		$sync->queueCourseRefresh( $courseId );
	}

	private function tableExists( string $table ): bool {
		static $known = array();

		if ( isset( $known[ $table ] ) ) {
			return $known[ $table ];
		}

		$wpdb = $this->wpdb();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence check for optional legacy tables.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		$known[ $table ] = ( $table === $found );

		return $known[ $table ];
	}

	/**
	 * @param array<int|string, mixed> $ids Raw ids.
	 * @return list<int>
	 */
	private function uniqueIds( array $ids ): array {
		$unique = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$unique[ $id ] = $id;
			}
		}

		return array_values( $unique );
	}

	private function unlinkWooProducts( int $courseId ): void {
		$wpdb   = $this->wpdb();
		$lastId = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched product meta lookup.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT meta_id, post_id FROM %i WHERE meta_key = %s AND meta_value = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d',
					$wpdb->postmeta,
					\MintLMS\Infrastructure\WooCommerce\EnrollmentBridge::META_COURSE_ID,
					(string) $courseId,
					$lastId,
					self::BATCH
				)
			);

			if ( ! is_array( $rows ) || array() === $rows ) {
				break;
			}

			foreach ( $rows as $row ) {
				$lastId = (int) $row->meta_id;
				delete_post_meta( (int) $row->post_id, \MintLMS\Infrastructure\WooCommerce\EnrollmentBridge::META_COURSE_ID, (string) $courseId );
			}
		} while ( count( $rows ) === self::BATCH );
	}

	private function removeCoursePrerequisite( int $courseId ): void {
		$this->rewriteSettingsMeta(
			PostTypes::META_COURSE_SETTINGS,
			static function ( array $settings ) use ( $courseId ): ?array {
				if ( ! isset( $settings['prerequisiteCourseIds'] ) || ! is_array( $settings['prerequisiteCourseIds'] ) ) {
					return null;
				}

				$kept = array();
				foreach ( $settings['prerequisiteCourseIds'] as $id ) {
					if ( (int) $id !== $courseId && (int) $id > 0 ) {
						$kept[] = (int) $id;
					}
				}

				if ( array_map( 'intval', $settings['prerequisiteCourseIds'] ) === $kept ) {
					return null;
				}

				$settings['prerequisiteCourseIds'] = array_values( array_unique( $kept ) );

				return $settings;
			}
		);
	}

	private function clearQuizPrerequisite( int $quizId ): void {
		$this->rewriteSettingsMeta(
			PostTypes::META_QUIZ_SETTINGS,
			static function ( array $settings ) use ( $quizId ): ?array {
				if ( (int) ( $settings['prerequisiteQuizId'] ?? 0 ) !== $quizId ) {
					return null;
				}

				$settings['prerequisiteQuizId'] = 0;

				return $settings;
			}
		);
	}

	/**
	 * @param callable(array<string, mixed>): ?array<string, mixed> $rewrite Returns updated settings, or null when unchanged.
	 */
	private function rewriteSettingsMeta( string $metaKey, callable $rewrite ): void {
		$wpdb   = $this->wpdb();
		$lastId = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched settings scan.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT meta_id, post_id FROM %i WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d',
					$wpdb->postmeta,
					$metaKey,
					$lastId,
					self::BATCH
				)
			);

			if ( ! is_array( $rows ) || array() === $rows ) {
				break;
			}

			foreach ( $rows as $row ) {
				$lastId   = (int) $row->meta_id;
				$postId   = (int) $row->post_id;
				$settings = $this->settingsArray( get_post_meta( $postId, $metaKey, true ) );
				if ( null === $settings ) {
					continue;
				}

				$updated = $rewrite( $settings );
				if ( null === $updated ) {
					continue;
				}

				if ( PostTypes::META_COURSE_SETTINGS === $metaKey ) {
					$encoded = wp_json_encode( $updated );
					update_post_meta( $postId, $metaKey, is_string( $encoded ) ? $encoded : '{}' );
				} else {
					update_post_meta( $postId, $metaKey, $updated );
				}
			}
		} while ( count( $rows ) === self::BATCH );
	}

	/**
	 * @param mixed $raw Stored settings.
	 * @return array<string, mixed>|null
	 */
	private function settingsArray( mixed $raw ): ?array {
		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	private function prefix(): string {
		return $this->wpdb()->prefix;
	}

	private function wpdb(): \wpdb {
		global $wpdb;

		if ( ! $wpdb instanceof \wpdb ) {
			throw new \RuntimeException( 'WordPress database is unavailable.' );
		}

		return $wpdb;
	}
}
