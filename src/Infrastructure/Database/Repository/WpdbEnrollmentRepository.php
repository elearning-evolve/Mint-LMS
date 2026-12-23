<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Repository;

defined( 'ABSPATH' ) || exit;

use MintLMS\Domain\Enrollment\Enrollment;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Infrastructure\Database\Schema;
use MintLMS\Infrastructure\PostType\PostTypes;

final class WpdbEnrollmentRepository implements EnrollmentRepositoryInterface {

	public function __construct(
		private \wpdb $wpdb,
	) {
	}

	public function findById( int $id ): ?Enrollment {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, user_id, course_id, status, enrolled_at, expires_at, completed_at
				FROM %i
				WHERE id = %d',
				$table,
				$id
			)
		);

		if ( null === $row ) {
			return null;
		}

		return $this->mapRowToEnrollment( $row );
	}

	public function findByUserAndCourse( int $userId, int $courseId ): ?Enrollment {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, user_id, course_id, status, enrolled_at, expires_at, completed_at
				FROM %i
				WHERE user_id = %d AND course_id = %d',
				$table,
				$userId,
				$courseId
			)
		);

		if ( null === $row ) {
			return null;
		}

		return $this->mapRowToEnrollment( $row );
	}

	public function save( Enrollment $enrollment ): Enrollment {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		$data = array(
			'user_id'      => $enrollment->userId,
			'course_id'    => $enrollment->courseId,
			'status'       => $enrollment->status->value,
			'enrolled_at'  => $enrollment->enrolledAt->format( 'Y-m-d H:i:s' ),
			'expires_at'   => null !== $enrollment->expiresAt ? $enrollment->expiresAt->format( 'Y-m-d H:i:s' ) : null,
			'completed_at' => null !== $enrollment->completedAt ? $enrollment->completedAt->format( 'Y-m-d H:i:s' ) : null,
		);

		if ( 0 === $enrollment->id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$inserted = $wpdb->insert(
				$table,
				$data,
				array( '%d', '%d', '%s', '%s', '%s', '%s' )
			);

			if ( false === $inserted ) {
				throw new \RuntimeException( 'Failed to insert enrollment.' );
			}

			$created = new Enrollment(
				(int) $wpdb->insert_id,
				$enrollment->userId,
				$enrollment->courseId,
				$enrollment->status,
				$enrollment->enrolledAt,
				$enrollment->expiresAt,
				$enrollment->completedAt,
			);
			/**
			 * Fires after enrollment rows change so dashboard aggregates can refresh.
			 */
			do_action( 'mintlms_dashboard_cache_invalidate' );

			return $created;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table,
			$data,
			array( 'id' => $enrollment->id ),
			array( '%d', '%d', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			throw new \RuntimeException( 'Failed to update enrollment.' );
		}

		/**
		 * Fires after enrollment rows change so dashboard aggregates can refresh.
		 */
		do_action( 'mintlms_dashboard_cache_invalidate' );

		return $enrollment;
	}

	public function listByCourse(
		int $courseId,
		int $page,
		int $perPage,
		?EnrollmentStatus $status = null,
	): array {
		$wpdb   = $this->wpdb;
		$table  = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$offset = ( $page - 1 ) * $perPage;

		$where  = array( 'course_id = %d' );
		$params = array( $courseId );

		if ( null !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status->value;
		}

		$whereSql = implode( ' AND ', $where );

		$countSql = 'SELECT COUNT(*) FROM %i WHERE ' . $whereSql;
		$listSql  = 'SELECT id, user_id, course_id, status, enrolled_at, expires_at, completed_at
			FROM %i
			WHERE ' . $whereSql . '
			ORDER BY enrolled_at DESC
			LIMIT %d OFFSET %d';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom LMS table; SQL fragments use placeholders and $wpdb->prepare() with Schema::validateTable().
		$total = (int) $wpdb->get_var( $wpdb->prepare( $countSql, $table, ...$params ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( $listSql, $table, ...array_merge( $params, array( $perPage, $offset ) ) )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$enrollments = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$enrollments[] = $this->mapRowToEnrollment( $row );
			}
		}

		return array(
			'enrollments' => $enrollments,
			'total'       => $total,
		);
	}

	public function listRosterByCourse(
		int $courseId,
		int $page,
		int $perPage,
	): array {
		$wpdb   = $this->wpdb;
		$table  = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$offset = ( $page - 1 ) * $perPage;

		$countSql = 'SELECT COUNT(*) FROM %i WHERE course_id = %d AND status IN (%s, %s)';
		$listSql  = 'SELECT id, user_id, course_id, status, enrolled_at, expires_at, completed_at
			FROM %i
			WHERE course_id = %d AND status IN (%s, %s)
			ORDER BY enrolled_at DESC
			LIMIT %d OFFSET %d';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom LMS table; SQL fragments use placeholders and $wpdb->prepare() with Schema::validateTable().
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				$countSql,
				$table,
				$courseId,
				EnrollmentStatus::Active->value,
				EnrollmentStatus::Completed->value
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				$listSql,
				$table,
				$courseId,
				EnrollmentStatus::Active->value,
				EnrollmentStatus::Completed->value,
				$perPage,
				$offset
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$enrollments = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$enrollments[] = $this->mapRowToEnrollment( $row );
			}
		}

		return array(
			'enrollments' => $enrollments,
			'total'       => $total,
		);
	}

	public function listByUser(
		int $userId,
		int $page,
		int $perPage,
		?EnrollmentStatus $status = null,
	): array {
		$wpdb   = $this->wpdb;
		$table  = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );
		$offset = ( $page - 1 ) * $perPage;

		$where  = array( 'user_id = %d' );
		$params = array( $userId );

		if ( null !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status->value;
		}

		$whereSql = implode( ' AND ', $where );

		$countSql = 'SELECT COUNT(*) FROM %i WHERE ' . $whereSql;
		$listSql  = 'SELECT id, user_id, course_id, status, enrolled_at, expires_at, completed_at
			FROM %i
			WHERE ' . $whereSql . '
			ORDER BY enrolled_at DESC
			LIMIT %d OFFSET %d';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom LMS table; SQL fragments use placeholders and $wpdb->prepare() with Schema::validateTable().
		$total = (int) $wpdb->get_var( $wpdb->prepare( $countSql, $table, ...$params ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( $listSql, $table, ...array_merge( $params, array( $perPage, $offset ) ) )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$enrollments = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$enrollments[] = $this->mapRowToEnrollment( $row );
			}
		}

		return array(
			'enrollments' => $enrollments,
			'total'       => $total,
		);
	}

	public function getProgressPercentagesForCourse( int $courseId, array $userIds ): array {
		$wpdb = $this->wpdb;
		if ( array() === $userIds || $courseId <= 0 ) {
			return array();
		}

		$userIds = array_values( array_filter( array_map( 'intval', $userIds ) ) );
		if ( array() === $userIds ) {
			return array();
		}

		$postsTable    = $wpdb->posts;
		$postmetaTable = $wpdb->postmeta;
		$progressTable = Schema::validateTable( Schema::progressTable( $wpdb->prefix ), $wpdb->prefix );
		$lessonType    = PostTypes::LESSON;
		$courseMeta    = PostTypes::META_COURSE_ID;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$total = (int) $wpdb->get_var(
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

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				sprintf(
					"SELECT p.user_id, COUNT(*) AS done
					FROM %%i p
					INNER JOIN %%i l ON l.ID = p.lesson_id AND l.post_type = %%s AND l.post_status = 'publish'
					INNER JOIN %%i cm ON cm.post_id = l.ID AND cm.meta_key = %%s AND cm.meta_value = %%s
					WHERE p.course_id = %%d AND p.user_id IN (%s)
					GROUP BY p.user_id",
					implode( ',', array_fill( 0, count( $userIds ), '%d' ) )
				),
				array_merge(
					array( $progressTable, $postsTable, $lessonType, $postmetaTable, $courseMeta, (string) $courseId, $courseId ),
					$userIds
				)
			)
		);

		$doneMap = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$doneMap[ (int) $row->user_id ] = (int) $row->done;
			}
		}

		$map = array();
		foreach ( $userIds as $userId ) {
			$done           = $doneMap[ $userId ] ?? 0;
			$map[ $userId ] = $total > 0 ? round( ( $done / $total ) * 100, 2 ) : 0.0;
		}

		return $map;
	}

	public function countActiveByCourse( int $courseId ): int {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::enrollmentsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE course_id = %d AND status = %s',
				$table,
				$courseId,
				EnrollmentStatus::Active->value
			)
		);
	}

	private function mapRowToEnrollment( object $row ): Enrollment {
		$expiresAt   = null;
		$completedAt = null;

		if ( null !== $row->expires_at && '' !== $row->expires_at ) {
			$expiresAt = new \DateTimeImmutable( (string) $row->expires_at );
		}

		if ( null !== $row->completed_at && '' !== $row->completed_at ) {
			$completedAt = new \DateTimeImmutable( (string) $row->completed_at );
		}

		return new Enrollment(
			(int) $row->id,
			(int) $row->user_id,
			(int) $row->course_id,
			EnrollmentStatus::from( (string) $row->status ),
			new \DateTimeImmutable( (string) $row->enrolled_at ),
			$expiresAt,
			$completedAt,
		);
	}
}
