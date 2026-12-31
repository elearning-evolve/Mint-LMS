<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Repository;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\AdminDashboardRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Infrastructure\Cache\WpObjectCache;
use MintLMS\Infrastructure\Database\Schema;
use MintLMS\Infrastructure\PostType\PostTypes;

final class WpdbAdminDashboardRepository implements AdminDashboardRepositoryInterface {

	/** @var array<string, list<array{user_id: int, course_id: int, done: int, total: int, pct: float, completed: bool}>> */
	private array $publishedPercentCache = array();

	public function __construct(
		private \wpdb $wpdb,
	) {
	}

	/**
	 * Status values for counted enrolments: learning or finished (not cancelled).
	 *
	 * @return list<string>
	 */
	private function countedEnrollmentStatusArgs(): array {
		return array(
			EnrollmentStatus::Active->value,
			EnrollmentStatus::Completed->value,
		);
	}

	/**
	 * @param list<int> $courseIds
	 * @return array<string, mixed>
	 */
	public function getAuthorStats( int $authorId, array $courseIds ): array {
		$courseIds = array_values( array_map( 'intval', $courseIds ) );
		sort( $courseIds );

		$cacheKey = WpObjectCache::dashboardCacheKey(
			'author_stats_' . $authorId . '_' . md5( (string) wp_json_encode( $courseIds ) )
		);
		$cached   = wp_cache_get( $cacheKey, WpObjectCache::GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$wpdb             = $this->wpdb;
		$prefix           = $wpdb->prefix;
		$postsTable       = $wpdb->posts;
		$postmetaTable    = $wpdb->postmeta;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $prefix ), $prefix );
		$progressTable    = Schema::validateTable( Schema::progressTable( $prefix ), $prefix );
		$sectionsTable    = Schema::validateTable( Schema::sectionsTable( $prefix ), $prefix );
		$courseType       = PostTypes::COURSE;
		$lessonType       = PostTypes::LESSON;
		$sectionMeta      = PostTypes::META_SECTION_ID;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
		$publishedCount = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE post_type = %s AND post_author = %d AND post_status = 'publish'",
				$postsTable,
				$courseType,
				$authorId
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
		$draftCount = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE post_type = %s AND post_author = %d AND post_status = 'draft'",
				$postsTable,
				$courseType,
				$authorId
			)
		);

		$studentsTotal = 0;
		$finishedCount = 0;
		$startedCount  = 0;

		if ( array() !== $courseIds ) {

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$studentsTotal = (int) $wpdb->get_var(
				$wpdb->prepare(
					sprintf(
						'SELECT COUNT(DISTINCT user_id) FROM %%i WHERE course_id IN (%s) AND ',
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					) . 'status IN (%s,%s)',
					array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs() )
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$finishedCount = $this->countPublishedCourseCompletions( $courseIds );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$startedCount = (int) $wpdb->get_var(
				$wpdb->prepare(
					sprintf(
						'SELECT COUNT(*) FROM %%i WHERE course_id IN (%s) AND ',
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					) . 'status IN (%s,%s)',
					array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs() )
				)
			);
		}

		$finishedPct = $startedCount > 0 ? round( ( $finishedCount / $startedCount ) * 100 ) : null;

		$weekAgo = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );

		$lessonsDone7d = 0;

		if ( array() !== $courseIds ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$lessonsDone7d = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i p
					INNER JOIN %i c ON c.ID = p.course_id AND c.post_type = %s
					INNER JOIN %i l ON l.ID = p.lesson_id AND l.post_type = %s AND l.post_status = 'publish'
					WHERE c.post_author = %d AND p.completed_at >= %s",
					$progressTable,
					$postsTable,
					$courseType,
					$postsTable,
					$lessonType,
					$authorId,
					$weekAgo
				)
			);
		}

		$studentsDelta = 0;
		if ( array() !== $courseIds ) {

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$studentsDelta = (int) $wpdb->get_var(
				$wpdb->prepare(
					sprintf(
						'SELECT COUNT(*) FROM %%i WHERE course_id IN (%s) AND ',
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					) . 'status IN (%s,%s)' . ' AND enrolled_at >= %s',
					array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $weekAgo ) )
				)
			);
		}

		$courseStats = array();

		if ( array() !== $courseIds ) {
			$courseStats = $this->getCourseStatsBatch( $courseIds );

			foreach ( $courseIds as $courseId ) {
				if ( ! isset( $courseStats[ $courseId ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
				$emptySections = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM %i s
						WHERE s.course_id = %d
						AND NOT EXISTS (
							SELECT 1 FROM %i pm
							INNER JOIN %i l ON l.ID = pm.post_id AND l.post_type = %s AND l.post_status NOT IN ('trash','auto-draft')
							WHERE pm.meta_key = %s AND pm.meta_value = CAST(s.id AS CHAR)
						)",
						$sectionsTable,
						$courseId,
						$postmetaTable,
						$postsTable,
						$lessonType,
						$sectionMeta
					)
				);

				$courseStats[ $courseId ]['empty_sections'] = $emptySections;
			}
		}

		$activity = array();

		if ( array() !== $courseIds ) {

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$completedRows = $wpdb->get_results(
				$wpdb->prepare(
					sprintf(
						"SELECT e.user_id, c.post_title AS course_title, e.completed_at AS occurred_at, 'completed' AS type
					FROM %%i e
					INNER JOIN %%i c ON c.ID = e.course_id AND c.post_type = %%s
					WHERE e.course_id IN (%s) AND e.completed_at IS NOT NULL AND e.status IN ('active', 'completed')
					ORDER BY e.completed_at DESC LIMIT 5",
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					),
					array_merge( array( $enrollmentsTable, $postsTable, $courseType ), $courseIds )
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$enrolledRows = $wpdb->get_results(
				$wpdb->prepare(
					sprintf(
						'SELECT e.user_id, c.post_title AS course_title, e.enrolled_at AS occurred_at, \'enrolled\' AS type
					FROM %%i e
					INNER JOIN %%i c ON c.ID = e.course_id AND c.post_type = %%s
					WHERE e.course_id IN (%s) AND e.',
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					) . 'status IN (%s,%s)' . '
					ORDER BY e.enrolled_at DESC LIMIT 5',
					array_merge( array( $enrollmentsTable, $postsTable, $courseType ), $courseIds, $this->countedEnrollmentStatusArgs() )
				)
			);
			$merged       = array();

			if ( is_array( $completedRows ) ) {
				foreach ( $completedRows as $row ) {
					$merged[] = array(
						'user_id'      => (int) $row->user_id,
						'course_title' => (string) $row->course_title,
						'occurred_at'  => (string) $row->occurred_at,
						'type'         => 'completed',
					);
				}
			}

			if ( is_array( $enrolledRows ) ) {
				foreach ( $enrolledRows as $row ) {
					$merged[] = array(
						'user_id'      => (int) $row->user_id,
						'course_title' => (string) $row->course_title,
						'occurred_at'  => (string) $row->occurred_at,
						'type'         => 'enrolled',
					);
				}
			}

			usort(
				$merged,
				static fn( array $a, array $b ): int => strcmp( $b['occurred_at'], $a['occurred_at'] )
			);

			$activity = array_slice( $merged, 0, 5 );
		}

		$weeklyCompletions = 0;
		if ( array() !== $courseIds ) {

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$weeklyCompletions = (int) $wpdb->get_var(
				$wpdb->prepare(
					sprintf(
						'SELECT COUNT(*) FROM %%i WHERE course_id IN (%s) AND completed_at >= %%s',
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					),
					array_merge( array( $enrollmentsTable ), $courseIds, array( $weekAgo ) )
				)
			);
		}

		$signalLine = '';

		if ( $studentsTotal > 0 ) {
			if ( $weeklyCompletions > 0 ) {
				$signalLine = sprintf(
					/* translators: 1: student count, 2: weekly completion count */
					_n(
						'%1$d student is learning with you. %2$d finished a course this week.',
						'%1$d students are learning with you. %2$d finished a course this week.',
						$studentsTotal,
						'mint-lms'
					),
					$studentsTotal,
					$weeklyCompletions
				);
			} else {
				$signalLine = sprintf(
					// translators: %d: student count
					_n(
						'%d student is learning with you.',
						'%d students are learning with you.',
						$studentsTotal,
						'mint-lms'
					),
					$studentsTotal
				);
			}
		} else {
			$signalLine = __( 'Create a course to start welcoming students.', 'mint-lms' );
		}

		$result = array(
			'students_total'  => $studentsTotal,
			'finished_pct'    => $finishedPct,
			'finished_count'  => $finishedCount,
			'started_count'   => $startedCount,
			'published_count' => $publishedCount,
			'draft_count'     => $draftCount,
			'lessons_done_7d' => $lessonsDone7d,
			'students_delta'  => $studentsDelta,
			'finished_delta'  => 0,
			'courses'         => $courseStats,
			'activity'        => $activity,
			'signal_line'     => $signalLine,
		);

		wp_cache_set( $cacheKey, $result, WpObjectCache::GROUP, WpObjectCache::DASHBOARD_TTL );

		return $result;
	}

	/**
	 * @param list<int> $courseIds
	 * @return array<int, array{students: int, completion_pct: int|null, lesson_count: int}>
	 */
	public function getCourseStatsBatch( array $courseIds ): array {
		$wpdb = $this->wpdb;
		if ( array() === $courseIds ) {
			return array();
		}

		$courseIds = array_values( array_map( 'intval', $courseIds ) );
		sort( $courseIds );

		$cacheKey = WpObjectCache::dashboardCacheKey(
			'course_stats_v2_' . md5( (string) wp_json_encode( $courseIds ) )
		);
		$cached   = wp_cache_get( $cacheKey, WpObjectCache::GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$prefix           = $wpdb->prefix;
		$postsTable       = $wpdb->posts;
		$postmetaTable    = $wpdb->postmeta;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $prefix ), $prefix );
		$lessonType       = PostTypes::LESSON;
		$courseMeta       = PostTypes::META_COURSE_ID;
		$stats            = array();

		foreach ( $courseIds as $courseId ) {
			$stats[ $courseId ] = array(
				'students'       => 0,
				'finished'       => 0,
				'completion_pct' => null,
				'lesson_count'   => 0,
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
		$lessonRows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					"SELECT CAST(pm.meta_value AS UNSIGNED) AS course_id, COUNT(*) AS lesson_count
				FROM %%i p
				INNER JOIN %%i pm ON pm.post_id = p.ID AND pm.meta_key = %%s
				WHERE p.post_type = %%s
					AND p.post_status NOT IN ('trash','auto-draft')
					AND CAST(pm.meta_value AS UNSIGNED) IN (%s)
				GROUP BY CAST(pm.meta_value AS UNSIGNED)",
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge( array( $postsTable, $postmetaTable, $courseMeta, $lessonType ), $courseIds )
			)
		);
		if ( is_array( $lessonRows ) ) {
			foreach ( $lessonRows as $row ) {
				$courseId = (int) $row->course_id;
				if ( isset( $stats[ $courseId ] ) ) {
					$stats[ $courseId ]['lesson_count'] = (int) $row->lesson_count;
				}
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
		$studentRows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					'SELECT course_id, COUNT(*) AS student_count FROM %%i WHERE course_id IN (%s) AND ',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . ' GROUP BY course_id',
				array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs() )
			)
		);
		if ( is_array( $studentRows ) ) {
			foreach ( $studentRows as $row ) {
				$courseId = (int) $row->course_id;
				if ( isset( $stats[ $courseId ] ) ) {
					$stats[ $courseId ]['students'] = (int) $row->student_count;
				}
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
		$completionRows = $this->publishedCompletionRows( $courseIds );
		if ( is_array( $completionRows ) ) {
			foreach ( $completionRows as $row ) {
				$courseId = (int) $row->course_id;
				if ( isset( $stats[ $courseId ] ) ) {
					if ( null !== $row->avg_pct ) {
						$stats[ $courseId ]['completion_pct'] = (int) round( (float) $row->avg_pct );
					}
					$stats[ $courseId ]['finished'] = (int) ( $row->finished_count ?? 0 );
				}
			}
		}

		wp_cache_set( $cacheKey, $stats, WpObjectCache::GROUP, WpObjectCache::DASHBOARD_TTL );

		return $stats;
	}

	/**
	 * Latest counted enrollments (active + completed; excludes cancelled).
	 *
	 * @param list<int> $courseIds
	 * @return list<array{user_id: int, course_id: int, course_title: string, enrolled_at: string, enrollment_id: int, status: string}>
	 */
	public function getRecentActiveEnrollments( array $courseIds, int $limit = 5 ): array {
		$courseIds = array_values(
			array_filter(
				array_map( 'intval', $courseIds ),
				static fn( int $id ): bool => $id > 0
			)
		);
		$limit     = max( 1, min( 100, $limit ) );

		if ( array() === $courseIds ) {
			return array();
		}

		$cacheKey = WpObjectCache::dashboardCacheKey(
			'recent_enrollments_v2_' . md5( (string) wp_json_encode( array( $courseIds, $limit ) ) )
		);
		$cached   = wp_cache_get( $cacheKey, WpObjectCache::GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$wpdb             = $this->wpdb;
		$postsTable       = $wpdb->posts;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$courseType       = PostTypes::COURSE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; object-cached at method level.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					'SELECT e.id AS enrollment_id, e.user_id, e.course_id, c.post_title AS course_title, e.enrolled_at, e.status
					FROM %%i e
					INNER JOIN %%i c ON c.ID = e.course_id AND c.post_type = %%s
					WHERE e.course_id IN (%s) AND e.status IN (%%s,%%s)
					ORDER BY e.enrolled_at DESC
					LIMIT %%d',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge(
					array( $enrollmentsTable, $postsTable, $courseType ),
					$courseIds,
					$this->countedEnrollmentStatusArgs(),
					array( $limit )
				)
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$result[] = array(
					'enrollment_id' => (int) $row->enrollment_id,
					'user_id'       => (int) $row->user_id,
					'course_id'     => (int) $row->course_id,
					'course_title'  => (string) $row->course_title,
					'enrolled_at'   => (string) $row->enrolled_at,
					'status'        => (string) ( $row->status ?? '' ),
				);
			}
		}

		wp_cache_set( $cacheKey, $result, WpObjectCache::GROUP, WpObjectCache::DASHBOARD_TTL );

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getReportsSummary( ?int $authorId ): array {
		$cacheKey = WpObjectCache::dashboardCacheKey( 'reports_v2_' . ( null === $authorId ? 'all' : (string) $authorId ) );
		$cached   = wp_cache_get( $cacheKey, WpObjectCache::GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$wpdb             = $this->wpdb;
		$postsTable       = $wpdb->posts;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$progressTable    = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$courseType       = PostTypes::COURSE;

		$archived = PostTypes::STATUS_ARCHIVED;

		if ( null !== $authorId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$totalCourses = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i
					WHERE post_type = %s AND post_author = %d AND post_status IN ('draft','publish',%s)",
					$postsTable,
					$courseType,
					$authorId,
					$archived
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$courseIdRows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM %i
					WHERE post_type = %s AND post_author = %d AND post_status IN ('draft','publish',%s)",
					$postsTable,
					$courseType,
					$authorId,
					$archived
				)
			);
			$courseIds    = array_map( 'intval', is_array( $courseIdRows ) ? $courseIdRows : array() );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$totalCourses = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i
					WHERE post_type = %s AND post_status IN ('draft','publish',%s)",
					$postsTable,
					$courseType,
					$archived
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$courseIdRows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM %i
					WHERE post_type = %s AND post_status IN ('draft','publish',%s)",
					$postsTable,
					$courseType,
					$archived
				)
			);
			$courseIds    = array_map( 'intval', is_array( $courseIdRows ) ? $courseIdRows : array() );
		}

		$studentsTotal    = 0;
		$enrollmentsTotal = 0;
		$completionsTotal = 0;
		$activity         = array();

		if ( array() !== $courseIds ) {

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$studentsTotal = (int) $wpdb->get_var(
				$wpdb->prepare(
					sprintf(
						'SELECT COUNT(DISTINCT user_id) FROM %%i WHERE course_id IN (%s) AND ',
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					) . 'status IN (%s,%s)',
					array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs() )
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$enrollmentsTotal = (int) $wpdb->get_var(
				$wpdb->prepare(
					sprintf(
						'SELECT COUNT(*) FROM %%i WHERE course_id IN (%s) AND ',
						implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
					) . 'status IN (%s,%s)',
					array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs() )
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$completionsTotal = $this->countPublishedCourseCompletions( $courseIds );
			$activity         = $this->getAuthorStats( $authorId ?? 0, $courseIds )['activity'] ?? array();
		}

		$lessonsCompleted = 0;

		if ( null !== $authorId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$lessonsCompleted = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i p
					INNER JOIN %i c ON c.ID = p.course_id AND c.post_type = %s
					INNER JOIN %i l ON l.ID = p.lesson_id AND l.post_type = %s AND l.post_status = 'publish'
					WHERE c.post_author = %d",
					$progressTable,
					$postsTable,
					$courseType,
					$postsTable,
					PostTypes::LESSON,
					$authorId
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom LMS table; object-cached at method level.
			$lessonsCompleted = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i p
					INNER JOIN %i l ON l.ID = p.lesson_id AND l.post_type = %s AND l.post_status = 'publish'",
					$progressTable,
					$postsTable,
					PostTypes::LESSON
				)
			);
		}

		$result = array(
			'total_courses'     => $totalCourses,
			'total_students'    => $studentsTotal,
			'total_enrollments' => $enrollmentsTotal,
			'total_completions' => $completionsTotal,
			'lessons_completed' => $lessonsCompleted,
			'activity'          => $activity,
		);

		wp_cache_set( $cacheKey, $result, WpObjectCache::GROUP, WpObjectCache::DASHBOARD_TTL );

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getReportsDashboard( ?int $authorId ): array {
		$cacheKey = WpObjectCache::dashboardCacheKey(
			'reports_dashboard_v2_' . ( null === $authorId ? 'all' : (string) $authorId )
		);
		$cached   = wp_cache_get( $cacheKey, WpObjectCache::GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$summary   = $this->getReportsSummary( $authorId );
		$courseIds = $this->resolveReportCourseIds( $authorId );
		$now       = time();

		$ranges = array(
			'7d'  => array(
				'label'     => __( '7 days', 'mint-lms' ),
				'since'     => gmdate( 'Y-m-d H:i:s', $now - ( 7 * DAY_IN_SECONDS ) ),
				'trend'     => __( 'this week', 'mint-lms' ),
				'chartNote' => __( 'Per day, last 7 days', 'mint-lms' ),
				'buckets'   => $this->buildDayBuckets( $now, 7 ),
			),
			'30d' => array(
				'label'     => __( '30 days', 'mint-lms' ),
				'since'     => gmdate( 'Y-m-d H:i:s', $now - ( 30 * DAY_IN_SECONDS ) ),
				'trend'     => __( 'this month', 'mint-lms' ),
				'chartNote' => __( 'Per week, last 8 weeks', 'mint-lms' ),
				'buckets'   => $this->buildWeekBuckets( $now, 8 ),
			),
			'90d' => array(
				'label'     => __( '90 days', 'mint-lms' ),
				'since'     => gmdate( 'Y-m-d H:i:s', $now - ( 90 * DAY_IN_SECONDS ) ),
				'trend'     => __( 'in 90 days', 'mint-lms' ),
				'chartNote' => __( 'Per month, last 3 months', 'mint-lms' ),
				'buckets'   => $this->buildMonthBuckets( $now, 3 ),
			),
			'all' => array(
				'label'     => __( 'All time', 'mint-lms' ),
				'since'     => null,
				'trend'     => __( 'Since day one', 'mint-lms' ),
				'chartNote' => __( 'Per quarter, since you started', 'mint-lms' ),
				'buckets'   => $this->buildQuarterBuckets( $now, 4 ),
			),
		);

		$byRange = array();
		foreach ( $ranges as $key => $meta ) {
			$deltas = $this->countReportDeltas( $authorId, $courseIds, $meta['since'] );
			$bars   = $this->countEnrollmentBars( $courseIds, $meta['buckets'] );

			$byRange[ $key ] = array(
				'label'     => $meta['label'],
				'chartNote' => $meta['chartNote'],
				'bars'      => $bars,
				'trends'    => array(
					'courses'           => null === $meta['since']
						? (string) $meta['trend']
						: sprintf( '+%d %s', $deltas['courses'], $meta['trend'] ),
					'students'          => null === $meta['since']
						? (string) $meta['trend']
						: sprintf( '+%d %s', $deltas['students'], $meta['trend'] ),
					'enrollments'       => null === $meta['since']
						? (string) $meta['trend']
						: sprintf( '+%d %s', $deltas['enrollments'], $meta['trend'] ),
					'completions'       => null === $meta['since']
						? (string) $meta['trend']
						: sprintf( '+%d %s', $deltas['completions'], $meta['trend'] ),
					'lessons_completed' => null === $meta['since']
						? (string) $meta['trend']
						: sprintf( '+%d %s', $deltas['lessons'], $meta['trend'] ),
				),
			);
		}

		$result = array(
			'totals'      => array(
				'courses'           => (int) ( $summary['total_courses'] ?? 0 ),
				'students'          => (int) ( $summary['total_students'] ?? 0 ),
				'enrollments'       => (int) ( $summary['total_enrollments'] ?? 0 ),
				'completions'       => (int) ( $summary['total_completions'] ?? 0 ),
				'lessons_completed' => (int) ( $summary['lessons_completed'] ?? 0 ),
			),
			'ranges'      => $byRange,
			'top_courses' => $this->buildTopCourses( $courseIds, 4 ),
			'activity'    => $this->buildReportActivity( $courseIds, 6 ),
			'reviews'     => $this->buildCourseReviews( $courseIds, 12 ),
		);

		wp_cache_set( $cacheKey, $result, WpObjectCache::GROUP, WpObjectCache::DASHBOARD_TTL );

		return $result;
	}

	/**
	 * @return list<int>
	 */
	private function resolveReportCourseIds( ?int $authorId ): array {
		$wpdb       = $this->wpdb;
		$postsTable = $wpdb->posts;
		$courseType = PostTypes::COURSE;
		$archived   = PostTypes::STATUS_ARCHIVED;

		if ( null !== $authorId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM %i
					WHERE post_type = %s AND post_author = %d AND post_status IN ('draft','publish',%s)",
					$postsTable,
					$courseType,
					$authorId,
					$archived
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM %i
					WHERE post_type = %s AND post_status IN ('draft','publish',%s)",
					$postsTable,
					$courseType,
					$archived
				)
			);
		}

		return array_values( array_filter( array_map( 'intval', is_array( $rows ) ? $rows : array() ) ) );
	}

	/**
	 * @param list<int> $courseIds
	 * @return array{courses: int, students: int, enrollments: int, completions: int, lessons: int}
	 */
	private function countReportDeltas( ?int $authorId, array $courseIds, ?string $since ): array {
		$empty = array(
			'courses'     => 0,
			'students'    => 0,
			'enrollments' => 0,
			'completions' => 0,
			'lessons'     => 0,
		);

		if ( null === $since ) {
			return $empty;
		}

		$wpdb             = $this->wpdb;
		$postsTable       = $wpdb->posts;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$progressTable    = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$courseType       = PostTypes::COURSE;
		$archived         = PostTypes::STATUS_ARCHIVED;

		if ( null !== $authorId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$empty['courses'] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i
					WHERE post_type = %s AND post_author = %d AND post_status IN ('draft','publish',%s)
						AND post_date_gmt >= %s",
					$postsTable,
					$courseType,
					$authorId,
					$archived,
					$since
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$empty['courses'] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i
					WHERE post_type = %s AND post_status IN ('draft','publish',%s)
						AND post_date_gmt >= %s",
					$postsTable,
					$courseType,
					$archived,
					$since
				)
			);
		}

		if ( array() === $courseIds ) {
			return $empty;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$empty['enrollments'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				sprintf(
					'SELECT COUNT(*) FROM %%i WHERE course_id IN (%s) AND ',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . ' AND enrolled_at >= %s',
				array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $since ) )
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$empty['students'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				sprintf(
					'SELECT COUNT(DISTINCT user_id) FROM %%i WHERE course_id IN (%s) AND ',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . ' AND enrolled_at >= %s',
				array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $since ) )
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$empty['completions'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				sprintf(
					'SELECT COUNT(*) FROM %%i WHERE course_id IN (%s) AND completed_at IS NOT NULL AND completed_at >= %%s',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge( array( $enrollmentsTable ), $courseIds, array( $since ) )
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$empty['lessons'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				sprintf(
					"SELECT COUNT(*) FROM %%i p
					INNER JOIN %%i l ON l.ID = p.lesson_id AND l.post_type = %%s AND l.post_status = 'publish'
					WHERE p.course_id IN (%s) AND p.completed_at >= %%s",
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge( array( $progressTable, $postsTable, PostTypes::LESSON ), $courseIds, array( $since ) )
			)
		);

		return $empty;
	}

	/**
	 * @return list<array{key: string, label: string, start: string, end: string}>
	 */
	private function buildDayBuckets( int $now, int $days ): array {
		$buckets = array();
		$tz      = wp_timezone();
		$today   = ( new \DateTimeImmutable( 'now', $tz ) )->setTime( 0, 0, 0 );

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day   = $today->modify( '-' . $i . ' days' );
			$start = $day->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			$end   = $day->setTime( 23, 59, 59 )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			// Short weekday for 7d; day+month for longer ranges so labels stay unique.
			$label = $days <= 7
				? wp_date( 'D', $day->getTimestamp() )
				: wp_date( 'j M', $day->getTimestamp() );

			$buckets[] = array(
				'key'   => $day->format( 'Y-m-d' ),
				'label' => $label,
				'start' => $start,
				'end'   => $end,
			);
		}

		return $buckets;
	}

	/**
	 * @return list<array{key: string, label: string, start: string, end: string}>
	 */
	private function buildWeekBuckets( int $now, int $weeks ): array {
		$buckets = array();
		for ( $i = $weeks - 1; $i >= 0; $i-- ) {
			$endTs     = $now - ( $i * WEEK_IN_SECONDS );
			$startTs   = $endTs - WEEK_IN_SECONDS + 1;
			$buckets[] = array(
				'key'   => 'W' . ( $weeks - $i ),
				'label' => 'W' . ( $weeks - $i ),
				'start' => gmdate( 'Y-m-d H:i:s', $startTs ),
				'end'   => gmdate( 'Y-m-d H:i:s', $endTs ),
			);
		}

		return $buckets;
	}

	/**
	 * @return list<array{key: string, label: string, start: string, end: string}>
	 */
	private function buildMonthBuckets( int $now, int $months ): array {
		$buckets = array();
		for ( $i = $months - 1; $i >= 0; $i-- ) {
			$ts        = strtotime( '-' . $i . ' months', $now );
			$start     = gmdate( 'Y-m-01 00:00:00', $ts );
			$end       = gmdate( 'Y-m-t 23:59:59', $ts );
			$buckets[] = array(
				'key'   => gmdate( 'Y-m', $ts ),
				'label' => wp_date( 'M', $ts ),
				'start' => $start,
				'end'   => $end,
			);
		}

		return $buckets;
	}

	/**
	 * @return list<array{key: string, label: string, start: string, end: string}>
	 */
	private function buildQuarterBuckets( int $now, int $quarters ): array {
		$buckets = array();
		$month   = (int) gmdate( 'n', $now );
		$year    = (int) gmdate( 'Y', $now );
		$qIndex  = (int) ceil( $month / 3 );

		for ( $i = $quarters - 1; $i >= 0; $i-- ) {
			$q = $qIndex - $i;
			$y = $year;
			while ( $q <= 0 ) {
				$q += 4;
				--$y;
			}
			$startMonth = ( ( $q - 1 ) * 3 ) + 1;
			$endMonth   = $startMonth + 2;
			$start      = sprintf( '%04d-%02d-01 00:00:00', $y, $startMonth );
			$end        = gmdate( 'Y-m-t 23:59:59', strtotime( sprintf( '%04d-%02d-01', $y, $endMonth ) ) );
			$buckets[]  = array(
				'key'   => 'Q' . $q,
				'label' => 'Q' . $q,
				'start' => $start,
				'end'   => $end,
			);
		}

		return $buckets;
	}

	/**
	 * @param list<int> $courseIds
	 * @param list<array{key: string, label: string, start: string, end: string}> $buckets
	 * @return list<array{label: string, value: int}>
	 */
	private function countEnrollmentBars( array $courseIds, array $buckets ): array {
		$bars = array();
		foreach ( $buckets as $bucket ) {
			$bars[] = array(
				'key'   => (string) ( $bucket['key'] ?? '' ),
				'label' => (string) $bucket['label'],
				'value' => 0,
			);
		}

		if ( array() === $courseIds || array() === $buckets ) {
			return $bars;
		}

		$wpdb             = $this->wpdb;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$rangeStart       = $buckets[0]['start'];
		$rangeEnd         = $buckets[ count( $buckets ) - 1 ]['end'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					'SELECT enrolled_at FROM %%i
					WHERE course_id IN (%s) AND ',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . '
						AND enrolled_at >= %s AND enrolled_at <= %s',
				array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $rangeStart, $rangeEnd ) )
			)
		);

		if ( ! is_array( $rows ) ) {
			return $bars;
		}

		foreach ( $rows as $row ) {
			$ts = strtotime( (string) $row->enrolled_at );
			if ( false === $ts ) {
				continue;
			}
			foreach ( $buckets as $index => $bucket ) {
				$start = strtotime( (string) $bucket['start'] );
				$end   = strtotime( (string) $bucket['end'] );
				if ( false !== $start && false !== $end && $ts >= $start && $ts <= $end ) {
					++$bars[ $index ]['value'];
					break;
				}
			}
		}

		return $bars;
	}

	/**
	 * @param list<int> $courseIds
	 * @return list<array{id: int, title: string, letter: string, students: int, pct: int, bg: string, ink: string}>
	 */
	private function buildTopCourses( array $courseIds, int $limit = 4 ): array {
		if ( array() === $courseIds ) {
			return array();
		}

		$stats = $this->getCourseStatsBatch( $courseIds );
		$rows  = array();

		foreach ( $courseIds as $courseId ) {
			$post = get_post( $courseId );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$rowStats = $stats[ $courseId ] ?? array();
			$rows[]   = array(
				'id'       => $courseId,
				'title'    => (string) $post->post_title,
				'letter'   => \MintLMS\Infrastructure\Ui\MintUi::courseInitial( (string) $post->post_title ),
				'students' => (int) ( $rowStats['students'] ?? 0 ),
				'pct'      => (int) ( $rowStats['completion_pct'] ?? 0 ),
			);
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return $b['students'] <=> $a['students'];
			}
		);

		$tints = array(
			array(
				'bg'  => '#F8E7EF',
				'ink' => '#A81E5C',
			),
			array(
				'bg'  => '#E8F5EC',
				'ink' => '#1E7A4C',
			),
			array(
				'bg'  => '#E6F1FF',
				'ink' => '#1A5AA8',
			),
			array(
				'bg'  => '#F1EDFB',
				'ink' => '#5B2BFF',
			),
		);

		$top = array_slice( $rows, 0, max( 1, $limit ) );
		foreach ( $top as $index => $row ) {
			$tint                 = $tints[ $index % count( $tints ) ];
			$top[ $index ]['bg']  = $tint['bg'];
			$top[ $index ]['ink'] = $tint['ink'];
		}

		return $top;
	}

	/**
	 * @param list<int> $courseIds
	 * @return list<array{user_id: int, name: string, initials: string, action: string, what: string, when: string, occurred_at: string, bg: string, ink: string}>
	 */
	private function buildReportActivity( array $courseIds, int $limit = 6 ): array {
		if ( array() === $courseIds ) {
			return array();
		}

		$raw = $this->getAuthorStats( 0, $courseIds )['activity'] ?? array();
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$hues = array(
			array(
				'bg'  => '#EDE9FF',
				'ink' => '#3F1FB8',
			),
			array(
				'bg'  => '#E3EEFF',
				'ink' => '#1A5AA8',
			),
			array(
				'bg'  => '#E3F4EA',
				'ink' => '#0A6B4C',
			),
			array(
				'bg'  => '#FFF1E0',
				'ink' => '#B0620A',
			),
			array(
				'bg'  => '#FBE6EE',
				'ink' => '#A81E5C',
			),
		);

		$items = array();
		$index = 0;
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) || count( $items ) >= $limit ) {
				break;
			}

			$userId = (int) ( $row['user_id'] ?? 0 );
			$user   = get_userdata( $userId );
			$name   = $user instanceof \WP_User ? (string) $user->display_name : __( 'A student', 'mint-lms' );
			$type   = (string) ( $row['type'] ?? '' );
			$course = (string) ( $row['course_title'] ?? '' );
			$whenAt = (string) ( $row['occurred_at'] ?? '' );
			$hue    = $hues[ $index % count( $hues ) ];

			if ( 'completed' === $type ) {
				$action = __( 'finished', 'mint-lms' );
			} elseif ( 'enrolled' === $type ) {
				$action = __( 'joined', 'mint-lms' );
			} else {
				$action = __( 'made progress in', 'mint-lms' );
			}

			$items[] = array(
				'user_id'     => $userId,
				'name'        => $name,
				'initials'    => \MintLMS\Infrastructure\Ui\MintUi::initials( $name ),
				'action'      => $action,
				'what'        => $course,
				'when'        => '' !== $whenAt
					? \MintLMS\Infrastructure\Ui\MintUi::relativeTimeShort( new \DateTimeImmutable( $whenAt ) )
					: '',
				'occurred_at' => $whenAt,
				'bg'          => $hue['bg'],
				'ink'         => $hue['ink'],
			);
			++$index;
		}

		return $items;
	}

	/**
	 * Student course reviews for Reports (instructor = own courses; admin/manager = all).
	 *
	 * @param list<int> $courseIds
	 * @return list<array<string, mixed>>
	 */
	private function buildCourseReviews( array $courseIds, int $limit = 12 ): array {
		if ( array() === $courseIds ) {
			return array();
		}

		$items = array();

		foreach ( $courseIds as $courseId ) {
			$courseId = (int) $courseId;
			if ( $courseId <= 0 ) {
				continue;
			}

			$raw = get_post_meta( $courseId, PostTypes::META_COURSE_REVIEWS, true );
			if ( ! is_array( $raw ) || array() === $raw ) {
				continue;
			}

			$title = get_the_title( $courseId );
			$title = is_string( $title ) && '' !== $title ? $title : __( 'Untitled course', 'mint-lms' );

			foreach ( $raw as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$userId = (int) ( $row['user_id'] ?? 0 );
				$rating = absint( $row['rating'] ?? 0 );
				if ( $userId <= 0 || $rating < 1 || $rating > 5 ) {
					continue;
				}

				$user   = get_userdata( $userId );
				$name   = $user instanceof \WP_User ? (string) $user->display_name : __( 'A student', 'mint-lms' );
				$whenAt = sanitize_text_field( (string) ( $row['at'] ?? '' ) );

				$items[] = array(
					'course_id'    => $courseId,
					'course_title' => $title,
					'user_id'      => $userId,
					'name'         => $name,
					'initials'     => \MintLMS\Infrastructure\Ui\MintUi::initials( $name ),
					'rating'       => $rating,
					'text'         => sanitize_textarea_field( (string) ( $row['text'] ?? '' ) ),
					'at'           => $whenAt,
					'when'         => '' !== $whenAt
						? \MintLMS\Infrastructure\Ui\MintUi::relativeTimeShort( new \DateTimeImmutable( $whenAt ) )
						: '',
				);
			}
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $b['at'], (string) $a['at'] );
			}
		);

		return array_slice( $items, 0, max( 1, $limit ) );
	}

	/**
	 * Role-scoped Admin / Manager / Instructor overview (design dashboard).
	 *
	 * @return array<string, mixed>
	 */
	public function getOverviewDashboard( ?int $authorId ): array {
		$cacheKey = WpObjectCache::dashboardCacheKey(
			'overview_dashboard_v5_' . ( null === $authorId ? 'all' : (string) $authorId )
		);
		$cached   = wp_cache_get( $cacheKey, WpObjectCache::GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$summary   = $this->getReportsSummary( $authorId );
		$courseIds = $this->resolveReportCourseIds( $authorId );
		$status    = $this->countCourseStatuses( $authorId );
		$now       = time();

		$dayRanges = array(
			'7d'  => 7,
			'30d' => 30,
			'90d' => 90,
		);

		$byRange = array();
		foreach ( $dayRanges as $key => $days ) {
			$buckets      = $this->buildDayBuckets( $now, $days );
			$bars         = $this->countEnrollmentBars( $courseIds, $buckets );
			$currSince    = gmdate( 'Y-m-d H:i:s', $now - ( $days * DAY_IN_SECONDS ) );
			$prevSince    = gmdate( 'Y-m-d H:i:s', $now - ( 2 * $days * DAY_IN_SECONDS ) );
			$prevUntil    = $currSince;
			$currDeltas   = $this->countReportDeltas( $authorId, $courseIds, $currSince );
			$prevStudents = $this->countDistinctStudentsBetween( $courseIds, $prevSince, $prevUntil );
			$prevEnrol    = $this->countEnrollmentsBetween( $courseIds, $prevSince, $prevUntil );
			$best         = $this->buildBestCoursesInRange( $courseIds, $currSince, 4 );

			$byRange[ $key ] = array(
				'label'            => sprintf(
					/* translators: %d: number of days */
					__( '%d days', 'mint-lms' ),
					$days
				),
				'days'             => $days,
				'chartNote'        => __( 'New enrollments per day across your courses', 'mint-lms' ),
				'bars'             => $bars,
				'studentsDelta'    => (int) $currDeltas['students'],
				'enrolDelta'       => (int) $currDeltas['enrollments'],
				'studentsDeltaPct' => $this->percentChange( (int) $currDeltas['students'], $prevStudents ),
				'enrolDeltaPct'    => $this->percentChange( (int) $currDeltas['enrollments'], $prevEnrol ),
				'best'             => $best,
				'salesSeries'      => $this->buildSalesSeries( $courseIds, $buckets ),
			);
		}

		$sales = $this->buildSalesOverview( $courseIds, 30 );

		$result = array(
			'totals'     => array(
				'students'    => (int) ( $summary['total_students'] ?? 0 ),
				'courses'     => (int) ( $summary['total_courses'] ?? 0 ),
				'enrollments' => (int) ( $summary['total_enrollments'] ?? 0 ),
				'completions' => (int) ( $summary['total_completions'] ?? 0 ),
			),
			'status'     => $status,
			'ranges'     => $byRange,
			'courses'    => $this->buildOverviewCourses( $courseIds, 40 ),
			'students'   => $this->buildOverviewStudents( $courseIds, 40 ),
			'enrolments' => $this->buildOverviewEnrolments( $courseIds, 40 ),
			'sales'      => $sales,
			'links'      => array(
				'newCourse' => \MintLMS\Infrastructure\Admin\CourseBuilderPage::newCourseUrl(),
				'reports'   => admin_url( 'admin.php?page=mint-lms-reports' ),
				'students'  => admin_url( 'admin.php?page=mint-lms-course-students' ),
				'courses'   => admin_url( 'edit.php?post_type=' . PostTypes::COURSE ),
				'orders'    => $this->woocommerceOrdersUrl(),
			),
		);

		wp_cache_set( $cacheKey, $result, WpObjectCache::GROUP, WpObjectCache::DASHBOARD_TTL );

		return $result;
	}

	/**
	 * @return array{published: int, draft: int, archived: int}
	 */
	private function countCourseStatuses( ?int $authorId ): array {
		$wpdb       = $this->wpdb;
		$postsTable = $wpdb->posts;
		$courseType = PostTypes::COURSE;
		$archived   = PostTypes::STATUS_ARCHIVED;

		$counts = array(
			'published' => 0,
			'draft'     => 0,
			'archived'  => 0,
		);

		if ( null !== $authorId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_status, COUNT(*) AS cnt FROM %i
					WHERE post_type = %s AND post_author = %d AND post_status IN ('draft','publish',%s)
					GROUP BY post_status",
					$postsTable,
					$courseType,
					$authorId,
					$archived
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_status, COUNT(*) AS cnt FROM %i
					WHERE post_type = %s AND post_status IN ('draft','publish',%s)
					GROUP BY post_status",
					$postsTable,
					$courseType,
					$archived
				)
			);
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$status = (string) $row->post_status;
				$cnt    = (int) $row->cnt;
				if ( 'publish' === $status ) {
					$counts['published'] = $cnt;
				} elseif ( 'draft' === $status ) {
					$counts['draft'] = $cnt;
				} elseif ( $archived === $status ) {
					$counts['archived'] = $cnt;
				}
			}
		}

		return $counts;
	}

	/**
	 * @param list<int> $courseIds
	 */
	private function countDistinctStudentsBetween( array $courseIds, string $since, string $until ): int {
		if ( array() === $courseIds ) {
			return 0;
		}

		$wpdb             = $this->wpdb;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				sprintf(
					'SELECT COUNT(DISTINCT user_id) FROM %%i
					WHERE course_id IN (%s) AND ',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . '
						AND enrolled_at >= %s AND enrolled_at < %s',
				array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $since, $until ) )
			)
		);
	}

	/**
	 * @param list<int> $courseIds
	 */
	private function countEnrollmentsBetween( array $courseIds, string $since, string $until ): int {
		if ( array() === $courseIds ) {
			return 0;
		}

		$wpdb             = $this->wpdb;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				sprintf(
					'SELECT COUNT(*) FROM %%i
					WHERE course_id IN (%s) AND ',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . '
						AND enrolled_at >= %s AND enrolled_at < %s',
				array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $since, $until ) )
			)
		);
	}

	/**
	 * Null when previous period had no baseline (UI shows absolute +N instead of fake +100%).
	 */
	private function percentChange( int $current, int $previous ): ?float {
		if ( $previous <= 0 ) {
			return null;
		}

		return round( ( ( $current - $previous ) / $previous ) * 100, 1 );
	}

	/**
	 * @param list<int> $courseIds
	 * @return list<array{id: int, title: string, subtitle: string, enrolments: int, revenue: string|null, barPct: int}>
	 */
	private function buildBestCoursesInRange( array $courseIds, string $since, int $limit = 4 ): array {
		if ( array() === $courseIds ) {
			return array();
		}

		$wpdb             = $this->wpdb;
		$postsTable       = $wpdb->posts;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$courseType       = PostTypes::COURSE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					'SELECT e.course_id, c.post_title AS title, COUNT(*) AS enrolments
					FROM %%i e
					INNER JOIN %%i c ON c.ID = e.course_id AND c.post_type = %%s
					WHERE e.course_id IN (%s) AND e.',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . ' AND e.enrolled_at >= %s
					GROUP BY e.course_id, c.post_title
					ORDER BY enrolments DESC
					LIMIT %d',
				array_merge( array( $enrollmentsTable, $postsTable, $courseType ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $since, $limit ) )
			)
		);

		if ( ! is_array( $rows ) || array() === $rows ) {
			return array();
		}

		$max = max( 1, (int) $rows[0]->enrolments );
		$out = array();
		foreach ( $rows as $row ) {
			$title = (string) $row->title;
			$enrol = (int) $row->enrolments;
			$out[] = array(
				'id'         => (int) $row->course_id,
				'title'      => '' !== $title ? $title : __( 'Untitled course', 'mint-lms' ),
				'subtitle'   => sprintf(
					/* translators: %d: enrollment count */
					_n( '%d enrollment', '%d enrollments', $enrol, 'mint-lms' ),
					$enrol
				),
				'enrolments' => $enrol,
				'revenue'    => null,
				'barPct'     => (int) round( ( $enrol / $max ) * 100 ),
			);
		}

		return $out;
	}

	/**
	 * @param list<int> $courseIds
	 * @return list<array{id: int, title: string, status: string, statusLabel: string, enrolments: int, revenue: string}>
	 */
	private function buildOverviewCourses( array $courseIds, int $limit = 40 ): array {
		if ( array() === $courseIds ) {
			return array();
		}

		$stats    = $this->getCourseStatsBatch( $courseIds );
		$archived = PostTypes::STATUS_ARCHIVED;
		$out      = array();
		$limit    = max( 1, min( 100, $limit ) );

		foreach ( $courseIds as $courseId ) {
			if ( count( $out ) >= $limit ) {
				break;
			}
			$post = get_post( $courseId );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$status = (string) $post->post_status;
			if ( 'publish' === $status ) {
				$statusLabel = __( 'Published', 'mint-lms' );
				$statusKey   = 'Published';
			} elseif ( $archived === $status ) {
				$statusLabel = __( 'Archived', 'mint-lms' );
				$statusKey   = 'Archived';
			} else {
				$statusLabel = __( 'Draft', 'mint-lms' );
				$statusKey   = 'Draft';
			}

			$enrol = (int) ( $stats[ $courseId ]['students'] ?? 0 );
			$out[] = array(
				'id'          => $courseId,
				'title'       => '' !== (string) $post->post_title ? (string) $post->post_title : __( 'Untitled course', 'mint-lms' ),
				'status'      => $statusKey,
				'statusLabel' => $statusLabel,
				'enrolments'  => $enrol,
				'revenue'     => '—',
				'editUrl'     => admin_url( 'admin.php?page=mint-lms-builder&course_id=' . $courseId ),
			);
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $b['enrolments'] <=> $a['enrolments'];
			}
		);

		return array_slice( $out, 0, $limit );
	}

	/**
	 * @param list<int> $courseIds
	 * @return list<array{user_id: int, name: string, initials: string, courses: int, joined: string, progress: int}>
	 */
	private function buildOverviewStudents( array $courseIds, int $limit = 40 ): array {
		if ( array() === $courseIds ) {
			return array();
		}

		$wpdb             = $this->wpdb;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$limit            = max( 1, min( 100, $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					'SELECT e.user_id,
						COUNT(*) AS course_count,
						MIN(e.enrolled_at) AS joined_at
					FROM %%i e
					WHERE e.course_id IN (%s) AND e.',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				) . 'status IN (%s,%s)' . '
					GROUP BY e.user_id
					ORDER BY joined_at DESC
					LIMIT %d',
				array_merge( array( $enrollmentsTable ), $courseIds, $this->countedEnrollmentStatusArgs(), array( $limit ) )
			)
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$out = array();
		foreach ( $rows as $row ) {
			$userId = (int) $row->user_id;
			$user   = get_userdata( $userId );
			$name   = $user instanceof \WP_User ? (string) $user->display_name : __( 'A student', 'mint-lms' );
			$joined = (string) $row->joined_at;
			$joinTs = '' !== $joined ? strtotime( $joined ) : false;
			$out[]  = array(
				'user_id'  => $userId,
				'name'     => $name,
				'initials' => \MintLMS\Infrastructure\Ui\MintUi::initials( $name ),
				'courses'  => (int) $row->course_count,
				'joined'   => false !== $joinTs ? wp_date( 'j M', $joinTs ) : '',
				'progress' => $this->publishedProgressForUser( $userId, $courseIds ),
			);
		}

		return $out;
	}

	/**
	 * @param list<int> $courseIds
	 * @return list<array{user_id: int, name: string, initials: string, course: string, date: string}>
	 */
	private function buildOverviewEnrolments( array $courseIds, int $limit = 40 ): array {
		$raw = $this->getRecentActiveEnrollments( $courseIds, max( 1, min( 100, $limit ) ) );
		$out = array();

		foreach ( $raw as $row ) {
			$userId = (int) ( $row['user_id'] ?? 0 );
			$user   = get_userdata( $userId );
			$name   = $user instanceof \WP_User ? (string) $user->display_name : __( 'A student', 'mint-lms' );
			$when   = (string) ( $row['enrolled_at'] ?? '' );
			$whenTs = '' !== $when ? strtotime( $when ) : false;
			$out[]  = array(
				'user_id'  => $userId,
				'name'     => $name,
				'initials' => \MintLMS\Infrastructure\Ui\MintUi::initials( $name ),
				'course'   => (string) ( $row['course_title'] ?? '' ),
				'date'     => false !== $whenTs ? wp_date( 'j M', $whenTs ) : '',
			);
		}

		return $out;
	}

	/**
	 * @param list<int> $courseIds
	 * @param list<array{key: string, label: string, start: string, end: string}> $buckets
	 * @return list<float>
	 */
	private function buildSalesSeries( array $courseIds, array $buckets ): array {
		$series = array_fill( 0, count( $buckets ), 0.0 );
		if ( array() === $courseIds || array() === $buckets || ! $this->woocommerceAvailable() ) {
			return $series;
		}

		$orders = $this->queryMintOrders(
			(string) $buckets[0]['start'],
			(string) $buckets[ count( $buckets ) - 1 ]['end'],
			100
		);

		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$ts = $order->get_date_created();
			if ( null === $ts ) {
				continue;
			}
			$unix = $ts->getTimestamp();
			$amt  = (float) $order->get_total();
			foreach ( $buckets as $index => $bucket ) {
				$start = strtotime( (string) $bucket['start'] );
				$end   = strtotime( (string) $bucket['end'] );
				if ( false !== $start && false !== $end && $unix >= $start && $unix <= $end ) {
					$series[ $index ] += $amt;
					break;
				}
			}
		}

		return array_map( static fn( float $v ): float => round( $v, 2 ), $series );
	}

	/**
	 * @param list<int> $courseIds
	 * @return array{available: bool, currency: string, currencySymbol: string, orders: list<array<string, mixed>>, series: list<float>}
	 */
	private function buildSalesOverview( array $courseIds, int $days = 30 ): array {
		$buckets = $this->buildDayBuckets( time(), $days );
		$empty   = array(
			'available'      => false,
			'currency'       => '',
			'currencySymbol' => '',
			'orders'         => array(),
			'series'         => array_fill( 0, count( $buckets ), 0.0 ),
		);

		if ( ! $this->woocommerceAvailable() ) {
			return $empty;
		}

		$symbol = function_exists( 'get_woocommerce_currency_symbol' )
			? (string) get_woocommerce_currency_symbol()
			: '$';
		$code   = function_exists( 'get_woocommerce_currency' )
			? (string) get_woocommerce_currency()
			: 'USD';

		$orders = $this->queryMintOrders(
			(string) $buckets[0]['start'],
			(string) $buckets[ count( $buckets ) - 1 ]['end'],
			40
		);

		$rows = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$courseTitle = $this->firstMintCourseTitleFromOrder( $order, $courseIds );
			if ( null === $courseTitle && array() !== $courseIds ) {
				// Order has Mint courses outside this author's scope — skip for instructors.
				$anyMint = $this->orderHasMintCourse( $order );
				if ( $anyMint ) {
					continue;
				}
			}
			if ( null === $courseTitle ) {
				$courseTitle = __( 'Course purchase', 'mint-lms' );
			}

			$status = $order->get_status();
			if ( in_array( $status, array( 'completed', 'processing' ), true ) ) {
				$statusLabel = __( 'Paid', 'mint-lms' );
				$statusKey   = 'Paid';
			} elseif ( 'refunded' === $status ) {
				$statusLabel = __( 'Refunded', 'mint-lms' );
				$statusKey   = 'Refunded';
			} else {
				$statusLabel = __( 'Pending', 'mint-lms' );
				$statusKey   = 'Pending';
			}

			$buyer = trim( $order->get_formatted_billing_full_name() );
			if ( '' === $buyer ) {
				$buyer = __( 'Customer', 'mint-lms' );
			}
			$created = $order->get_date_created();
			$rows[]  = array(
				'who'         => $buyer,
				'initials'    => \MintLMS\Infrastructure\Ui\MintUi::initials( $buyer ),
				'course'      => $courseTitle,
				'amount'      => $symbol . number_format_i18n( (float) $order->get_total(), 2 ),
				'date'        => null !== $created ? wp_date( 'j M', $created->getTimestamp() ) : '',
				'status'      => $statusKey,
				'statusLabel' => $statusLabel,
			);
		}

		return array(
			'available'      => true,
			'currency'       => $code,
			'currencySymbol' => $symbol,
			'orders'         => $rows,
			'series'         => $this->buildSalesSeries( $courseIds, $buckets ),
		);
	}

	private function woocommerceAvailable(): bool {
		return class_exists( '\WooCommerce' ) && function_exists( 'wc_get_orders' );
	}

	private function woocommerceOrdersUrl(): string {
		if ( ! $this->woocommerceAvailable() ) {
			return '';
		}

		if (
			class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
		) {
			return admin_url( 'admin.php?page=wc-orders' );
		}

		return admin_url( 'edit.php?post_type=shop_order' );
	}

	/**
	 * @return list<\WC_Order>
	 */
	private function queryMintOrders( string $afterGmt, string $beforeGmt, int $limit = 40 ): array {
		if ( ! $this->woocommerceAvailable() ) {
			return array();
		}

		$limit = max( 1, min( 100, $limit ) );

		/** @var list<\WC_Order> $orders */
		$orders = wc_get_orders(
			array(
				'limit'        => $limit,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'status'       => array( 'completed', 'processing', 'on-hold', 'pending', 'refunded' ),
				'date_created' => $afterGmt . '...' . $beforeGmt,
				'meta_key'     => \MintLMS\Infrastructure\WooCommerce\EnrollmentBridge::ORDER_META_PROCESSED,
				'meta_value'   => 'yes',
				'return'       => 'objects',
			)
		);

		return is_array( $orders ) ? $orders : array();
	}

	/**
	 * @param list<int> $courseIds
	 */
	private function firstMintCourseTitleFromOrder( \WC_Order $order, array $courseIds ): ?string {
		$records = $order->get_meta( \MintLMS\Infrastructure\WooCommerce\EnrollmentBridge::ORDER_META_ENROLLMENTS, true );
		if ( ! is_array( $records ) ) {
			return null;
		}

		$scope = array() === $courseIds ? null : array_fill_keys( $courseIds, true );

		foreach ( $records as $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}
			$courseId = (int) ( $record['course_id'] ?? 0 );
			if ( $courseId <= 0 ) {
				continue;
			}
			if ( null !== $scope && ! isset( $scope[ $courseId ] ) ) {
				continue;
			}
			$title = get_the_title( $courseId );
			return is_string( $title ) && '' !== $title ? $title : __( 'Untitled course', 'mint-lms' );
		}

		return null;
	}

	private function orderHasMintCourse( \WC_Order $order ): bool {
		$records = $order->get_meta( \MintLMS\Infrastructure\WooCommerce\EnrollmentBridge::ORDER_META_ENROLLMENTS, true );
		return is_array( $records ) && array() !== $records;
	}

	/**
	 * Current completions: enrollment completed_at is set.
	 *
	 * @param list<int> $courseIds
	 */
	private function countPublishedCourseCompletions( array $courseIds ): int {
		$finished = 0;
		foreach ( $this->publishedLearnerPercents( $courseIds ) as $row ) {
			if ( $row['completed'] ) {
				++$finished;
			}
		}

		return $finished;
	}

	/**
	 * @param list<int> $courseIds
	 * @return list<object{course_id: int, avg_pct: float|null, finished_count: int}>
	 */
	private function publishedCompletionRows( array $courseIds ): array {
		$byCourse = array();
		foreach ( $this->publishedLearnerPercents( $courseIds ) as $row ) {
			$courseId = $row['course_id'];
			if ( ! isset( $byCourse[ $courseId ] ) ) {
				$byCourse[ $courseId ] = array(
					'sum'      => 0.0,
					'students' => 0,
					'finished' => 0,
				);
			}
			++$byCourse[ $courseId ]['students'];
			$byCourse[ $courseId ]['sum'] += $row['pct'];
			if ( $row['completed'] ) {
				++$byCourse[ $courseId ]['finished'];
			}
		}

		$out = array();
		foreach ( $byCourse as $courseId => $agg ) {
			$out[] = (object) array(
				'course_id'      => (int) $courseId,
				'avg_pct'        => $agg['sum'] / $agg['students'],
				'finished_count' => (int) $agg['finished'],
			);
		}

		return $out;
	}

	/**
	 * @param list<int> $courseIds
	 */
	private function publishedProgressForUser( int $userId, array $courseIds ): int {
		$sum   = 0.0;
		$count = 0;
		foreach ( $this->publishedLearnerPercents( $courseIds ) as $row ) {
			if ( $row['user_id'] !== $userId ) {
				continue;
			}
			$sum += $row['pct'];
			++$count;
		}

		if ( $count <= 0 ) {
			return 0;
		}

		return (int) max( 0, min( 100, round( $sum / $count ) ) );
	}

	/**
	 * Enrolled learners and live published lesson percent. Draft, private, and
	 * archived lessons are excluded from both the total and the completed count.
	 *
	 * @param list<int> $courseIds
	 * @return list<array{user_id: int, course_id: int, done: int, total: int, pct: float, completed: bool}>
	 */
	private function publishedLearnerPercents( array $courseIds ): array {
		$courseIds = array_values( array_filter( array_map( 'intval', $courseIds ) ) );
		if ( array() === $courseIds ) {
			return array();
		}

		$cacheKey = implode( ',', $courseIds );
		if ( isset( $this->publishedPercentCache[ $cacheKey ] ) ) {
			return $this->publishedPercentCache[ $cacheKey ];
		}

		$wpdb             = $this->wpdb;
		$postsTable       = $wpdb->posts;
		$postmetaTable    = $wpdb->postmeta;
		$enrollmentsTable = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$progressTable    = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$lessonType       = PostTypes::LESSON;
		$courseMeta       = PostTypes::META_COURSE_ID;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$enrollments = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					'SELECT user_id, course_id, completed_at FROM %%i WHERE course_id IN (%s) AND status IN (%%s, %%s)',
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge(
					array( $enrollmentsTable ),
					$courseIds,
					array( EnrollmentStatus::Active->value, EnrollmentStatus::Completed->value )
				)
			)
		);

		$totals = array();
		foreach ( $courseIds as $courseId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Course lesson count; request-scoped.
			$totals[ $courseId ] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*)
					FROM %i p
					INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s
					WHERE p.post_type = %s AND p.post_status = 'publish'",
					$postsTable,
					$postmetaTable,
					$courseMeta,
					(string) $courseId,
					$lessonType
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$doneRows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					"SELECT p.user_id, p.course_id, COUNT(*) AS done
					FROM %%i p
					INNER JOIN %%i l ON l.ID = p.lesson_id AND l.post_type = %%s AND l.post_status = 'publish'
					INNER JOIN %%i cm ON cm.post_id = l.ID AND cm.meta_key = %%s
					WHERE p.course_id IN (%s) AND CAST(cm.meta_value AS UNSIGNED) = p.course_id
					GROUP BY p.user_id, p.course_id",
					implode( ',', array_fill( 0, count( $courseIds ), '%d' ) )
				),
				array_merge( array( $progressTable, $postsTable, $lessonType, $postmetaTable, $courseMeta ), $courseIds )
			)
		);

		$doneMap = array();
		if ( is_array( $doneRows ) ) {
			foreach ( $doneRows as $doneRow ) {
				$doneMap[ (int) $doneRow->user_id . ':' . (int) $doneRow->course_id ] = (int) $doneRow->done;
			}
		}

		$out = array();
		if ( ! is_array( $enrollments ) ) {
			$this->publishedPercentCache[ $cacheKey ] = $out;
			return $out;
		}

		foreach ( $enrollments as $enrollment ) {
			$userId      = (int) $enrollment->user_id;
			$courseId    = (int) $enrollment->course_id;
			$total       = $totals[ $courseId ] ?? 0;
			$done        = $doneMap[ $userId . ':' . $courseId ] ?? 0;
			$completedAt = isset( $enrollment->completed_at ) ? (string) $enrollment->completed_at : '';
			$out[]       = array(
				'user_id'   => $userId,
				'course_id' => $courseId,
				'done'      => $done,
				'total'     => $total,
				'pct'       => $total > 0 ? round( ( $done / $total ) * 100, 2 ) : 0.0,
				'completed' => '' !== $completedAt,
			);
		}

		$this->publishedPercentCache[ $cacheKey ] = $out;

		return $out;
	}
}
