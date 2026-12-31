<?php
declare(strict_types=1);

namespace MintLMS\Application\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\Dto\CreateCourseDto;
use MintLMS\Application\Exception\AiQuizAttemptsException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Lesson\Dto\CreateLessonDto;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\Dto\CreateQuestionDto;
use MintLMS\Application\Quiz\Dto\CreateQuizDto;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Application\Section\Dto\CreateSectionDto;
use MintLMS\Application\Section\SectionService;
use MintLMS\Domain\Course\EnrollmentType;

/**
 * Creates Mint LMS content as drafts for AI / MCP abilities.
 * Never creates WordPress pages, posts, or third-party post types.
 */
final class AiDraftContentService {

	public function __construct(
		private CourseService $courses,
		private SectionService $sections,
		private LessonService $lessons,
		private QuizService $quizzes,
	) {
	}

	/**
	 * @return array{id: int, title: string, status: string, type: string}
	 */
	public function createCourseDraft( string $title, string $description, int $userId ): array {
		$title = self::cleanTitle( $title, 'title' );

		$course = $this->courses->create(
			new CreateCourseDto(
				$title,
				null,
				trim( $description ),
				null,
				EnrollmentType::Free,
			),
			$userId
		);

		return array(
			'id'     => $course->id,
			'title'  => $course->title,
			'status' => 'draft',
			'type'   => AiScope::POST_COURSE,
		);
	}

	/**
	 * @return array{id: int, title: string, status: string, type: string, course_id: int, section_id: int}
	 */
	public function createLessonDraft(
		string $title,
		string $description,
		int $userId,
		?int $courseId = null,
		?int $sectionId = null
	): array {
		$title = self::cleanTitle( $title, 'title' );

		$dto = new CreateLessonDto(
			$title,
			null,
			trim( $description ),
			null,
			null,
			false,
		);

		if ( null !== $courseId && $courseId > 0 ) {
			$lesson = $this->lessons->createForCourse( $courseId, $dto, $userId, $sectionId );
		} else {
			$lesson = $this->lessons->createStandalone( $dto, $userId );
		}

		return array(
			'id'         => $lesson->id,
			'title'      => $lesson->title,
			'status'     => 'draft',
			'type'       => AiScope::POST_LESSON,
			'course_id'  => $lesson->courseId,
			'section_id' => $lesson->sectionId,
		);
	}

	/**
	 * @param list<array{type?: string, prompt?: string, options?: list<string>, correct_answer?: string}>|null $questions
	 * @return array{id: int, title: string, status: string, type: string, lesson_id: int, course_id: int}
	 */
	public function createQuizDraft(
		string $title,
		int $userId,
		?int $lessonId = null,
		?array $questions = null
	): array {
		$title = self::cleanTitle( $title, 'title' );

		$normalizedQuestions = null;
		if ( is_array( $questions ) && array() !== $questions ) {
			$normalizedQuestions = array();
			foreach ( $questions as $index => $question ) {
				if ( ! is_array( $question ) ) {
					throw new ValidationException(
						'questions[' . (int) $index . '] must be an object',
						array( 'questions' => 'invalid' )
					);
				}
				$normalizedQuestions[] = AiQuestionNormalizer::normalize( $question, (int) $index );
			}
		}

		$dto = new CreateQuizDto( $title, 80, $normalizedQuestions );

		if ( null !== $lessonId && $lessonId > 0 ) {
			$quiz = $this->quizzes->create( $lessonId, $dto, $userId );
		} else {
			// Standalone library quiz — no disposable host lesson.
			$quiz = $this->quizzes->createLibrary( $dto, $userId );
		}

		return array(
			'id'        => $quiz->id,
			'title'     => $quiz->title,
			'status'    => 'draft',
			'type'      => AiScope::POST_QUIZ,
			'lesson_id' => $quiz->lessonId,
			'course_id' => $quiz->courseId,
		);
	}

