<?php
declare(strict_types=1);

namespace MintLMS\Application\Course;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Content\ContentPublishReadiness;
use MintLMS\Application\Contract\AdminDashboardRepositoryInterface;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ContentStatusRefreshInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Course\Dto\CourseDto;
use MintLMS\Application\Course\Dto\CourseListDto;
use MintLMS\Application\Course\Dto\CreateCourseDto;
use MintLMS\Application\Course\Dto\UpdateCourseDto;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Event\DomainEventPublisher;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseSettings;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Event\CoursePublished;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Shared\Clock;

final class CourseService {

	private const MAX_PER_PAGE = 100;

	private const DEFAULT_PER_PAGE = 20;

	public function __construct(
		private CourseRepositoryInterface $repository,
		private AuthorizationInterface $authorization,
		private Clock $clock,
		private ?AdminDashboardRepositoryInterface $dashboardRepository = null,
		private ?UserLookupInterface $users = null,
		private ?DomainEventPublisher $events = null,
		private ?LessonRepositoryInterface $lessonRepository = null,
		private ?QuizRepositoryInterface $quizRepository = null,
		private ?ContentStatusRefreshInterface $progressRefresh = null,
		private ?ContentPublishReadiness $publishReadiness = null,
	) {
	}

	public function create( CreateCourseDto $dto, int $userId ): CourseDto {
		if ( ! $this->authorization->canCreateCourse( $userId ) ) {
			throw new ForbiddenException();
		}

		$title = trim( $dto->title );
		if ( '' === $title ) {
			throw new ValidationException( 'Validation failed.', array( 'title' => 'Title is required.' ) );
		}

		$slug = null !== $dto->slug ? $this->normalizeSlug( $dto->slug ) : $this->generateUniqueSlug( $title );
		$this->assertValidSlug( $slug );

		if ( null !== $this->repository->findBySlug( $slug ) ) {
			throw new ValidationException( 'Validation failed.', array( 'slug' => 'Slug is already in use.' ) );
		}

		$now = $this->clock->now();

		$course = new Course(
			0,
			$title,
			$slug,
			$dto->description,
			$dto->featuredImageId,
			CourseStatus::Draft,
			$dto->enrollmentType,
			$userId,
			$now,
			$now,
			CourseSettings::defaults(),
		);

		return CourseDto::fromCourse( $this->repository->save( $course ) );
	}

