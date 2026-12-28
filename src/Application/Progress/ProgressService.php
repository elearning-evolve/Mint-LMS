<?php
declare(strict_types=1);

namespace MintLMS\Application\Progress;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ProgressLifecycleInterface;
use MintLMS\Application\Event\DomainEventPublisher;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Progress\Dto\ProgressDto;
use MintLMS\Application\Lesson\LessonAccessService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Domain\Event\CourseCompleted;
use MintLMS\Domain\Event\LessonCompleted;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\CompleteLessonResult;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Domain\Shared\UserId;

final class ProgressService implements ProgressLifecycleInterface {

	/** Course post meta: staff review index for Reports (mirrors PostTypes::META_COURSE_REVIEWS). */
	private const COURSE_REVIEWS_META = '_mint_course_reviews';

	public function __construct(
		private ProgressRepositoryInterface $repository,
		private DomainEventPublisher $events,
		private Clock $clock,
		private ?QuizService $quizService = null,
		private ?LessonAccessService $lessonAccessService = null,
		private ?CourseRepositoryInterface $courseRepository = null,
		private ?LessonRequirementService $lessonRequirements = null,
		private ?LessonRepositoryInterface $lessonRepository = null,
		private ?AuthorizationInterface $authorization = null,
		private ?EnrollmentRepositoryInterface $enrollmentRepository = null,
	) {
	}

	/**
	 * @param bool $studentInitiated When true, respects course "students can mark complete".
	 *                               System auto-complete (video/quiz) passes false.
	 */
	public function completeLesson(
		int $userId,
		int $lessonId,
		?int $expectedCourseId = null,
		bool $studentInitiated = true,
		bool $draftPreview = false,
	): CompleteLessonResult {
		$courseId = $this->resolveLessonCourse( $lessonId, $expectedCourseId );
		$this->assertEnrolled( $userId, $courseId );
		$this->assertLearnerProgressWriteAllowed( $userId, $lessonId, $courseId, $draftPreview );

		if ( $studentInitiated && null !== $this->courseRepository ) {
			$course = $this->courseRepository->findById( $courseId );

			if ( null !== $course && ! $course->settings->studentComplete ) {
				throw new ForbiddenException( 'Students cannot mark lessons complete in this course.' );
			}
		}

		if ( null !== $this->lessonAccessService ) {
			$this->lessonAccessService->assertCanAccessLesson( $userId, $lessonId );
		}

		if ( null !== $this->lessonRequirements ) {
			$this->lessonRequirements->assertCanComplete( $userId, $lessonId );
		} elseif ( null !== $this->quizService && ! $this->quizService->hasPassedLessonQuiz( $userId, $lessonId ) ) {
			throw new ForbiddenException( 'You must pass the lesson quiz before marking it complete.' );
		}

		return $this->persistCompletion( $userId, $lessonId, $courseId );
	}

	/**
	 * Auto-complete when requirements are met (used when student mark-complete is off,
	 * or after video/quiz gates clear).
	 */
	public function tryAutoCompleteLesson( int $userId, int $lessonId, ?int $expectedCourseId = null, bool $draftPreview = false ): ?CompleteLessonResult {
		$courseId = $this->resolveLessonCourse( $lessonId, $expectedCourseId );
		$this->assertLearnerProgressWriteAllowed( $userId, $lessonId, $courseId, $draftPreview );

		if ( ! $this->repository->isUserEnrolled( $userId, $courseId ) ) {
			return null;
		}

		if ( $this->repository->isLessonComplete( $userId, $lessonId ) ) {
			return null;
		}

		if ( null !== $this->lessonRequirements && ! $this->lessonRequirements->requirementsMet( $userId, $lessonId ) ) {
			return null;
		}

		if ( null === $this->lessonRequirements && null !== $this->quizService
			&& ! $this->quizService->hasPassedLessonQuiz( $userId, $lessonId ) ) {
			return null;
		}

		try {
			return $this->completeLesson( $userId, $lessonId, $courseId, false, $draftPreview );
		} catch ( ForbiddenException | NotFoundException ) {
			return null;
		}
	}

