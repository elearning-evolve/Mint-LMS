<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Quiz\Dto\QuizDto;
use MintLMS\Application\Quiz\Dto\QuizGradeDto;

/**
 * Student / player read surface for quizzes.
 *
 * Separated from {@see QuizLifecycleInterface} (delete/trash hooks) so
 * StudentExperienceService can depend on an interface PHPUnit can double
 * while QuizService stays final.
 */
interface QuizStudentQueryInterface {

	public function get( int $quizId, int $userId, bool $forStudent = false ): QuizDto;

	public function getByLessonId(
		int $lessonId,
		int $userId,
		bool $forStudent = false,
		bool $editorReview = false
	): ?QuizDto;

	/**
	 * @return list<QuizDto>
	 */
	public function listByLessonId(
		int $lessonId,
		int $userId,
		bool $forStudent = false,
		bool $editorReview = false
	): array;

	/**
	 * Published quizzes on a free preview lesson, including for logged-out visitors.
	 *
	 * @return list<QuizDto>
	 */
	public function listPublishedPreviewLessonQuizzes( int $lessonId ): array;

	public function hasPassed( int $userId, int $quizId ): bool;

	/**
	 * True when every published lesson quiz with questions is passed.
	 */
	public function hasPassedLessonQuiz( int $userId, int $lessonId ): bool;

	/**
	 * True when the lesson has at least one published quiz with published questions.
	 */
	public function lessonRequiresQuizPass( int $lessonId ): bool;

	/**
	 * First published quiz with published questions for a lesson, or 0.
	 */
	public function primaryPublishedQuizIdForLesson( int $lessonId ): int;

	public function countUserAttempts( int $quizId, int $userId ): int;

	/**
	 * Best passed attempt score for a learner, or null if never passed.
	 */
	public function getBestPassedScorePercent( int $userId, int $quizId ): ?float;

	/**
	 * Re-grade the learner's best passed attempt for the result card, or null.
	 *
	 * Correct answers stay hidden, matching a student submit payload.
	 */
	public function getBestPassedGrade( int $userId, int $quizId ): ?QuizGradeDto;

	/**
	 * Re-grade the learner's latest attempt for the result card, or null.
	 *
	 * Includes failed and pending-essay attempts. Correct answers stay hidden.
	 */
	public function getLatestAttemptGrade( int $userId, int $quizId ): ?QuizGradeDto;
}
