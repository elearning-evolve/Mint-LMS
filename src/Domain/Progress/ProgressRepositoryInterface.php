<?php
declare(strict_types=1);

namespace MintLMS\Domain\Progress;

defined( 'ABSPATH' ) || exit;

interface ProgressRepositoryInterface {

	public function findLessonCourseId( int $lessonId ): ?int;

	public function isUserEnrolled( int $userId, int $courseId ): bool;

	public function isLessonComplete( int $userId, int $lessonId ): bool;

	public function completeLesson(
		int $userId,
		int $lessonId,
		int $courseId,
		\DateTimeImmutable $completedAt,
	): CompleteLessonResult;

	public function uncompleteLesson(
		int $userId,
		int $lessonId,
		\DateTimeImmutable $updatedAt,
	): void;

	public function getSummary( int $userId, int $courseId ): ?ProgressSummary;

	/**
	 * Stored summaries for one learner, with live published counts overlaid.
	 * Courses with no stored summary row are omitted.
	 *
	 * @param list<int> $courseIds
	 * @return array<int, ProgressSummary> Keyed by course id.
	 */
	public function getSummariesForUser( int $userId, array $courseIds ): array;

	/**
	 * Drop the request-scoped summary cache for one learner and course.
	 */
	public function forgetCachedSummary( int $userId, int $courseId ): void;

	public function isEnrollmentCompleted( int $userId, int $courseId ): bool;

	public function markEnrollmentCompletedIfNeeded(
		int $userId,
		int $courseId,
		ProgressSummary $summary,
		\DateTimeImmutable $completedAt,
	): bool;

	public function recalculateSummary(
		int $userId,
		int $courseId,
		\DateTimeImmutable $updatedAt,
		?int $lastLessonId = null,
	): ProgressSummary;

	public function countLessonsInCourse( int $courseId ): int;

	/**
	 * @return list<int>
	 */
	public function getCompletedLessonIds( int $userId, int $courseId ): array;

	/**
	 * Lesson completions per calendar day for a learner (inclusive start, exclusive end).
	 *
	 * @return array<string, int> Map of Y-m-d => completion count.
	 */
	public function countLessonCompletionsByDay(
		int $userId,
		\DateTimeImmutable $fromInclusive,
		\DateTimeImmutable $toExclusive,
	): array;

	public function onLessonDeleted( int $lessonId, \DateTimeImmutable $updatedAt ): void;

	/**
	 * Whether any learner has a stored completion row for this lesson.
	 */
	public function lessonHasProgress( int $lessonId ): bool;
}
