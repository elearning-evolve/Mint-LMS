<?php
declare(strict_types=1);

namespace MintLMS\Application\AiEdit;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Ai\AiQuestionNormalizer;
use MintLMS\Application\Ai\TrueFalseDraft;
use MintLMS\Application\Contract\AiPublishedEditGateInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\Dto\UpdateCourseDto;
use MintLMS\Application\Exception\AiPublishedLockedException;
use MintLMS\Application\Exception\AiQuizAttemptsException;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Lesson\Dto\ReorderLessonsDto;
use MintLMS\Application\Lesson\Dto\UpdateLessonDto;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\Dto\UpdateQuestionDto;
use MintLMS\Application\Quiz\Dto\UpdateQuizDto;
use MintLMS\Application\Quiz\QuestionAnswerCodec;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Application\Quiz\QuizSettings;
use MintLMS\Application\Section\Dto\CreateSectionDto;
use MintLMS\Application\Section\Dto\UpdateSectionDto;
use MintLMS\Application\Section\SectionService;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\QuizQuestion;

/**
 * Partial AI edits of Mint LMS drafts. Saves go through the existing content services.
 */
final class AiEditContentService {

	/**
	 * Course settings an editor can already change in the builder.
	 *
	 * @var list<string>
	 */
	public const COURSE_SETTING_KEYS = array(
		'email_on_publish',
		'student_complete',
		'certificate',
		'progression',
		'expire_access',
		'expire_access_days',
		'prerequisites_enabled',
		'prerequisite_course_ids',
		'prerequisite_compare',
		'access_start_at',
		'access_end_at',
		'seat_limit',
		'materials_enabled',
		'materials_content',
		'lesson_list_visibility',
		'pagination_enabled',
		'lessons_per_page',
		'groups_per_page',
		'completion_redirect',
		'points_on_complete',
	);

