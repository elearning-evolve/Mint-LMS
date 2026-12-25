<?php
declare(strict_types=1);

namespace MintLMS\Application\AiEdit;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Application\Section\SectionService;

/**
 * AI publish, unpublish, trash, and restore. Status changes go through existing services.
 */
final class AiStatusContentService {

	public function __construct(
		private CourseService $courses,
		private LessonService $lessons,
		private QuizService $quizzes,
		private ?SectionService $sections = null,
	) {
	}

	/**
	 * Current status and parent links. Other instructors get not found.
	 *
	 * @return array<string, mixed>
	 */
	public function snapshot( string $objectType, int $objectId, int $userId ): array {
		$this->assertKnownType( $objectType, $objectId );

		try {
			if ( 'course' === $objectType ) {
				$course = $this->courses->get( $objectId, $userId );

				return array(
					'post_status' => $this->coursePostStatus( $course->status ),
				);
			}
			if ( 'lesson' === $objectType ) {
				$lesson = $this->lessons->get( $objectId, $userId );

				return array(
					'post_status' => $this->lessons->postStatus( $objectId ),
					'course_id'   => $lesson->courseId,
					'section_id'  => $lesson->sectionId,
				);
			}
			if ( 'quiz' === $objectType ) {
				$quiz = $this->quizzes->get( $objectId, $userId, false );

				return array(
					'post_status' => $this->quizzes->quizPostStatus( $objectId ),
					'lesson_id'   => $quiz->lessonId,
					'course_id'   => $quiz->courseId,
				);
			}
			if ( 'lesson_group' === $objectType ) {
				$group = $this->requireSections()->get( $objectId, $userId );

				return array(
					'course_id' => $group->courseId,
					'title'     => $group->title,
					'order'     => $group->sortOrder,
				);
			}

			$quizId = $this->quizzes->questionQuizId( $objectId );
			$quiz   = $this->quizzes->get( $quizId, $userId, false );

			return array(
				'post_status' => $this->quizzes->questionPostStatus( $objectId ),
				'quiz_id'     => $quiz->id,
				'lesson_id'   => $quiz->lessonId,
				'course_id'   => $quiz->courseId,
			);
		} catch ( ForbiddenException $e ) {
			unset( $e );
			if ( 'course' === $objectType ) {
				throw new NotFoundException( 'Course not found.' );
			}
			if ( 'lesson' === $objectType ) {
				throw new NotFoundException( 'Lesson not found.' );
			}
			if ( 'quiz' === $objectType ) {
				throw new NotFoundException( 'Quiz not found.' );
			}
			if ( 'lesson_group' === $objectType ) {
				throw new NotFoundException( 'Lesson group not found.' );
			}
			throw new NotFoundException( 'Question not found.' );
		}
	}

	/**
	 * @return array{
	 *     id: int,
	 *     object_type: string,
	 *     post_status: string,
	 *     published: array{lessons: int, quizzes: int, questions: int},
	 *     skipped: list<array<string, mixed>>,
	 *     changed: list<array{type: string, id: int, before_status: string, after_status: string}>
	 * }
	 */
	public function publish( string $objectType, int $objectId, int $userId, bool $includeDrafts ): array {
		$this->assertStatusType( $objectType );
		$before    = $this->snapshot( $objectType, $objectId, $userId );
		$skipped   = array();
		$changed   = array();
		$published = array(
			'lessons'   => 0,
			'quizzes'   => 0,
			'questions' => 0,
		);

		if ( 'course' === $objectType && $includeDrafts ) {
			$result    = $this->courses->publishIncludingDrafts( $objectId, $userId );
			$published = $result['published'];
			$skipped   = $result['skipped'];
			$changed   = $result['changed'];
		} elseif ( 'course' === $objectType ) {
			$course = $this->courses->publish( $objectId, $userId );
			if ( 'publish' !== $before['post_status'] && 'published' === $course->status ) {
				$changed[] = $this->change( 'course', $objectId, (string) $before['post_status'], 'publish' );
			}
		} elseif ( 'lesson' === $objectType ) {
			$this->lessons->publish( $objectId, $userId );
			if ( 'draft' === $before['post_status'] ) {
				$published['lessons'] = 1;
				$changed[]            = $this->change( 'lesson', $objectId, 'draft', 'publish' );
			}
		} elseif ( 'quiz' === $objectType ) {
			$result  = $this->quizzes->publish( $objectId, $userId );
			$skipped = $result['skipped'];
			$changed = $result['changed'];
			foreach ( $changed as $row ) {
				if ( 'quiz' === $row['type'] ) {
					++$published['quizzes'];
				}
				if ( 'question' === $row['type'] ) {
					++$published['questions'];
				}
			}
		} else {
			$this->quizzes->publishQuestion( $objectId, $userId );
			if ( 'draft' === $before['post_status'] ) {
				$published['questions'] = 1;
				$changed[]              = $this->change( 'question', $objectId, 'draft', 'publish' );
			}
		}

		$after = $this->snapshot( $objectType, $objectId, $userId );

		return array(
			'id'          => $objectId,
			'object_type' => $objectType,
			'post_status' => (string) $after['post_status'],
			'published'   => $published,
			'skipped'     => $skipped,
			'changed'     => $changed,
		);
	}