	public function markVideoWatched( int $userId, int $lessonId, ?int $expectedCourseId = null, bool $draftPreview = false ): ?CompleteLessonResult {
		$courseId = $this->resolveLessonCourse( $lessonId, $expectedCourseId );
		$this->assertEnrolled( $userId, $courseId );
		$this->assertLearnerProgressWriteAllowed( $userId, $lessonId, $courseId, $draftPreview );

		if ( null !== $this->lessonAccessService ) {
			$this->lessonAccessService->assertCanAccessLesson( $userId, $lessonId );
		}

		if ( null === $this->lessonRequirements ) {
			return $this->tryAutoCompleteLesson( $userId, $lessonId, $courseId, $draftPreview );
		}

		// Refuse attestation when progression is not enforceable (setting off / oEmbed).
		if ( ! $this->lessonRequirements->isVideoProgressionRequired( $lessonId ) ) {
			throw new ForbiddenException( 'Video watch progress is not required for this lesson.' );
		}

		$this->lessonRequirements->markVideoWatched( $userId, $lessonId );

		return $this->tryAutoCompleteLesson( $userId, $lessonId, $courseId, $draftPreview );
	}

	private function persistCompletion( int $userId, int $lessonId, int $courseId ): CompleteLessonResult {
		$now    = $this->clock->now();
		$result = $this->repository->completeLesson( $userId, $lessonId, $courseId, $now );

		if ( $result->wasNewlyCompleted ) {
			$this->events->publish(
				new LessonCompleted(
					UserId::fromInt( $userId ),
					$lessonId,
					$courseId,
					$now,
				)
			);
		}

		if ( $result->courseJustCompleted ) {
			$this->events->publish(
				new CourseCompleted(
					UserId::fromInt( $userId ),
					$courseId,
					$now,
				)
			);
		}

		return $result;
	}

	public function uncompleteLesson( int $userId, int $lessonId, ?int $expectedCourseId = null, bool $draftPreview = false ): void {
		$courseId = $this->resolveLessonCourse( $lessonId, $expectedCourseId );
		$this->assertEnrolled( $userId, $courseId );
		$this->assertLearnerProgressWriteAllowed( $userId, $lessonId, $courseId, $draftPreview );

		if ( ! $this->repository->isLessonComplete( $userId, $lessonId ) ) {
			return;
		}

		$this->repository->uncompleteLesson( $userId, $lessonId, $this->clock->now() );
	}

	public function getProgressForUser( int $userId, int $courseId ): ProgressDto {
		$this->assertEnrolled( $userId, $courseId );

		$summary = $this->repository->getSummary( $userId, $courseId );
		$total   = $this->repository->countLessonsInCourse( $courseId );
		$doneIds = $this->repository->getCompletedLessonIds( $userId, $courseId );
		$done    = count( $doneIds );
		$percent = $total > 0 ? round( ( $done / $total ) * 100, 2 ) : 0.0;
		$updated = null !== $summary ? $summary->updatedAt : $this->clock->now();
		$lastId  = null !== $summary ? $summary->lastLessonId : null;

		return new ProgressDto(
			$courseId,
			$done,
			$total,
			$percent,
			$lastId,
			$this->repository->isEnrollmentCompleted( $userId, $courseId ) || ( $total > 0 && $done >= $total ),
			$updated->format( 'c' ),
		);
	}

	/**
	 * Enrollment rows for a course, including cancelled rows.
	 */
	public function countCourseEnrollments( int $courseId ): int {
		if ( $courseId <= 0 || null === $this->enrollmentRepository ) {
			return 0;
		}

		$result = $this->enrollmentRepository->listByCourse( $courseId, 1, 1, null );

		return (int) $result['total'];
	}

	/**
	 * Recalculate the first enrollment batch after a lesson or quiz changes status.
	 * Already completed enrollments keep completed_at and do not get another email.
	 */
	public function refreshLearnersAfterContentChange( int $courseId ): void {
		$this->refreshLearnersBatch( $courseId, 0 );
	}

