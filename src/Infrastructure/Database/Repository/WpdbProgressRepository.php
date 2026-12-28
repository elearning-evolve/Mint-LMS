<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Repository;

defined( 'ABSPATH' ) || exit;

use MintLMS\Domain\Progress\CompleteLessonResult;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Progress\ProgressSummary;
use MintLMS\Domain\Shared\UserId;
use MintLMS\Infrastructure\Database\Schema;

final class WpdbProgressRepository implements ProgressRepositoryInterface {

	/**
	 * Request-scoped summaries. Null means the learner has no stored row.
	 *
	 * @var array<string, ProgressSummary|null>
	 */
	private array $summaryCache = array();

	public function __construct(
		private \wpdb $wpdb,
	) {
	}

	public function findLessonCourseId( int $lessonId ): ?int {
		$post = get_post( $lessonId );

		if ( ! $post instanceof \WP_Post || \MintLMS\Infrastructure\PostType\PostTypes::LESSON !== $post->post_type ) {
			return null;
		}

		$courseId = (int) get_post_meta( $lessonId, \MintLMS\Infrastructure\PostType\PostTypes::META_COURSE_ID, true );

		return $courseId > 0 ? $courseId : null;
	}

	public function isUserEnrolled( int $userId, int $courseId ): bool {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE user_id = %d AND course_id = %d AND status IN (%s, %s)',
				$table,
				$userId,
				$courseId,
				'active',
				'completed'
			)
		);

		return null !== $found;
	}

	public function isLessonComplete( int $userId, int $lessonId ): bool {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE user_id = %d AND lesson_id = %d',
				$table,
				$userId,
				$lessonId
			)
		);

		return null !== $found;
	}

	public function completeLesson(
		int $userId,
		int $lessonId,
		int $courseId,
		\DateTimeImmutable $completedAt,
	): CompleteLessonResult {
		$this->beginTransaction();

		try {
			$wasNewlyCompleted = false;

			if ( ! $this->isLessonComplete( $userId, $lessonId ) ) {
				$this->insertProgress( $userId, $lessonId, $courseId, $completedAt );
				$wasNewlyCompleted = true;
			}

			$summary             = $this->recalculateSummaryInternal( $userId, $courseId, $completedAt, $lessonId );
			$courseJustCompleted = $this->markEnrollmentCompletedIfNeeded( $userId, $courseId, $summary, $completedAt );

			$this->commitTransaction();

			/**
			 * Fires after progress changes so dashboard aggregates can refresh.
			 */
			do_action( 'mintlms_dashboard_cache_invalidate' );

			return new CompleteLessonResult( $wasNewlyCompleted, $summary, $courseJustCompleted );
		} catch ( \Throwable $exception ) {
			$this->rollbackTransaction();
			throw $exception;
		}
	}

	public function uncompleteLesson(
		int $userId,
		int $lessonId,
		\DateTimeImmutable $updatedAt,
	): void {
		$wpdb     = $this->wpdb;
		$courseId = $this->findLessonCourseId( $lessonId );

		if ( null === $courseId ) {
			return;
		}

		$this->beginTransaction();

		try {
			$progressTable = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete(
				$progressTable,
				array(
					'user_id'   => $userId,
					'lesson_id' => $lessonId,
				),
				array( '%d', '%d' )
			);

			$this->recalculateSummaryInternal( $userId, $courseId, $updatedAt, null );

			$this->commitTransaction();

			/**
			 * Fires after progress changes so dashboard aggregates can refresh.
			 */
			do_action( 'mintlms_dashboard_cache_invalidate' );
		} catch ( \Throwable $exception ) {
			$this->rollbackTransaction();
			throw $exception;
		}
	}

	public function getSummary( int $userId, int $courseId ): ?ProgressSummary {
		$key = $this->summaryCacheKey( $userId, $courseId );
		if ( array_key_exists( $key, $this->summaryCache ) ) {
			return $this->summaryCache[ $key ];
		}

		$summaries = $this->getSummariesForUser( $userId, array( $courseId ) );

		return $summaries[ $courseId ] ?? null;
	}

	/**
	 * @param list<int> $courseIds
	 * @return array<int, ProgressSummary>
	 */
	public function getSummariesForUser( int $userId, array $courseIds ): array {
		$courseIds = array_values( array_unique( array_filter( array_map( 'intval', $courseIds ) ) ) );
		if ( $userId <= 0 || array() === $courseIds ) {
			return array();
		}

		$missing = array();
		$out     = array();
		foreach ( $courseIds as $courseId ) {
			$key = $this->summaryCacheKey( $userId, $courseId );
			if ( array_key_exists( $key, $this->summaryCache ) ) {
				if ( $this->summaryCache[ $key ] instanceof ProgressSummary ) {
					$out[ $courseId ] = $this->summaryCache[ $key ];
				}
				continue;
			}
			$missing[] = $courseId;
		}

		if ( array() === $missing ) {
			return $out;
		}

		$loaded = $this->loadSummariesForUser( $userId, $missing );
		foreach ( $missing as $courseId ) {
			$summary = $loaded[ $courseId ] ?? null;
			$this->summaryCache[ $this->summaryCacheKey( $userId, $courseId ) ] = $summary;
			if ( $summary instanceof ProgressSummary ) {
				$out[ $courseId ] = $summary;
			}
		}

		return $out;
	}

	public function forgetCachedSummary( int $userId, int $courseId ): void {
		unset( $this->summaryCache[ $this->summaryCacheKey( $userId, $courseId ) ] );
	}

	public function isEnrollmentCompleted( int $userId, int $courseId ): bool {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$completedAt = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT completed_at FROM %i WHERE user_id = %d AND course_id = %d',
				$table,
				$userId,
				$courseId
			)
		);

		return is_string( $completedAt ) && '' !== $completedAt;
	}

	public function recalculateSummary(
		int $userId,
		int $courseId,
		\DateTimeImmutable $updatedAt,
		?int $lastLessonId = null,
	): ProgressSummary {
		$this->beginTransaction();

		try {
			$summary = $this->recalculateSummaryInternal( $userId, $courseId, $updatedAt, $lastLessonId );
			$this->commitTransaction();

			return $summary;
		} catch ( \Throwable $exception ) {
			$this->rollbackTransaction();
			throw $exception;
		}
	}

	public function getCompletedLessonIds( int $userId, int $courseId ): array {
		$wpdb          = $this->wpdb;
		$progressTable = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$postsTable    = $wpdb->posts;
		$postmetaTable = $wpdb->postmeta;
		$lessonType    = \MintLMS\Infrastructure\PostType\PostTypes::LESSON;
		$courseMeta    = \MintLMS\Infrastructure\PostType\PostTypes::META_COURSE_ID;
		$sortMeta      = \MintLMS\Infrastructure\PostType\PostTypes::META_SORT_ORDER;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.lesson_id
				FROM %i p
				INNER JOIN %i l ON l.ID = p.lesson_id AND l.post_type = %s AND l.post_status = 'publish'
				INNER JOIN %i cm ON cm.post_id = l.ID AND cm.meta_key = %s AND cm.meta_value = %s
				LEFT JOIN %i sm ON sm.post_id = l.ID AND sm.meta_key = %s
				WHERE p.user_id = %d AND p.course_id = %d
				ORDER BY CAST(COALESCE(sm.meta_value, '0') AS UNSIGNED) ASC, l.ID ASC",
				$progressTable,
				$postsTable,
				$lessonType,
				$postmetaTable,
				$courseMeta,
				(string) $courseId,
				$postmetaTable,
				$sortMeta,
				$userId,
				$courseId
			)
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( 'intval', $rows );
	}

	/**
	 * Completions are stored in UTC (SystemClock). Bounds may carry the site
	 * timezone; compare in UTC, then bucket each row into the site calendar day.
	 *
	 * @return array<string, int>
	 */
	public function countLessonCompletionsByDay(
		int $userId,
		\DateTimeImmutable $fromInclusive,
		\DateTimeImmutable $toExclusive,
	): array {
		if ( $userId <= 0 ) {
			return array();
		}

		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$utc   = new \DateTimeZone( 'UTC' );
		// Display timezone for day keys (Mon/Tue bars match the learner's site day).
		$displayTz = $fromInclusive->getTimezone();
		if ( ! $displayTz ) {
			$displayTz = $utc;
		}
		$fromLocal = $fromInclusive->setTimezone( $displayTz );
		$toLocal   = $toExclusive->setTimezone( $displayTz );
		$fromKey   = $fromLocal->format( 'Y-m-d' );
		$toKey     = $toLocal->format( 'Y-m-d' );
		// Pad UTC window so rows stored as UTC *or* site-local wall time still load,
		// then keep only days that fall inside the requested local range.
		$fromUtc    = $fromLocal->setTimezone( $utc )->modify( '-14 hours' );
		$toUtc      = $toLocal->setTimezone( $utc )->modify( '+14 hours' );
		$postsTable = $wpdb->posts;
		$lessonType = \MintLMS\Infrastructure\PostType\PostTypes::LESSON;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.completed_at
				FROM %i p
				INNER JOIN %i l ON l.ID = p.lesson_id AND l.post_type = %s AND l.post_status = 'publish'
				WHERE p.user_id = %d
					AND p.completed_at IS NOT NULL
					AND p.completed_at >= %s
					AND p.completed_at < %s
				ORDER BY p.completed_at ASC",
				$table,
				$postsTable,
				$lessonType,
				$userId,
				$fromUtc->format( 'Y-m-d H:i:s' ),
				$toUtc->format( 'Y-m-d H:i:s' )
			)
		);

		if ( ! is_array( $rows ) || array() === $rows ) {
			return array();
		}

		$out = array();
		foreach ( $rows as $row ) {
			$raw = isset( $row->completed_at ) ? (string) $row->completed_at : '';
			if ( '' === $raw ) {
				continue;
			}
			try {
				$atUtc = new \DateTimeImmutable( $raw, $utc );
			} catch ( \Exception $exception ) {
				continue;
			}
			$key = $atUtc->setTimezone( $displayTz )->format( 'Y-m-d' );
			if ( $key < $fromKey || $key >= $toKey ) {
				continue;
			}
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = 0;
			}
			++$out[ $key ];
		}

		return $out;
	}

	public function countLessonsInCourse( int $courseId ): int {
		$query = new \WP_Query(
			array(
				'post_type'              => \MintLMS\Infrastructure\PostType\PostTypes::LESSON,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => \MintLMS\Infrastructure\PostType\PostTypes::META_COURSE_ID,
						'value' => $courseId,
					),
				),
			)
		);

		return (int) $query->found_posts;
	}

	public function lessonHasProgress( int $lessonId ): bool {
		if ( $lessonId <= 0 ) {
			return false;
		}

		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE lesson_id = %d LIMIT 1',
				$table,
				$lessonId
			)
		);

		return null !== $found && '' !== $found;
	}

	public function onLessonDeleted( int $lessonId, \DateTimeImmutable $updatedAt ): void {
		$wpdb     = $this->wpdb;
		$courseId = $this->findLessonCourseId( $lessonId );

		if ( null === $courseId ) {
			return;
		}

		$progressTable = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$userIds = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT user_id FROM %i WHERE lesson_id = %d',
				$progressTable,
				$lessonId
			)
		);

		$this->beginTransaction();

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete(
				$progressTable,
				array( 'lesson_id' => $lessonId ),
				array( '%d' )
			);

			if ( is_array( $userIds ) ) {
				foreach ( $userIds as $userId ) {
					$this->recalculateSummaryInternal( (int) $userId, $courseId, $updatedAt, null );
				}
			}

			$this->commitTransaction();
		} catch ( \Throwable $exception ) {
			$this->rollbackTransaction();
			throw $exception;
		}
	}

	private function insertProgress(
		int $userId,
		int $lessonId,
		int $courseId,
		\DateTimeImmutable $completedAt,
	): void {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			array(
				'user_id'      => $userId,
				'lesson_id'    => $lessonId,
				'course_id'    => $courseId,
				'status'       => 'completed',
				'completed_at' => $completedAt->format( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			throw new \RuntimeException( 'Failed to record lesson progress.' );
		}
	}

	private function recalculateSummaryInternal(
		int $userId,
		int $courseId,
		\DateTimeImmutable $updatedAt,
		?int $lastLessonId,
	): ProgressSummary {
		$wpdb         = $this->wpdb;
		$lessonsTotal = $this->countLessonsInCourse( $courseId );
		$lessonsDone  = $this->countCompletedLessons( $userId, $courseId );
		$pctComplete  = $this->calculatePercent( $lessonsDone, $lessonsTotal );

		if ( null === $lastLessonId ) {
			$lastLessonId = $this->findLastCompletedLessonId( $userId, $courseId );
		}

		$table = Schema::validateTable( Schema::progressSummaryTable( $wpdb->prefix ), $wpdb->prefix );
		$now   = $updatedAt->format( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Progress summary upsert; request-scoped custom table.
		$replaced = $wpdb->replace(
			$table,
			array(
				'user_id'        => $userId,
				'course_id'      => $courseId,
				'lessons_done'   => $lessonsDone,
				'lessons_total'  => $lessonsTotal,
				'pct_complete'   => $pctComplete,
				'last_lesson_id' => $lastLessonId,
				'updated_at'     => $now,
			),
			array( '%d', '%d', '%d', '%d', '%f', '%d', '%s' )
		);

		if ( false === $replaced ) {
			throw new \RuntimeException( 'Failed to update progress summary.' );
		}

		$this->forgetCachedSummary( $userId, $courseId );

		return new ProgressSummary(
			UserId::fromInt( $userId ),
			$courseId,
			$lessonsDone,
			$lessonsTotal,
			$pctComplete,
			$lastLessonId,
			$updatedAt,
		);
	}

	/**
	 * Three read queries: stored rows, published lesson totals, completed published lessons.
	 *
	 * @param list<int> $courseIds
	 * @return array<int, ProgressSummary>
	 */
	private function loadSummariesForUser( int $userId, array $courseIds ): array {
		$wpdb          = $this->wpdb;
		$summaryTable  = Schema::validateTable( Schema::progressSummaryTable( $wpdb->prefix ), $wpdb->prefix );
		$progressTable = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$postsTable    = $wpdb->posts;
		$postmetaTable = $wpdb->postmeta;
		$lessonType    = \MintLMS\Infrastructure\PostType\PostTypes::LESSON;
		$courseMeta    = \MintLMS\Infrastructure\PostType\PostTypes::META_COURSE_ID;
		$metaValues    = array_map( 'strval', $courseIds );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$summaryRows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					'SELECT user_id, course_id, lessons_done, lessons_total, pct_complete, last_lesson_id, updated_at
					FROM %%i
					WHERE user_id = %%d AND course_id IN (%s)',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge( array( $summaryTable, $userId ), $courseIds )
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$totalRows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					"SELECT pm.meta_value AS course_id, COUNT(*) AS total
					FROM %%i p
					INNER JOIN %%i pm ON pm.post_id = p.ID AND pm.meta_key = %%s
					WHERE p.post_type = %%s AND p.post_status = 'publish'
						AND pm.meta_value IN (%s)
					GROUP BY pm.meta_value",
					implode( ',', array_fill( 0, count( $metaValues ), '%s' ) )
				),
				array_merge( array( $postsTable, $postmetaTable, $courseMeta, $lessonType ), $metaValues )
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$doneRows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					"SELECT p.course_id, p.lesson_id, p.completed_at, p.id
					FROM %%i p
					INNER JOIN %%i l ON l.ID = p.lesson_id AND l.post_type = %%s AND l.post_status = 'publish'
					INNER JOIN %%i cm ON cm.post_id = l.ID AND cm.meta_key = %%s
					WHERE p.user_id = %%d AND p.course_id IN (%s)
						AND CAST(cm.meta_value AS UNSIGNED) = p.course_id",
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge( array( $progressTable, $postsTable, $lessonType, $postmetaTable, $courseMeta, $userId ), $courseIds )
			)
		);

		$totals = array();
		if ( is_array( $totalRows ) ) {
			foreach ( $totalRows as $totalRow ) {
				$totals[ (int) $totalRow->course_id ] = (int) $totalRow->total;
			}
		}

		$doneCounts = array();
		$doneIds    = array();
		$lastDone   = array();
		if ( is_array( $doneRows ) ) {
			foreach ( $doneRows as $doneRow ) {
				$courseId = (int) $doneRow->course_id;
				$lessonId = (int) $doneRow->lesson_id;
				if ( ! isset( $doneCounts[ $courseId ] ) ) {
					$doneCounts[ $courseId ] = 0;
					$doneIds[ $courseId ]    = array();
				}
				++$doneCounts[ $courseId ];
				$doneIds[ $courseId ][] = $lessonId;

				$completedAt = (string) $doneRow->completed_at;
				$rowId       = (int) $doneRow->id;
				if ( ! isset( $lastDone[ $courseId ] )
					|| $completedAt > $lastDone[ $courseId ]['at']
					|| ( $completedAt === $lastDone[ $courseId ]['at'] && $rowId > $lastDone[ $courseId ]['id'] ) ) {
					$lastDone[ $courseId ] = array(
						'lesson' => $lessonId,
						'at'     => $completedAt,
						'id'     => $rowId,
					);
				}
			}
		}

		$out = array();
		if ( ! is_array( $summaryRows ) ) {
			return $out;
		}

		foreach ( $summaryRows as $row ) {
			$summary  = $this->mapRowToSummary( $row );
			$courseId = $summary->courseId;
			$total    = $totals[ $courseId ] ?? 0;
			$done     = $doneCounts[ $courseId ] ?? 0;

			if ( $summary->lessonsTotal === $total && $summary->lessonsDone === $done ) {
				$out[ $courseId ] = $summary;
				continue;
			}

			$lastLessonId = $summary->lastLessonId;
			$completedIds = $doneIds[ $courseId ] ?? array();
			if ( null !== $lastLessonId && ! in_array( $lastLessonId, $completedIds, true ) ) {
				$lastLessonId = isset( $lastDone[ $courseId ] ) ? (int) $lastDone[ $courseId ]['lesson'] : null;
			}

			$out[ $courseId ] = new ProgressSummary(
				$summary->userId,
				$courseId,
				$done,
				$total,
				$this->calculatePercent( $done, $total ),
				$lastLessonId,
				$summary->updatedAt,
			);
		}

		return $out;
	}

	private function summaryCacheKey( int $userId, int $courseId ): string {
		return $userId . ':' . $courseId;
	}

	private function countCompletedLessons( int $userId, int $courseId ): int {
		return count( $this->getCompletedLessonIds( $userId, $courseId ) );
	}

	private function findLastCompletedLessonId( int $userId, int $courseId ): ?int {
		$wpdb       = $this->wpdb;
		$table      = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$postsTable = $wpdb->posts;
		$lessonType = \MintLMS\Infrastructure\PostType\PostTypes::LESSON;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$lessonId = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.lesson_id FROM %i p
				INNER JOIN %i l ON l.ID = p.lesson_id AND l.post_type = %s AND l.post_status = 'publish'
				WHERE p.user_id = %d AND p.course_id = %d
				ORDER BY p.completed_at DESC, p.id DESC
				LIMIT 1",
				$table,
				$postsTable,
				$lessonType,
				$userId,
				$courseId
			)
		);

		if ( null === $lessonId ) {
			return null;
		}

		return (int) $lessonId;
	}

	public function markEnrollmentCompletedIfNeeded(
		int $userId,
		int $courseId,
		ProgressSummary $summary,
		\DateTimeImmutable $completedAt,
	): bool {
		$wpdb = $this->wpdb;
		if ( ! $summary->isCourseComplete() ) {
			return false;
		}

		$table = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT completed_at FROM %i WHERE user_id = %d AND course_id = %d',
				$table,
				$userId,
				$courseId
			)
		);

		if ( null !== $existing && '' !== $existing ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'completed_at' => $completedAt->format( 'Y-m-d H:i:s' ),
				'status'       => 'completed',
			),
			array(
				'user_id'   => $userId,
				'course_id' => $courseId,
			),
			array( '%s', '%s' ),
			array( '%d', '%d' )
		);

		return true;
	}

	private function calculatePercent( int $lessonsDone, int $lessonsTotal ): float {
		if ( $lessonsTotal <= 0 ) {
			return 0.0;
		}

		return round( ( $lessonsDone / $lessonsTotal ) * 100, 2 );
	}

	private function mapRowToSummary( object $row ): ProgressSummary {
		$lastLessonId = null;

		if ( null !== $row->last_lesson_id && '' !== $row->last_lesson_id ) {
			$lastLessonId = (int) $row->last_lesson_id;
		}

		return new ProgressSummary(
			UserId::fromInt( (int) $row->user_id ),
			(int) $row->course_id,
			(int) $row->lessons_done,
			(int) $row->lessons_total,
			(float) $row->pct_complete,
			$lastLessonId,
			new \DateTimeImmutable( (string) $row->updated_at ),
		);
	}

	private function beginTransaction(): void {
		$wpdb = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );
	}

	private function commitTransaction(): void {
		$wpdb = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'COMMIT' );
	}

	private function rollbackTransaction(): void {
		$wpdb = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'ROLLBACK' );
	}
}
