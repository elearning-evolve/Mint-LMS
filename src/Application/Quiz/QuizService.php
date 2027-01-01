<?php
declare(strict_types=1);

namespace MintLMS\Application\Quiz;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Content\ContentPublishReadiness;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ImageAttachmentAccessInterface;
use MintLMS\Application\Contract\OptionTextSanitizerInterface;
use MintLMS\Application\Contract\QuizLifecycleInterface;
use MintLMS\Application\Contract\QuizStudentQueryInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Exception\AiQuizIncompleteException;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Lesson\LessonAccessService;
use MintLMS\Application\Quiz\Dto\CreateQuestionDto;
use MintLMS\Application\Quiz\Dto\CreateQuizDto;
use MintLMS\Application\Quiz\Dto\QuizAttemptDto;
use MintLMS\Application\Quiz\Dto\QuizDto;
use MintLMS\Application\Quiz\Dto\QuizGradeDto;
use MintLMS\Application\Quiz\Dto\ReorderQuestionsDto;
use MintLMS\Application\Quiz\Dto\ReorderQuizzesDto;
use MintLMS\Application\Quiz\Dto\SubmitQuizAttemptDto;
use MintLMS\Application\Quiz\Dto\UpdateQuestionDto;
use MintLMS\Application\Quiz\Dto\UpdateQuizDto;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\EssayGradingMode;
use MintLMS\Domain\Quiz\EssaySubmission;
use MintLMS\Domain\Quiz\EssaySubmissionRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizAttempt;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Quiz\QuizSettingsRepositoryInterface;
use MintLMS\Domain\Shared\Clock;

final class QuizService implements QuizLifecycleInterface, QuizStudentQueryInterface {

	public function __construct(
		private QuizRepositoryInterface $quizRepository,
		private LessonRepositoryInterface $lessonRepository,
		private CourseRepositoryInterface $courseRepository,
		private AuthorizationInterface $authorization,
		private Clock $clock,
		private ProgressRepositoryInterface $progressRepository,
		private UserLookupInterface $userLookup,
		private ?LessonAccessService $lessonAccessService = null,
		private ?EssaySubmissionRepositoryInterface $essaySubmissionRepository = null,
		private ?QuizTimerService $quizTimer = null,
		private ?ImageAttachmentAccessInterface $imageAttachments = null,
		private ?OptionTextSanitizerInterface $optionTextSanitizer = null,
		private ?QuizSettingsRepositoryInterface $quizSettings = null,
	) {
		$this->optionTextSanitizer = $optionTextSanitizer ?? new OptionTextSanitizer();
	}

	public function getByLessonId( int $lessonId, int $userId, bool $forStudent = false, bool $editorReview = false ): ?QuizDto {
		$quizzes = $this->listByLessonId( $lessonId, $userId, $forStudent, $editorReview );

		return $quizzes[0] ?? null;
	}