	/**
	 * Recalculate one enrollment batch. Offset is a multiple of 50.
	 * Already completed enrollments keep completed_at and do not get another email.
	 *
	 * @return int Number of enrollment rows in the batch.
	 */
	public function refreshLearnersBatch( int $courseId, int $offset ): int {
		if ( $courseId <= 0 || $offset < 0 || 0 !== $offset % 50 || null === $this->enrollmentRepository ) {
			return 0;
		}

		$page   = intdiv( $offset, 50 ) + 1;
		$result = $this->enrollmentRepository->listByCourse( $courseId, $page, 50, null );

		foreach ( $result['enrollments'] as $enrollment ) {
			if ( EnrollmentStatus::Cancelled === $enrollment->status ) {
				continue;
			}

			$userId  = $enrollment->userId;
			$already = $this->repository->isEnrollmentCompleted( $userId, $courseId );
			$summary = $this->repository->recalculateSummary( $userId, $courseId, $this->clock->now() );

			if ( $already || ! $summary->isCourseComplete() ) {
				continue;
			}

			if ( $this->repository->markEnrollmentCompletedIfNeeded( $userId, $courseId, $summary, $this->clock->now() ) ) {
				$this->events->publish(
					new CourseCompleted(
						UserId::fromInt( $userId ),
						$courseId,
						$this->clock->now(),
					)
				);
			}
		}

		return count( $result['enrollments'] );
	}

	public function isLessonComplete( int $userId, int $lessonId ): bool {
		$courseId = $this->resolveLessonCourse( $lessonId, null );

		if ( ! $this->repository->isUserEnrolled( $userId, $courseId ) ) {
			return false;
		}

		return $this->repository->isLessonComplete( $userId, $lessonId );
	}

	public function onLessonDeleted( int $lessonId ): void {
		$this->repository->onLessonDeleted( $lessonId, $this->clock->now() );
	}

	/**
	 * Persist a learner review for a completed course (user meta).
	 *
	 * @return array{rating: int, text: string, at: string}
	 */
	public function saveCourseReview( int $userId, int $courseId, int $rating, string $text ): array {
		$this->assertEnrolled( $userId, $courseId );

		if ( null === $this->courseRepository || null === $this->courseRepository->findById( $courseId ) ) {
			throw new NotFoundException( 'Course not found.' );
		}

		$rating  = max( 1, min( 5, $rating ) );
		$text    = sanitize_textarea_field( $text );
		$payload = array(
			'rating' => $rating,
			'text'   => $text,
			'at'     => gmdate( 'c' ),
		);

		update_user_meta( $userId, '_mint_course_review_' . $courseId, $payload );
		$this->upsertCourseReviewIndex( $courseId, $userId, $payload );

		/**
		 * Fires after a student course review is saved (Reports cache listeners, etc.).
		 *
		 * @param int $courseId Course ID.
		 * @param int $userId   Student user ID.
		 */
		do_action( 'mintlms_course_review_saved', $courseId, $userId );

		return $payload;
	}

	/**
	 * Staff-facing review index on the course (Reports). One entry per student.
	 *
	 * @param array{rating: int, text: string, at: string} $payload
	 */
	private function upsertCourseReviewIndex( int $courseId, int $userId, array $payload ): void {
		$raw   = get_post_meta( $courseId, self::COURSE_REVIEWS_META, true );
		$rows  = is_array( $raw ) ? $raw : array();
		$next  = array();
		$found = false;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( (int) ( $row['user_id'] ?? 0 ) === $userId ) {
				$next[] = array(
					'user_id' => $userId,
					'rating'  => (int) $payload['rating'],
					'text'    => (string) $payload['text'],
					'at'      => (string) $payload['at'],
				);
				$found  = true;
				continue;
			}
			$next[] = array(
				'user_id' => (int) ( $row['user_id'] ?? 0 ),
				'rating'  => max( 1, min( 5, absint( $row['rating'] ?? 0 ) ) ),
				'text'    => sanitize_textarea_field( (string) ( $row['text'] ?? '' ) ),
				'at'      => sanitize_text_field( (string) ( $row['at'] ?? '' ) ),
			);
		}