	/**
	 * @param list<string>               $options
	 * @param mixed                      $correctAnswer Correct option text, list, or encoded list.
	 * @param list<array<string, mixed>> $statements True/false statements ({ text, is_true }).
	 * @return array{id: int, quiz_id: int, type: string, prompt: string, status: string, type_cpt: string}
	 */
	public function createQuestionDraft(
		int $quizId,
		string $type,
		string $prompt,
		array $options,
		mixed $correctAnswer,
		int $userId,
		array $statements = array()
	): array {
		if ( $quizId <= 0 ) {
			throw new ValidationException( 'quiz_id_required', array( 'quiz_id' => 'required' ) );
		}

		$this->quizzes->get( $quizId, $userId, false );
		if ( $this->quizzes->countAttempts( $quizId ) > 0 ) {
			throw new AiQuizAttemptsException();
		}

		$normalized = AiQuestionNormalizer::normalize(
			array(
				'type'           => $type,
				'prompt'         => $prompt,
				'options'        => $options,
				'correct_answer' => $correctAnswer,
				'statements'     => $statements,
			),
			0,
			true
		);
		$prompt     = $normalized['prompt'];
		if ( '' === $prompt ) {
			throw new ValidationException( 'Question prompt is required.', array( 'prompt' => 'required' ) );
		}

		$type          = $normalized['type'];
		$options       = $normalized['options'];
		$correctAnswer = $normalized['correct_answer'];

		$quiz = $this->quizzes->addQuestion(
			$quizId,
			new CreateQuestionDto( $type, $prompt, array_values( $options ), $correctAnswer ),
			$userId
		);

		$createdId     = 0;
		$createdPrompt = $prompt;
		foreach ( array_reverse( $quiz->questions ) as $question ) {
			if ( $question->id > 0 && $question->prompt === $prompt ) {
				$createdId     = $question->id;
				$createdPrompt = $question->prompt;
				$type          = $question->type;
				break;
			}
		}
		if ( $createdId <= 0 && array() !== $quiz->questions ) {
			$last          = $quiz->questions[ count( $quiz->questions ) - 1 ];
			$createdId     = $last->id;
			$createdPrompt = $last->prompt;
			$type          = $last->type;
		}

		return array(
			'id'       => $createdId,
			'quiz_id'  => $quizId,
			'type'     => $type,
			'prompt'   => $createdPrompt,
			'status'   => 'draft',
			'type_cpt' => AiScope::POST_QUESTION,
		);
	}

	/**
	 * Persist a normalized Mint hierarchy (course / lesson / quiz root) as drafts.
	 *
	 * @param array<string, mixed> $structure Output of AiStructureDraftNormalizer::normalize().
	 * @return array<string, mixed>
	 */
	public function createFromStructure( array $structure, int $userId ): array {
		$root = (string) ( $structure['root'] ?? '' );
		if ( ! AiScope::isAllowedRoot( $root ) ) {
			throw new ValidationException(
				'Structure root must be course, lesson, or quiz.',
				array( 'root' => 'invalid' )
			);
		}

		if ( AiScope::ROOT_COURSE === $root ) {
			return $this->persistCourseTree(
				is_array( $structure['course'] ?? null ) ? $structure['course'] : array(),
				$userId
			);
		}

		if ( AiScope::ROOT_LESSON === $root ) {
			$lessonIn   = is_array( $structure['lesson'] ?? null ) ? $structure['lesson'] : array();
			$lesson     = $this->createLessonDraft(
				(string) ( $lessonIn['title'] ?? '' ),
				(string) ( $lessonIn['description'] ?? '' ),
				$userId
			);
			$quizzesOut = array();
			foreach ( (array) ( $lessonIn['quizzes'] ?? array() ) as $quizIn ) {
				if ( ! is_array( $quizIn ) ) {
					continue;
				}
				$quizzesOut[] = $this->persistQuizOnLesson( $quizIn, $lesson['id'], $userId );
			}

			return array(
				'root'    => 'lesson',
				'lesson'  => $lesson,
				'quizzes' => $quizzesOut,
			);
		}

		$quizIn = is_array( $structure['quiz'] ?? null ) ? $structure['quiz'] : array();

		return array(
			'root' => 'quiz',
			'quiz' => $this->persistQuizOnLesson( $quizIn, null, $userId ),
		);
	}