	public function __construct(
		private CourseService $courses,
		private SectionService $sections,
		private LessonService $lessons,
		private QuizService $quizzes,
		private ProgressRepositoryInterface $progress,
		private AiPublishedEditGateInterface $publishedEditGate,
	) {
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array{id: int, status: string, changed: array<string, mixed>, before: array<string, mixed>, warnings: list<string>, object_type: string}
	 */
	public function updateCourse( array $input, int $userId, bool $allowPublished ): array {
		$courseId = (int) ( $input['course_id'] ?? 0 );
		$known    = array_merge( array( 'course_id', 'title', 'description' ), self::COURSE_SETTING_KEYS );
		$warnings = $this->unknownWarnings( $input, $known );

		try {
			$course = $this->courses->get( $courseId, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Course not found.' );
		}

		$this->assertEditable( 'course', $course->status, $allowPublished );

		$before  = $course->toArray();
		$changed = array();
		$dto     = new UpdateCourseDto(
			array_key_exists( 'title', $input ) ? (string) $input['title'] : null,
			null,
			array_key_exists( 'description', $input ) ? (string) $input['description'] : null,
			false,
			null,
			null,
			null,
			array_key_exists( 'email_on_publish', $input ) ? (bool) $input['email_on_publish'] : null,
			array_key_exists( 'student_complete', $input ) ? (bool) $input['student_complete'] : null,
			array_key_exists( 'certificate', $input ) ? (bool) $input['certificate'] : null,
			array_key_exists( 'progression', $input ) ? (string) $input['progression'] : null,
			array_key_exists( 'expire_access', $input ) ? (bool) $input['expire_access'] : null,
			array_key_exists( 'expire_access_days', $input ) ? (int) $input['expire_access_days'] : null,
			array_key_exists( 'prerequisites_enabled', $input ) ? (bool) $input['prerequisites_enabled'] : null,
			array_key_exists( 'prerequisite_course_ids', $input ) && is_array( $input['prerequisite_course_ids'] )
				? array_map( 'intval', $input['prerequisite_course_ids'] )
				: null,
			array_key_exists( 'prerequisite_compare', $input ) ? (string) $input['prerequisite_compare'] : null,
			array_key_exists( 'access_start_at', $input ) ? (string) $input['access_start_at'] : null,
			array_key_exists( 'access_start_at', $input ) && '' === (string) $input['access_start_at'],
			array_key_exists( 'access_end_at', $input ) ? (string) $input['access_end_at'] : null,
			array_key_exists( 'access_end_at', $input ) && '' === (string) $input['access_end_at'],
			array_key_exists( 'seat_limit', $input ) ? (int) $input['seat_limit'] : null,
			array_key_exists( 'materials_enabled', $input ) ? (bool) $input['materials_enabled'] : null,
			array_key_exists( 'materials_content', $input ) ? (string) $input['materials_content'] : null,
			array_key_exists( 'lesson_list_visibility', $input ) ? (string) $input['lesson_list_visibility'] : null,
			array_key_exists( 'pagination_enabled', $input ) ? (bool) $input['pagination_enabled'] : null,
			array_key_exists( 'lessons_per_page', $input ) ? (int) $input['lessons_per_page'] : null,
			array_key_exists( 'groups_per_page', $input ) ? (int) $input['groups_per_page'] : null,
			array_key_exists( 'completion_redirect', $input ) ? (string) $input['completion_redirect'] : null,
			array_key_exists( 'points_on_complete', $input ) ? (int) $input['points_on_complete'] : null,
		);

		try {
			$saved = $this->courses->update( $courseId, $dto, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Course not found.' );
		}

		$after = $saved->toArray();
		$map   = array(
			'title'                   => 'title',
			'description'             => 'description',
			'email_on_publish'        => 'emailOnPublish',
			'student_complete'        => 'studentComplete',
			'certificate'             => 'certificate',
			'progression'             => 'progression',
			'expire_access'           => 'expireAccess',
			'expire_access_days'      => 'expireAccessDays',
			'prerequisites_enabled'   => 'prerequisitesEnabled',
			'prerequisite_course_ids' => 'prerequisiteCourseIds',
			'prerequisite_compare'    => 'prerequisiteCompare',
			'access_start_at'         => 'accessStartAt',
			'access_end_at'           => 'accessEndAt',
			'seat_limit'              => 'seatLimit',
			'materials_enabled'       => 'materialsEnabled',
			'materials_content'       => 'materialsContent',
			'lesson_list_visibility'  => 'lessonListVisibility',
			'pagination_enabled'      => 'paginationEnabled',
			'lessons_per_page'        => 'lessonsPerPage',
			'groups_per_page'         => 'groupsPerPage',
			'completion_redirect'     => 'completionRedirect',
			'points_on_complete'      => 'pointsOnComplete',
		);

		$previous = array();
		foreach ( $map as $inputKey => $savedKey ) {
			if ( ! array_key_exists( $inputKey, $input ) ) {
				continue;
			}
			$changed[ $inputKey ]  = $after[ $savedKey ] ?? null;
			$previous[ $inputKey ] = $before[ $savedKey ] ?? null;
		}

		return $this->result( $saved->id, $saved->status, $changed, $previous, $warnings, 'course' );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array{id: int, status: string, changed: array<string, mixed>, before: array<string, mixed>, warnings: list<string>, object_type: string}
	 */
	public function updateLesson( array $input, int $userId, bool $allowPublished ): array {
		$lessonId = (int) ( $input['lesson_id'] ?? 0 );
		$warnings = $this->unknownWarnings( $input, array( 'lesson_id', 'title', 'content', 'section_id', 'order', 'course_id' ) );

		try {
			$lesson = $this->lessons->get( $lessonId, $userId );
			$status = $this->lessons->publicationState( $lessonId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Lesson not found.' );
		}

		$this->assertEditable( 'lesson', $status, $allowPublished );

		$originalCourseId  = $lesson->courseId;
		$originalSectionId = $lesson->sectionId;
		$restoreDetach     = array_key_exists( 'course_id', $input ) && 0 === (int) $input['course_id'];

		if ( array_key_exists( 'course_id', $input ) && ! $restoreDetach && (int) $input['course_id'] !== $lesson->courseId ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'course_id' => 'course_id is restore only. Use 0 to return a lesson the AI attached to the standalone library.' )
			);
		}

		if ( $restoreDetach ) {
			if ( array_key_exists( 'section_id', $input ) && (int) $input['section_id'] > 0 ) {
				throw new ValidationException(
					'Validation failed.',
					array( 'course_id' => 'course_id 0 cannot be sent with a lesson group.' )
				);
			}
			$this->assertAiAttachCanDetach( $lessonId, $status );
		}

		$previous = array();
		$changed  = array();
		if ( array_key_exists( 'title', $input ) ) {
			$previous['title'] = $lesson->title;
		}
		if ( array_key_exists( 'content', $input ) ) {
			$previous['content'] = $lesson->content;
		}
		if ( array_key_exists( 'section_id', $input ) ) {
			$previous['section_id'] = $lesson->sectionId;
		}
		if ( array_key_exists( 'order', $input ) ) {
			$previous['order'] = $this->lessonPosition( $lesson->courseId, $lesson->sectionId, $lesson->id, $userId );
		}

		if ( array_key_exists( 'title', $input ) || array_key_exists( 'content', $input ) ) {
			try {
				$lesson = $this->lessons->update(
					$lessonId,
					new UpdateLessonDto(
						array_key_exists( 'title', $input ) ? (string) $input['title'] : null,
						null,
						array_key_exists( 'content', $input ) ? (string) $input['content'] : null,
					),
					$userId
				);
			} catch ( ForbiddenException $e ) {
				unset( $e );
				throw new NotFoundException( 'Lesson not found.' );
			}
		}

		if ( $restoreDetach ) {
			try {
				$lesson = $this->lessons->detachFromCourse( $lessonId, $userId );
			} catch ( ForbiddenException $e ) {
				unset( $e );
				throw new NotFoundException( 'Lesson not found.' );
			}
			$this->lessons->clearAiCourseAttach( $lessonId );
		} elseif ( array_key_exists( 'section_id', $input ) ) {
			$lesson = $this->placeLessonInGroup( $lessonId, $lesson->courseId, (int) $input['section_id'], $userId );
		}

		if ( array_key_exists( 'order', $input ) ) {
			$this->placeLesson( $lesson->courseId, $lesson->sectionId, $lesson->id, (int) $input['order'], $userId );
			$lesson = $this->lessons->get( $lessonId, $userId );
		}

		if ( array_key_exists( 'title', $input ) ) {
			$changed['title'] = $lesson->title;
		}
		if ( array_key_exists( 'content', $input ) ) {
			$changed['content'] = $lesson->content;
		}
		if ( array_key_exists( 'section_id', $input ) || $restoreDetach || $lesson->courseId !== $originalCourseId ) {
			$changed['section_id'] = $lesson->sectionId;
		}
		if ( $restoreDetach || $lesson->courseId !== $originalCourseId ) {
			$changed['course_id'] = $lesson->courseId;
		}
		if ( array_key_exists( 'order', $input ) ) {
			$changed['order'] = $this->lessonPosition( $lesson->courseId, $lesson->sectionId, $lesson->id, $userId );
		}

		$result                = $this->result( $lesson->id, $status, $changed, $previous, $warnings, 'lesson' );
		$result['hook_before'] = array_merge(
			$previous,
			array(
				'course_id'  => $originalCourseId,
				'section_id' => $originalSectionId,
			)
		);
		$result['hook_after']  = array_merge(
			$changed,
			array(
				'course_id'  => $lesson->courseId,
				'section_id' => $lesson->sectionId,
			)
		);

		return $result;
	}

	/**
	 * @return \MintLMS\Application\Lesson\Dto\LessonDto
	 */
	private function placeLessonInGroup( int $lessonId, int $courseId, int $sectionId, int $userId ) {
		if ( $sectionId <= 0 ) {
			if ( $courseId <= 0 ) {
				return $this->lessons->get( $lessonId, $userId );
			}

			try {
				return $this->lessons->attachToCourse( $lessonId, $courseId, 0, $userId );
			} catch ( ForbiddenException $e ) {
				unset( $e );
				throw new NotFoundException( 'Lesson not found.' );
			}
		}

		try {
			$section = $this->sections->get( $sectionId, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Lesson group not found.' );
		}

		if ( $courseId > 0 && $courseId !== $section->courseId ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'section_id' => 'Lesson group does not belong to this course.' )
			);
		}

		$targetCourseId = $courseId > 0 ? $courseId : $section->courseId;
		if ( $courseId <= 0 ) {
			$this->assertTargetCourseEditable( $targetCourseId, $userId );
		}

		try {
			$saved = $this->lessons->attachToCourse( $lessonId, $targetCourseId, $sectionId, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Lesson not found.' );
		}

		if ( $courseId <= 0 ) {
			$this->lessons->markAiCourseAttach( $lessonId );
		}

		return $saved;
	}

	private function assertTargetCourseEditable( int $courseId, int $userId ): void {
		try {
			$course = $this->courses->get( $courseId, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Course not found.' );
		}

		$allow = $this->publishedEditGate->allows( 'mint-lms/update-lesson', 'course', $courseId, $userId );
		$this->assertEditable( 'course', $course->status, $allow );
	}

	private function assertAiAttachCanDetach( int $lessonId, string $status ): void {
		if ( 'draft' !== $status || ! $this->lessons->wasAiCourseAttach( $lessonId ) ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'course_id' => 'course_id 0 can restore only a draft lesson the AI attached, and only when it has no student progress.' )
			);
		}

		if ( $this->progress->lessonHasProgress( $lessonId ) || $this->quizzes->lessonHasAttempts( $lessonId ) ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'course_id' => 'course_id 0 can restore only a draft lesson the AI attached, and only when it has no student progress.' )
			);
		}
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array{id: int, status: string, changed: array<string, mixed>, before: array<string, mixed>, warnings: list<string>, object_type: string}
	 */
	public function updateQuiz( array $input, int $userId, bool $allowPublished ): array {
		$quizId   = (int) ( $input['quiz_id'] ?? 0 );
		$known    = array_merge( array( 'quiz_id', 'title', 'pass_percent', 'settings' ), QuizSettings::keys() );
		$warnings = $this->unknownWarnings( $input, $known );
		if ( isset( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$warnings = array_merge( $warnings, $this->unknownWarnings( $input['settings'], QuizSettings::keys(), 'settings' ) );
		}

		try {
			$quiz   = $this->quizzes->get( $quizId, $userId, false );
			$status = $this->quizzes->publicationState( $quizId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Quiz not found.' );
		}

		$this->assertEditable( 'quiz', $status, $allowPublished );

		if ( array_key_exists( 'pass_percent', $input ) ) {
			$this->assertPassPercent( $input['pass_percent'] );
		}

		if ( array_key_exists( 'pass_percent', $input ) && $this->quizzes->countAttempts( $quizId ) > 0 ) {
			throw new AiQuizAttemptsException();
		}

		$previous = array();
		$changed  = array();
		if ( array_key_exists( 'title', $input ) ) {
			$previous['title'] = $quiz->title;
		}
		if ( array_key_exists( 'pass_percent', $input ) ) {
			$previous['pass_percent'] = $quiz->passPercent;
		}

		$settingsPatch = array();
		if ( isset( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$settingsPatch = $input['settings'];
		}
		foreach ( QuizSettings::keys() as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$settingsPatch[ $key ] = $input[ $key ];
			}
		}

		$settingsBefore = array();
		if ( array() !== $settingsPatch ) {
			$settingsBefore = $this->quizzes->getSettings( $quizId, $userId );
		}

		try {
			if ( array_key_exists( 'title', $input ) || array_key_exists( 'pass_percent', $input ) ) {
				$quiz = $this->quizzes->update(
					$quizId,
					new UpdateQuizDto(
						array_key_exists( 'title', $input ) ? (string) $input['title'] : null,
						array_key_exists( 'pass_percent', $input ) ? $this->assertPassPercent( $input['pass_percent'] ) : null,
					),
					$userId
				);
			}
			if ( array() !== $settingsPatch ) {
				$settingsAfter = $this->quizzes->updateSettings( $quizId, $settingsPatch, $userId );
				foreach ( $settingsPatch as $key => $unused ) {
					unset( $unused );
					if ( ! in_array( (string) $key, QuizSettings::keys(), true ) ) {
						continue;
					}
					$changed[ (string) $key ]  = $settingsAfter[ (string) $key ] ?? null;
					$previous[ (string) $key ] = $settingsBefore[ (string) $key ] ?? null;
				}
			}
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Quiz not found.' );
		}

		if ( array_key_exists( 'title', $input ) ) {
			$changed['title'] = $quiz->title;
		}
		if ( array_key_exists( 'pass_percent', $input ) ) {
			$changed['pass_percent'] = $quiz->passPercent;
		}

		return $this->result( $quiz->id, $status, $changed, $previous, $warnings, 'quiz' );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array{id: int, status: string, changed: array<string, mixed>, before: array<string, mixed>, warnings: list<string>, object_type: string}
	 */
	public function updateQuestion( array $input, int $userId, bool $allowPublished ): array {
		$quizId     = (int) ( $input['quiz_id'] ?? 0 );
		$questionId = (int) ( $input['question_id'] ?? 0 );
		$warnings   = $this->unknownWarnings(
			$input,
			array( 'quiz_id', 'question_id', 'prompt', 'type', 'options', 'correct_answer', 'statements', 'points', 'option_media' )
		);
		if ( array_key_exists( 'optionMedia', $input ) ) {
			$warnings[] = 'option_media was ignored.';
		}
		$restoreMedia = array_key_exists( 'option_media', $input );

		try {
			$quiz   = $this->quizzes->get( $quizId, $userId, false );
			$status = $this->quizzes->questionPublicationState( $questionId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Question not found.' );
		}

		$question = null;
		foreach ( $quiz->questions as $row ) {
			if ( $row->id === $questionId ) {
				$question = $row;
				break;
			}
		}
		if ( null === $question ) {
			throw new NotFoundException( 'Question not found.' );
		}

		$this->assertEditable( 'question', $status, $allowPublished );

		$scoringKeys  = array( 'type', 'options', 'correct_answer', 'statements', 'points' );
		$touchesScore = false;
		foreach ( $scoringKeys as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$touchesScore = true;
				break;
			}
		}
		if ( $touchesScore && $this->quizzes->countAttempts( $quizId ) > 0 ) {
			throw new AiQuizAttemptsException();
		}

		$previous = array();
		if ( array_key_exists( 'prompt', $input ) ) {
			$previous['prompt'] = $question->prompt;
		}
		if ( array_key_exists( 'type', $input ) ) {
			$previous['type'] = $question->type;
		}
		if ( array_key_exists( 'options', $input ) ) {
			$previous['options'] = $question->options;
		}
		if ( array_key_exists( 'correct_answer', $input ) ) {
			$previous['correct_answer'] = $question->correctAnswer;
		}
		if ( array_key_exists( 'statements', $input ) ) {
			$previous['statements'] = TrueFalseDraft::statementsFromStored( $question->options, (string) $question->correctAnswer );
		}
		if ( array_key_exists( 'points', $input ) ) {
			$previous['points'] = $question->points;
		}
		$previousMedia = $question->optionMedia;

		$type    = array_key_exists( 'type', $input ) ? (string) $input['type'] : null;
		$prompt  = array_key_exists( 'prompt', $input ) ? (string) $input['prompt'] : null;
		$options = null;
		$correct = null;

		$effectiveType    = null !== $type ? $type : $question->type;
		$reshapeTrueFalse = array_key_exists( 'statements', $input )
			|| (
				QuizQuestion::TYPE_TRUE_FALSE === $effectiveType
				&& ( array_key_exists( 'options', $input ) || array_key_exists( 'correct_answer', $input ) || array_key_exists( 'type', $input ) )
			);
		if ( $reshapeTrueFalse ) {
			$payload = array(
				'type'   => $effectiveType,
				'prompt' => null !== $prompt ? $prompt : $question->prompt,
			);
			if ( array_key_exists( 'statements', $input ) ) {
				$payload['statements'] = $input['statements'];
			} elseif ( array_key_exists( 'options', $input ) ) {
				$payload['options'] = $input['options'];
			} else {
				$payload['statements'] = TrueFalseDraft::statementsFromStored( $question->options, (string) $question->correctAnswer );
			}
			if ( array_key_exists( 'correct_answer', $input ) ) {
				$payload['correct_answer'] = $input['correct_answer'];
			}
			$shaped  = AiQuestionNormalizer::normalize( $payload, 0, true );
			$type    = $shaped['type'];
			$options = $shaped['options'];
			$correct = $shaped['correct_answer'];
		} else {
			if ( array_key_exists( 'options', $input ) && is_array( $input['options'] ) ) {
				$options = array_values( array_map( 'strval', $input['options'] ) );
			}
			if ( array_key_exists( 'correct_answer', $input ) ) {
				$rawCorrect = $input['correct_answer'];
				$correct    = is_array( $rawCorrect )
					? QuestionAnswerCodec::encodeMulti( array_map( 'strval', $rawCorrect ) )
					: (string) $rawCorrect;
			}
		}

		$optionMedia = null;
		if ( $restoreMedia ) {
			$optionMedia = $this->alignedOptionMedia( $input['option_media'] );
		} elseif ( null !== $options && $this->hasOptionMedia( $question->optionMedia ) ) {
			$remapped    = $this->remapOptionMedia( $question->options, $question->optionMedia, $options );
			$optionMedia = $remapped['media'];
			$warnings    = array_merge( $warnings, $remapped['warnings'] );
		}

		try {
			$saved = $this->quizzes->updateQuestion(
				$quizId,
				$questionId,
				new UpdateQuestionDto(
					$type,
					$prompt,
					$options,
					$correct,
					$optionMedia,
					array_key_exists( 'points', $input ) ? (int) $input['points'] : null,
				),
				$userId
			);
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Question not found.' );
		}

		$fresh = null;
		foreach ( $saved->questions as $row ) {
			if ( $row->id === $questionId ) {
				$fresh = $row;
				break;
			}
		}
		if ( null === $fresh ) {
			throw new NotFoundException( 'Question not found.' );
		}

		$changed = array();
		if ( array_key_exists( 'prompt', $input ) ) {
			$changed['prompt'] = $fresh->prompt;
		}
		if ( array_key_exists( 'type', $input ) ) {
			$changed['type'] = $fresh->type;
		}
		if ( array_key_exists( 'options', $input ) ) {
			$changed['options'] = $fresh->options;
		}
		if ( array_key_exists( 'correct_answer', $input ) ) {
			$changed['correct_answer'] = $fresh->correctAnswer;
		}
		if ( array_key_exists( 'statements', $input ) ) {
			$changed['statements'] = TrueFalseDraft::statementsFromStored( $fresh->options, (string) $fresh->correctAnswer );
		}
		if ( array_key_exists( 'points', $input ) ) {
			$changed['points'] = $fresh->points;
		}

		$result                = $this->result( $questionId, $status, $changed, $previous, $warnings, 'question' );
		$result['hook_before'] = array_merge( $previous, array( 'option_media' => $previousMedia ) );
		$result['hook_after']  = array_merge( $changed, array( 'option_media' => $fresh->optionMedia ) );

		return $result;
	}

	/**
	 * Parent ids needed to call the matching ability again.
	 *
	 * @return array<string, int>
	 */
	public function contextFor( string $objectType, int $objectId, int $userId, int $quizId = 0 ): array {
		try {
			if ( 'lesson' === $objectType ) {
				return array( 'course_id' => $this->lessons->get( $objectId, $userId )->courseId );
			}
			if ( 'lesson-group' === $objectType ) {
				return array( 'course_id' => $this->sections->get( $objectId, $userId )->courseId );
			}
			if ( 'quiz' === $objectType ) {
				$quiz = $this->quizzes->get( $objectId, $userId, false );

				return array(
					'lesson_id' => $quiz->lessonId,
					'course_id' => $quiz->courseId,
				);
			}
			if ( 'question' === $objectType ) {
				$id = $quizId > 0 ? $quizId : $this->quizzes->questionQuizId( $objectId );

				return array( 'quiz_id' => $id );
			}
		} catch ( ForbiddenException | NotFoundException $e ) {
			unset( $e );
			return array();
		}

		return array();
	}

	/**
	 * Parent ids from create input, used before the new id exists.
	 *
	 * @param array<string, mixed> $fields Ability input.
	 * @return array<string, int>
	 */
	public function contextFromFields( string $objectType, array $fields, int $userId ): array {
		if ( 'lesson' === $objectType || 'lesson-group' === $objectType ) {
			$courseId = (int) ( $fields['course_id'] ?? 0 );

			return $courseId > 0 ? array( 'course_id' => $courseId ) : array();
		}
		if ( 'quiz' === $objectType ) {
			$lessonId = (int) ( $fields['lesson_id'] ?? 0 );
			$courseId = (int) ( $fields['course_id'] ?? 0 );
			if ( $courseId <= 0 && $lessonId > 0 ) {
				try {
					$courseId = $this->lessons->get( $lessonId, $userId )->courseId;
				} catch ( ForbiddenException | NotFoundException $e ) {
					unset( $e );
					$courseId = 0;
				}
			}
			$context = array();
			if ( $lessonId > 0 ) {
				$context['lesson_id'] = $lessonId;
			}
			if ( $courseId > 0 ) {
				$context['course_id'] = $courseId;
			}

			return $context;
		}
		if ( 'question' === $objectType ) {
			$quizId = (int) ( $fields['quiz_id'] ?? 0 );

			return $quizId > 0 ? array( 'quiz_id' => $quizId ) : array();
		}

		return array();
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array{id: int, status: string, changed: array<string, mixed>, before: array<string, mixed>, warnings: list<string>, object_type: string}
	 */
	public function addLessonGroup( array $input, int $userId, bool $allowPublished ): array {
		$courseId = (int) ( $input['course_id'] ?? 0 );
		$warnings = $this->unknownWarnings( $input, array( 'course_id', 'title' ) );

		try {
			$course = $this->courses->get( $courseId, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Course not found.' );
		}

		$this->assertEditable( 'course', $course->status, $allowPublished );

		try {
			$section = $this->sections->create( $courseId, new CreateSectionDto( (string) ( $input['title'] ?? '' ) ), $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Course not found.' );
		}

		return $this->result(
			$section->id,
			$course->status,
			array( 'title' => $section->title ),
			array(),
			$warnings,
			'lesson-group'
		);
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array{id: int, status: string, changed: array<string, mixed>, before: array<string, mixed>, warnings: list<string>, object_type: string}
	 */
	public function updateLessonGroup( array $input, int $userId, bool $allowPublished ): array {
		$sectionId = (int) ( $input['section_id'] ?? 0 );
		$warnings  = $this->unknownWarnings( $input, array( 'section_id', 'title' ) );

		try {
			$section = $this->sections->get( $sectionId, $userId );
			$course  = $this->courses->get( $section->courseId, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Lesson group not found.' );
		}

		$this->assertEditable( 'lesson group', $course->status, $allowPublished );

		$previous = array();
		$changed  = array();
		if ( array_key_exists( 'title', $input ) ) {
			$previous['title'] = $section->title;
			try {
				$section = $this->sections->update( $sectionId, new UpdateSectionDto( (string) $input['title'] ), $userId );
			} catch ( ForbiddenException $e ) {
				unset( $e );
				throw new NotFoundException( 'Lesson group not found.' );
			}
			$changed['title'] = $section->title;
		}

		return $this->result( $section->id, $course->status, $changed, $previous, $warnings, 'lesson-group' );
	}

	/**
	 * Status used by the ability layer before a save. Other instructors get not found.
	 */
	public function statusFor( string $objectType, int $objectId, int $userId, int $quizId = 0 ): string {
		try {
			if ( 'course' === $objectType ) {
				return $this->courses->get( $objectId, $userId )->status;
			}
			if ( 'lesson' === $objectType ) {
				$this->lessons->get( $objectId, $userId );
				return $this->lessons->publicationState( $objectId );
			}
			if ( 'quiz' === $objectType ) {
				$this->quizzes->get( $objectId, $userId, false );
				return $this->quizzes->publicationState( $objectId );
			}
			if ( 'question' === $objectType ) {
				$quiz  = $this->quizzes->get( $quizId, $userId, false );
				$found = false;
				foreach ( $quiz->questions as $question ) {
					if ( $question->id === $objectId ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					throw new NotFoundException( 'Question not found.' );
				}
				return $this->quizzes->questionPublicationState( $objectId );
			}
			if ( 'lesson-group' === $objectType ) {
				$section = $this->sections->get( $objectId, $userId );
				return $this->courses->get( $section->courseId, $userId )->status;
			}
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException(
				match ( $objectType ) {
					'lesson' => 'Lesson not found.',
					'quiz' => 'Quiz not found.',
					'question' => 'Question not found.',
					'lesson-group' => 'Lesson group not found.',
					default => 'Course not found.',
				}
			);
		}

		throw new ValidationException( 'unknown_item', array( 'object' => 'invalid' ) );
	}

	private function assertPassPercent( mixed $value ): int {
		if ( is_int( $value ) ) {
			$number = $value;
		} elseif ( is_string( $value ) && 1 === preg_match( '/^-?[0-9]+$/', $value ) ) {
			$number = (int) $value;
		} else {
			throw new ValidationException(
				'Validation failed.',
				array( 'pass_percent' => 'Passing score must be a whole number from 0 to 100.' )
			);
		}

		if ( $number < 0 || $number > 100 ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'pass_percent' => 'Passing score must be a whole number from 0 to 100.' )
			);
		}

		return $number;
	}

	private function assertEditable( string $noun, string $status, bool $allowPublished ): void {
		if ( 'draft' === $status || $allowPublished ) {
			return;
		}

		if ( 'published' === $status ) {
			if ( 'course' === $noun ) {
				throw new AiPublishedLockedException( 'course', 'published' );
			}
			if ( 'lesson' === $noun ) {
				throw new AiPublishedLockedException( 'lesson', 'published' );
			}
			if ( 'quiz' === $noun ) {
				throw new AiPublishedLockedException( 'quiz', 'published' );
			}
			if ( 'question' === $noun ) {
				throw new AiPublishedLockedException( 'question', 'published' );
			}
			throw new AiPublishedLockedException( 'lesson-group', 'published' );
		}

		if ( 'course' === $noun ) {
			throw new AiPublishedLockedException( 'course', 'not_draft' );
		}
		if ( 'lesson' === $noun ) {
			throw new AiPublishedLockedException( 'lesson', 'not_draft' );
		}
		if ( 'quiz' === $noun ) {
			throw new AiPublishedLockedException( 'quiz', 'not_draft' );
		}
		if ( 'question' === $noun ) {
			throw new AiPublishedLockedException( 'question', 'not_draft' );
		}
		throw new AiPublishedLockedException( 'lesson-group', 'not_draft' );
	}

	/**
	 * @param array<string, mixed> $input
	 * @param list<string>         $known
	 * @return list<string>
	 */
	private function unknownWarnings( array $input, array $known, string $prefix = '' ): array {
		$warnings = array();
		foreach ( $input as $key => $value ) {
			unset( $value );
			$key = (string) $key;
			if ( in_array( $key, $known, true ) ) {
				continue;
			}
			$path = '' === $prefix ? $key : $prefix . '.' . $key;
			if ( 'status' === $key ) {
				$warnings[] = $path . ' was ignored: AI edits never change post status.';
				continue;
			}
			$warnings[] = $path . ' was ignored.';
		}

		return $warnings;
	}

	/**
	 * @param array<string, mixed> $changed
	 * @param array<string, mixed> $before
	 * @param list<string>         $warnings
	 * @return array{id: int, status: string, changed: array<string, mixed>, before: array<string, mixed>, warnings: list<string>, object_type: string}
	 */
	private function result( int $id, string $status, array $changed, array $before, array $warnings, string $objectType ): array {
		return array(
			'id'          => $id,
			'status'      => $status,
			'changed'     => $changed,
			'before'      => $before,
			'warnings'    => $warnings,
			'object_type' => $objectType,
		);
	}

	private function lessonPosition( int $courseId, int $sectionId, int $lessonId, int $userId ): int {
		$ids = $this->lessons->lessonIdsInBucket( $courseId, $sectionId, $userId );
		$pos = array_search( $lessonId, $ids, true );

		return false === $pos ? 0 : ( (int) $pos + 1 );
	}

	private function placeLesson( int $courseId, int $sectionId, int $lessonId, int $order, int $userId ): void {
		$ids = $this->lessons->lessonIdsInBucket( $courseId, $sectionId, $userId );
		$ids = array_values( array_filter( $ids, static fn( int $id ): bool => $id !== $lessonId ) );
		if ( $order < 1 ) {
			$order = 1;
		}
		if ( $order > count( $ids ) + 1 ) {
			$order = count( $ids ) + 1;
		}
		array_splice( $ids, $order - 1, 0, array( $lessonId ) );

		try {
			$this->lessons->reorder( $sectionId, new ReorderLessonsDto( $ids ), $userId, $courseId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Lesson not found.' );
		}
	}

	/**
	 * @param list<int|null>|mixed $media Raw option media.
	 * @return list<int|null>
	 */
	private function alignedOptionMedia( mixed $media ): array {
		if ( ! is_array( $media ) ) {
			return array();
		}

		$aligned = array();
		foreach ( $media as $id ) {
			$value     = is_numeric( $id ) ? (int) $id : 0;
			$aligned[] = $value > 0 ? $value : null;
		}

		return $aligned;
	}

	/**
	 * @param list<int|null> $media Stored option media.
	 */
	private function hasOptionMedia( array $media ): bool {
		foreach ( $media as $id ) {
			if ( null !== $id && (int) $id > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Keep each image with the option whose stored text still matches.
	 *
	 * @param list<string>   $oldOptions Stored option text, including generated image-only labels.
	 * @param list<int|null> $oldMedia   Stored attachment IDs aligned with $oldOptions.
	 * @param list<string>   $newOptions Requested option text.
	 * @return array{media: list<int|null>, warnings: list<string>}
	 */
	private function remapOptionMedia( array $oldOptions, array $oldMedia, array $newOptions ): array {
		$used     = array();
		$media    = array();
		$warnings = array();

		foreach ( $newOptions as $newIndex => $text ) {
			$match = null;
			foreach ( $oldOptions as $oldIndex => $oldText ) {
				if ( isset( $used[ $oldIndex ] ) ) {
					continue;
				}
				if ( (string) $oldText === (string) $text ) {
					$match = $oldIndex;
					break;
				}
			}
			if ( null === $match ) {
				$media[] = null;
				continue;
			}

			$used[ $match ] = true;
			$id             = $oldMedia[ $match ] ?? null;
			$media[]        = $id;
			if ( null !== $id && (int) $id > 0 && (int) $match !== (int) $newIndex ) {
				$warnings[] = sprintf(
					'Image %1$d moved with option "%2$s".',
					(int) $id,
					(string) $text
				);
			}
		}

		foreach ( $oldOptions as $oldIndex => $oldText ) {
			if ( isset( $used[ $oldIndex ] ) ) {
				continue;
			}
			$id = $oldMedia[ $oldIndex ] ?? null;
			if ( null !== $id && (int) $id > 0 ) {
				$warnings[] = sprintf(
					'Image %1$d was dropped because option "%2$s" was removed.',
					(int) $id,
					(string) $oldText
				);
			}
		}

		return array(
			'media'    => $media,
			'warnings' => $warnings,
		);
	}
}