		if ( ! $found ) {
			$next[] = array(
				'user_id' => $userId,
				'rating'  => (int) $payload['rating'],
				'text'    => (string) $payload['text'],
				'at'      => (string) $payload['at'],
			);
		}

		usort(
			$next,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $b['at'], (string) $a['at'] );
			}
		);

		update_post_meta( $courseId, self::COURSE_REVIEWS_META, $next );
	}

	/**
	 * @return array{rating: int, text: string, at: string}|null
	 */
	public function getCourseReview( int $userId, int $courseId ): ?array {
		if ( $userId <= 0 || $courseId <= 0 ) {
			return null;
		}

		$raw = get_user_meta( $userId, '_mint_course_review_' . $courseId, true );
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$rating = absint( $raw['rating'] ?? 0 );
		if ( $rating < 1 || $rating > 5 ) {
			return null;
		}

		return array(
			'rating' => $rating,
			'text'   => sanitize_textarea_field( (string) ( $raw['text'] ?? '' ) ),
			'at'     => sanitize_text_field( (string) ( $raw['at'] ?? '' ) ),
		);
	}

	private function resolveLessonCourse( int $lessonId, ?int $expectedCourseId ): int {
		$courseId = $this->repository->findLessonCourseId( $lessonId );

		if ( null === $courseId ) {
			throw new NotFoundException( 'Lesson not found.' );
		}

		if ( null !== $expectedCourseId && $expectedCourseId !== $courseId ) {
			throw new ForbiddenException( 'Lesson does not belong to this course.' );
		}

		return $courseId;
	}

	/**
	 * Learner progress writes require a published lesson. Draft preview is ignored
	 * unless the user can edit the course.
	 */
	private function assertLearnerProgressWriteAllowed( int $userId, int $lessonId, int $courseId, bool $draftPreview ): void {
		if ( null !== $this->lessonRepository ) {
			$state = $this->lessonRepository->publicationState( $lessonId );
			if ( 'published' !== $state ) {
				throw new ForbiddenException(
					'draft' === $state ? 'Draft lessons cannot save progress.' : 'This lesson is not available.'
				);
			}
		}

		if ( $this->isEditorDraftPreview( $userId, $courseId, $draftPreview ) ) {
			throw new ForbiddenException( 'Draft preview does not save progress.' );
		}
	}

	private function isEditorDraftPreview( int $userId, int $courseId, bool $draftPreview ): bool {
		if ( ! $draftPreview || $userId <= 0 || null === $this->courseRepository || null === $this->authorization ) {
			return false;
		}

		$course = $this->courseRepository->findById( $courseId );

		return null !== $course && $this->authorization->canEditCourse( $userId, $course->authorId );
	}

	private function assertEnrolled( int $userId, int $courseId ): void {
		if ( $this->repository->isUserEnrolled( $userId, $courseId ) ) {
			return;
		}

		if ( null !== $this->courseRepository ) {
			$course = $this->courseRepository->findById( $courseId );
			if ( null !== $course && $this->staffMayPreview( $userId, $course->authorId ) ) {
				throw new ForbiddenException( 'Student preview does not save progress.' );
			}
		}

		throw new ForbiddenException( 'You must be enrolled in this course to track progress.' );
	}

	/**
	 * Admin, Manager, and the course's Instructor can open Start Course without enrolling.
	 */
	private function staffMayPreview( int $userId, int $authorId ): bool {
		if ( $userId <= 0 || ! function_exists( 'user_can' ) ) {
			return false;
		}

		if ( user_can( $userId, 'manage_mintlms' ) || user_can( $userId, 'edit_others_mintlms_courses' ) ) {
			return true;
		}

		return $userId === $authorId && user_can( $userId, 'edit_mintlms_courses' );
	}
}
