<?php
declare(strict_types=1);

namespace MintLMS\Application\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\CourseStructureService;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\QuestionAnswerCodec;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;

/**
 * Read-only Mint LMS content for AI / MCP abilities.
 * Never creates or mutates content; reuses ownership checks from domain services.
 */
final class AiReadContentService {

	private const MAX_PER_PAGE = 50;

	public function __construct(
		private CourseService $courses,
		private CourseStructureService $structure,
		private LessonService $lessons,
		private QuizService $quizzes,
		private QuizRepositoryInterface $quizRepository,
	) {
	}

	/**
	 * @return array{
	 *     items: list<array{
	 *         id: int,
	 *         title: string,
	 *         slug: string,
	 *         status: string,
	 *         enrollmentType: string,
	 *         lessonCount: int,
	 *         studentCount: int,
	 *         updatedAt: string
	 *     }>,
	 *     total: int,
	 *     page: int,
	 *     perPage: int
	 * }
	 */
	public function listCourses(
		int $userId,
		int $page = 1,
		int $perPage = 20,
		string $status = '',
		string $search = ''
	): array {
		$page    = max( 1, $page );
		$perPage = max( 1, min( self::MAX_PER_PAGE, $perPage > 0 ? $perPage : 20 ) );

		$statusFilter = trim( $status );
		$courseStatus = null;

		if ( '' !== $statusFilter ) {
			$courseStatus = CourseStatus::tryFrom( $statusFilter );
			if ( null === $courseStatus || CourseStatus::Trashed === $courseStatus ) {
				throw new ValidationException(
					'Invalid status.',
					array( 'status' => 'Status must be draft, published, or archived.' )
				);
			}
		}

		$searchTerm = trim( $search );
		$list       = $this->courses->list(
			$page,
			$perPage,
			$userId,
			$courseStatus,
			'' !== $searchTerm ? $searchTerm : null
		);

		$items = array();
		foreach ( $list->courses as $course ) {
			$items[] = array(
				'id'             => $course->id,
				'title'          => $course->title,
				'slug'           => $course->slug,
				'status'         => $course->status,
				'enrollmentType' => $course->enrollmentType,
				'lessonCount'    => $course->lessonCount,
				'studentCount'   => $course->studentCount,
				'updatedAt'      => $course->updatedAt,
			);
		}

		return array(
			'items'   => $items,
			'total'   => $list->total,
			'page'    => $list->page,
			'perPage' => $list->perPage,
		);
	}