	public function update( int $id, UpdateCourseDto $dto, int $userId ): CourseDto {
		$course = $this->findCourseOrFail( $id );

		if ( ! $this->authorization->canEditCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		$title       = null !== $dto->title ? trim( $dto->title ) : $course->title;
		$slug        = null !== $dto->slug ? $this->normalizeSlug( $dto->slug ) : $course->slug;
		$description = null !== $dto->description ? $dto->description : $course->description;
		$imageId     = $dto->updateFeaturedImage ? $dto->featuredImageId : $course->featuredImageId;
		$enrollment  = null !== $dto->enrollmentType ? $dto->enrollmentType : $course->enrollmentType;
		$status      = null !== $dto->status ? $dto->status : $course->status;
		$settings    = $course->settings->with(
			$dto->emailOnPublish,
			$dto->studentComplete,
			$dto->certificate,
		);

		$settingsPatch = array();
		if ( null !== $dto->progression ) {
			$settingsPatch['progression'] = $dto->progression;
		}
		if ( null !== $dto->expireAccess ) {
			$settingsPatch['expireAccess'] = $dto->expireAccess;
		}
		if ( null !== $dto->expireAccessDays ) {
			$settingsPatch['expireAccessDays'] = $dto->expireAccessDays;
		}
		if ( null !== $dto->prerequisitesEnabled ) {
			$settingsPatch['prerequisitesEnabled'] = $dto->prerequisitesEnabled;
		}
		if ( null !== $dto->prerequisiteCourseIds ) {
			$settingsPatch['prerequisiteCourseIds'] = array_values(
				array_filter(
					array_map( 'intval', $dto->prerequisiteCourseIds ),
					static fn( int $id ): bool => $id > 0 && $id !== $course->id
				)
			);
		}
		if ( null !== $dto->prerequisiteCompare ) {
			$settingsPatch['prerequisiteCompare'] = $dto->prerequisiteCompare;
		}
		if ( $dto->clearAccessStartAt ) {
			$settingsPatch['accessStartAt'] = null;
		} elseif ( null !== $dto->accessStartAt ) {
			$settingsPatch['accessStartAt'] = $dto->accessStartAt;
		}
		if ( $dto->clearAccessEndAt ) {
			$settingsPatch['accessEndAt'] = null;
		} elseif ( null !== $dto->accessEndAt ) {
			$settingsPatch['accessEndAt'] = $dto->accessEndAt;
		}
		if ( null !== $dto->seatLimit ) {
			$settingsPatch['seatLimit'] = $dto->seatLimit;
		}
		if ( null !== $dto->materialsEnabled ) {
			$settingsPatch['materialsEnabled'] = $dto->materialsEnabled;
		}
		if ( null !== $dto->materialsContent ) {
			$settingsPatch['materialsContent'] = $dto->materialsContent;
		}
		if ( null !== $dto->lessonListVisibility ) {
			$settingsPatch['lessonListVisibility'] = $dto->lessonListVisibility;
		}
		if ( null !== $dto->paginationEnabled ) {
			$settingsPatch['paginationEnabled'] = $dto->paginationEnabled;
		}
		if ( null !== $dto->lessonsPerPage ) {
			$settingsPatch['lessonsPerPage'] = $dto->lessonsPerPage;
		}
		if ( null !== $dto->groupsPerPage ) {
			$settingsPatch['groupsPerPage'] = $dto->groupsPerPage;
		}
		if ( null !== $dto->completionRedirect ) {
			$settingsPatch['completionRedirect'] = $dto->completionRedirect;
		}
		if ( null !== $dto->pointsOnComplete ) {
			$settingsPatch['pointsOnComplete'] = $dto->pointsOnComplete;
		}
		if ( array() !== $settingsPatch ) {
			$settings = $settings->merge( $settingsPatch );
		}
		$wasPublished = CourseStatus::Published === $course->status;

		if ( null !== $imageId && $imageId <= 0 ) {
			$imageId = null;
		}

		if ( '' === $title ) {
			throw new ValidationException( 'Validation failed.', array( 'title' => 'Title is required.' ) );
		}

		$this->assertValidSlug( $slug );

		if ( $slug !== $course->slug ) {
			$existing = $this->repository->findBySlug( $slug );
			if ( null !== $existing && $existing->id !== $course->id ) {
				throw new ValidationException( 'Validation failed.', array( 'slug' => 'Slug is already in use.' ) );
			}
		}

		$updated = new Course(
			$course->id,
			$title,
			$slug,
			$description,
			$imageId,
			$status,
			$enrollment,
			$course->authorId,
			$course->createdAt,
			$this->clock->now(),
			$settings,
		);

		$saved = $this->repository->save( $updated );

		if ( ! $wasPublished && CourseStatus::Published === $saved->status && $saved->settings->emailOnPublish ) {
			$this->dispatchPublished( $saved->id );
		}

		return CourseDto::fromCourse( $saved );
	}

	public function delete( int $id, int $userId ): void {
		$course = $this->findCourseOrFail( $id );

		if ( ! $this->authorization->canDeleteCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		$this->repository->delete( $course->id );
	}

	public function trash( int $id, int $userId ): CourseDto {
		$course = $this->findCourseOrFail( $id );

		if ( ! $this->authorization->canDeleteCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		if ( CourseStatus::Trashed === $course->status ) {
			return CourseDto::fromCourse( $course );
		}

		$trashed = new Course(
			$course->id,
			$course->title,
			$course->slug,
			$course->description,
			$course->featuredImageId,
			CourseStatus::Trashed,
			$course->enrollmentType,
			$course->authorId,
			$course->createdAt,
			$this->clock->now(),
			$course->settings,
		);

		return CourseDto::fromCourse( $this->repository->save( $trashed ) );
	}

	public function restore( int $id, int $userId ): CourseDto {
		$course = $this->findCourseOrFail( $id );

		if ( ! $this->authorization->canEditCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		if ( CourseStatus::Trashed !== $course->status ) {
			return CourseDto::fromCourse( $course );
		}

		$restored = new Course(
			$course->id,
			$course->title,
			$course->slug,
			$course->description,
			$course->featuredImageId,
			CourseStatus::Draft,
			$course->enrollmentType,
			$course->authorId,
			$course->createdAt,
			$this->clock->now(),
			$course->settings,
		);

		return CourseDto::fromCourse( $this->repository->save( $restored ) );
	}

	public function get( int $id, int $userId ): CourseDto {
		$course = $this->findCourseOrFail( $id );

		if ( ! $this->authorization->canViewCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		$stats = null;
		if ( null !== $this->dashboardRepository ) {
			$batch = $this->dashboardRepository->getCourseStatsBatch( array( $id ) );
			$stats = $batch[ $id ] ?? null;
		}

		$authorName = '';
		if ( null !== $this->users ) {
			$authorName = (string) ( $this->users->getDisplayName( $course->authorId ) ?? '' );
		}

		return CourseDto::fromCourse( $course, $stats, $authorName );
	}

	public function getPublished( int $id ): ?CourseDto {
		$course = $this->repository->findById( $id );

		if ( null === $course || CourseStatus::Published !== $course->status ) {
			return null;
		}

		return CourseDto::fromCourse( $course );
	}

	public function list( int $page, int $perPage, int $userId, ?CourseStatus $status = null, ?string $search = null ): CourseListDto {
		if ( ! $this->authorization->canListCourses( $userId ) ) {
			throw new ForbiddenException();
		}

		$page    = max( 1, $page );
		$perPage = max( 1, min( self::MAX_PER_PAGE, $perPage > 0 ? $perPage : self::DEFAULT_PER_PAGE ) );

		$authorId = $this->authorization->canViewAllCourses( $userId ) ? null : $userId;

		$result = $this->repository->list( $page, $perPage, $authorId, $status, $search );

		$allTotal       = $this->repository->list( 1, 1, $authorId, null, null )['total'];
		$publishedTotal = $this->repository->list( 1, 1, $authorId, CourseStatus::Published, null )['total'];
		$draftTotal     = $this->repository->list( 1, 1, $authorId, CourseStatus::Draft, null )['total'];
		$archivedTotal  = $this->repository->list( 1, 1, $authorId, CourseStatus::Archived, null )['total'];

		$trashTotal = 0;
		if ( CourseStatus::Trashed !== $status ) {
			$trashResult = $this->repository->list( 1, 1, $authorId, CourseStatus::Trashed, null );
			$trashTotal  = $trashResult['total'];
		} else {
			$trashTotal = $result['total'];
		}

		$courseIds = array_map( static fn( Course $course ): int => $course->id, $result['courses'] );
		$stats     = array();

		if ( null !== $this->dashboardRepository && array() !== $courseIds ) {
			$stats = $this->dashboardRepository->getCourseStatsBatch( $courseIds );
		}

		$users   = $this->users;
		$courses = array_map(
			static function ( Course $course ) use ( $stats, $users ): CourseDto {
				$authorName = '';
				if ( null !== $users ) {
					$authorName = (string) ( $users->getDisplayName( $course->authorId ) ?? '' );
				}

				return CourseDto::fromCourse(
					$course,
					$stats[ $course->id ] ?? null,
					$authorName
				);
			},
			$result['courses']
		);

		return new CourseListDto(
			$courses,
			$result['total'],
			$page,
			$perPage,
			$trashTotal,
			$allTotal,
			$publishedTotal,
			$draftTotal,
			$archivedTotal,
		);
	}

	public function publish( int $id, int $userId ): CourseDto {
		$course = $this->findCourseOrFail( $id );

		if ( ! $this->authorization->canPublishCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		if ( CourseStatus::Published === $course->status ) {
			return CourseDto::fromCourse( $this->repository->save( $course ) );
		}

		$published = new Course(
			$course->id,
			$course->title,
			$course->slug,
			$course->description,
			$course->featuredImageId,
			CourseStatus::Published,
			$course->enrollmentType,
			$course->authorId,
			$course->createdAt,
			$this->clock->now(),
			$course->settings,
		);

		$saved = $this->repository->save( $published );

		if ( $saved->settings->emailOnPublish ) {
			$this->dispatchPublished( $saved->id );
		}

		return CourseDto::fromCourse( $saved );
	}

	/**
	 * Set a published course back to draft. Lessons, quizzes, and questions stay as they are.
	 */
	public function unpublish( int $id, int $userId ): CourseDto {
		$course = $this->findCourseOrFail( $id );

		if ( ! $this->authorization->canPublishCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		if ( CourseStatus::Published !== $course->status ) {
			return CourseDto::fromCourse( $course );
		}

		$draft = new Course(
			$course->id,
			$course->title,
			$course->slug,
			$course->description,
			$course->featuredImageId,
			CourseStatus::Draft,
			$course->enrollmentType,
			$course->authorId,
			$course->createdAt,
			$this->clock->now(),
			$course->settings,
		);

		return CourseDto::fromCourse( $this->repository->save( $draft ) );
	}

	/**
	 * Draft lessons, quizzes, and questions attached to this course.
	 * Archived and trashed items are not counted.
	 *
	 * @return array{lessons: int, quizzes: int, questions: int}
	 */
	public function draftCounts( int $courseId, int $userId ): array {
		$course = $this->findCourseOrFail( $courseId );
		if ( ! $this->authorization->canViewCourse( $userId, $course->authorId ) ) {
			throw new ForbiddenException();
		}

		$outline = $this->courseDraftOutline( $courseId );

		return array(
			'lessons'   => count( $outline['lessons'] ),
			'quizzes'   => count( $outline['quizzes'] ),
			'questions' => count( $outline['questions'] ),
		);
	}

	/**
	 * Publish the course, then permitted valid drafts attached to it.
	 *
	 * @return array{
	 *     course: CourseDto,
	 *     published: array{lessons: int, quizzes: int, questions: int},
	 *     skipped: list<array{id: int, type: string, title: string, reason: string, count?: int}>,
	 *     changed: list<array{type: string, id: int, before_status: string, after_status: string}>
	 * }
	 */
	public function publishIncludingDrafts( int $id, int $userId ): array {
		$courseBefore = $this->findCourseOrFail( $id )->status;
		$courseDto    = $this->publish( $id, $userId );
		$outline      = $this->courseDraftOutline( $id );
		$readiness    = $this->readiness();

		$published = array(
			'lessons'   => 0,
			'quizzes'   => 0,
			'questions' => 0,
		);
		$skipped   = array();
		$changed   = array();
		if ( CourseStatus::Published !== $courseBefore && 'published' === $courseDto->status ) {
			$changed[] = array(
				'type'          => 'course',
				'id'            => $id,
				'before_status' => $this->coursePostStatus( $courseBefore ),
				'after_status'  => 'publish',
			);
		}

		if ( null !== $this->progressRefresh ) {
			$this->progressRefresh->beginCourseRefreshBatch( $id );
		}

		try {
			foreach ( $outline['lessons'] as $lesson ) {
				$lessonId = (int) $lesson['id'];
				if ( null === $readiness || ! $readiness->canPublishItem( $userId, $lessonId ) ) {
					$skipped[] = $this->skippedItem( $lessonId, 'lesson', (string) $lesson['title'], ContentPublishReadiness::REASON_CANNOT_PUBLISH );
					continue;
				}
				if ( null !== $this->lessonRepository && $this->lessonRepository->publishDraft( $lessonId ) ) {
					++$published['lessons'];
					$changed[] = $this->statusChange( 'lesson', $lessonId, 'draft', 'publish' );
				} else {
					$skipped[] = $this->skippedItem( $lessonId, 'lesson', (string) $lesson['title'], ContentPublishReadiness::REASON_PUBLISH_FAILED );
				}
			}

			$quizIds = array();
			foreach ( $outline['questionsByQuiz'] as $quizId => $rows ) {
				unset( $rows );
				$quizIds[] = (int) $quizId;
			}
			foreach ( $outline['quizzes'] as $quiz ) {
				$quizIds[] = (int) $quiz['id'];
			}
			$quizIds          = array_values( array_unique( array_filter( $quizIds ) ) );
			$questionsByQuiz  = null !== $readiness ? $readiness->questionsByQuizIds( $quizIds ) : array();
			$handledQuestions = array();
			$draftQuizIds     = array();

			foreach ( $outline['quizzes'] as $quiz ) {
				$quizId                  = (int) $quiz['id'];
				$draftQuizIds[ $quizId ] = true;
				$title                   = (string) $quiz['title'];
				if ( null === $readiness || ! $readiness->canPublishItem( $userId, $quizId ) ) {
					$skipped[] = $this->skippedItem( $quizId, 'quiz', $title, ContentPublishReadiness::REASON_CANNOT_PUBLISH );
					$this->skipDraftQuestions( $questionsByQuiz[ $quizId ] ?? array(), $handledQuestions, $skipped, $userId );
					continue;
				}

				$questions  = $questionsByQuiz[ $quizId ] ?? array();
				$incomplete = $readiness->quizIncompleteCount( $questions );
				if ( $incomplete > 0 ) {
					$skip          = $this->skippedItem( $quizId, 'quiz', $title, ContentPublishReadiness::REASON_QUIZ_INCOMPLETE );
					$skip['count'] = $incomplete;
					$skipped[]     = $skip;
					$this->skipDraftQuestions( $questions, $handledQuestions, $skipped, $userId );
					continue;
				}

				if ( null !== $this->quizRepository && $this->quizRepository->publishQuiz( $quizId ) ) {
					++$published['quizzes'];
					$changed[]               = $this->statusChange( 'quiz', $quizId, 'draft', 'publish' );
					$cascade                 = $readiness->publishReadyDraftQuestions( $userId, $questions );
					$published['questions'] += count( $cascade['published'] );
					foreach ( $cascade['published'] as $questionId ) {
						$handledQuestions[ $questionId ] = true;
						$changed[]                       = $this->statusChange( 'question', (int) $questionId, 'draft', 'publish' );
					}
					foreach ( $cascade['skipped'] as $item ) {
						$handledQuestions[ (int) $item['id'] ] = true;
						$skipped[]                             = $item;
					}
				} else {
					$skipped[] = $this->skippedItem( $quizId, 'quiz', $title, ContentPublishReadiness::REASON_PUBLISH_FAILED );
					$this->skipDraftQuestions( $questions, $handledQuestions, $skipped, $userId );
				}
			}

			$remainingIds = array();
			foreach ( $outline['questions'] as $question ) {
				$questionId = (int) $question['id'];
				$quizId     = (int) $question['quizId'];
				if ( isset( $handledQuestions[ $questionId ] ) || isset( $draftQuizIds[ $quizId ] ) ) {
					continue;
				}
				$remainingIds[] = $questionId;
			}
			$remainingFields = null !== $readiness ? $readiness->questionFieldsByIds( $remainingIds ) : array();

			foreach ( $outline['questions'] as $question ) {
				$questionId = (int) $question['id'];
				if ( isset( $handledQuestions[ $questionId ] ) ) {
					continue;
				}

				$title  = (string) $question['title'];
				$quizId = (int) $question['quizId'];
				if ( isset( $draftQuizIds[ $quizId ] ) ) {
					continue;
				}

				if ( null === $readiness || ! $readiness->canPublishItem( $userId, $questionId ) ) {
					$skipped[] = $this->skippedItem( $questionId, 'question', $title, ContentPublishReadiness::REASON_CANNOT_PUBLISH );
					continue;
				}

				$fields = $remainingFields[ $questionId ] ?? array(
					'prompt'            => '',
					'answerTypePending' => false,
				);
				$reason = $readiness->questionBlockReason( $fields );
				if ( null !== $reason ) {
					$skipped[] = $this->skippedItem( $questionId, 'question', $title, $reason );
					continue;
				}

				if ( null !== $this->quizRepository && $this->quizRepository->publishQuestion( $questionId ) ) {
					++$published['questions'];
					$changed[] = $this->statusChange( 'question', $questionId, 'draft', 'publish' );
				} else {
					$skipped[] = $this->skippedItem( $questionId, 'question', $title, ContentPublishReadiness::REASON_PUBLISH_FAILED );
				}
			}
		} finally {
			if ( null !== $this->progressRefresh ) {
				$this->progressRefresh->endCourseRefreshBatch( $id );
			}
		}

		return array(
			'course'    => $courseDto,
			'published' => $published,
			'skipped'   => $skipped,
			'changed'   => $changed,
		);
	}

	/**
	 * @return array{type: string, id: int, before_status: string, after_status: string}
	 */
	private function statusChange( string $type, int $id, string $before, string $after ): array {
		return array(
			'type'          => $type,
			'id'            => $id,
			'before_status' => $before,
			'after_status'  => $after,
		);
	}

	private function coursePostStatus( CourseStatus $status ): string {
		return match ( $status ) {
			CourseStatus::Published => 'publish',
			CourseStatus::Trashed   => 'trash',
			CourseStatus::Archived  => 'mint-archived',
			CourseStatus::Draft     => 'draft',
		};
	}

	/**
	 * @return array{
	 *     lessons: list<array{id: int, title: string, authorId: int}>,
	 *     quizzes: list<array{id: int, title: string, authorId: int}>,
	 *     questions: list<array{id: int, title: string, authorId: int, quizId: int}>,
	 *     questionsByQuiz: array<int, list<array{id: int, text: string, authorId: int, state: string}>>
	 * }
	 */
	private function courseDraftOutline( int $courseId ): array {
		$empty = array(
			'lessons'         => array(),
			'quizzes'         => array(),
			'questions'       => array(),
			'questionsByQuiz' => array(),
		);

		if ( null === $this->lessonRepository || null === $this->quizRepository ) {
			return $empty;
		}

		$lessonRows = $this->lessonRepository->outlineByCourseId( $courseId );
		$lessonIds  = array();
		$lessons    = array();
		foreach ( $lessonRows as $lesson ) {
			$lessonId    = (int) $lesson['id'];
			$lessonIds[] = $lessonId;
			if ( 'draft' === $lesson['state'] ) {
				$lessons[] = array(
					'id'       => $lessonId,
					'title'    => (string) $lesson['title'],
					'authorId' => (int) $lesson['authorId'],
				);
			}
		}

		$quizzesByLesson = $this->quizRepository->outlineQuizzesByLessonIds( $lessonIds );
		$quizIds         = array();
		$quizzes         = array();
		foreach ( $quizzesByLesson as $rows ) {
			foreach ( $rows as $quiz ) {
				$quizId    = (int) $quiz['id'];
				$quizIds[] = $quizId;
				if ( 'draft' === $quiz['state'] ) {
					$quizzes[] = array(
						'id'       => $quizId,
						'title'    => (string) $quiz['title'],
						'authorId' => (int) ( $quiz['authorId'] ?? 0 ),
					);
				}
			}
		}

		$questionsByQuiz = $this->quizRepository->outlineQuestionsByQuizIds( $quizIds );
		$questions       = array();
		foreach ( $questionsByQuiz as $quizId => $rows ) {
			foreach ( $rows as $question ) {
				if ( 'draft' !== ( $question['state'] ?? '' ) ) {
					continue;
				}
				$questions[] = array(
					'id'       => (int) $question['id'],
					'title'    => (string) $question['text'],
					'authorId' => (int) ( $question['authorId'] ?? 0 ),
					'quizId'   => (int) $quizId,
				);
			}
		}

		return array(
			'lessons'         => $lessons,
			'quizzes'         => $quizzes,
			'questions'       => $questions,
			'questionsByQuiz' => $questionsByQuiz,
		);
	}

	private function readiness(): ?ContentPublishReadiness {
		if ( null !== $this->publishReadiness ) {
			return $this->publishReadiness;
		}

		if ( null === $this->quizRepository ) {
			return null;
		}

		return new ContentPublishReadiness( $this->authorization, $this->quizRepository );
	}

	/**
	 * Leave draft questions unpublished when their draft quiz did not publish.
	 *
	 * @param list<array{id: int, title: string, prompt: string, state: string, answerTypePending: bool}> $questions Quiz questions.
	 * @param array<int, true>                                                                              $handled   Question ids already decided.
	 * @param list<array{id: int, type: string, title: string, reason: string, count?: int}>                 $skipped   Skipped items.
	 */
	private function skipDraftQuestions( array $questions, array &$handled, array &$skipped, int $userId ): void {
		$readiness = $this->readiness();
		foreach ( $questions as $question ) {
			if ( 'draft' !== ( $question['state'] ?? '' ) ) {
				continue;
			}
			$questionId = (int) ( $question['id'] ?? 0 );
			if ( $questionId <= 0 || isset( $handled[ $questionId ] ) ) {
				continue;
			}
			$handled[ $questionId ] = true;
			$reason                 = ContentPublishReadiness::REASON_PUBLISH_FAILED;
			if ( null !== $readiness && ! $readiness->canPublishItem( $userId, $questionId ) ) {
				$reason = ContentPublishReadiness::REASON_CANNOT_PUBLISH;
			} elseif ( null !== $readiness ) {
				$block = $readiness->questionBlockReason( $question );
				if ( null !== $block ) {
					$reason = $block;
				}
			}
			$skipped[] = $this->skippedItem( $questionId, 'question', (string) ( $question['title'] ?? '' ), $reason );
		}
	}

	/**
	 * @return array{id: int, type: string, title: string, reason: string}
	 */
	private function skippedItem( int $id, string $type, string $title, string $reason ): array {
		return array(
			'id'     => $id,
			'type'   => $type,
			'title'  => $title,
			'reason' => $reason,
		);
	}

	private function dispatchPublished( int $courseId ): void {
		if ( null === $this->events ) {
			return;
		}

		$this->events->publish(
			new CoursePublished(
				$courseId,
				$this->clock->now(),
			)
		);
	}

	private function findCourseOrFail( int $id ): Course {
		$course = $this->repository->findById( $id );

		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		return $course;
	}

	private function generateUniqueSlug( string $title ): string {
		$base = $this->normalizeSlug( $title );

		if ( '' === $base ) {
			$base = 'course';
		}

		$slug    = $base;
		$counter = 1;

		while ( null !== $this->repository->findBySlug( $slug ) ) {
			$slug = $base . '-' . $counter;
			++$counter;
		}

		return $slug;
	}

	private function normalizeSlug( string $slug ): string {
		$slug = strtolower( trim( $slug ) );
		$slug = (string) preg_replace( '/[^a-z0-9-]+/', '-', $slug );
		$slug = (string) preg_replace( '/-+/', '-', $slug );

		return trim( $slug, '-' );
	}

	private function assertValidSlug( string $slug ): void {
		if ( '' === $slug ) {
			throw new ValidationException( 'Validation failed.', array( 'slug' => 'Slug is required.' ) );
		}

		if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
			throw new ValidationException(
				'Validation failed.',
				array( 'slug' => 'Slug may only contain lowercase letters, numbers, and hyphens.' )
			);
		}
	}
}