	/**
	 * Quizzes attached to a lesson. Students only see published quizzes/questions;
	 * builder / editor review includes drafts (each item publishes via Live).
	 *
	 * @return list<QuizDto>
	 */
	public function listByLessonId( int $lessonId, int $userId, bool $forStudent = false, bool $editorReview = false ): array {
		$lesson = $this->findLessonOrFail( $lessonId );

		if ( $forStudent ) {
			if ( $lesson->courseId <= 0 ) {
				// Library lesson (not in a course yet): students never see it, but instructor
				// preview must still list quizzes after quiz→lesson associate.
				if ( ! $editorReview ) {
					throw new NotFoundException( 'Quiz not found.' );
				}
				$this->assertCanManageLessonContent( $userId, $lesson );
			} else {
				// editorReview is only the builder Preview button. Start Course uses the student list.
				if ( ! $editorReview ) {
					$this->assertStudentQuizAccess( $userId, $lesson->courseId, $lesson->isPreview, $lesson->id );
				}
			}
		} else {
			$this->assertCanManageLessonContent( $userId, $lesson );
		}

		$publishedOnly = $forStudent && ! $editorReview;
		$out           = array();
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId, $publishedOnly ) as $quiz ) {
			$questions = $this->quizRepository->findQuestionsByQuizId( $quiz->id, $publishedOnly );
			$out[]     = QuizDto::fromQuiz( $quiz, $questions, ! $forStudent );
		}

		return $out;
	}

	/**
	 * Published quizzes on a free preview lesson. Guests may see the quiz card.
	 *
	 * @return list<QuizDto>
	 */
	public function listPublishedPreviewLessonQuizzes( int $lessonId ): array {
		$lesson = $this->findLessonOrFail( $lessonId );
		if ( ! $lesson->isPreview || $lesson->courseId <= 0 ) {
			return array();
		}

		if ( 'published' !== $this->lessonRepository->publicationState( $lessonId ) ) {
			return array();
		}

		$out = array();
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId, true ) as $quiz ) {
			$questions = $this->quizRepository->findQuestionsByQuizId( $quiz->id, true );
			$out[]     = QuizDto::fromQuiz( $quiz, $questions, false );
		}

		return $out;
	}

	public function get( int $quizId, int $userId, bool $forStudent = false ): QuizDto {
		$quiz         = $this->findQuizOrFail( $quizId );
		$editorReview = false;

		if ( $forStudent ) {
			if ( $quiz->courseId <= 0 || $quiz->lessonId <= 0 ) {
				throw new NotFoundException( 'Quiz not found.' );
			}
			$lesson       = $this->findLessonOrFail( $quiz->lessonId );
			$course       = $this->findCourseOrFail( $quiz->courseId );
			$editorReview = $this->canEditorReviewCourse( $userId, $course->authorId );
			if ( ! $editorReview ) {
				$this->assertStudentQuizAccess( $userId, $quiz->courseId, $lesson->isPreview, $lesson->id );
			}
		} else {
			$this->assertCanManageQuiz( $userId, $quiz );
		}

		$publishedOnly = $forStudent && ! $editorReview;
		if ( $publishedOnly && ! $this->quizRepository->isQuizPublished( $quiz->id ) ) {
			throw new NotFoundException( 'Quiz not found.' );
		}

		$questions = $this->quizRepository->findQuestionsByQuizId( $quiz->id, $publishedOnly );

		return QuizDto::fromQuiz( $quiz, $questions, ! $forStudent );
	}

	public function create( int $lessonId, CreateQuizDto $dto, int $userId ): QuizDto {
		$lesson = $this->findLessonOrFail( $lessonId );
		$this->assertCanManageLessonContent( $userId, $lesson );

		$title = trim( $dto->title );

		if ( '' === $title ) {
			throw new ValidationException( 'Validation failed.', array( 'title' => 'Title is required.' ) );
		}

		$passPercent = $this->normalizePassPercent( $dto->passPercent );
		$sortOrder   = $this->quizRepository->nextQuizSortOrderForLesson( $lessonId );

		$quiz = $this->quizRepository->saveQuiz(
			new Quiz(
				0,
				$lessonId,
				$lesson->courseId,
				$title,
				$passPercent,
				$sortOrder,
			)
		);

		if ( null !== $dto->questions ) {
			foreach ( $dto->questions as $index => $questionData ) {
				$this->createQuestionFromArray( $quiz->id, $questionData, $index, $userId );
			}
		}

		return $this->get( $quiz->id, $userId );
	}

	/**
	 * Create a course-scoped quiz without attaching it to a lesson (lessonId = 0).
	 */
	public function createForCourse( int $courseId, CreateQuizDto $dto, int $userId ): QuizDto {
		$course = $this->findCourseOrFail( $courseId );
		if ( ! $this->authorization->canEditCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		$title = trim( $dto->title );
		if ( '' === $title ) {
			throw new ValidationException( 'Validation failed.', array( 'title' => 'Title is required.' ) );
		}

		$passPercent = $this->normalizePassPercent( $dto->passPercent );

		$quiz = $this->quizRepository->saveQuiz(
			new Quiz(
				0,
				0,
				$courseId,
				$title,
				$passPercent,
				0,
			)
		);

		if ( null !== $dto->questions ) {
			foreach ( $dto->questions as $index => $questionData ) {
				$this->createQuestionFromArray( $quiz->id, $questionData, $index, $userId );
			}
		}

		return $this->get( $quiz->id, $userId );
	}

	/**
	 * Create a library quiz with no lesson or course (lessonId = 0, courseId = 0).
	 */
	public function createLibrary( CreateQuizDto $dto, int $userId ): QuizDto {
		if ( ! $this->authorization->canCreateCourse( $userId ) ) {
			throw new ForbiddenException();
		}

		$title = trim( $dto->title );
		if ( '' === $title ) {
			throw new ValidationException( 'Validation failed.', array( 'title' => 'Title is required.' ) );
		}

		$passPercent = $this->normalizePassPercent( $dto->passPercent );

		$quiz = $this->quizRepository->saveQuiz(
			new Quiz(
				0,
				0,
				0,
				$title,
				$passPercent,
				0,
			)
		);

		if ( null !== $dto->questions ) {
			foreach ( $dto->questions as $index => $questionData ) {
				$this->createQuestionFromArray( $quiz->id, $questionData, $index, $userId );
			}
		}

		return $this->get( $quiz->id, $userId );
	}

	/**
	 * Create a course-scoped question without requiring an existing (or visible) quiz.
	 * Shell quiz stays unattached (lessonId = 0) until the author links it via attach.
	 *
	 * @return array{quiz: QuizDto, questionId: int}
	 */
	public function createQuestionForCourse( int $courseId, int $userId ): array {
		$quiz = $this->createForCourse(
			$courseId,
			new CreateQuizDto( __( 'New Quiz', 'mint-lms' ), 80, null ),
			$userId
		);

		if ( ! $this->quizRepository->isQuestionShell( $quiz->id ) ) {
			$this->quizRepository->markQuestionShell( $quiz->id );
		}

		$updated = $this->addQuestion(
			$quiz->id,
			new CreateQuestionDto(
				QuizQuestion::TYPE_MCQ,
				'',
				array( 'Option 1', 'Option 2' ),
				'Option 1',
			),
			$userId
		);

		$questionId = 0;
		foreach ( array_reverse( $updated->questions ) as $question ) {
			if ( $question->id > 0 ) {
				$questionId = $question->id;
				break;
			}
		}

		if ( $questionId <= 0 ) {
			throw new ValidationException( 'Could not create question.' );
		}

		return array(
			'quiz'       => $updated,
			'questionId' => $questionId,
		);
	}

	public function update( int $quizId, UpdateQuizDto $dto, int $userId ): QuizDto {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$title       = null !== $dto->title ? trim( $dto->title ) : $quiz->title;
		$passPercent = null !== $dto->passPercent ? $this->normalizePassPercent( $dto->passPercent ) : $quiz->passPercent;

		if ( '' === $title ) {
			throw new ValidationException( 'Validation failed.', array( 'title' => 'Title is required.' ) );
		}

		$updated = new Quiz(
			$quiz->id,
			$quiz->lessonId,
			$quiz->courseId,
			$title,
			$passPercent,
			$quiz->sortOrder,
		);

		$this->quizRepository->saveQuiz( $updated );

		return $this->get( $quizId, $userId );
	}

	/**
	 * Merge builder quiz settings. Only keys present in $patch change.
	 *
	 * @param array<string, mixed> $patch Settings keys from the builder.
	 * @return array<string, mixed>
	 */
	public function updateSettings( int $quizId, array $patch, int $userId ): array {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		if ( null === $this->quizSettings ) {
			return QuizSettings::defaults();
		}

		$merged = QuizSettings::merge( $this->quizSettings->readQuizSettings( $quizId ), $patch );
		$this->quizSettings->saveQuizSettings( $quizId, $merged );

		return $this->quizSettings->readQuizSettings( $quizId );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getSettings( int $quizId, int $userId ): array {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		if ( null === $this->quizSettings ) {
			return QuizSettings::defaults();
		}

		return QuizSettings::merge( $this->quizSettings->readQuizSettings( $quizId ), array() );
	}

	public function publicationState( int $quizId ): string {
		return $this->quizRepository->quizPublicationState( $quizId );
	}

	public function questionPublicationState( int $questionId ): string {
		return $this->quizRepository->questionPublicationState( $questionId );
	}

	public function quizPostStatus( int $quizId ): string {
		return $this->quizRepository->quizPostStatus( $quizId );
	}

	public function questionPostStatus( int $questionId ): string {
		return $this->quizRepository->questionPostStatus( $questionId );
	}

	/**
	 * Quiz id for a question, including a trashed question.
	 */
	public function questionQuizId( int $questionId ): int {
		$quizId = $this->quizRepository->findQuestionQuizId( $questionId );
		if ( null === $quizId ) {
			throw new NotFoundException( 'Question not found.' );
		}

		return $quizId;
	}

	/**
	 * Publish a draft quiz, then ready draft questions on that quiz.
	 *
	 * @return array{
	 *     skipped: list<array{id: int, type: string, title: string, reason: string}>,
	 *     changed: list<array{type: string, id: int, before_status: string, after_status: string}>
	 * }
	 */
	public function publish( int $quizId, int $userId ): array {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$readiness = new ContentPublishReadiness( $this->authorization, $this->quizRepository );
		if ( ! $readiness->canPublishItem( $userId, $quizId ) ) {
			throw new ForbiddenException();
		}

		$questions  = $readiness->questionsByQuizIds( array( $quizId ) )[ $quizId ] ?? array();
		$incomplete = $readiness->quizIncompleteCount( $questions );
		if ( $incomplete > 0 ) {
			$blocked             = new AiQuizIncompleteException();
			$blocked->incomplete = $incomplete;
			throw $blocked;
		}

		$status  = $this->quizRepository->quizPostStatus( $quizId );
		$changed = array();
		if ( 'publish' !== $status ) {
			if ( 'draft' !== $status || ! $this->quizRepository->publishQuiz( $quizId ) ) {
				throw new ValidationException( 'publish_failed', array( 'status' => 'publish_failed' ) );
			}
			$changed[] = array(
				'type'          => 'quiz',
				'id'            => $quizId,
				'before_status' => 'draft',
				'after_status'  => 'publish',
			);
		}

		$cascade = $readiness->publishReadyDraftQuestions( $userId, $questions );
		foreach ( $cascade['published'] as $questionId ) {
			$changed[] = array(
				'type'          => 'question',
				'id'            => (int) $questionId,
				'before_status' => 'draft',
				'after_status'  => 'publish',
			);
		}

		return array(
			'skipped' => $cascade['skipped'],
			'changed' => $changed,
		);
	}

	/**
	 * Publish one draft question when it is ready.
	 */
	public function publishQuestion( int $questionId, int $userId ): void {
		$quizId = $this->questionQuizId( $questionId );
		$quiz   = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$readiness = new ContentPublishReadiness( $this->authorization, $this->quizRepository );
		if ( ! $readiness->canPublishItem( $userId, $questionId ) ) {
			throw new ForbiddenException();
		}

		$reason = $readiness->questionBlockReason( $readiness->questionFields( $questionId ) );
		if ( ContentPublishReadiness::REASON_ANSWER_TYPE_MISSING === $reason ) {
			throw new ValidationException( 'answer_type_missing', array( 'question' => 'answer_type_missing' ) );
		}
		if ( ContentPublishReadiness::REASON_QUESTION_TEXT_MISSING === $reason ) {
			throw new ValidationException( 'question_text_missing', array( 'question' => 'question_text_missing' ) );
		}

		$status = $this->quizRepository->questionPostStatus( $questionId );
		if ( 'publish' === $status ) {
			return;
		}
		if ( 'draft' !== $status || ! $this->quizRepository->publishQuestion( $questionId ) ) {
			throw new ValidationException( 'publish_failed', array( 'status' => 'publish_failed' ) );
		}
	}

	/**
	 * Set a published quiz back to draft. Questions stay as they are.
	 */
	public function unpublish( int $quizId, int $userId ): void {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$status = $this->quizRepository->quizPostStatus( $quizId );
		if ( 'draft' === $status ) {
			return;
		}
		if ( 'publish' !== $status || ! $this->quizRepository->unpublishQuiz( $quizId ) ) {
			throw new ValidationException( 'unpublish_failed', array( 'status' => 'unpublish_failed' ) );
		}
	}

	/**
	 * Set a published question back to draft.
	 */
	public function unpublishQuestion( int $questionId, int $userId ): void {
		$quizId = $this->questionQuizId( $questionId );
		$quiz   = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$status = $this->quizRepository->questionPostStatus( $questionId );
		if ( 'draft' === $status ) {
			return;
		}
		if ( 'publish' !== $status || ! $this->quizRepository->unpublishQuestion( $questionId ) ) {
			throw new ValidationException( 'unpublish_failed', array( 'status' => 'unpublish_failed' ) );
		}
	}

	/**
	 * Restore a trashed quiz as a draft. Lesson and course links are kept.
	 * Questions trashed by this quiz are restored to draft.
	 */
	public function restore( int $quizId, int $userId ): void {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		if ( 'trash' !== $this->quizRepository->quizPostStatus( $quizId ) ) {
			return;
		}
		if ( ! $this->quizRepository->restoreQuiz( $quizId ) ) {
			throw new ValidationException( 'restore_failed', array( 'status' => 'restore_failed' ) );
		}

		$this->quizRepository->clearTrashedBy( $quizId );
		$this->restoreChildrenTrashedBy( 'quiz:' . $quizId, $userId );
	}

	/**
	 * Restore a trashed question as a draft. The quiz link is kept.
	 */
	public function restoreQuestion( int $questionId, int $userId ): void {
		$quizId = $this->questionQuizId( $questionId );
		$quiz   = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		if ( 'trash' !== $this->quizRepository->questionPostStatus( $questionId ) ) {
			return;
		}
		if ( ! $this->quizRepository->restoreQuestion( $questionId ) ) {
			throw new ValidationException( 'restore_failed', array( 'status' => 'restore_failed' ) );
		}

		$this->quizRepository->clearTrashedBy( $questionId );
	}

	public function lessonHasAttempts( int $lessonId ): bool {
		$quizzes = $this->quizRepository->findAllByLessonId( $lessonId, false );
		if ( ! is_array( $quizzes ) ) {
			return false;
		}

		foreach ( $quizzes as $quiz ) {
			if ( $this->quizRepository->countAttemptsByQuizId( $quiz->id ) > 0 ) {
				return true;
			}
		}

		return false;
	}

	public function countAttempts( int $quizId ): int {
		return $this->quizRepository->countAttemptsByQuizId( $quizId );
	}

	public function reorderQuizzes( int $lessonId, ReorderQuizzesDto $dto, int $userId ): void {
		$lesson = $this->findLessonOrFail( $lessonId );
		$this->assertCanManageLessonContent( $userId, $lesson );

		if ( array() === $dto->quizIds ) {
			throw new ValidationException( 'Validation failed.', array( 'ids' => 'At least one quiz ID is required.' ) );
		}

		$quizzes = $this->quizRepository->findAllByLessonId( $lessonId );

		if ( count( $quizzes ) !== count( $dto->quizIds ) ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'ids' => 'Quiz IDs must include every quiz on this lesson.' )
			);
		}

		$existingIds = array_map(
			static fn( Quiz $quiz ): int => $quiz->id,
			$quizzes
		);

		foreach ( $dto->quizIds as $quizId ) {
			if ( ! in_array( $quizId, $existingIds, true ) ) {
				throw new ValidationException(
					'Validation failed.',
					array( 'ids' => 'One or more quiz IDs do not belong to this lesson.' )
				);
			}
		}

		if ( count( array_unique( $dto->quizIds ) ) !== count( $dto->quizIds ) ) {
			throw new ValidationException( 'Validation failed.', array( 'ids' => 'Quiz IDs must be unique.' ) );
		}

		$this->quizRepository->reorderQuizzes( $lessonId, $dto->quizIds );
	}

	public function reorderQuestions( int $quizId, ReorderQuestionsDto $dto, int $userId ): void {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		if ( array() === $dto->questionIds ) {
			throw new ValidationException( 'Validation failed.', array( 'ids' => 'At least one question ID is required.' ) );
		}

		$questions = $this->quizRepository->findQuestionsByQuizId( $quizId );

		if ( count( $questions ) !== count( $dto->questionIds ) ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'ids' => 'Question IDs must include every question on this quiz.' )
			);
		}

		$existingIds = array_map(
			static fn( QuizQuestion $question ): int => $question->id,
			$questions
		);

		foreach ( $dto->questionIds as $questionId ) {
			if ( ! in_array( $questionId, $existingIds, true ) ) {
				throw new ValidationException(
					'Validation failed.',
					array( 'ids' => 'One or more question IDs do not belong to this quiz.' )
				);
			}
		}

		if ( count( array_unique( $dto->questionIds ) ) !== count( $dto->questionIds ) ) {
			throw new ValidationException( 'Validation failed.', array( 'ids' => 'Question IDs must be unique.' ) );
		}

		$this->quizRepository->reorderQuestions( $quizId, $dto->questionIds );
	}

	/**
	 * Move a quiz onto an existing lesson (first attach or change).
	 * Removes only legacy disposable host lessons when leaving them empty.
	 */
	public function attachToLesson( int $quizId, int $targetLessonId, int $userId ): QuizDto {
		$quiz          = $this->findQuizOrFail( $quizId );
		$currentLesson = null;

		if ( $quiz->lessonId > 0 ) {
			$currentLesson = $this->findLessonOrFail( $quiz->lessonId );
			$this->assertCanManageLessonContent( $userId, $currentLesson );
		} else {
			$this->assertCanManageQuiz( $userId, $quiz );
		}

		if ( $quiz->lessonId === $targetLessonId ) {
			return $this->get( $quizId, $userId );
		}

		$target = $this->findLessonOrFail( $targetLessonId );
		$this->assertCanManageLessonContent( $userId, $target );

		$previousLessonId = $quiz->lessonId;
		$sortOrder        = $this->quizRepository->nextQuizSortOrderForLesson( $targetLessonId );

		$this->quizRepository->saveQuiz(
			new Quiz(
				$quiz->id,
				$targetLessonId,
				$target->courseId,
				$quiz->title,
				$quiz->passPercent,
				$sortOrder,
			)
		);

		if (
			$previousLessonId > 0
			&& $previousLessonId !== $targetLessonId
			&& null !== $currentLesson
			&& $this->isDisposableHostLesson( $currentLesson )
		) {
			$this->lessonRepository->delete( $previousLessonId );
		}

		$this->quizRepository->clearQuestionShell( $quizId );

		return $this->get( $quizId, $userId );
	}

	/**
	 * Detach quiz from its lesson — clears lesson/course so it lives in the Quizzes library.
	 * Cleans up legacy disposable host lessons when present.
	 */
	public function detachFromLesson( int $quizId, int $userId ): QuizDto {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		if ( $quiz->lessonId <= 0 && $quiz->courseId <= 0 ) {
			return $this->get( $quizId, $userId );
		}

		$previousLessonId = $quiz->lessonId;
		$wasDisposable    = false;
		if ( $previousLessonId > 0 ) {
			$previousLesson = $this->findLessonOrFail( $previousLessonId );
			$wasDisposable  = $this->isDisposableHostLesson( $previousLesson );
		}

		$this->quizRepository->saveQuiz(
			new Quiz(
				$quiz->id,
				0,
				0,
				$quiz->title,
				$quiz->passPercent,
				$quiz->sortOrder,
			)
		);

		if ( $wasDisposable ) {
			$this->lessonRepository->delete( $previousLessonId );
		}

		return $this->get( $quizId, $userId );
	}

	/**
	 * Move a question onto an existing quiz (first attach or change).
	 */
	public function attachQuestionToQuiz( int $questionId, int $targetQuizId, int $userId ): QuizDto {
		$question = $this->findQuestionOrFail( $questionId );
		$current  = $this->findQuizOrFail( $question->quizId );
		$this->assertCanManageQuiz( $userId, $current );

		if ( $question->quizId === $targetQuizId ) {
			return $this->get( $targetQuizId, $userId );
		}

		$target = $this->findQuizOrFail( $targetQuizId );
		$this->assertCanManageQuiz( $userId, $target );

		$previousQuizId   = $question->quizId;
		$previousLessonId = $current->lessonId;
		$sortOrder        = $this->quizRepository->nextQuestionSortOrder( $targetQuizId );

		$this->quizRepository->saveQuestion(
			new QuizQuestion(
				$question->id,
				$targetQuizId,
				$question->type,
				$question->prompt,
				$question->options,
				$question->correctAnswer,
				$sortOrder,
				$question->points,
				$question->gradingMode,
				$question->submitMethod,
				$question->optionMedia,
			)
		);

		$remaining           = $this->quizRepository->findQuestionsByQuizId( $previousQuizId );
		$isQuestionShell     = $this->quizRepository->isQuestionShell( $previousQuizId );
		$wasDisposableLesson = false;
		if ( $previousLessonId > 0 ) {
			$previousLesson      = $this->lessonRepository->findById( $previousLessonId );
			$wasDisposableLesson = null !== $previousLesson && $this->isDisposableHostLesson( $previousLesson );
		}

		if ( array() === $remaining && ( $isQuestionShell || $wasDisposableLesson ) ) {
			$this->quizRepository->deleteQuiz( $previousQuizId );
			if ( $previousLessonId > 0 && $wasDisposableLesson ) {
				$this->lessonRepository->delete( $previousLessonId );
			}
		}

		return $this->get( $targetQuizId, $userId );
	}

	/**
	 * Detach question from its quiz — places it on a library shell quiz (lessonId/courseId = 0).
	 *
	 * Real standalone Quizzes-library quizzes also use lessonId/courseId = 0. Only skip when
	 * the question is already on a question-shell host (already detached / library question).
	 */
	public function detachQuestionFromQuiz( int $questionId, int $userId ): QuizDto {
		$question = $this->findQuestionOrFail( $questionId );
		$current  = $this->findQuizOrFail( $question->quizId );
		$this->assertCanManageQuiz( $userId, $current );

		$isQuestionShell = $this->quizRepository->isQuestionShell( $current->id );

		// Already a library question (shell host) — nothing to detach.
		if ( $isQuestionShell && $current->lessonId <= 0 && $current->courseId <= 0 ) {
			return $this->get( $current->id, $userId );
		}

		$hostQuiz = $this->quizRepository->saveQuiz(
			new Quiz(
				0,
				0,
				0,
				__( 'New Quiz', 'mint-lms' ),
				80,
				0,
			)
		);

		$this->quizRepository->markQuestionShell( (int) $hostQuiz->id );

		$this->quizRepository->saveQuestion(
			new QuizQuestion(
				$question->id,
				$hostQuiz->id,
				$question->type,
				$question->prompt,
				$question->options,
				$question->correctAnswer,
				0,
				$question->points,
				$question->gradingMode,
				$question->submitMethod,
				$question->optionMedia,
			)
		);

		return $this->get( $hostQuiz->id, $userId );
	}

	public function delete( int $quizId, int $userId ): void {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$hostLessonId = $quiz->lessonId;
		$lesson       = $hostLessonId > 0 ? $this->findLessonOrFail( $hostLessonId ) : null;

		$this->quizRepository->deleteQuiz( $quizId );

		// Legacy unlinked quizzes may sit on disposable host lessons — remove the empty host.
		if ( null !== $lesson && $this->isDisposableHostLesson( $lesson ) ) {
			$remaining = $this->quizRepository->findAllByLessonId( $hostLessonId );
			if ( array() === $remaining ) {
				$this->lessonRepository->delete( $hostLessonId );
			}
		}
	}

	public function addQuestion( int $quizId, CreateQuestionDto $dto, int $userId ): QuizDto {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$this->createQuestion( $quizId, $dto, $userId );

		return $this->get( $quizId, $userId );
	}

	public function updateQuestion( int $quizId, int $questionId, UpdateQuestionDto $dto, int $userId ): QuizDto {
		$quiz     = $this->findQuizOrFail( $quizId );
		$question = $this->findQuestionOrFail( $questionId );

		if ( $question->quizId !== $quizId ) {
			throw new NotFoundException( 'Question not found.' );
		}

		$this->assertCanManageQuiz( $userId, $quiz );

		$type          = null !== $dto->type ? $dto->type : $question->type;
		$prompt        = null !== $dto->prompt
			? $this->normalizeStoredQuestionPrompt( $dto->prompt )
			: $this->normalizeStoredQuestionPrompt( $question->prompt );
		$options       = null !== $dto->options ? $dto->options : $question->options;
		$correctAnswer = null !== $dto->correctAnswer ? $dto->correctAnswer : $question->correctAnswer;
		$optionMedia   = null !== $dto->optionMedia ? $dto->optionMedia : $question->optionMedia;

		if ( QuizQuestion::TYPE_ESSAY === $type ) {
			$options       = array();
			$correctAnswer = '';
			$optionMedia   = array();
		} else {
			$options       = $this->sanitizeOptionTexts( $options );
			$correctAnswer = $this->sanitizeCorrectAnswer( $type, $correctAnswer );
			$optionMedia   = $this->normalizeOptionMedia( $options, $optionMedia, $userId );
			$filled        = $this->fillImageOnlyOptionLabels( $options, $optionMedia );
			$correctAnswer = $this->remapCorrectAnswerToLabels( $type, $correctAnswer, $options, $filled );
			$options       = $filled;
			$correctAnswer = QuestionAnswerCodec::normalizeForType( $type, $correctAnswer, $options );
		}

		$this->assertValidQuestion( $type, $prompt, $options, $correctAnswer, $optionMedia );

		$points = null !== $dto->points ? max( 0, $dto->points ) : $question->points;

		$updated = new QuizQuestion(
			$question->id,
			$quizId,
			$type,
			$prompt,
			$options,
			$correctAnswer,
			$question->sortOrder,
			$points,
			$question->gradingMode,
			$question->submitMethod,
			$optionMedia,
		);

		$this->quizRepository->saveQuestion( $updated );

		if ( null !== $dto->points ) {
			$this->quizRepository->updateQuestionPoints( $questionId, $points );
			if ( null !== $this->quizSettings ) {
				$this->quizSettings->saveQuestionPointsSetting( $questionId, $points );
			}
		}

		return $this->get( $quizId, $userId );
	}

	public function deleteQuestion( int $quizId, int $questionId, int $userId ): QuizDto {
		$quiz     = $this->findQuizOrFail( $quizId );
		$question = $this->findQuestionOrFail( $questionId );

		if ( $question->quizId !== $quizId ) {
			throw new NotFoundException( 'Question not found.' );
		}

		$this->assertCanManageQuiz( $userId, $quiz );

		$this->quizRepository->deleteQuestion( $questionId );

		return $this->get( $quizId, $userId );
	}

	/**
	 * Instructor / builder dry-run: grade only, never persist an attempt.
	 */
	public function previewGrade( int $quizId, SubmitQuizAttemptDto $dto, int $userId ): QuizGradeDto {
		if ( $userId <= 0 ) {
			throw new ForbiddenException( 'You must be logged in to preview this quiz.' );
		}

		$quiz      = $this->findQuizOrFail( $quizId );
		$questions = $this->quizRepository->findQuestionsByQuizId( $quizId );

		$this->assertCanManageQuiz( $userId, $quiz );

		if ( array() === $questions ) {
			throw new ValidationException( 'Validation failed.', array( 'quiz' => 'Quiz has no questions.' ) );
		}

		return $this->evaluateAttempt( $questions, $dto->answers, $quiz->passPercent, false, true );
	}

	/**
	 * @param array<string, mixed> $runtimeSettings Optional attempt runtime (e.g. timer attestation).
	 */
	public function submitAttempt( int $quizId, SubmitQuizAttemptDto $dto, int $userId, array $runtimeSettings = array(), bool $draftPreview = false ): QuizAttemptDto {
		if ( $userId <= 0 ) {
			throw new ForbiddenException( 'You must be logged in to submit a quiz.' );
		}

		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertDraftPreviewCannotWrite( $userId, $quiz, $draftPreview );
		$this->assertLearnerQuizPublished( $quizId );
		// Grade only published questions — same set the student player can see/answer.
		// Drafts must not pull the score down (unanswered) or appear empty in review.
		$questions = $this->quizRepository->findQuestionsByQuizId( $quizId, true );
		$lesson    = $this->findLessonOrFail( $quiz->lessonId );
		$enrolled  = $quiz->courseId > 0 && $this->progressRepository->isUserEnrolled( $userId, $quiz->courseId );

		if ( ! $enrolled && ! $lesson->isPreview ) {
			if ( $this->isCourseEditor( $userId, $quiz ) ) {
				throw new ForbiddenException( 'Student preview does not save quiz attempts.' );
			}
			throw new ForbiddenException( 'You must be enrolled to submit this quiz.' );
		}

		if ( null !== $this->lessonAccessService ) {
			$this->lessonAccessService->assertCanAccessLesson( $userId, $lesson->id );
		}

		$this->assertLearnerQuizWriteAllowed( $userId, $quiz, $lesson->id, $draftPreview );
		$this->assertQuizPrerequisiteMet( $userId, $quizId );
		$this->assertSubmittedQuestionsArePublished( $dto->answers );

		if ( array() === $questions ) {
			throw new ValidationException( 'Validation failed.', array( 'quiz' => 'Quiz has no questions.' ) );
		}

		$timeRanOut = false;
		$late       = false;
		$timed      = null !== $this->quizTimer && $this->quizTimer->limitSeconds( $runtimeSettings ) > 0;
		if ( null !== $this->quizTimer ) {
			$this->quizTimer->assertStarted( $userId, $quizId, $runtimeSettings );
			$late = $this->quizTimer->hasExpired( $userId, $quizId, $runtimeSettings );
			// Inside the limit plus grace, a client auto-submit is marked Time ran out.
			$timeRanOut = $late || ( $timed && $dto->timeExpired );
		}

		// Time expiry submits the answers already given, including unanswered questions.
		if ( ! $late && ! ( $timed && $dto->timeExpired ) && ! empty( $runtimeSettings['questionCompletion'] ) ) {
			$this->assertAnswersComplete( $questions, $dto->answers, $enrolled );
		}

		if ( ! empty( $runtimeSettings['restrictRetakes'] ) ) {
			$used = $this->countUserAttempts( $quizId, $userId );
			$max  = max( 1, (int) ( $runtimeSettings['retriesAllowed'] ?? 0 ) + 1 );
			if ( $used >= $max ) {
				throw new ForbiddenException( 'No quiz retries remain.' );
			}
		}

		$timeSpent = max( 0, min( 86400, $dto->timeSpentSeconds ) );
		if ( $timed && null !== $this->quizTimer ) {
			$timeSpent = $this->quizTimer->elapsedSeconds( $userId, $quizId, $runtimeSettings );
		}

		if ( $late ) {
			// Past the limit plus grace: record a failed attempt and do not grade the answers sent.
			$grade = new QuizGradeDto(
				0.0,
				false,
				false,
				0,
				0,
				array(),
				true,
				0.0,
				0.0,
				$timeSpent,
				false,
				true,
			);
		} else {
			// Never ship answer keys to students in the submit payload (UI may show right/wrong only).
			$grade = $this->evaluateAttempt( $questions, $dto->answers, $quiz->passPercent, true, false, $enrolled );
		}

		$attempt = $this->quizRepository->saveAttempt(
			new QuizAttempt(
				0,
				$userId,
				$quizId,
				$grade->scorePercent,
				$grade->passed,
				$late ? array() : $dto->answers,
				$this->clock->now(),
				$timeSpent,
			)
		);

		if ( $enrolled && ! $late ) {
			$this->persistEssaySubmissions( $attempt, $questions, $dto->answers, $grade );
		}

		if ( $quiz->courseId > 0 ) {
			$this->progressRepository->forgetCachedSummary( $userId, $quiz->courseId );
		}

		if ( null !== $this->quizTimer ) {
			$this->quizTimer->clear( $userId, $quizId );
		}

		if ( null !== $this->quizTimer ) {
			if ( $timeRanOut ) {
				$this->quizTimer->rememberTimeout( $userId, $quizId, $attempt->id, $late );
			} else {
				$this->quizTimer->forgetTimeout( $userId, $quizId );
			}
		}

		$grade = new QuizGradeDto(
			$grade->scorePercent,
			$grade->passed,
			$grade->pendingEssay,
			$grade->gradedCount,
			$grade->correctCount,
			$grade->questions,
			$grade->persisted,
			$grade->pointsEarned,
			$grade->pointsPossible,
			$attempt->timeSpentSeconds,
			$grade->essaysNeedRetake,
			$timeRanOut,
		);

		return QuizAttemptDto::fromAttempt( $attempt, null, $grade );
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array{startedAt:int, deadlineAt:int, remainingSeconds:int, limitSeconds:int}|null
	 */
	public function startTimedAttempt( int $quizId, int $userId, array $settings, bool $draftPreview = false ): ?array {
		if ( $userId <= 0 ) {
			throw new ForbiddenException( 'You must be logged in to start a quiz.' );
		}

		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertDraftPreviewCannotWrite( $userId, $quiz, $draftPreview );
		$this->assertLearnerQuizPublished( $quizId );
		$lesson   = $this->findLessonOrFail( $quiz->lessonId );
		$enrolled = $quiz->courseId > 0 && $this->progressRepository->isUserEnrolled( $userId, $quiz->courseId );

		if ( ! $enrolled && ! $lesson->isPreview ) {
			if ( $this->isCourseEditor( $userId, $quiz ) ) {
				throw new ForbiddenException( 'Student preview does not save quiz attempts.' );
			}
			throw new ForbiddenException( 'You must be enrolled to start this quiz.' );
		}

		if ( null !== $this->lessonAccessService ) {
			$this->lessonAccessService->assertCanAccessLesson( $userId, $lesson->id );
		}

		$this->assertLearnerQuizWriteAllowed( $userId, $quiz, $lesson->id, $draftPreview );
		$this->assertQuizPrerequisiteMet( $userId, $quizId );

		// Same retake budget as submitAttempt — exhausted learners must not start a timer.
		if ( ! empty( $settings['restrictRetakes'] ) ) {
			$used = $this->countUserAttempts( $quizId, $userId );
			$max  = max( 1, (int) ( $settings['retriesAllowed'] ?? 0 ) + 1 );
			if ( $used >= $max ) {
				throw new ForbiddenException( 'No quiz retries remain.' );
			}
		}

		if ( null === $this->quizTimer ) {
			return null;
		}

		return $this->quizTimer->start( $userId, $quizId, $settings );
	}

	/**
	 * @return list<QuizAttemptDto>
	 */
	public function getAttempts( int $quizId, int $userId ): array {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$attempts = $this->quizRepository->findAttemptsByQuizId( $quizId );
		$dtos     = array();

		foreach ( $attempts as $attempt ) {
			$name   = $this->userLookup->getDisplayName( $attempt->userId );
			$dtos[] = QuizAttemptDto::fromAttempt( $attempt, $name );
		}

		return $dtos;
	}

	/**
	 * Delete every learner's attempt rows for a quiz.
	 * Intentional quiz-wide wipe — confirm in the builder UI before calling.
	 */
	public function resetAttempts( int $quizId, int $userId ): void {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$this->quizRepository->deleteAttemptsByQuizId( $quizId );

		if ( null !== $this->essaySubmissionRepository ) {
			$this->essaySubmissionRepository->deleteByQuizId( $quizId );
		}
	}

	public function hasPassed( int $userId, int $quizId ): bool {
		if ( $userId <= 0 ) {
			return false;
		}

		return $this->quizRepository->hasPassed( $userId, $quizId );
	}

	public function getBestPassedScorePercent( int $userId, int $quizId ): ?float {
		if ( $userId <= 0 || $quizId <= 0 ) {
			return null;
		}

		$attempt = $this->quizRepository->findBestPassedAttempt( $userId, $quizId );

		return null === $attempt ? null : (float) $attempt->scorePercent;
	}

	public function getBestPassedGrade( int $userId, int $quizId ): ?QuizGradeDto {
		if ( $userId <= 0 || $quizId <= 0 ) {
			return null;
		}

		$attempt = $this->quizRepository->findBestPassedAttempt( $userId, $quizId );
		if ( null === $attempt ) {
			return null;
		}

		$quiz = $this->quizRepository->findById( $quizId );
		if ( null === $quiz ) {
			return null;
		}

		return $this->gradeStoredAttempt( $attempt, $quiz, $userId );
	}

	public function getLatestAttemptGrade( int $userId, int $quizId ): ?QuizGradeDto {
		if ( $userId <= 0 || $quizId <= 0 ) {
			return null;
		}

		$attempt = $this->quizRepository->findLatestAttempt( $userId, $quizId );
		if ( null === $attempt ) {
			return null;
		}

		$quiz = $this->quizRepository->findById( $quizId );
		if ( null === $quiz ) {
			return null;
		}

		return $this->gradeStoredAttempt( $attempt, $quiz, $userId );
	}

	/**
	 * Re-grade a stored attempt for the student result card.
	 */
	private function gradeStoredAttempt( QuizAttempt $attempt, Quiz $quiz, int $userId ): ?QuizGradeDto {
		$questions = $this->quizRepository->findQuestionsByQuizId( $quiz->id, true );
		if ( array() === $questions ) {
			return null;
		}

		if ( null !== $this->quizTimer && $this->quizTimer->attemptLate( $userId, $attempt->quizId, $attempt->id ) ) {
			return new QuizGradeDto(
				$attempt->scorePercent,
				$attempt->passed,
				false,
				0,
				0,
				array(),
				true,
				0.0,
				0.0,
				$attempt->timeSpentSeconds,
				false,
				true,
			);
		}

		$enrolled = $quiz->courseId > 0 && $this->progressRepository->isUserEnrolled( $userId, $quiz->courseId );
		// Preview attempts save no essay rows. After enrollment those essays
		// cannot be graded, so the stored result must ask for a retake.
		$essaysNeedRetake = $enrolled && $this->attemptHasEssayQuestionsWithoutSubmissions( $attempt, $questions );
		$grade            = $this->evaluateAttempt(
			$questions,
			$attempt->answers,
			$quiz->passPercent,
			true,
			false,
			$enrolled && ! $essaysNeedRetake
		);
		if ( ! $essaysNeedRetake ) {
			$grade = $this->applyEssayGradesToResult( $attempt, $questions, $grade, $quiz->passPercent );
		}

		return new QuizGradeDto(
			$grade->scorePercent,
			$grade->passed,
			$grade->pendingEssay,
			$grade->gradedCount,
			$grade->correctCount,
			$grade->questions,
			$grade->persisted,
			$grade->pointsEarned,
			$grade->pointsPossible,
			$attempt->timeSpentSeconds,
			$essaysNeedRetake,
			null !== $this->quizTimer && $this->quizTimer->attemptTimedOut( $userId, $attempt->quizId, $attempt->id ),
		);
	}

	/**
	 * @param list<QuizQuestion> $questions Published questions.
	 */
	private function attemptHasEssayQuestionsWithoutSubmissions( QuizAttempt $attempt, array $questions ): bool {
		if ( null === $this->essaySubmissionRepository || $attempt->id <= 0 ) {
			return false;
		}

		$hasEssay = false;
		foreach ( $questions as $question ) {
			if ( QuizQuestion::TYPE_ESSAY === $question->type ) {
				$hasEssay = true;
				break;
			}
		}

		if ( ! $hasEssay ) {
			return false;
		}

		return array() === $this->essaySubmissionRepository->findByAttemptId( $attempt->id );
	}

	/**
	 * Overlay instructor essay grades onto a re-graded stored attempt.
	 *
	 * @param list<QuizQuestion> $questions Published questions.
	 */
	private function applyEssayGradesToResult( QuizAttempt $attempt, array $questions, QuizGradeDto $grade, int $passPercent ): QuizGradeDto {
		if ( null === $this->essaySubmissionRepository || $attempt->id <= 0 ) {
			return $grade;
		}

		$essays = $this->essaySubmissionRepository->findByAttemptId( $attempt->id );
		if ( array() === $essays ) {
			return $grade;
		}

		$byQuestion = array();
		foreach ( $essays as $essay ) {
			$byQuestion[ $essay->questionId ] = $essay;
		}

		$items          = array();
		$pendingEssay   = false;
		$pointsPossible = 0.0;
		$pointsEarned   = 0.0;
		$byId           = array();
		foreach ( $grade->questions as $item ) {
			$byId[ (int) ( $item['id'] ?? 0 ) ] = $item;
		}

		foreach ( $questions as $question ) {
			$item   = $byId[ $question->id ] ?? null;
			$points = (float) $question->pointsPossible();

			if ( QuizQuestion::TYPE_ESSAY === $question->type ) {
				$essay = $byQuestion[ $question->id ] ?? null;
				$mode  = EssayGradingMode::normalize( $question->gradingMode );
				if ( null !== $essay && EssaySubmission::STATUS_GRADED === $essay->status ) {
					$earned                 = (float) $essay->pointsAwarded;
					$item                   = is_array( $item ) ? $item : array();
					$item['pending']        = false;
					$item['pointsEarned']   = $earned;
					$item['pointsPossible'] = $points;
					$item['correct']        = $points > 0.0 && $earned + 0.0001 >= $points;
					$pointsPossible        += $points;
					$pointsEarned          += $earned;
				} elseif ( null !== $essay || EssayGradingMode::requiresManualGrade( $mode ) ) {
					$item                   = is_array( $item ) ? $item : array();
					$item['pending']        = true;
					$item['pointsEarned']   = 0.0;
					$item['pointsPossible'] = $points;
					$pendingEssay           = true;
					$pointsPossible        += $points;
				} elseif ( is_array( $item ) ) {
					$pointsPossible += (float) ( $item['pointsPossible'] ?? $points );
					$pointsEarned   += (float) ( $item['pointsEarned'] ?? 0.0 );
				}
				if ( is_array( $item ) ) {
					$items[] = $item;
				}
				continue;
			}

			if ( ! is_array( $item ) ) {
				continue;
			}

			$pointsPossible += (float) ( $item['pointsPossible'] ?? $points );
			$pointsEarned   += (float) ( $item['pointsEarned'] ?? 0.0 );
			$items[]         = $item;
		}

		$score  = $pointsPossible > 0.0 ? round( ( $pointsEarned / $pointsPossible ) * 100, 2 ) : 0.0;
		$passed = ! $pendingEssay && $pointsPossible > 0.0 && ( $score + 0.0001 ) >= $passPercent;

		return new QuizGradeDto(
			$score,
			$passed,
			$pendingEssay,
			$grade->gradedCount,
			$grade->correctCount,
			$items,
			$grade->persisted,
			$pointsEarned,
			$pointsPossible,
			$grade->timeSpentSeconds,
		);
	}

	public function syncQuestionPoints( int $questionId, int $points ): void {
		$this->quizRepository->updateQuestionPoints( $questionId, max( 0, $points ) );
	}

	public function lessonRequiresQuizPass( int $lessonId ): bool {
		return $this->primaryPublishedQuizIdForLesson( $lessonId ) > 0;
	}

	public function primaryPublishedQuizIdForLesson( int $lessonId ): int {
		// Match the student player: only published quizzes with published questions.
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId, true ) as $quiz ) {
			$questions = $this->quizRepository->findQuestionsByQuizId( $quiz->id, true );
			if ( array() !== $questions ) {
				return (int) $quiz->id;
			}
		}

		return 0;
	}

	public function hasPassedLessonQuiz( int $userId, int $lessonId ): bool {
		// Same surface as the player UI: published quizzes + published questions only.
		// Draft questions must not block Mark complete when students cannot see/attempt them.
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId, true ) as $quiz ) {
			$questions = $this->quizRepository->findQuestionsByQuizId( $quiz->id, true );
			if ( array() === $questions ) {
				continue;
			}
			if ( ! $this->hasPassed( $userId, $quiz->id ) ) {
				return false;
			}
		}

		return true;
	}


	public function syncCourseIdForLesson( int $lessonId, int $courseId ): void {
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId ) as $quiz ) {
			$this->quizRepository->saveQuiz(
				new Quiz(
					$quiz->id,
					$quiz->lessonId,
					$courseId,
					$quiz->title,
					$quiz->passPercent,
					$quiz->sortOrder,
				)
			);
		}
	}

	public function onLessonDeleted( int $lessonId ): void {
		$this->quizRepository->deleteByLessonId( $lessonId );
	}

	public function onLessonTrashed( int $lessonId ): void {
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId ) as $quiz ) {
			$this->trashQuizCascade( $quiz->id, 'lesson:' . $lessonId );
		}
	}

	/**
	 * Live nested quizzes and questions that a lesson trash will move.
	 *
	 * @return list<array{type: string, id: int, previous_status: string}>
	 */
	public function liveChildrenForLesson( int $lessonId ): array {
		$children = array();
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId ) as $quiz ) {
			$children[] = array(
				'type'            => 'quiz',
				'id'              => $quiz->id,
				'previous_status' => $this->quizRepository->quizPostStatus( $quiz->id ),
			);
			foreach ( $this->quizRepository->findQuestionsByQuizId( $quiz->id ) as $question ) {
				$children[] = array(
					'type'            => 'question',
					'id'              => $question->id,
					'previous_status' => $this->quizRepository->questionPostStatus( $question->id ),
				);
			}
		}

		return $children;
	}

	/**
	 * Live questions that a quiz trash will move.
	 *
	 * @return list<array{type: string, id: int, previous_status: string}>
	 */
	public function liveChildrenForQuiz( int $quizId ): array {
		$children = array();
		foreach ( $this->quizRepository->findQuestionsByQuizId( $quizId ) as $question ) {
			$children[] = array(
				'type'            => 'question',
				'id'              => $question->id,
				'previous_status' => $this->quizRepository->questionPostStatus( $question->id ),
			);
		}

		return $children;
	}

	/**
	 * Move a quiz and its questions to WordPress trash (restorable).
	 */
	public function trash( int $quizId, int $userId ): void {
		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertCanManageQuiz( $userId, $quiz );

		$this->trashQuizCascade( $quizId, 'quiz:' . $quizId );
	}

	/**
	 * Move a single question to WordPress trash (restorable).
	 */
	public function trashQuestion( int $quizId, int $questionId, int $userId ): void {
		$quiz     = $this->findQuizOrFail( $quizId );
		$question = $this->findQuestionOrFail( $questionId );

		if ( $question->quizId !== $quizId ) {
			throw new NotFoundException( 'Question not found.' );
		}

		$this->assertCanManageQuiz( $userId, $quiz );
		$this->quizRepository->trashQuestion( $questionId );
	}

	private function trashQuizCascade( int $quizId, string $marker ): void {
		foreach ( $this->quizRepository->findQuestionsByQuizId( $quizId ) as $question ) {
			$this->quizRepository->markTrashedBy( $question->id, $marker );
			$this->quizRepository->trashQuestion( $question->id );
		}
		$this->quizRepository->markTrashedBy( $quizId, $marker );
		$this->quizRepository->trashQuiz( $quizId );
	}

	/**
	 * Restore quizzes and questions that this same parent trash moved. Already-trashed items stay in trash.
	 */
	public function restoreChildrenTrashedBy( string $marker, int $userId ): void {
		unset( $userId );
		foreach ( $this->quizRepository->findTrashedByMarker( $marker ) as $child ) {
			$id = (int) $child['id'];
			if ( 'quiz' === $child['type'] ) {
				$this->quizRepository->restoreQuiz( $id );
			} elseif ( 'question' === $child['type'] ) {
				$this->quizRepository->restoreQuestion( $id );
			}
			$this->quizRepository->clearTrashedBy( $id );
		}
	}

	/**
	 * @param list<QuizQuestion> $questions
	 * @param array<int, string> $answers
	 */
	public function gradeAttempt( array $questions, array $answers ): float {
		return $this->evaluateAttempt( $questions, $answers, 0, false )->scorePercent;
	}

	/**
	 * @param list<QuizQuestion>   $questions
	 * @param array<int, string>   $answers
	 * @param bool                 $revealCorrectAnswers When false, correctAnswer is omitted (student submit).
	 */
	public function evaluateAttempt(
		array $questions,
		array $answers,
		int $passPercent,
		bool $persisted,
		bool $revealCorrectAnswers = false,
		bool $scoreEssays = true,
	): QuizGradeDto {
		$items          = array();
		$correctCount   = 0;
		$gradedCount    = 0;
		$pendingEssay   = false;
		$pointsPossible = 0.0;
		$pointsEarned   = 0.0;

		foreach ( $questions as $question ) {
			$submitted = $answers[ $question->id ] ?? '';
			if ( is_array( $submitted ) ) {
				$submitted = QuestionAnswerCodec::encodeMulti( array_map( 'strval', $submitted ) );
			}
			$given  = (string) $submitted;
			$points = (float) $question->pointsPossible();

			if ( QuizQuestion::TYPE_ESSAY === $question->type && ! $scoreEssays ) {
				$items[] = array(
					'id'             => $question->id,
					'type'           => $question->type,
					'pending'        => false,
					'correct'        => null,
					'given'          => $given,
					'correctAnswer'  => null,
					'pointsPossible' => 0.0,
					'pointsEarned'   => 0.0,
					'gradingMode'    => EssayGradingMode::normalize( $question->gradingMode ),
				);
				continue;
			}

			$pointsPossible += $points;

			if ( QuizQuestion::TYPE_ESSAY === $question->type ) {
				$mode          = EssayGradingMode::normalize( $question->gradingMode );
				$awards        = EssayGradingMode::awardsPointsOnSubmit( $mode );
				$pending       = EssayGradingMode::requiresManualGrade( $mode );
				$earned        = $awards ? $points : 0.0;
				$pointsEarned += $earned;
				if ( $pending ) {
					$pendingEssay = true;
				}

				$items[] = array(
					'id'             => $question->id,
					'type'           => $question->type,
					'pending'        => $pending,
					'correct'        => EssayGradingMode::GRADED_FULL_POINTS === $mode ? true : null,
					'given'          => $given,
					'correctAnswer'  => null,
					'pointsPossible' => $points,
					'pointsEarned'   => $earned,
					'gradingMode'    => $mode,
				);
				continue;
			}

			++$gradedCount;
			$isCorrect     = $this->isAnswerCorrect( $question, $given );
			$earned        = $isCorrect ? $points : 0.0;
			$pointsEarned += $earned;
			if ( $isCorrect ) {
				++$correctCount;
			}

			$correctAnswer = $question->correctAnswer;
			$givenOut      = $given;
			if (
				QuizQuestion::TYPE_MCQ_MULTI === $question->type
				|| QuizQuestion::TYPE_TRUE_FALSE === $question->type
			) {
				$correctAnswer = QuestionAnswerCodec::decodeMulti( $question->correctAnswer );
				$givenOut      = QuestionAnswerCodec::decodeMulti( $given );
			}

			$items[] = array(
				'id'             => $question->id,
				'type'           => $question->type,
				'pending'        => false,
				'correct'        => $isCorrect,
				'given'          => $givenOut,
				'correctAnswer'  => $revealCorrectAnswers ? $correctAnswer : null,
				'pointsPossible' => $points,
				'pointsEarned'   => $earned,
			);
		}

		$score  = $pointsPossible > 0.0 ? round( ( $pointsEarned / $pointsPossible ) * 100, 2 ) : 0.0;
		$passed = $pointsPossible > 0.0 && ( $score + 0.0001 ) >= $passPercent;

		return new QuizGradeDto(
			$score,
			$passed,
			$pendingEssay,
			$gradedCount,
			$correctCount,
			$items,
			$persisted,
			$pointsEarned,
			$pointsPossible,
			0,
		);
	}

	public function countUserAttempts( int $quizId, int $userId ): int {
		return $this->quizRepository->countAttemptsByQuizAndUser( $quizId, $userId );
	}

	public function isAnswerCorrect( QuizQuestion $question, string $submitted ): bool {
		if ( QuizQuestion::TYPE_ESSAY === $question->type ) {
			return false;
		}

		if ( QuizQuestion::TYPE_TRUE_FALSE === $question->type ) {
			$raw = trim( $question->correctAnswer );
			if ( in_array( strtolower( $raw ), array( 'true', 'false' ), true ) && ! str_starts_with( $raw, '[' ) ) {
				return strtolower( trim( $submitted ) ) === strtolower( $raw );
			}

			if ( '' === trim( $submitted ) ) {
				return false;
			}

			$expected = QuestionAnswerCodec::decodeMulti( $question->correctAnswer );
			$actual   = QuestionAnswerCodec::decodeMulti( $submitted );

			return $expected === $actual;
		}

		if ( QuizQuestion::TYPE_MCQ_MULTI === $question->type ) {
			$expected = QuestionAnswerCodec::decodeMulti( $question->correctAnswer );
			$actual   = QuestionAnswerCodec::decodeMulti( $submitted );

			return $expected === $actual && array() !== $expected;
		}

		return trim( $submitted ) === trim( $question->correctAnswer );
	}

	private function createQuestion( int $quizId, CreateQuestionDto $dto, int $userId ): QuizQuestion {
		$prompt  = $this->normalizeStoredQuestionPrompt( $dto->prompt );
		$type    = $dto->type;
		$options = QuizQuestion::TYPE_ESSAY === $type ? array() : $this->sanitizeOptionTexts( $dto->options );
		$correct = $this->sanitizeCorrectAnswer( $type, $dto->correctAnswer );
		$media   = QuizQuestion::TYPE_ESSAY === $type
			? array()
			: $this->normalizeOptionMedia( $options, $dto->optionMedia ?? array(), $userId );
		if ( QuizQuestion::TYPE_ESSAY !== $type ) {
			$filled  = $this->fillImageOnlyOptionLabels( $options, $media );
			$correct = $this->remapCorrectAnswerToLabels( $type, $correct, $options, $filled );
			$options = $filled;
		}
		$correct = QuestionAnswerCodec::normalizeForType( $type, $correct, $options );

		$this->assertValidQuestion( $type, $prompt, $options, $correct, $media );

		return $this->quizRepository->saveQuestion(
			new QuizQuestion(
				0,
				$quizId,
				$type,
				$prompt,
				$options,
				$correct,
				$this->quizRepository->nextQuestionSortOrder( $quizId ),
				1,
				EssayGradingMode::NOT_GRADED_NO_POINTS,
				'Text Box',
				$media,
			)
		);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function createQuestionFromArray( int $quizId, array $data, int $sortOrder, int $userId ): void {
		$type          = (string) ( $data['type'] ?? QuizQuestion::TYPE_MCQ );
		$prompt        = $this->normalizeStoredQuestionPrompt( (string) ( $data['prompt'] ?? '' ) );
		$options       = isset( $data['options'] ) && is_array( $data['options'] )
			? $this->sanitizeOptionTexts( array_values( array_map( 'strval', $data['options'] ) ) )
			: array();
		$correctAnswer = $this->sanitizeCorrectAnswer( $type, $data['correct_answer'] ?? $data['correctAnswer'] ?? '' );
		$rawMedia      = isset( $data['option_media'] ) && is_array( $data['option_media'] )
			? $data['option_media']
			: ( isset( $data['optionMedia'] ) && is_array( $data['optionMedia'] ) ? $data['optionMedia'] : array() );

		if ( QuizQuestion::TYPE_ESSAY === $type ) {
			$options  = array();
			$rawMedia = array();
		}

		$optionMedia = $this->normalizeOptionMedia( $options, $rawMedia, $userId );
		if ( QuizQuestion::TYPE_ESSAY !== $type ) {
			$filled        = $this->fillImageOnlyOptionLabels( $options, $optionMedia );
			$correctAnswer = $this->remapCorrectAnswerToLabels( $type, $correctAnswer, $options, $filled );
			$options       = $filled;
			$correctAnswer = QuestionAnswerCodec::normalizeForType( $type, $correctAnswer, $options );
		}

		$this->assertValidQuestion( $type, $prompt, $options, $correctAnswer, $optionMedia );

		$this->quizRepository->saveQuestion(
			new QuizQuestion(
				0,
				$quizId,
				$type,
				$prompt,
				$options,
				$correctAnswer,
				$sortOrder,
				1,
				EssayGradingMode::NOT_GRADED_NO_POINTS,
				'Text Box',
				$optionMedia,
			)
		);
	}

	/**
	 * Never persist the admin placeholder as student-facing post_content.
	 */
	private function normalizeStoredQuestionPrompt( string $prompt ): string {
		$trimmed = trim( $prompt );
		if ( '' === $trimmed || 'New Question' === $trimmed ) {
			return '';
		}

		return $trimmed;
	}

	/**
	 * @param string       $prompt  Student-facing body; empty allowed until the author writes it.
	 * @param list<string> $options Answer options.
	 */
	/**
	 * @param list<string>        $options     Option labels.
	 * @param list<int|null>|null $optionMedia Attachment IDs aligned with options.
	 */
	private function assertValidQuestion( string $type, string $prompt, array $options, string $correctAnswer, ?array $optionMedia = null ): void {
		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Empty prompt allowed (title/body split).
		unset( $prompt, $optionMedia );

		if ( ! in_array( $type, QuizQuestion::types(), true ) ) {
			throw new ValidationException( 'Validation failed.', array( 'type' => 'Invalid question type.' ) );
		}

		if ( QuizQuestion::TYPE_ESSAY === $type ) {
			return;
		}

		$optionCount = count( $options );
		$minOptions  = QuizQuestion::TYPE_TRUE_FALSE === $type ? 1 : 2;

		if ( $optionCount < $minOptions || $optionCount > 6 ) {
			throw new ValidationException(
				'Validation failed.',
				array(
					'options' => QuizQuestion::TYPE_TRUE_FALSE === $type
						? 'This question must have between 1 and 6 options.'
						: 'This question must have between 2 and 6 options.',
				)
			);
		}

		foreach ( $options as $index => $option ) {
			if ( '' === trim( $option ) ) {
				throw new ValidationException(
					'Validation failed.',
					array(
						'options' => sprintf(
							'Option %d needs answer text or an image.',
							(int) $index + 1
						),
					)
				);
			}
		}

		if ( QuizQuestion::TYPE_MCQ_MULTI === $type || QuizQuestion::TYPE_TRUE_FALSE === $type ) {
			$legacyTrueFalse = strtolower( trim( $correctAnswer ) );
			if (
				QuizQuestion::TYPE_TRUE_FALSE === $type
				&& ( 'true' === $legacyTrueFalse || 'false' === $legacyTrueFalse )
				&& ! str_starts_with( trim( $correctAnswer ), '[' )
			) {
				return;
			}

			$answers = QuestionAnswerCodec::decodeMulti( $correctAnswer );

			if ( QuizQuestion::TYPE_MCQ_MULTI === $type && count( $answers ) < 1 ) {
				throw new ValidationException(
					'Validation failed.',
					array( 'correct_answer' => 'Select at least one correct answer.' )
				);
			}

			foreach ( $answers as $answer ) {
				if ( ! in_array( $answer, $options, true ) ) {
					throw new ValidationException(
						'Validation failed.',
						array( 'correct_answer' => 'Each correct answer must match one of the options.' )
					);
				}
			}

			return;
		}

		if ( ! in_array( $correctAnswer, $options, true ) ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'correct_answer' => 'Correct answer must match one of the options.' )
			);
		}
	}

	/**
	 * @param list<string> $options Raw option or statement text.
	 * @return list<string>
	 */
	private function sanitizeOptionTexts( array $options ): array {
		$clean = array();
		foreach ( $options as $option ) {
			$clean[] = $this->optionTextSanitizer->sanitize( (string) $option );
		}

		return $clean;
	}

	/**
	 * @param mixed $correctAnswer Raw correct answer.
	 */
	private function sanitizeCorrectAnswer( string $type, mixed $correctAnswer ): mixed {
		if ( QuizQuestion::TYPE_ESSAY === $type ) {
			return '';
		}

		if ( is_array( $correctAnswer ) ) {
			$clean = array();
			foreach ( $correctAnswer as $answer ) {
				$clean[] = $this->optionTextSanitizer->sanitize( (string) $answer );
			}

			return $clean;
		}

		if ( ! is_string( $correctAnswer ) ) {
			return $correctAnswer;
		}

		$trimmed = trim( $correctAnswer );
		if ( str_starts_with( $trimmed, '[' ) ) {
			$clean = array();
			foreach ( QuestionAnswerCodec::decodeMulti( $trimmed ) as $answer ) {
				$clean[] = $this->optionTextSanitizer->sanitize( $answer );
			}

			return QuestionAnswerCodec::encodeMulti( $clean );
		}

		return $this->optionTextSanitizer->sanitize( $correctAnswer );
	}

	/**
	 * @param list<string>     $options Answer options.
	 * @param list<mixed>|null $media   Attachment IDs aligned with options.
	 * @return list<int|null>
	 */
	private function normalizeOptionMedia( array $options, ?array $media, int $userId ): array {
		$aligned  = array();
		$checkIds = array();

		foreach ( $options as $index => $option ) {
			$raw = is_array( $media ) && array_key_exists( $index, $media ) ? $media[ $index ] : null;
			$id  = is_numeric( $raw ) ? (int) $raw : 0;
			if ( $id <= 0 ) {
				$aligned[] = null;
				continue;
			}

			$aligned[]  = $id;
			$checkIds[] = $id;
			unset( $option );
		}

		if ( array() === $checkIds || null === $this->imageAttachments ) {
			return $aligned;
		}

		$usable = $this->imageAttachments->usableImageIds( array_values( array_unique( $checkIds ) ), $userId );

		foreach ( $aligned as $index => $id ) {
			if ( null === $id || isset( $usable[ $id ] ) ) {
				continue;
			}

			$label = trim( (string) ( $options[ $index ] ?? '' ) );
			throw new ValidationException(
				'Validation failed.',
				array(
					'option_media' => sprintf(
						'Option %1$d (%2$s) cannot use that image.',
						(int) $index + 1,
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Application layer cannot call WordPress escaping; this message is not HTML output.
						$label
					),
				)
			);
		}

		return $aligned;
	}

	/**
	 * Empty option text with an image gets a stored label for grading and screen readers.
	 *
	 * @param list<string>   $options Option text.
	 * @param list<int|null> $media   Attachment IDs aligned with options.
	 * @return list<string>
	 */
	private function fillImageOnlyOptionLabels( array $options, array $media ): array {
		$ids = array();
		foreach ( $options as $index => $option ) {
			if ( '' !== trim( (string) $option ) ) {
				continue;
			}
			$id = isset( $media[ $index ] ) ? (int) $media[ $index ] : 0;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		$sources = array();
		if ( array() !== $ids && null !== $this->imageAttachments ) {
			$sources = $this->imageAttachments->imageLabels( array_values( array_unique( $ids ) ) );
		}

		$filled = array();
		$used   = array();
		foreach ( $options as $index => $option ) {
			$text = trim( (string) $option );
			if ( '' !== $text ) {
				$filled[] = $text;
				$used[]   = $text;
				continue;
			}

			$id = isset( $media[ $index ] ) ? (int) $media[ $index ] : 0;
			if ( $id <= 0 ) {
				$filled[] = '';
				continue;
			}

			$alt   = isset( $sources[ $id ]['alt'] ) ? trim( (string) $sources[ $id ]['alt'] ) : '';
			$title = isset( $sources[ $id ]['title'] ) ? trim( (string) $sources[ $id ]['title'] ) : '';
			$base  = '' !== $alt ? $alt : ( '' !== $title ? $title : sprintf(
				/* translators: %d: answer option number */
				__( 'Image %d', 'mint-lms' ),
				(int) $index + 1
			) );
			$base = $this->optionTextSanitizer->sanitize( $base );
			if ( '' === $base ) {
				$base = sprintf(
					/* translators: %d: answer option number */
					__( 'Image %d', 'mint-lms' ),
					(int) $index + 1
				);
			}

			$label  = $base;
			$suffix = 2;
			while ( in_array( $label, $used, true ) ) {
				$label = $base . ' ' . $suffix;
				++$suffix;
			}

			$filled[] = $label;
			$used[]   = $label;
		}

		return $filled;
	}

	/**
	 * Point correct answers at generated image-only labels.
	 *
	 * @param mixed        $correctAnswer Submitted correct answer.
	 * @param list<string> $before        Options before labels were filled.
	 * @param list<string> $after         Options after labels were filled.
	 */
	private function remapCorrectAnswerToLabels( string $type, mixed $correctAnswer, array $before, array $after ): mixed {
		if (
			QuizQuestion::TYPE_TRUE_FALSE === $type
			&& is_string( $correctAnswer )
			&& in_array( strtolower( trim( $correctAnswer ) ), array( 'true', 'false' ), true )
			&& ! str_starts_with( trim( $correctAnswer ), '[' )
		) {
			return $correctAnswer;
		}

		$map = array();
		foreach ( $before as $index => $option ) {
			$from = trim( (string) $option );
			$to   = isset( $after[ $index ] ) ? (string) $after[ $index ] : $from;
			if ( '' === $from && '' !== $to ) {
				$map[ $to ] = $to;
			}
			if ( '' !== $from ) {
				$map[ $from ] = $to;
			}
		}

		if ( QuizQuestion::TYPE_MCQ_MULTI === $type || QuizQuestion::TYPE_TRUE_FALSE === $type ) {
			$answers = is_array( $correctAnswer )
				? array_map( 'strval', $correctAnswer )
				: QuestionAnswerCodec::decodeMulti( is_string( $correctAnswer ) ? $correctAnswer : '' );
			$mapped  = array();
			foreach ( $answers as $answer ) {
				$mapped[] = $map[ $answer ] ?? $answer;
			}

			return $mapped;
		}

		if ( ! is_string( $correctAnswer ) ) {
			return $correctAnswer;
		}

		return $map[ $correctAnswer ] ?? $correctAnswer;
	}

	private function normalizePassPercent( int $passPercent ): int {
		return max( 0, min( 100, $passPercent ) );
	}

	/**
	 * Legacy disposable host lessons only — new authoring uses lessonId = 0.
	 */
	private function isDisposableHostLesson( \MintLMS\Domain\Lesson\Lesson $lesson ): bool {
		return $this->lessonRepository->isDisposableHost( (int) $lesson->id );
	}

	private function findQuizOrFail( int $id ): Quiz {
		$quiz = $this->quizRepository->findById( $id );

		if ( null === $quiz ) {
			throw new NotFoundException( 'Quiz not found.' );
		}

		return $quiz;
	}

	/**
	 * Learners may only write attempts against a published quiz.
	 */
	private function assertLearnerQuizPublished( int $quizId ): void {
		if ( ! $this->quizRepository->isQuizPublished( $quizId ) ) {
			throw new NotFoundException( 'Quiz not found.' );
		}
	}

	/**
	 * Learners may only upload against a published question.
	 */
	private function assertLearnerQuestionPublished( int $questionId ): void {
		if ( ! $this->quizRepository->isQuestionPublished( $questionId ) ) {
			throw new NotFoundException( 'Question not found.' );
		}
	}

	/**
	 * Draft preview never saves, including when the quiz itself is still a draft.
	 */
	private function assertDraftPreviewCannotWrite( int $userId, Quiz $quiz, bool $draftPreview ): void {
		if ( $draftPreview && $this->isCourseEditor( $userId, $quiz ) ) {
			throw new ForbiddenException( 'Draft preview does not save quiz attempts.' );
		}
	}

	private function findQuestionOrFail( int $id ): QuizQuestion {
		$question = $this->quizRepository->findQuestionById( $id );

		if ( null === $question ) {
			throw new NotFoundException( 'Question not found.' );
		}

		return $question;
	}

	private function findLessonOrFail( int $id ): \MintLMS\Domain\Lesson\Lesson {
		$lesson = $this->lessonRepository->findById( $id );

		if ( null === $lesson ) {
			throw new NotFoundException( 'Lesson not found.' );
		}

		return $lesson;
	}

	private function assertCanManageQuiz( int $userId, Quiz $quiz ): void {
		if ( $quiz->lessonId > 0 ) {
			$lesson = $this->findLessonOrFail( $quiz->lessonId );
			$this->assertCanManageLessonContent( $userId, $lesson );

			return;
		}

		if ( $quiz->courseId > 0 ) {
			$course = $this->findCourseOrFail( $quiz->courseId );
			if ( ! $this->authorization->canEditCourse( $userId, $course->authorId ) ) {
				throw new ForbiddenException();
			}

			return;
		}

		if ( ! $this->authorization->canCreateCourse( $userId ) ) {
			throw new ForbiddenException();
		}

		if ( $this->authorization->canViewAllContent( $userId ) ) {
			return;
		}

		if ( ! $this->authorization->ownsPost( $userId, $quiz->id ) ) {
			throw new ForbiddenException();
		}
	}

	private function assertCanManageLessonContent( int $userId, \MintLMS\Domain\Lesson\Lesson $lesson ): void {
		if ( $lesson->courseId > 0 ) {
			$course = $this->findCourseOrFail( $lesson->courseId );
			if ( ! $this->authorization->canEditCourse( $userId, $course->authorId ) ) {
				throw new ForbiddenException();
			}

			return;
		}

		if ( ! $this->authorization->canCreateCourse( $userId ) ) {
			throw new ForbiddenException();
		}

		// Standalone / library lessons: instructors may only manage their own posts.
		if ( $this->authorization->canViewAllContent( $userId ) ) {
			return;
		}

		if ( ! $this->authorization->ownsPost( $userId, $lesson->id ) ) {
			throw new ForbiddenException();
		}
	}

	private function findCourseOrFail( int $id ): \MintLMS\Domain\Course\Course {
		$course = $this->courseRepository->findById( $id );

		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		return $course;
	}

	private function assertStudentQuizAccess( int $userId, int $courseId, bool $isPreview, int $lessonId ): void {
		if ( $userId <= 0 ) {
			throw new ForbiddenException( 'You must be logged in to access this quiz.' );
		}

		$course = $this->courseRepository->findById( $courseId );
		$staff  = null !== $course && $this->canEditorReviewCourse( $userId, $course->authorId );

		if ( ! $isPreview && ! $this->progressRepository->isUserEnrolled( $userId, $courseId ) && ! $staff ) {
			throw new ForbiddenException( 'You must be enrolled to access this quiz.' );
		}

		if ( null !== $this->lessonAccessService ) {
			$this->lessonAccessService->assertCanAccessLesson( $userId, $lessonId );
		}
	}

	private function canEditorReviewCourse( int $userId, int $authorId ): bool {
		return $userId > 0 && $this->authorization->canEditCourse( $userId, $authorId );
	}

	private function isCourseEditor( int $userId, Quiz $quiz ): bool {
		if ( $quiz->courseId <= 0 ) {
			return $this->authorization->canCreateCourse( $userId );
		}

		$course = $this->courseRepository->findById( $quiz->courseId );
		if ( null === $course ) {
			return false;
		}

		return $this->canEditorReviewCourse( $userId, $course->authorId );
	}

	/**
	 * @param list<QuizQuestion> $questions
	 * @param array<int, string> $answers
	 */
	private function assertAnswersComplete( array $questions, array $answers, bool $enrolled ): void {
		foreach ( $questions as $question ) {
			$submitted = $answers[ $question->id ] ?? '';
			if ( is_array( $submitted ) ) {
				if ( array() === $submitted ) {
					throw new ValidationException( 'Validation failed.', array( 'answers' => 'Answer every question before submitting.' ) );
				}
				continue;
			}
			$raw = (string) $submitted;
			if ( QuizQuestion::TYPE_ESSAY === $question->type ) {
				// Preview quizzes do not collect essay answers until the learner enrolls.
				if ( $enrolled && ! EssayAnswerCodec::hasContent( $raw ) ) {
					throw new ValidationException( 'Validation failed.', array( 'answers' => 'Answer every question before submitting.' ) );
				}
				continue;
			}
			if ( '' === trim( $raw ) ) {
				throw new ValidationException( 'Validation failed.', array( 'answers' => 'Answer every question before submitting.' ) );
			}
		}
	}

	/**
	 * @param list<QuizQuestion> $questions
	 * @param array<int, string> $answers
	 */
	private function persistEssaySubmissions( QuizAttempt $attempt, array $questions, array $answers, QuizGradeDto $grade ): void {
		if ( null === $this->essaySubmissionRepository || $attempt->id <= 0 ) {
			return;
		}

		$now = $this->clock->now();
		foreach ( $grade->questions as $item ) {
			if ( ( $item['type'] ?? '' ) !== QuizQuestion::TYPE_ESSAY ) {
				continue;
			}

			$questionId = (int) ( $item['id'] ?? 0 );
			$decoded    = EssayAnswerCodec::decode( (string) ( $answers[ $questionId ] ?? '' ) );
			$pending    = ! empty( $item['pending'] );
			$earned     = (float) ( $item['pointsEarned'] ?? 0 );
			$possible   = (int) ( $item['pointsPossible'] ?? 1 );

			$this->essaySubmissionRepository->save(
				new EssaySubmission(
					0,
					$attempt->id,
					$questionId,
					$attempt->userId,
					$attempt->quizId,
					$pending ? EssaySubmission::STATUS_PENDING : EssaySubmission::STATUS_GRADED,
					max( 0, $possible ),
					$earned,
					$decoded['text'],
					$decoded['attachmentId'] > 0 ? $decoded['attachmentId'] : null,
					null,
					$pending ? null : $now,
					$now,
				)
			);
		}
	}

	/**
	 * Authorize essay file upload; controller persists the media attachment.
	 */
	public function assertCanUploadEssay( int $quizId, int $questionId, int $userId, bool $draftPreview = false ): void {
		if ( $userId <= 0 ) {
			throw new ForbiddenException( 'You must be logged in to upload.' );
		}

		$quiz = $this->findQuizOrFail( $quizId );
		$this->assertLearnerQuizPublished( $quizId );
		$question = $this->findQuestionOrFail( $questionId );
		if ( $question->quizId !== $quizId || QuizQuestion::TYPE_ESSAY !== $question->type ) {
			throw new NotFoundException( 'Question not found.' );
		}
		$this->assertLearnerQuestionPublished( $questionId );
		if ( 'Upload' !== $question->submitMethod ) {
			throw new ValidationException( 'Validation failed.', array( 'upload' => 'This essay does not accept file uploads.' ) );
		}

		$lesson   = $this->findLessonOrFail( $quiz->lessonId );
		$enrolled = $quiz->courseId > 0 && $this->progressRepository->isUserEnrolled( $userId, $quiz->courseId );
		if ( ! $enrolled ) {
			if ( $this->isCourseEditor( $userId, $quiz ) ) {
				throw new ForbiddenException( 'Student preview does not save quiz attempts.' );
			}
			throw new ForbiddenException( __( 'Enroll in this course to upload your essay.', 'mint-lms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST returns this as a plain-text error message.
		}
		if ( null !== $this->lessonAccessService ) {
			$this->lessonAccessService->assertCanAccessLesson( $userId, $lesson->id );
		}

		$this->assertLearnerQuizWriteAllowed( $userId, $quiz, $lesson->id, $draftPreview, $questionId );
	}

	/**
	 * A missing prerequisite quiz does not lock the learner out.
	 */
	private function assertQuizPrerequisiteMet( int $userId, int $quizId ): void {
		if ( null === $this->quizSettings ) {
			return;
		}

		$settings = $this->quizSettings->readQuizSettings( $quizId );
		$prereqId = (int) ( $settings['prerequisiteQuizId'] ?? 0 );
		if ( $prereqId <= 0 ) {
			return;
		}

		if ( null === $this->quizRepository->findById( $prereqId ) ) {
			return;
		}

		if ( ! $this->hasPassed( $userId, $prereqId ) ) {
			throw new ForbiddenException( 'Pass the prerequisite quiz first.' );
		}
	}

	/**
	 * Learner quiz writes require a published lesson, quiz, and question.
	 * Draft preview is ignored unless the user can edit the course.
	 */
	private function assertLearnerQuizWriteAllowed( int $userId, Quiz $quiz, int $lessonId, bool $draftPreview, int $questionId = 0 ): void {
		if ( 'published' !== $this->lessonRepository->publicationState( $lessonId )
			|| 'published' !== $this->quizRepository->quizPublicationState( $quiz->id ) ) {
			throw new ForbiddenException( 'Draft quizzes cannot save attempts.' );
		}

		if ( $questionId > 0 && 'published' !== $this->quizRepository->questionPublicationState( $questionId ) ) {
			throw new ForbiddenException( 'Draft questions cannot save attempts.' );
		}

		if ( $draftPreview && $this->isCourseEditor( $userId, $quiz ) ) {
			throw new ForbiddenException( 'Draft preview does not save quiz attempts.' );
		}
	}

	/**
	 * @param array<int, string> $answers Question id => answer.
	 */
	private function assertSubmittedQuestionsArePublished( array $answers ): void {
		foreach ( array_keys( $answers ) as $questionId ) {
			$questionId = (int) $questionId;
			if ( $questionId > 0 && 'published' !== $this->quizRepository->questionPublicationState( $questionId ) ) {
				throw new ForbiddenException( 'Draft questions cannot save attempts.' );
			}
		}
	}

	/**
	 * @return array{answer: string, attachmentId: int}
	 */
	public function encodeEssayUploadAnswer( int $attachmentId ): array {
		$attachmentId = max( 0, $attachmentId );

		return array(
			'answer'       => EssayAnswerCodec::encode( '', $attachmentId ),
			'attachmentId' => $attachmentId,
		);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listEssaySubmissions( int $userId, ?string $status = null, ?int $quizId = null ): array {
		if ( null === $this->essaySubmissionRepository ) {
			return array();
		}

		$authorId = $this->authorization->canViewAllContent( $userId ) ? null : $userId;
		$rows     = $this->essaySubmissionRepository->listForGrading( $status, $quizId, $authorId );

		$latestAttempt = array();
		$out           = array();
		foreach ( $rows as $row ) {
			$key = $row->userId . ':' . $row->quizId;
			if ( ! array_key_exists( $key, $latestAttempt ) ) {
				$latest                = $this->quizRepository->findLatestAttempt( $row->userId, $row->quizId );
				$latestAttempt[ $key ] = null !== $latest ? $latest->id : $row->attemptId;
			}

			$item                   = $this->serializeEssaySubmission( $row );
			$item['earlierAttempt'] = $row->attemptId !== (int) $latestAttempt[ $key ];
			$out[]                  = $item;
		}

		usort(
			$out,
			static function ( array $left, array $right ): int {
				$quiz = ( (int) $left['quizId'] ) <=> ( (int) $right['quizId'] );
				if ( 0 !== $quiz ) {
					return $quiz;
				}
				$user = ( (int) $left['userId'] ) <=> ( (int) $right['userId'] );
				if ( 0 !== $user ) {
					return $user;
				}
				$attempt = ( (int) $right['attemptId'] ) <=> ( (int) $left['attemptId'] );
				if ( 0 !== $attempt ) {
					return $attempt;
				}

				return ( (int) $right['id'] ) <=> ( (int) $left['id'] );
			}
		);

		return $out;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function gradeEssaySubmission( int $submissionId, float $pointsAwarded, int $graderId ): array {
		if ( null === $this->essaySubmissionRepository ) {
			throw new NotFoundException( 'Essay submission not found.' );
		}

		$submission = $this->essaySubmissionRepository->findById( $submissionId );
		if ( null === $submission ) {
			throw new NotFoundException( 'Essay submission not found.' );
		}

		$quiz = $this->findQuizOrFail( $submission->quizId );
		$this->assertCanManageQuiz( $graderId, $quiz );

		$maxPoints = (float) $submission->pointsPossible;
		if ( $pointsAwarded < 0.0 || $pointsAwarded > $maxPoints ) {
			$message = sprintf(
				/* translators: %s: maximum points for this question */
				__( 'Enter a score from 0 to %s.', 'mint-lms' ),
				(string) $submission->pointsPossible
			);
			throw new ValidationException( $message, array( 'points' => $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST returns this as a plain-text error message.
		}

		$updated = $this->essaySubmissionRepository->updateGrade(
			$submissionId,
			EssaySubmission::STATUS_GRADED,
			$pointsAwarded,
			$graderId,
			$this->clock->now()
		);

		$this->recalculateAttemptAfterEssayGrade( $updated->attemptId, $quiz->passPercent );

		return $this->serializeEssaySubmission( $updated );
	}

	private function recalculateAttemptAfterEssayGrade( int $attemptId, int $passPercent ): void {
		if ( null === $this->essaySubmissionRepository || $attemptId <= 0 ) {
			return;
		}

		$attempt = $this->quizRepository->findAttemptById( $attemptId );
		if ( null === $attempt ) {
			return;
		}

		$questions = $this->quizRepository->findQuestionsByQuizId( $attempt->quizId );
		$essays    = $this->essaySubmissionRepository->findByAttemptId( $attemptId );
		$byQ       = array();
		foreach ( $essays as $essay ) {
			$byQ[ $essay->questionId ] = $essay;
		}

		$pointsPossible = 0.0;
		$pointsEarned   = 0.0;

		foreach ( $questions as $question ) {
			$points          = (float) $question->pointsPossible();
			$pointsPossible += $points;

			if ( QuizQuestion::TYPE_ESSAY === $question->type ) {
				$essay = $byQ[ $question->id ] ?? null;
				if ( null !== $essay && EssaySubmission::STATUS_GRADED === $essay->status ) {
					$pointsEarned += (float) $essay->pointsAwarded;
				} elseif ( null !== $essay ) {
					$pointsEarned += (float) $essay->pointsAwarded;
				} elseif ( EssayGradingMode::awardsPointsOnSubmit( $question->gradingMode ) ) {
					$pointsEarned += $points;
				}
				continue;
			}

			$given = (string) ( $attempt->answers[ $question->id ] ?? '' );
			if ( $this->isAnswerCorrect( $question, $given ) ) {
				$pointsEarned += $points;
			}
		}

		$score  = $pointsPossible > 0.0 ? round( ( $pointsEarned / $pointsPossible ) * 100, 2 ) : 0.0;
		$passed = $pointsPossible > 0.0 && ( $score + 0.0001 ) >= $passPercent;
		$this->quizRepository->updateAttemptScore( $attemptId, $score, $passed );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function serializeEssaySubmission( EssaySubmission $submission ): array {
		$question = $this->quizRepository->findQuestionById( $submission->questionId );
		$quiz     = $this->quizRepository->findById( $submission->quizId );
		$userName = $this->userLookup->getDisplayName( $submission->userId );

		return array(
			'id'             => $submission->id,
			'attemptId'      => $submission->attemptId,
			'questionId'     => $submission->questionId,
			'userId'         => $submission->userId,
			'userName'       => $userName,
			'quizId'         => $submission->quizId,
			'quizTitle'      => null !== $quiz ? $quiz->title : '',
			'questionPrompt' => null !== $question ? self::plainTextPrompt( $question->prompt ) : '',
			'status'         => $submission->status,
			'pointsPossible' => $submission->pointsPossible,
			'pointsAwarded'  => $submission->pointsAwarded,
			'answerText'     => $submission->answerText,
			'attachmentId'   => $submission->attachmentId,
			'attachmentUrl'  => null,
			'gradedBy'       => $submission->gradedBy,
			'gradedAt'       => null !== $submission->gradedAt ? $submission->gradedAt->format( 'c' ) : null,
			'createdAt'      => $submission->createdAt->format( 'c' ),
		);
	}

	/**
	 * Strip HTML for admin list display without PHP strip_tags() (PCP) or wp_* (pure Application).
	 */
	private static function plainTextPrompt( string $html ): string {
		$plain = preg_replace( '/<[^>]*>/u', '', $html );

		return trim( is_string( $plain ) ? $plain : '' );
	}
}