	/**
	 * @return array{id: int, object_type: string, post_status: string}
	 */
	public function unpublish( string $objectType, int $objectId, int $userId ): array {
		$this->assertStatusType( $objectType );
		$this->snapshot( $objectType, $objectId, $userId );

		if ( 'course' === $objectType ) {
			$this->courses->unpublish( $objectId, $userId );
		} elseif ( 'lesson' === $objectType ) {
			$this->lessons->unpublish( $objectId, $userId );
		} elseif ( 'quiz' === $objectType ) {
			$this->quizzes->unpublish( $objectId, $userId );
		} else {
			$this->quizzes->unpublishQuestion( $objectId, $userId );
		}

		$after = $this->snapshot( $objectType, $objectId, $userId );

		return array(
			'id'          => $objectId,
			'object_type' => $objectType,
			'post_status' => (string) $after['post_status'],
		);
	}

	/**
	 * @return array{id: int, object_type: string, post_status: string, children: list<array{type: string, id: int, previous_status: string}>}
	 */
	public function trash( string $objectType, int $objectId, int $userId ): array {
		$this->snapshot( $objectType, $objectId, $userId );

		$children = array();
		if ( 'lesson' === $objectType ) {
			$children = $this->quizzes->liveChildrenForLesson( $objectId );
		} elseif ( 'quiz' === $objectType ) {
			$children = $this->quizzes->liveChildrenForQuiz( $objectId );
		}

		if ( 'course' === $objectType ) {
			$this->courses->trash( $objectId, $userId );
		} elseif ( 'lesson' === $objectType ) {
			$this->lessons->trash( $objectId, $userId );
		} elseif ( 'quiz' === $objectType ) {
			$this->quizzes->trash( $objectId, $userId );
		} elseif ( 'lesson_group' === $objectType ) {
			$this->requireSections()->deleteEmpty( $objectId, $userId );

			return array(
				'id'          => $objectId,
				'object_type' => $objectType,
				'post_status' => '',
				'children'    => array(),
			);
		} else {
			$quizId = $this->quizzes->questionQuizId( $objectId );
			$this->quizzes->trashQuestion( $quizId, $objectId, $userId );
		}

		return array(
			'id'          => $objectId,
			'object_type' => $objectType,
			'post_status' => 'trash',
			'children'    => $children,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function restore( string $objectType, int $objectId, int $userId ): array {
		$this->assertStatusType( $objectType );
		$this->snapshot( $objectType, $objectId, $userId );

		if ( 'course' === $objectType ) {
			$this->courses->restore( $objectId, $userId );
		} elseif ( 'lesson' === $objectType ) {
			$this->lessons->restore( $objectId, $userId );
		} elseif ( 'quiz' === $objectType ) {
			$this->quizzes->restore( $objectId, $userId );
		} else {
			$this->quizzes->restoreQuestion( $objectId, $userId );
		}

		$after = $this->snapshot( $objectType, $objectId, $userId );

		return array(
			'id'          => $objectId,
			'object_type' => $objectType,
			'post_status' => (string) $after['post_status'],
			'course_id'   => $after['course_id'] ?? null,
			'section_id'  => $after['section_id'] ?? null,
			'lesson_id'   => $after['lesson_id'] ?? null,
			'quiz_id'     => $after['quiz_id'] ?? null,
		);
	}

	private function assertKnownType( string $objectType, int $objectId ): void {
		if ( $objectId <= 0 || ! in_array( $objectType, array( 'course', 'lesson', 'quiz', 'question', 'lesson_group' ), true ) ) {
			throw new ValidationException( 'unknown_item', array( 'object' => 'invalid' ) );
		}
	}

	private function assertStatusType( string $objectType ): void {
		if ( 'lesson_group' === $objectType ) {
			throw new ValidationException( 'unknown_item', array( 'object' => 'invalid' ) );
		}
	}

	private function requireSections(): SectionService {
		if ( null === $this->sections ) {
			throw new ValidationException( 'ai_status_unavailable', array( 'ai' => 'unavailable' ) );
		}

		return $this->sections;
	}

	private function coursePostStatus( string $status ): string {
		return match ( $status ) {
			'published' => 'publish',
			'trashed'   => 'trash',
			default     => $status,
		};
	}

	/**
	 * @return array{type: string, id: int, before_status: string, after_status: string}
	 */
	private function change( string $type, int $id, string $before, string $after ): array {
		return array(
			'type'          => $type,
			'id'            => $id,
			'before_status' => $before,
			'after_status'  => $after,
		);
	}
}
