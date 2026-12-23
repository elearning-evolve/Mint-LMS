<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Progress;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\ContentStatusRefreshInterface;
use MintLMS\Application\Progress\ProgressService;
use MintLMS\Infrastructure\PostType\PostTypes;

/**
 * Recalculate learner progress when a lesson or quiz changes status.
 */
final class ContentStatusProgressSync implements ContentStatusRefreshInterface {

	public const CRON_HOOK = 'mintlms_refresh_progress_batch';

	public const BATCH_SIZE = 50;

	public const CHAIN_DELAY = 30;

	public const DIRTY_OPTION_PREFIX = 'mintlms_progress_dirty_';

	/** @var array<int, true> */
	private array $batchedCourses = array();

	/** @var array<int, true> */
	private array $batchedDirty = array();

	public function __construct(
		private ProgressService $progressService,
	) {
	}

	public function beginCourseRefreshBatch( int $courseId ): void {
		if ( $courseId <= 0 ) {
			return;
		}

		$this->batchedCourses[ $courseId ] = true;
	}

	public function endCourseRefreshBatch( int $courseId ): void {
		if ( $courseId <= 0 ) {
			return;
		}

		$dirty = isset( $this->batchedDirty[ $courseId ] );
		unset( $this->batchedCourses[ $courseId ], $this->batchedDirty[ $courseId ] );

		if ( $dirty ) {
			$this->queueCourseRefresh( $courseId );
		}
	}

	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'onStatusChange' ), 10, 3 );
		add_action( self::CRON_HOOK, array( $this, 'processScheduledBatch' ), 10, 2 );
	}

	public function onStatusChange( string $newStatus, string $oldStatus, \WP_Post $post ): void {
		if ( $newStatus === $oldStatus ) {
			return;
		}

		// Question status does not change lesson counts or stored lesson completion.
		if ( ! in_array( $post->post_type, array( PostTypes::LESSON, PostTypes::QUIZ ), true ) ) {
			return;
		}

		$courseId = $this->courseIdForPost( $post );
		if ( $courseId <= 0 ) {
			return;
		}

		if ( isset( $this->batchedCourses[ $courseId ] ) ) {
			$this->batchedDirty[ $courseId ] = true;
			return;
		}

		$this->queueCourseRefresh( $courseId );
	}

	/**
	 * Small courses refresh in this request. Larger courses start one chained batch.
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

		if ( $this->courseHasPendingRefresh( $courseId, $total ) ) {
			$this->markCourseDirty( $courseId );
			return;
		}

		$args = array( $courseId, 0 );
		if ( ! wp_next_scheduled( self::CRON_HOOK, $args ) ) {
			wp_schedule_single_event( time() + 1, self::CRON_HOOK, $args );
		}
	}

	public function processScheduledBatch( int $courseId, int $offset ): void {
		$rows = $this->progressService->refreshLearnersBatch( $courseId, $offset );
		if ( $rows >= self::BATCH_SIZE ) {
			$next = $offset + self::BATCH_SIZE;
			$args = array( $courseId, $next );
			if ( ! wp_next_scheduled( self::CRON_HOOK, $args ) ) {
				wp_schedule_single_event( time() + self::CHAIN_DELAY, self::CRON_HOOK, $args );
			}
			return;
		}

		$this->restartIfDirty( $courseId );
	}

	/**
	 * Remove coalesced refresh flags left by status changes during a chain.
	 */
	public static function clearDirtyFlags(): void {
		global $wpdb;

		if ( ! $wpdb instanceof \wpdb ) {
			return;
		}

		$like = $wpdb->esc_like( self::DIRTY_OPTION_PREFIX ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of known option prefix.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
				$wpdb->options,
				$like,
				$wpdb->esc_like( '_transient_' . self::DIRTY_OPTION_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::DIRTY_OPTION_PREFIX ) . '%'
			)
		);

		if ( ! is_array( $names ) ) {
			return;
		}

		foreach ( $names as $name ) {
			$option = (string) $name;
			if ( str_starts_with( $option, '_transient_timeout_' ) ) {
				delete_transient( substr( $option, strlen( '_transient_timeout_' ) ) );
				continue;
			}
			if ( str_starts_with( $option, '_transient_' ) ) {
				delete_transient( substr( $option, strlen( '_transient_' ) ) );
				continue;
			}
			delete_option( $option );
		}
	}

	private function markCourseDirty( int $courseId ): void {
		update_option( self::DIRTY_OPTION_PREFIX . $courseId, 1, false );
	}

	private function restartIfDirty( int $courseId ): void {
		$key = self::DIRTY_OPTION_PREFIX . $courseId;
		if ( ! get_option( $key, false ) ) {
			return;
		}

		delete_option( $key );

		$args = array( $courseId, 0 );
		if ( ! wp_next_scheduled( self::CRON_HOOK, $args ) ) {
			wp_schedule_single_event( time() + 1, self::CRON_HOOK, $args );
		}
	}

	private function courseHasPendingRefresh( int $courseId, int $total ): bool {
		for ( $offset = 0; $offset < $total; $offset += self::BATCH_SIZE ) {
			if ( wp_next_scheduled( self::CRON_HOOK, array( $courseId, $offset ) ) ) {
				return true;
			}
		}

		return false;
	}

	private function courseIdForPost( \WP_Post $post ): int {
		$courseId = (int) get_post_meta( $post->ID, PostTypes::META_COURSE_ID, true );
		if ( $courseId > 0 ) {
			return $courseId;
		}

		$lessonId = (int) get_post_meta( $post->ID, PostTypes::META_LESSON_ID, true );
		if ( $lessonId <= 0 ) {
			return 0;
		}

		return (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true );
	}
}