	/**
	 * @return array{course: array<string, mixed>, sections: list<array<string, mixed>>}
	 */
	public function getCourse( int $courseId, int $userId ): array {
		try {
			$course    = $this->courses->get( $courseId, $userId );
			$structure = $this->structure->getStructure( $courseId, $userId );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Course not found.' );
		}

		$lessonIds = array();
		foreach ( $structure->sections as $section ) {
			foreach ( $section->lessons as $lesson ) {
				$lessonIds[] = $lesson->id;
			}
		}

		$quizzesByLesson = $this->quizRepository->outlineQuizzesByLessonIds( $lessonIds );
		$sections        = array();

		foreach ( $structure->sections as $section ) {
			$sectionArr = $section->toArray();
			$lessons    = array();

			foreach ( $sectionArr['lessons'] as $lesson ) {
				if ( ! is_array( $lesson ) ) {
					continue;
				}

				unset( $lesson['content'], $lesson['hasQuiz'], $lesson['primaryQuizId'] );
				$lessonId          = (int) ( $lesson['id'] ?? 0 );
				$lesson['quizIds'] = $this->quizIdsForLesson( $quizzesByLesson[ $lessonId ] ?? array() );
				$lessons[]         = $lesson;
			}

			$sectionArr['lessons'] = $lessons;
			$sections[]            = $sectionArr;
		}

		$courseData           = $course->toArray();
		$courseData['status'] = $this->aiStatus( (string) $course->status );

		return array(
			'course'   => $courseData,
			'sections' => $sections,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getLesson( int $lessonId, int $userId ): array {
		try {
			$lesson           = $this->lessons->get( $lessonId, $userId )->toArray();
			$lesson['status'] = $this->aiStatus( $this->lessons->postStatus( $lessonId ) );
			$byLesson         = $this->quizRepository->outlineQuizzesByLessonIds( array( $lessonId ) );
			$rows             = is_array( $byLesson ) ? ( $byLesson[ $lessonId ] ?? array() ) : array();
			$quizzes          = array();
			foreach ( $rows as $quiz ) {
				if ( ! is_array( $quiz ) ) {
					continue;
				}
				$quizzes[] = array(
					'id'     => (int) ( $quiz['id'] ?? 0 ),
					'title'  => (string) ( $quiz['title'] ?? '' ),
					'status' => $this->aiStatus( (string) ( $quiz['state'] ?? '' ) ),
				);
			}
			$lesson['quizzes'] = $quizzes;

			return $lesson;
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Lesson not found.' );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getQuiz( int $quizId, int $userId ): array {
		try {
			$data           = $this->quizzes->get( $quizId, $userId, false )->toArray();
			$data['status'] = $this->aiStatus( $this->quizzes->quizPostStatus( $quizId ) );
		} catch ( ForbiddenException $e ) {
			unset( $e );
			throw new NotFoundException( 'Quiz not found.' );
		}
		if ( ! isset( $data['questions'] ) || ! is_array( $data['questions'] ) ) {
			return $data;
		}

		foreach ( $data['questions'] as $index => $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}

			$data['questions'][ $index ] = $this->questionForAi( $question );
		}

		return $data;
	}

	/**
	 * Quiz ids attached to a lesson, including drafts the course viewer can see.
	 *
	 * @param list<array{id: int, lessonId: int, title: string, state: 'published'|'draft'|'other'}> $quizzes Outline rows.
	 * @return list<int>
	 */
	private function quizIdsForLesson( array $quizzes ): array {
		$ids = array();
		foreach ( $quizzes as $quiz ) {
			$id = (int) ( $quiz['id'] ?? 0 );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * @param array<string, mixed> $question Stored quiz question.
	 * @return array<string, mixed>
	 */
	private function questionForAi( array $question ): array {
		$type    = (string) ( $question['type'] ?? '' );
		$out     = array(
			'id'     => (int) ( $question['id'] ?? 0 ),
			'type'   => $type,
			'prompt' => (string) ( $question['prompt'] ?? '' ),
		);
		$options = isset( $question['options'] ) && is_array( $question['options'] )
			? array_values( array_map( 'strval', $question['options'] ) )
			: array();
		$media   = $this->optionMediaForAi( $question['optionMedia'] ?? array(), count( $options ) );
		$correct = isset( $question['correctAnswer'] ) ? (string) $question['correctAnswer'] : '';

		if ( 'essay' === $type ) {
			$out['settings'] = array(
				'submitMethod' => (string) ( $question['submitMethod'] ?? 'Text Box' ),
				'gradingMode'  => (string) ( $question['gradingMode'] ?? 'Not Graded, No Points Awarded' ),
				'points'       => (int) ( $question['points'] ?? 1 ),
			);

			return $out;
		}

		if ( 'true_false' === $type ) {
			$out['statements']   = TrueFalseDraft::statementsFromStored( $options, $correct );
			$out['option_media'] = $media;

			return $out;
		}

		$out['options']      = $options;
		$out['option_media'] = $media;
		if ( 'mcq_multi' === $type ) {
			$out['correct_answer'] = QuestionAnswerCodec::decodeMulti( $correct );
		} else {
			$out['correct_answer'] = $correct;
		}

		return $out;
	}

	/**
	 * Status words used by AI reads: draft, published, archived, or trash.
	 */
	private function aiStatus( string $status ): string {
		if ( in_array( $status, array( 'publish', 'published' ), true ) ) {
			return 'published';
		}
		if ( in_array( $status, array( 'trash', 'trashed' ), true ) ) {
			return 'trash';
		}
		if ( 'draft' === $status ) {
			return 'draft';
		}

		return $status;
	}

	/**
	 * @param mixed $media Stored option media.
	 * @return list<int|null>
	 */
	private function optionMediaForAi( mixed $media, int $count ): array {
		$out = array();
		for ( $index = 0; $index < $count; $index++ ) {
			$id    = is_array( $media ) && isset( $media[ $index ] ) ? (int) $media[ $index ] : 0;
			$out[] = $id > 0 ? $id : null;
		}

		return $out;
	}

	/**
	 * @return list<array{
	 *     id: int,
	 *     title: string,
	 *     status: string,
	 *     courseId: int,
	 *     courseTitle: string,
	 *     sectionId: int,
	 *     sectionTitle: string,
	 *     position: int
	 * }>
	 */
	public function searchLessons(
		int $userId,
		string $query,
		?int $courseId = null,
		int $limit = 10
	): array {
		$query = trim( $query );
		if ( '' === $query ) {
			throw new ValidationException(
				'Search query is required.',
				array( 'query' => 'Query must not be empty.' )
			);
		}

		return $this->lessons->search( $userId, $query, $courseId, $limit );
	}
}