	/**
	 * @param array<string, mixed> $course
	 * @return array<string, mixed>
	 */
	private function persistCourseTree( array $course, int $userId ): array {
		$created = $this->createCourseDraft(
			(string) ( $course['title'] ?? '' ),
			(string) ( $course['description'] ?? '' ),
			$userId
		);

		$lessonsOut = array();
		foreach ( (array) ( $course['lessons'] ?? array() ) as $lessonIn ) {
			if ( ! is_array( $lessonIn ) ) {
				continue;
			}
			$lessonsOut[] = $this->persistLessonOnCourse( $lessonIn, $created['id'], 0, $userId );
		}

		$groupsOut = array();
		$groupsIn  = $course['lesson_groups'] ?? array();
		if ( is_array( $groupsIn ) ) {
			foreach ( $groupsIn as $groupIndex => $groupIn ) {
				if ( ! is_array( $groupIn ) ) {
					continue;
				}
				$group_title = self::cleanTitle(
					(string) ( $groupIn['title'] ?? '' ),
					'course.lesson_groups[' . (int) $groupIndex . '].title'
				);
				$section     = $this->sections->create(
					$created['id'],
					new CreateSectionDto( $group_title ),
					$userId
				);

				$groupLessons = array();
				foreach ( (array) ( $groupIn['lessons'] ?? array() ) as $lessonIn ) {
					if ( ! is_array( $lessonIn ) ) {
						continue;
					}
					$groupLessons[] = $this->persistLessonOnCourse( $lessonIn, $created['id'], $section->id, $userId );
				}

				$groupsOut[] = array(
					'id'      => $section->id,
					'title'   => $section->title,
					'lessons' => $groupLessons,
				);
			}
		}

		return array(
			'root'          => 'course',
			'course'        => $created,
			'lessons'       => $lessonsOut,
			'lesson_groups' => $groupsOut,
		);
	}

	/**
	 * @param array<string, mixed> $lessonIn
	 * @return array<string, mixed>
	 */
	private function persistLessonOnCourse( array $lessonIn, int $courseId, int $sectionId, int $userId ): array {
		$lesson     = $this->createLessonDraft(
			(string) ( $lessonIn['title'] ?? '' ),
			(string) ( $lessonIn['description'] ?? '' ),
			$userId,
			$courseId,
			$sectionId
		);
		$quizzesOut = array();
		foreach ( (array) ( $lessonIn['quizzes'] ?? array() ) as $quizIn ) {
			if ( ! is_array( $quizIn ) ) {
				continue;
			}
			$quizzesOut[] = $this->persistQuizOnLesson( $quizIn, $lesson['id'], $userId );
		}

		return array_merge( $lesson, array( 'quizzes' => $quizzesOut ) );
	}

	/**
	 * Drop script/style contents, strip tags, collapse spaces, and trim.
	 * Empty titles after cleaning are rejected. Drops script and style contents the same way WordPress tag stripping does.
	 */
	public static function cleanTitle( string $title, string $field = 'title' ): string {
		$without_blocks = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $title );
		$title          = wp_strip_all_tags( is_string( $without_blocks ) ? $without_blocks : '' );
		$collapsed      = preg_replace( '/\s+/u', ' ', $title );
		$title          = trim( is_string( $collapsed ) ? $collapsed : '' );

		if ( '' === $title ) {
			$path = preg_replace( '/[^a-z0-9_.\[\]]/', '', $field );
			$path = is_string( $path ) && '' !== $path ? $path : 'title';
			throw new ValidationException(
				filter_var( $path, FILTER_SANITIZE_FULL_SPECIAL_CHARS ) . ' is required.',
				array( 'title' => 'required' )
			);
		}

		return $title;
	}

	/**
	 * @param array<string, mixed> $quizIn
	 * @return array<string, mixed>
	 */
	private function persistQuizOnLesson( array $quizIn, ?int $lessonId, int $userId ): array {
		$existingId = (int) ( $quizIn['quiz_id'] ?? $quizIn['id'] ?? 0 );
		if ( $existingId > 0 ) {
			$this->quizzes->get( $existingId, $userId, false );
			if ( $this->quizzes->countAttempts( $existingId ) > 0 ) {
				throw new AiQuizAttemptsException();
			}
		}

		$questions = array();
		foreach ( (array) ( $quizIn['questions'] ?? array() ) as $index => $question ) {
			if ( ! is_array( $question ) ) {
				throw new ValidationException(
					'questions[' . (int) $index . '] must be an object',
					array( 'questions' => 'invalid' )
				);
			}
			$questions[] = AiQuestionNormalizer::normalize( $question, (int) $index );
		}

		return $this->createQuizDraft(
			(string) ( $quizIn['title'] ?? '' ),
			$userId,
			$lessonId,
			array() !== $questions ? $questions : null
		);
	}
}
