<?php
declare(strict_types=1);

namespace MintLMS\Domain\Quiz;

defined( 'ABSPATH' ) || exit;

interface QuizRepositoryInterface {

	public function findById( int $id ): ?Quiz;

	public function findByLessonId( int $lessonId, bool $publishedOnly = false ): ?Quiz;

	/**
	 * All quizzes linked to a lesson, ordered by sort_order.
	 *
	 * @return list<Quiz>
	 */
	public function findAllByLessonId( int $lessonId, bool $publishedOnly = false ): array;

	/**
	 * Next sort_order value for a new quiz on this lesson.
	 */
	public function nextQuizSortOrderForLesson( int $lessonId ): int;

	/**
	 * @return list<QuizQuestion>
	 */
	public function findQuestionsByQuizId( int $quizId, bool $publishedOnly = false ): array;

	public function findQuestionById( int $questionId ): ?QuizQuestion;

	/**
	 * Quiz id for a question, including a trashed question. Null when the link is missing.
	 */
	public function findQuestionQuizId( int $questionId ): ?int;

	public function saveQuiz( Quiz $quiz ): Quiz;

	public function saveQuestion( QuizQuestion $question ): QuizQuestion;

	public function updateQuestionPoints( int $questionId, int $points ): void;

	public function deleteQuiz( int $id ): bool;

	public function trashQuiz( int $id ): bool;

	public function deleteQuestion( int $id ): bool;

	public function trashQuestion( int $id ): bool;

	public function deleteQuestionsByQuizId( int $quizId ): void;

	public function deleteByLessonId( int $lessonId ): void;

	public function nextQuestionSortOrder( int $quizId ): int;

	/**
	 * Persist quiz order within a lesson (index = sort_order).
	 *
	 * @param list<int> $quizIds
	 */
	public function reorderQuizzes( int $lessonId, array $quizIds ): void;

	/**
	 * Persist question order within a quiz (index = sort_order).
	 *
	 * @param list<int> $questionIds
	 */
	public function reorderQuestions( int $quizId, array $questionIds ): void;

	public function saveAttempt( QuizAttempt $attempt ): QuizAttempt;

	public function findAttemptById( int $attemptId ): ?QuizAttempt;

	public function updateAttemptScore( int $attemptId, float $scorePercent, bool $passed ): void;

	/**
	 * @return list<QuizAttempt>
	 */
	public function findAttemptsByQuizId( int $quizId ): array;

	public function countAttemptsByQuizAndUser( int $quizId, int $userId ): int;

	/**
	 * Attempt count for one quiz. One query, any student.
	 */
	public function countAttemptsByQuizId( int $quizId ): int;

	public function deleteAttemptsByQuizId( int $quizId ): void;

	public function findBestPassedAttempt( int $userId, int $quizId ): ?QuizAttempt;

	/**
	 * Most recent attempt for this learner and quiz, or null.
	 */
	public function findLatestAttempt( int $userId, int $quizId ): ?QuizAttempt;

	public function hasPassed( int $userId, int $quizId ): bool;

	/**
	 * Publication state for editor draft notices.
	 *
	 * @return 'published'|'draft'|'other'
	 */
	public function quizPublicationState( int $quizId ): string;

	/**
	 * Publication state for editor draft notices.
	 *
	 * @return 'published'|'draft'|'other'
	 */
	public function questionPublicationState( int $questionId ): string;

	/**
	 * Quizzes attached to the given lessons, including publication state.
	 *
	 * @param list<int> $lessonIds Lesson ids.
	 * @return array<int, list<array{id: int, lessonId: int, title: string, authorId: int, state: 'published'|'draft'|'other'}>>
	 */
	public function outlineQuizzesByLessonIds( array $lessonIds ): array;

	/**
	 * Published and draft question counts per quiz. Does not load question bodies.
	 *
	 * @param list<int> $quizIds Quiz ids.
	 * @return array<int, array{published: int, draft: int}>
	 */
	public function questionCountsByQuizIds( array $quizIds ): array;

	/**
	 * Question titles for outline cards. Does not load answers or options.
	 *
	 * @param list<int> $quizIds Quiz ids.
	 * @return array<int, list<array{id: int, text: string, authorId: int, state: 'published'|'draft'|'other'}>>
	 */
	public function outlineQuestionsByQuizIds( array $quizIds ): array;

	public function isQuestionShell( int $quizId ): bool;

	public function markQuestionShell( int $quizId ): void;

	public function clearQuestionShell( int $quizId ): void;

	public function isQuizPublished( int $quizId ): bool;

	public function isQuestionPublished( int $questionId ): bool;

	/**
	 * Publish a draft quiz. Archived, trashed, and non-quiz posts are left unchanged.
	 */
	public function publishQuiz( int $quizId ): bool;

	/**
	 * Publish a draft question. Archived, trashed, and non-question posts are left unchanged.
	 */
	public function publishQuestion( int $questionId ): bool;

	/**
	 * WordPress post status for a quiz or question, or empty when missing.
	 */
	public function quizPostStatus( int $quizId ): string;

	/**
	 * WordPress post status for a question, or empty when missing.
	 */
	public function questionPostStatus( int $questionId ): string;

	/**
	 * Set a published quiz back to draft. Other statuses are left unchanged.
	 */
	public function unpublishQuiz( int $quizId ): bool;

	/**
	 * Set a published question back to draft. Other statuses are left unchanged.
	 */
	public function unpublishQuestion( int $questionId ): bool;

	/**
	 * Restore a trashed quiz as a draft. Lesson and course links stay as stored.
	 */
	public function restoreQuiz( int $quizId ): bool;

	/**
	 * Restore a trashed question as a draft. The quiz link stays as stored.
	 */
	public function restoreQuestion( int $questionId ): bool;

	/**
	 * Remember which parent trash moved this quiz or question.
	 */
	public function markTrashedBy( int $postId, string $marker ): void;

	/**
	 * Clear the parent-trash marker after restore.
	 */
	public function clearTrashedBy( int $postId ): void;

	/**
	 * Trashed quizzes and questions marked by one parent trash. One query.
	 *
	 * @return list<array{type: string, id: int}>
	 */
	public function findTrashedByMarker( string $marker ): array;

	/**
	 * Prompt and answer-type flag for publish checks. One query for the id list.
	 *
	 * @param list<int> $questionIds Question ids.
	 * @return array<int, array{prompt: string, answerTypePending: bool}>
	 */
	public function questionPublishFieldsByIds( array $questionIds ): array;

	/**
	 * Questions attached to quizzes for publish checks. Trash and auto-draft are excluded.
	 * One query for the quiz id list.
	 *
	 * @param list<int> $quizIds Quiz ids.
	 * @return array<int, list<array{id: int, title: string, prompt: string, state: string, answerTypePending: bool}>>
	 */
	public function publishQuestionsByQuizIds( array $quizIds ): array;
}
