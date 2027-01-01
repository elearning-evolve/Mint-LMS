<?php
declare(strict_types=1);

namespace MintLMS\Application\Student;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\QuizStudentQueryInterface;
use MintLMS\Application\Course\Dto\CourseStructureDto;
use MintLMS\Application\Course\Dto\CourseStructureLessonDto;
use MintLMS\Application\Course\Dto\CourseStructureSectionDto;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Quiz\Dto\QuizDto;
use MintLMS\Application\Quiz\QuestionAnswerCodec;
use MintLMS\Application\Student\Dto\StudentCatalogCourseDto;
use MintLMS\Application\Student\Dto\StudentCourseCompletionStatsDto;
use MintLMS\Application\Student\Dto\StudentCourseItemDto;
use MintLMS\Application\Student\Dto\StudentCourseOverviewDto;
use MintLMS\Application\Student\Dto\StudentDashboardComingUpDto;
use MintLMS\Application\Student\Dto\StudentDashboardContinueDto;
use MintLMS\Application\Student\Dto\StudentDashboardCourseCardDto;
use MintLMS\Application\Student\Dto\StudentDashboardDto;
use MintLMS\Application\Student\Dto\StudentDashboardStepDto;
use MintLMS\Application\Student\Dto\StudentDashboardWeekDayDto;
use MintLMS\Application\Student\Dto\StudentPlayerContextDto;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseAccessRules;
use MintLMS\Domain\Course\CourseLessonSequence;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Drip\DripAccessEvaluator;
use MintLMS\Domain\Enrollment\Enrollment;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Progress\ProgressSummary;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;

final class StudentExperienceService {

	private const MAX_COURSES = 100;

	/**
	 * @var array{
	 *   courseId: int,
	 *   lessonStates: array<int, string>,
	 *   quizzesByLesson: array<int, list<array{id: int, lessonId: int, title: string, state: string}>>,
	 *   questionCounts: array<int, array{published: int, draft: int}>,
	 *   questionsByQuiz: array<int, list<array{id: int, text: string, state: string}>>
	 * }|null
	 */
	private ?array $editorContentBatch = null;

	public function __construct(
		private CourseRepositoryInterface $courseRepository,
		private SectionRepositoryInterface $sectionRepository,
		private EnrollmentRepositoryInterface $enrollmentRepository,
		private ProgressRepositoryInterface $progressRepository,
		private Clock $clock,
		private ?QuizStudentQueryInterface $quizService = null,
		private ?AuthorizationInterface $authorization = null,
		private ?LessonRepositoryInterface $lessonRepository = null,
		private ?QuizRepositoryInterface $quizRepository = null,
		private ?\MintLMS\Application\Certificate\CertificateService $certificateService = null,
	) {
	}

	/**
	 * @return list<StudentCourseItemDto>
	 */
	/**
	 * Course to open when the player URL has no course id.
	 * Only when the learner has exactly one visible enrollment, so we never
	 * guess between courses.
	 */
	public function resolveEnrolledCourseId( int $userId ): int {
		if ( $userId <= 0 ) {
			return 0;
		}

		$result    = $this->enrollmentRepository->listByUser( $userId, 1, self::MAX_COURSES, null );
		$courseIds = array();

		foreach ( $result['enrollments'] as $enrollment ) {
			if ( EnrollmentStatus::Cancelled === $enrollment->status ) {
				continue;
			}

			$course = $this->courseRepository->findById( $enrollment->courseId );
			if ( null === $course || ! $this->isCourseVisibleInStudentLibrary( $course->status ) ) {
				continue;
			}

			$courseIds[ $course->id ] = $course->id;
		}

		if ( 1 !== count( $courseIds ) ) {
			return 0;
		}

		return (int) array_key_first( $courseIds );
	}

	/**
	 * @return list<StudentCourseItemDto>
	 */
	public function getDashboardCourses( int $userId ): array {
		if ( $userId <= 0 ) {
			return array();
		}

		$items = $this->buildCourseItems( $userId );

		return array_values(
			array_filter(
				$items,
				static fn( StudentCourseItemDto $item ): bool => ! $item->isComplete
			)
		);
	}

	/**
	 * @return list<StudentCourseItemDto>
	 */
	public function getMyCourses( int $userId, string $filter = 'all' ): array {
		if ( $userId <= 0 ) {
			return array();
		}

		$items = $this->buildCourseItems( $userId );

		return match ( $filter ) {
			'in_progress' => array_values(
				array_filter(
					$items,
					static fn( StudentCourseItemDto $item ): bool => ! $item->isComplete
				)
			),
			'completed' => array_values(
				array_filter(
					$items,
					static fn( StudentCourseItemDto $item ): bool => $item->isComplete
				)
			),
			default => $items,
		};
	}

	/**
	 * My Learning dashboard: continue hero, stats, weekly chart, courses, next steps, coming up.
	 * All numbers come from enrollments, lesson completions, and quiz attempts.
	 */
	public function getStudentDashboard(
		int $userId,
		string $playerUrl,
		string $catalogUrl,
		?string $myCoursesUrl = null,
	): StudentDashboardDto {
		$user = get_userdata( $userId );
		if ( ! $user instanceof \WP_User ) {
			$user = wp_get_current_user();
		}

		$displayName = '' !== (string) $user->display_name ? (string) $user->display_name : (string) $user->user_login;
		$firstName   = '' !== (string) $user->first_name ? (string) $user->first_name : $displayName;
		$dateLabel   = function_exists( 'wp_date' )
			? (string) wp_date( 'l, j F' )
			: gmdate( 'l, j F' );

		$tz            = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$nowLocal      = $this->clock->now()->setTimezone( $tz );
		$todayKey      = $nowLocal->format( 'Y-m-d' );
		$dow           = (int) $nowLocal->format( 'N' );
		$thisWeekStart = $nowLocal->setTime( 0, 0, 0 )->modify( '-' . ( $dow - 1 ) . ' days' );
		$nextWeekStart = $thisWeekStart->modify( '+7 days' );
		$lastWeekStart = $thisWeekStart->modify( '-7 days' );

		// Bounds keep site TZ so repository can convert to UTC for storage compare
		// and bucket completions onto local calendar days for the chart.
		$dayCounts = $this->progressRepository->countLessonCompletionsByDay(
			$userId,
			$lastWeekStart,
			$nextWeekStart
		);

		$thisWeekDays  = $this->buildWeekDayDtos( $thisWeekStart, $dayCounts, $todayKey );
		$lastWeekDays  = $this->buildWeekDayDtos( $lastWeekStart, $dayCounts, $todayKey );
		$thisWeekTotal = array_sum( array_map( static fn( StudentDashboardWeekDayDto $d ): int => $d->count, $thisWeekDays ) );
		$lastWeekTotal = array_sum( array_map( static fn( StudentDashboardWeekDayDto $d ): int => $d->count, $lastWeekDays ) );

		$coursesInProgress = 0;
		$lessonsFinished   = 0;
		$gradeScores       = array();
		$passMarks         = array();
		$courseCards       = array();
		$continueCandidate = null;
		$continueCourseId  = 0;
		$comingUp          = array();
		$allItems          = array();

		$result    = $this->enrollmentRepository->listByUser( $userId, 1, self::MAX_COURSES, null );
		$summaries = $this->summariesForEnrollments( $userId, $result['enrollments'] );
		foreach ( $result['enrollments'] as $enrollment ) {
			if ( EnrollmentStatus::Cancelled === $enrollment->status ) {
				continue;
			}

			$course = $this->courseRepository->findById( $enrollment->courseId );
			if ( null === $course || ! $this->isCourseVisibleInStudentLibrary( $course->status ) ) {
				continue;
			}

			$structure    = $this->loadGatedStructure( $course->id, true, $userId, false, true );
			$flat         = $this->flattenLessons( $structure );
			$completedIds = $this->progressRepository->getCompletedLessonIds( $userId, $course->id );
			$completedSet = array_fill_keys( array_map( 'intval', $completedIds ), true );
			$summary      = $summaries[ $course->id ] ?? null;
			$progressPct  = null !== $summary ? (int) round( $summary->pctComplete ) : 0;
			$isComplete   = null !== $enrollment->completedAt || EnrollmentStatus::Completed === $enrollment->status;
			$lessonsDone  = count( $completedIds );
			$lessonsTotal = count( $flat );
			$sectionCount = 0;
			foreach ( $structure->sections as $section ) {
				if ( (int) $section->id > 0 && array() !== $section->lessons ) {
					++$sectionCount;
				}
			}

			$lessonsFinished += $lessonsDone;
			if ( ! $isComplete ) {
				++$coursesInProgress;
			}

			$authorName = '';
			$author     = get_userdata( $course->authorId );
			if ( $author ) {
				$authorName = (string) $author->display_name;
			}

			$continueLesson = $this->resolveContinueLesson( $flat, $completedSet );
			$firstLessonId  = isset( $flat[0] ) ? (int) $flat[0]->id : 0;
			$continueId     = null !== $continueLesson ? (int) $continueLesson->id : $firstLessonId;
			$continueUrl    = $this->buildPlayerLessonUrl( $playerUrl, $course->id, $continueId > 0 ? $continueId : null );
			$isClosed       = CourseAccessRules::isAfterAccessEnd( $course->settings, $this->clock->now() );
			$certificateUrl = '';
			if ( $isComplete && null !== $this->certificateService && $this->certificateService->isEligible( $userId, $course->id ) ) {
				$certificateUrl = $this->certificateService->getCertificateUrl( $userId, $course->id );
			}

			$courseCards[] = new StudentDashboardCourseCardDto(
				$course->id,
				$course->title,
				$this->courseTitleInitial( $course->title ),
				$authorName,
				$sectionCount,
				$lessonsDone,
				$lessonsTotal,
				$progressPct,
				$isComplete,
				$isClosed ? __( 'This course has closed', 'mint-lms' ) : ( $isComplete ? __( 'Completed', 'mint-lms' ) : __( 'In progress', 'mint-lms' ) ),
				$continueUrl,
				false,
				$isClosed,
				$certificateUrl,
			);

			$pack       = array(
				'course'       => $course,
				'structure'    => $structure,
				'flat'         => $flat,
				'completedSet' => $completedSet,
				'lessonsDone'  => $lessonsDone,
				'lessonsTotal' => $lessonsTotal,
				'progressPct'  => $progressPct,
				'isComplete'   => $isComplete,
				'continue'     => $continueLesson,
				'enrolledAt'   => $enrollment->enrolledAt,
				'isClosed'     => $isClosed,
			);
			$allItems[] = $pack;

			if ( ! $isComplete && ! $isClosed && null === $continueCandidate ) {
				if ( $progressPct > 0 || null !== $continueLesson ) {
					$continueCandidate = $pack;
					$continueCourseId  = $course->id;
				}
			}

			if ( null !== $this->quizService && $userId > 0 ) {
				foreach ( $flat as $lesson ) {
					try {
						$quizzes = $this->quizService->listByLessonId( (int) $lesson->id, $userId, true, false );
					} catch ( ForbiddenException | NotFoundException $exception ) {
						$quizzes = array();
					}
					foreach ( $quizzes as $quiz ) {
						if ( array() === $quiz->questions ) {
							continue;
						}
						$passMarks[] = (int) $quiz->passPercent;
						$score       = $this->quizService->getBestPassedScorePercent( $userId, (int) $quiz->id );
						if ( null !== $score ) {
							$gradeScores[] = (float) $score;
						}
					}
				}
			}
		}

		if ( null === $continueCandidate ) {
			foreach ( $allItems as $pack ) {
				if ( ! $pack['isComplete'] && empty( $pack['isClosed'] ) ) {
					$continueCandidate = $pack;
					$continueCourseId  = (int) $pack['course']->id;
					break;
				}
			}
		}

		$continueDto = null;
		if ( null !== $continueCandidate ) {
			/** @var Course $cCourse */
			$cCourse     = $continueCandidate['course'];
			$cFlat       = $continueCandidate['flat'];
			$cDone       = (int) $continueCandidate['lessonsDone'];
			$cTotal      = (int) $continueCandidate['lessonsTotal'];
			$cPct        = (int) $continueCandidate['progressPct'];
			$cLesson     = $continueCandidate['continue'];
			$lessonId    = null !== $cLesson
				? (int) $cLesson->id
				: ( isset( $cFlat[0] ) ? (int) $cFlat[0]->id : 0 );
			$lessonTitle = null !== $cLesson
				? (string) $cLesson->title
				: ( isset( $cFlat[0] ) ? (string) $cFlat[0]->title : '' );
			$quizAfter   = null !== $this->quizService && $lessonId > 0
				&& $this->quizService->lessonRequiresQuizPass( $lessonId );
			$left        = max( 0, $cTotal - $cDone );
			$continueDto = new StudentDashboardContinueDto(
				$cCourse->id,
				$cCourse->title,
				$lessonId,
				$lessonTitle,
				$cDone,
				$cTotal,
				$left,
				$cPct,
				$quizAfter,
				$this->buildPlayerLessonUrl( $playerUrl, $cCourse->id, $lessonId > 0 ? $lessonId : null ),
				$lessonTitle,
				$left,
			);
		}

		foreach ( $courseCards as $index => $card ) {
			if ( $continueCourseId > 0 && $card->courseId === $continueCourseId ) {
				$courseCards[ $index ] = new StudentDashboardCourseCardDto(
					$card->courseId,
					$card->title,
					$card->initial,
					$card->authorName,
					$card->sectionCount,
					$card->lessonsDone,
					$card->lessonsTotal,
					$card->progressPct,
					$card->isComplete,
					$card->statusLabel,
					$card->continueUrl,
					true,
					$card->isClosed,
					$card->certificateUrl,
				);
				break;
			}
		}

		$averageQuiz = array() === $gradeScores
			? null
			: round( array_sum( $gradeScores ) / count( $gradeScores ), 0 );
		$uniquePass  = array_values( array_unique( $passMarks ) );
		$passMark    = 1 === count( $uniquePass ) ? (int) $uniquePass[0] : ( array() !== $uniquePass ? (int) round( array_sum( $uniquePass ) / count( $uniquePass ) ) : null );
		$isPassing   = null !== $averageQuiz && null !== $passMark && $averageQuiz >= $passMark;

		$daysStudied = 0;
		foreach ( $thisWeekDays as $day ) {
			if ( $day->count > 0 ) {
				++$daysStudied;
			}
		}

		$nextSteps = $this->buildDashboardNextSteps( $continueCandidate, $userId, $courseCards );
		$comingUp  = $this->buildDashboardComingUp( $allItems, $nowLocal, $userId );

		return new StudentDashboardDto(
			$dateLabel,
			$this->timeOfDayGreeting(),
			$firstName,
			$displayName,
			$this->personInitials( $displayName ),
			$continueDto,
			$coursesInProgress,
			$lessonsFinished,
			null === $averageQuiz ? null : (float) $averageQuiz,
			$passMark,
			$isPassing,
			$daysStudied,
			$thisWeekDays,
			$lastWeekDays,
			(int) $thisWeekTotal,
			(int) $lastWeekTotal,
			$this->bestDayLabel( $thisWeekDays ),
			$this->bestDayLabel( $lastWeekDays ),
			$courseCards,
			$nextSteps['headline'],
			$nextSteps['sub'],
			$nextSteps['steps'],
			$comingUp,
			$catalogUrl,
			$myCoursesUrl,
		);
	}

	/**
	 * @return list<StudentCatalogCourseDto>
	 */
	public function getPublishedCatalogCourses( int $page = 1, int $perPage = 50 ): array {
		$result = $this->courseRepository->list(
			max( 1, $page ),
			max( 1, min( $perPage, self::MAX_COURSES ) ),
			null,
			CourseStatus::Published,
		);

		$courses = array();

		foreach ( $result['courses'] as $course ) {
			$counts    = $this->studentPublicationCounts( $course->id );
			$courses[] = new StudentCatalogCourseDto(
				$course->id,
				$course->title,
				$course->description ?? '',
				$course->featuredImageId,
				$course->enrollmentType->value,
				(int) $counts['publishedLessonCount'],
				(int) $counts['publishedQuizCount'],
			);
		}

		return $courses;
	}

	public function getCourseOverview( int $courseId, int $userId ): StudentCourseOverviewDto {
		$course = $this->courseRepository->findById( $courseId );

		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		if ( ! $this->canViewCourseOnFrontend( $userId, $course->status, $course->authorId ) ) {
			throw new NotFoundException( 'Course not found.' );
		}

		$canEdit        = $this->canEditorPreviewCourse( $userId, $course->status, $course->authorId );
		$publicBrowse   = $course->enrollmentType->allowsPublicBrowse();
		$isEnrolled     = $userId > 0 && $this->progressRepository->isUserEnrolled( $userId, $courseId );
		$studentPreview = $canEdit && ! $isEnrolled;
		$canBrowse      = $isEnrolled || $studentPreview || $publicBrowse;
		$showCurriculum = $canBrowse || $course->settings->lessonListVisibleToGuests();
		if ( $isEnrolled ) {
			$structure = $this->loadGatedStructure( $courseId, true, $userId, false, true, false );
		} elseif ( $studentPreview ) {
			$structure = $this->loadGatedStructure( $courseId, true, $userId, false, false, true );
		} else {
			$structure = $this->loadGatedStructure( $courseId, $canBrowse, $userId, false, false, false );
		}
		$flat = $this->flattenLessons( $structure );

		$progressPct        = null;
		$lastLessonId       = null;
		$completedLessonIds = array();
		$lastActivityLabel  = null;

		if ( $isEnrolled ) {
			$summary            = $this->progressRepository->getSummary( $userId, $courseId );
			$progressPct        = null !== $summary ? $summary->pctComplete : 0.0;
			$lastLessonId       = $this->publishedResumeLessonId( null !== $summary ? $summary->lastLessonId : null, $flat );
			$completedLessonIds = $this->progressRepository->getCompletedLessonIds( $userId, $courseId );
			if ( null !== $summary ) {
				$lastActivityLabel = $summary->updatedAt->format( 'M j, Y g:i a' );
			}
		}

		$authorName = '';
		if ( function_exists( 'get_userdata' ) ) {
			$author = get_userdata( $course->authorId );
			if ( $author instanceof \WP_User ) {
				$authorName = (string) $author->display_name;
			}
		}

		$publication = $canEdit
			? $this->courseContentPublicationSummary( $courseId )
			: $this->studentPublicationCounts( $courseId );

		$editorOutline = array();
		if ( $canEdit && $showCurriculum ) {
			$editorStructure = $this->loadGatedStructure( $courseId, true, $userId, true, $isEnrolled, false );
			$editorOutline   = $this->buildEditorContentOutline( $editorStructure );
		}

		$materialsHtml = '';
		if ( $canBrowse && $course->settings->materialsEnabled ) {
			$materialsHtml = $course->settings->materialsContent;
		}

		return new StudentCourseOverviewDto(
			$course->id,
			$course->title,
			$course->slug,
			$course->description,
			$course->featuredImageId,
			$course->enrollmentType->value,
			$isEnrolled,
			$this->canSelfEnroll( $userId, $course, $isEnrolled ),
			$userId > 0,
			$progressPct,
			$lastLessonId,
			$this->firstLessonId( $flat ),
			$completedLessonIds,
			$structure,
			$course->status->value,
			$authorName,
			$lastActivityLabel,
			$studentPreview,
			$showCurriculum ? $this->buildStudentCourseContentOutline( $structure, $canBrowse ) : array(),
			$showCurriculum,
			$canEdit,
			$canEdit && $publication['hasDraftContent'],
			$canEdit ? $publication['draftLessonCount'] : 0,
			$canEdit ? $publication['draftQuizCount'] : 0,
			$canEdit ? $publication['draftQuestionCount'] : 0,
			$publication['publishedLessonCount'],
			$publication['publishedQuizCount'],
			$canEdit ? $publication['previewDraftLessonId'] : 0,
			$editorOutline,
			$materialsHtml,
			CourseAccessRules::isAfterAccessEnd( $course->settings, $this->clock->now() ),
		);
	}

	/**
	 * Editor draft counts and published totals for a course.
	 *
	 * Draft means publication state `draft`. Private, archived, and other
	 * non-published states are not counted as drafts.
	 *
	 * @return array{
	 *   hasDraftContent: bool,
	 *   draftLessonCount: int,
	 *   draftQuizCount: int,
	 *   draftQuestionCount: int,
	 *   publishedLessonCount: int,
	 *   publishedQuizCount: int,
	 *   previewDraftLessonId: int
	 * }
	 */
	public function courseContentPublicationSummary( int $courseId ): array {
		$empty = array(
			'hasDraftContent'      => false,
			'draftLessonCount'     => 0,
			'draftQuizCount'       => 0,
			'draftQuestionCount'   => 0,
			'publishedLessonCount' => 0,
			'publishedQuizCount'   => 0,
			'previewDraftLessonId' => 0,
		);

		if ( $courseId <= 0 ) {
			return $empty;
		}

		$publishedRows      = $this->sectionRepository->loadStructureRows( $courseId, true );
		$allRows            = $this->sectionRepository->loadStructureRows( $courseId, false );
		$publishedLessonIds = array();

		foreach ( $publishedRows as $row ) {
			$lesson = $row['lesson'] ?? null;
			if ( null !== $lesson ) {
				$publishedLessonIds[ (int) $lesson->id ] = true;
			}
		}

		$publishedLessonCount      = count( $publishedLessonIds );
		$publishedQuizCount        = 0;
		$draftLessonCount          = 0;
		$draftQuizCount            = 0;
		$draftQuestionCount        = 0;
		$previewDraftLessonId      = 0;
		$previewDraftChildLessonId = 0;
		$orderedLessonIds          = CourseLessonSequence::orderedLessonIds( $allRows );
		$batch                     = $this->editorContentBatch( $courseId, $orderedLessonIds );

		foreach ( $orderedLessonIds as $lessonId ) {
			$lessonState = $batch['lessonStates'][ $lessonId ] ?? $this->lessonPublicationState( $lessonId, isset( $publishedLessonIds[ $lessonId ] ) );
			if ( 'draft' === $lessonState ) {
				++$draftLessonCount;
				if ( 0 === $previewDraftLessonId ) {
					$previewDraftLessonId = $lessonId;
				}
			}

			$lessonHasDraftChild = false;
			$quizzes             = $batch['quizzesByLesson'][ $lessonId ] ?? array();

			foreach ( $quizzes as $quiz ) {
				$quizState = (string) ( $quiz['state'] ?? 'other' );
				$quizId    = (int) ( $quiz['id'] ?? 0 );
				if ( 'published' === $quizState && isset( $publishedLessonIds[ $lessonId ] ) ) {
					++$publishedQuizCount;
				}
				if ( 'draft' === $quizState ) {
					++$draftQuizCount;
					$lessonHasDraftChild = true;
				}

				$draftQuestions = (int) ( $batch['questionCounts'][ $quizId ]['draft'] ?? 0 );
				if ( $draftQuestions > 0 ) {
					$draftQuestionCount += $draftQuestions;
					$lessonHasDraftChild = true;
				}
			}

			if ( 0 === $previewDraftChildLessonId && $lessonHasDraftChild ) {
				$previewDraftChildLessonId = $lessonId;
			}
		}

		$hasDraftContent = $draftLessonCount > 0 || $draftQuizCount > 0 || $draftQuestionCount > 0;
		if ( 0 === $previewDraftLessonId ) {
			$previewDraftLessonId = $previewDraftChildLessonId;
		}
		if ( $hasDraftContent && 0 === $previewDraftLessonId && array() !== $orderedLessonIds ) {
			$previewDraftLessonId = (int) $orderedLessonIds[0];
		}

		return array(
			'hasDraftContent'      => $hasDraftContent,
			'draftLessonCount'     => $draftLessonCount,
			'draftQuizCount'       => $draftQuizCount,
			'draftQuestionCount'   => $draftQuestionCount,
			'publishedLessonCount' => $publishedLessonCount,
			'publishedQuizCount'   => $publishedQuizCount,
			'previewDraftLessonId' => $previewDraftLessonId,
		);
	}

	/**
	 * Builder S3B: lesson + nested quizzes/questions for instructor preview.
	 *
	 * @return array{title: string, meta: string, quizzes: list<array<string, mixed>>}
	 */
	public function getLessonBuilderPreview( int $courseId, int $lessonId, int $userId ): array {
		if ( $courseId <= 0 ) {
			return $this->getStandaloneLessonBuilderPreview( $lessonId, $userId );
		}

		$course = $this->courseRepository->findById( $courseId );
		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		$isEditorPreview = $this->canEditorPreviewCourse( $userId, $course->status, $course->authorId );
		if ( ! $isEditorPreview ) {
			$this->getPlayerContext( $courseId, $lessonId, $userId );
		}

		$structure = $this->loadGatedStructure( $courseId, true, $userId, $isEditorPreview );
		$outline   = $this->buildContentOutline( $structure, $userId, $isEditorPreview );
		$flat      = $this->flattenLessons( $structure );

		$authorName = '';
		if ( function_exists( 'get_userdata' ) ) {
			$author = get_userdata( $course->authorId );
			if ( $author ) {
				$authorName = (string) $author->display_name;
			}
		}

		foreach ( $outline as $section ) {
			foreach ( $section['lessons'] as $lesson ) {
				if ( (int) $lesson['id'] !== $lessonId ) {
					continue;
				}

				$featuredImageId     = null;
				$nextLessonId        = null;
				$nextLessonTitle     = '';
				$previousLessonId    = null;
				$previousLessonTitle = '';
				$lessonContent       = '';
				foreach ( $flat as $index => $structureLesson ) {
					if ( $structureLesson->id === $lessonId ) {
						$featuredImageId = $structureLesson->featuredImageId;
						$lessonContent   = (string) ( $structureLesson->content ?? '' );
						if ( isset( $flat[ $index + 1 ] ) ) {
							$nextLessonId    = $flat[ $index + 1 ]->id;
							$nextLessonTitle = (string) $flat[ $index + 1 ]->title;
						}
						if ( $index > 0 && isset( $flat[ $index - 1 ] ) ) {
							$previousLessonId    = $flat[ $index - 1 ]->id;
							$previousLessonTitle = (string) $flat[ $index - 1 ]->title;
						}
						break;
					}
				}

				$progressPct = 0.0;
				if ( $userId > 0 && $this->progressRepository->isUserEnrolled( $userId, $courseId ) ) {
					$summary     = $this->progressRepository->getSummary( $userId, $courseId );
					$progressPct = null !== $summary ? (float) $summary->pctComplete : 0.0;
				}

				$publication = $isEditorPreview
					? $this->courseContentPublicationSummary( $courseId )
					: array( 'hasDraftContent' => false );

				return array(
					'title'               => (string) $lesson['title'],
					'meta'                => (string) $lesson['meta'],
					'quizzes'             => $lesson['quizzes'],
					'content'             => $lessonContent,
					'courseTitle'         => $course->title,
					'sectionTitle'        => (string) ( $section['title'] ?? '' ),
					'featuredImageId'     => $featuredImageId,
					'authorName'          => $authorName,
					'progressPct'         => $progressPct,
					'nextLessonId'        => $nextLessonId,
					'nextLessonTitle'     => $nextLessonTitle,
					'previousLessonId'    => $previousLessonId,
					'previousLessonTitle' => $previousLessonTitle,
					'courseId'            => $courseId,
					'lessonId'            => $lessonId,
					'courseHasDrafts'     => ! empty( $publication['hasDraftContent'] ),
				);
			}
		}

		// Lesson may be linked to this course in data but missing from outline (race / stale).
		// Fall back to direct lesson load when the course is editable.
		return $this->getStandaloneLessonBuilderPreview( $lessonId, $userId, $course->title );
	}

	/**
	 * Instructor preview for a lesson that is not (yet) inside a course — LearnDash-style.
	 *
	 * @return array{title: string, meta: string, quizzes: list<array<string, mixed>>}
	 */
	public function getStandaloneLessonBuilderPreview( int $lessonId, int $userId, string $courseTitle = '' ): array {
		$lesson = $this->requirePreviewableLesson( $lessonId, $userId );

		if ( $lesson->courseId > 0 && '' === $courseTitle ) {
			try {
				return $this->getLessonBuilderPreview( $lesson->courseId, $lessonId, $userId );
			} catch ( NotFoundException | ForbiddenException $exception ) {
				// Continue with a direct lesson payload if course shell is unavailable.
			}
		}

		$quizzes   = $this->buildQuizOutlineForLesson( $lessonId, $userId, true );
		$quizCount = count( $quizzes );
		$meta      = 0 === $quizCount
			? __( 'No quiz yet', 'mint-lms' )
			: ( 1 === $quizCount
				? __( '1 quiz', 'mint-lms' )
				: sprintf(
					/* translators: %d: quiz count */
					__( '%d quizzes', 'mint-lms' ),
					$quizCount
				) );

		$authorName = '';
		if ( function_exists( 'get_userdata' ) ) {
			$author = get_userdata( $userId );
			if ( $author ) {
				$authorName = (string) $author->display_name;
			}
		}

		$courseHasDrafts = false;
		if ( $lesson->courseId > 0 ) {
			$publication     = $this->courseContentPublicationSummary( $lesson->courseId );
			$courseHasDrafts = $publication['hasDraftContent'];
		}

		return array(
			'title'               => $lesson->title,
			'meta'                => $meta,
			'quizzes'             => $quizzes,
			'content'             => $lesson->content,
			'courseTitle'         => $courseTitle,
			'sectionTitle'        => '',
			'featuredImageId'     => $lesson->featuredImageId,
			'authorName'          => $authorName,
			'progressPct'         => 0.0,
			'nextLessonId'        => null,
			'nextLessonTitle'     => '',
			'previousLessonId'    => null,
			'previousLessonTitle' => '',
			'courseId'            => $lesson->courseId,
			'lessonId'            => $lesson->id,
			'courseHasDrafts'     => $courseHasDrafts,
		);
	}

	/**
	 * Builder S3C: quiz + questions for instructor preview.
	 *
	 * @return array{title: string, meta: string, questions: list<array{id: int, text: string}>, courseTitle: string}
	 */
	public function getQuizBuilderPreview( int $courseId, int $lessonId, int $userId ): array {
		$courseTitle = '';
		if ( $courseId > 0 ) {
			$course      = $this->requireEditableCourse( $courseId, $userId );
			$courseTitle = $course->title;
		} else {
			$this->requirePreviewableLesson( $lessonId, $userId );
		}

		if ( null === $this->quizService ) {
			throw new NotFoundException( 'Quiz not found.' );
		}

		$quiz = $this->quizService->getByLessonId( $lessonId, $userId, false );

		$questions = array();
		if ( null !== $quiz ) {
			foreach ( $quiz->questions as $question ) {
				$questions[] = array(
					'id'   => $question->id,
					'text' => \MintLMS\Infrastructure\PostType\PostTypes::questionContentsTitle( $question->id, $question->prompt ),
				);
			}
		}

		$count = count( $questions );

		$authorName = '';
		if ( function_exists( 'get_userdata' ) ) {
			$author = get_userdata( $userId );
			if ( $author ) {
				$authorName = (string) $author->display_name;
			}
		}

		return array(
			'title'       => null !== $quiz && '' !== trim( $quiz->title ) ? $quiz->title : __( 'Quiz', 'mint-lms' ),
			'meta'        => 1 === $count
				? __( '1 question', 'mint-lms' )
				: sprintf(
					/* translators: %d: question count */
					__( '%d questions', 'mint-lms' ),
					$count
				),
			'questions'   => $questions,
			'courseTitle' => $courseTitle,
			'authorName'  => $authorName,
			'progressPct' => 0.0,
		);
	}

	public function isEditorPreviewing( int $courseId, int $userId ): bool {
		if ( $userId <= 0 || null === $this->authorization ) {
			return false;
		}

		if ( $courseId <= 0 ) {
			return $this->authorization->canCreateCourse( $userId );
		}

		$course = $this->courseRepository->findById( $courseId );
		if ( null === $course ) {
			return false;
		}

		return $this->canEditorPreviewCourse( $userId, $course->status, $course->authorId );
	}

	public function isUserEnrolledInCourse( int $userId, int $courseId ): bool {
		return $userId > 0 && $courseId > 0 && $this->progressRepository->isUserEnrolled( $userId, $courseId );
	}

	public function hasPassedQuiz( int $userId, int $quizId ): bool {
		return $userId > 0 && $quizId > 0 && null !== $this->quizService && $this->quizService->hasPassed( $userId, $quizId );
	}

	public function countQuizAttempts( int $userId, int $quizId ): int {
		if ( $userId <= 0 || $quizId <= 0 || null === $this->quizService ) {
			return 0;
		}

		return $this->quizService->countUserAttempts( $quizId, $userId );
	}

	/**
	 * Real aggregates for the course-complete screen (attempts + curriculum).
	 *
	 * @param list<int> $completedLessonIds
	 */
	public function getCourseCompletionStats(
		int $userId,
		CourseStructureDto $structure,
		array $completedLessonIds,
	): StudentCourseCompletionStatsDto {
		$completedSet  = array_fill_keys( array_map( 'intval', $completedLessonIds ), true );
		$lessonsTotal  = 0;
		$lessonsDone   = 0;
		$sectionCount  = 0;
		$quizzesTotal  = 0;
		$quizzesPassed = 0;
		$gradeScores   = array();
		$passMarks     = array();

		foreach ( $structure->sections as $section ) {
			$sectionLessons = 0;
			foreach ( $section->lessons as $lesson ) {
				++$lessonsTotal;
				++$sectionLessons;
				if ( isset( $completedSet[ (int) $lesson->id ] ) ) {
					++$lessonsDone;
				}

				if ( null === $this->quizService || $userId <= 0 ) {
					continue;
				}

				try {
					$quizzes = $this->quizService->listByLessonId( (int) $lesson->id, $userId, true, false );
				} catch ( ForbiddenException | NotFoundException $exception ) {
					$quizzes = $this->publishedQuizzesForCompletedCourse( (int) $lesson->id, $userId, $exception );
				}

				foreach ( $quizzes as $quiz ) {
					if ( array() === $quiz->questions ) {
						continue;
					}
					++$quizzesTotal;
					$passMarks[] = (int) $quiz->passPercent;
					$score       = $this->quizService->getBestPassedScorePercent( $userId, (int) $quiz->id );
					if ( null !== $score ) {
						++$quizzesPassed;
						$gradeScores[] = (float) $score;
					}
				}
			}
			if ( (int) $section->id > 0 && $sectionLessons > 0 ) {
				++$sectionCount;
			}
		}

		$averageGrade = array() === $gradeScores
			? null
			: round( array_sum( $gradeScores ) / count( $gradeScores ), 0 );

		$uniquePass = array_values( array_unique( $passMarks ) );
		$passMark   = 1 === count( $uniquePass ) ? (int) $uniquePass[0] : null;

		$lessonsPct = $lessonsTotal > 0 ? (int) round( ( $lessonsDone / $lessonsTotal ) * 100 ) : 0;
		$quizzesPct = $quizzesTotal > 0 ? (int) round( ( $quizzesPassed / $quizzesTotal ) * 100 ) : 0;
		$gradePct   = null === $averageGrade ? 0 : (int) max( 0, min( 100, round( $averageGrade ) ) );

		return new StudentCourseCompletionStatsDto(
			$lessonsDone,
			$lessonsTotal,
			$sectionCount,
			$quizzesPassed,
			$quizzesTotal,
			$passMark,
			null === $averageGrade ? null : (float) $averageGrade,
			$lessonsPct,
			$quizzesPct,
			$gradePct,
		);
	}

	/**
	 * Instructor live quiz runner (does not persist student attempts).
	 */
	public function getQuizForBuilderLivePreview( int $quizId, int $lessonId, int $userId ): QuizDto {
		if ( null === $this->quizService ) {
			throw new NotFoundException( 'Quiz not found.' );
		}

		if ( $quizId > 0 ) {
			try {
				return $this->quizService->get( $quizId, $userId, false );
			} catch ( ForbiddenException $exception ) {
				return $this->quizService->get( $quizId, $userId, true );
			}
		}

		if ( $lessonId <= 0 ) {
			throw new NotFoundException( 'Quiz not found.' );
		}

		try {
			$quiz = $this->quizService->getByLessonId( $lessonId, $userId, false );
		} catch ( ForbiddenException $exception ) {
			$quiz = $this->quizService->getByLessonId( $lessonId, $userId, true );
		}

		if ( null === $quiz ) {
			throw new NotFoundException( 'Quiz not found.' );
		}

		return $quiz;
	}

	/**
	 * Resolve host lesson for quiz preview when only mint_quiz is present.
	 */
	public function resolveLessonIdForQuizPreview( int $quizId, int $userId ): int {
		if ( null === $this->quizService || $quizId <= 0 || $userId <= 0 ) {
			return 0;
		}

		try {
			$quiz = $this->quizService->get( $quizId, $userId, false );

			return (int) $quiz->lessonId;
		} catch ( NotFoundException | ForbiddenException $exception ) {
			return 0;
		}
	}

	/**
	 * Builder S3D: single question focus for instructor preview.
	 *
	 * @return array{
	 *   title: string,
	 *   meta: string,
	 *   type: string,
	 *   options: list<array{text: string, correct: bool}>,
	 *   courseTitle: string
	 * }
	 */
	public function getQuestionBuilderPreview( int $courseId, int $questionId, int $lessonId, int $userId ): array {
		$courseTitle = '';
		if ( $courseId > 0 ) {
			$course      = $this->requireEditableCourse( $courseId, $userId );
			$courseTitle = $course->title;
		} elseif ( $lessonId > 0 ) {
			$this->requirePreviewableLesson( $lessonId, $userId );
		} elseif ( null === $this->authorization || $userId <= 0 || ! $this->authorization->canCreateCourse( $userId ) ) {
			throw new ForbiddenException( 'You cannot preview this content.' );
		}

		if ( null === $this->quizService || $questionId <= 0 ) {
			throw new NotFoundException( 'Question not found.' );
		}

		$found = null;
		$index = 0;
		$total = 0;

		if ( $lessonId > 0 ) {
			foreach ( $this->quizService->listByLessonId( $lessonId, $userId, false ) as $quizDto ) {
				$total = count( $quizDto->questions );
				foreach ( $quizDto->questions as $qi => $question ) {
					if ( $question->id === $questionId ) {
						$found = $question;
						$index = $qi + 1;
						break 2;
					}
				}
			}
		}

		if ( null === $found ) {
			if ( $courseId <= 0 ) {
				throw new NotFoundException( 'Question not found.' );
			}

			$outline = $this->buildContentOutline(
				$this->loadGatedStructure( $courseId, true, $userId, true ),
				$userId,
				true
			);

			foreach ( $outline as $section ) {
				foreach ( $section['lessons'] as $lesson ) {
					foreach ( $this->quizService->listByLessonId( (int) $lesson['id'], $userId, false ) as $quizDto ) {
						$total = count( $quizDto->questions );
						foreach ( $quizDto->questions as $qi => $question ) {
							if ( $question->id === $questionId ) {
								$found = $question;
								$index = $qi + 1;
								break 4;
							}
						}
					}
				}
			}
		}

		if ( null === $found ) {
			throw new NotFoundException( 'Question not found.' );
		}

		$typeLabel = match ( $found->type ) {
			QuizQuestion::TYPE_MCQ_MULTI => __( 'Multiple select', 'mint-lms' ),
			QuizQuestion::TYPE_TRUE_FALSE => __( 'True / false', 'mint-lms' ),
			QuizQuestion::TYPE_ESSAY => __( 'Essay', 'mint-lms' ),
			default => __( 'Multiple choice', 'mint-lms' ),
		};

		$options = array();
		if ( QuizQuestion::TYPE_ESSAY === $found->type ) {
			$options = array();
		} elseif ( QuizQuestion::TYPE_TRUE_FALSE === $found->type ) {
			$trueSet = QuestionAnswerCodec::decodeMulti( (string) $found->correctAnswer );
			$labels  = count( $found->options ) >= 1
				? $found->options
				: array( __( 'True', 'mint-lms' ), __( 'False', 'mint-lms' ) );
			foreach ( $labels as $label ) {
				$options[] = array(
					'text'    => (string) $label,
					'correct' => in_array( (string) $label, $trueSet, true ),
				);
			}
		} else {
			$corrects = QuizQuestion::TYPE_MCQ_MULTI === $found->type
				? QuestionAnswerCodec::decodeMulti( (string) $found->correctAnswer )
				: array( (string) $found->correctAnswer );
			foreach ( $found->options as $option ) {
				$options[] = array(
					'text'    => $option,
					'correct' => in_array( $option, $corrects, true ),
				);
			}
		}

		$title = trim( wp_strip_all_tags( $found->prompt ) );

		return array(
			'title'       => '' !== $title ? $title : __( 'Untitled question', 'mint-lms' ),
			'meta'        => sprintf(
				/* translators: 1: question type, 2: current index, 3: total questions */
				__( '%1$s · %2$d of %3$d questions', 'mint-lms' ),
				$typeLabel,
				max( 1, $index ),
				max( 1, $total )
			),
			'type'        => $found->type,
			'options'     => $options,
			'courseTitle' => $courseTitle,
		);
	}

	private function requireEditableCourse( int $courseId, int $userId ): Course {
		$course = $this->courseRepository->findById( $courseId );

		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		if ( ! $this->canEditorPreviewCourse( $userId, $course->status, $course->authorId ) ) {
			throw new ForbiddenException( 'You cannot preview this course.' );
		}

		return $course;
	}

	private function requirePreviewableLesson( int $lessonId, int $userId ): Lesson {
		if ( null === $this->lessonRepository ) {
			throw new NotFoundException( 'Lesson not found.' );
		}

		$lesson = $this->lessonRepository->findById( $lessonId );
		if ( null === $lesson ) {
			throw new NotFoundException( 'Lesson not found.' );
		}

		if ( $lesson->courseId > 0 ) {
			$this->requireEditableCourse( $lesson->courseId, $userId );

			return $lesson;
		}

		if ( $userId <= 0 || null === $this->authorization || ! $this->authorization->canCreateCourse( $userId ) ) {
			throw new ForbiddenException( 'You cannot preview this lesson.' );
		}

		return $lesson;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function buildQuizOutlineForLesson( int $lessonId, int $userId, bool $isEditorPreview ): array {
		return $this->quizzesOutlineForLesson( $lessonId, $userId, $isEditorPreview );
	}

	/**
	 * Completion page for a learner who finished before the course closed.
	 * Lessons stay closed; this only rebuilds the finished-course summary.
	 */
	public function closedCourseCompletionContext( int $courseId, int $userId ): ?StudentPlayerContextDto {
		if ( $courseId <= 0 || $userId <= 0 ) {
			return null;
		}

		$course = $this->courseRepository->findById( $courseId );
		if ( null === $course || ! $this->canViewCourseOnFrontend( $userId, $course->status, $course->authorId ) ) {
			return null;
		}

		if ( ! CourseAccessRules::isAfterAccessEnd( $course->settings, $this->clock->now() ) ) {
			return null;
		}

		if ( ! $this->progressRepository->isUserEnrolled( $userId, $courseId ) ) {
			return null;
		}

		$enrollment = $this->enrollmentRepository->findByUserAndCourse( $userId, $courseId );
		$summary    = $this->progressRepository->getSummary( $userId, $courseId );
		$complete   = ( null !== $summary && $summary->isCourseComplete() )
			|| ( null !== $enrollment && ( null !== $enrollment->completedAt || EnrollmentStatus::Completed === $enrollment->status ) );

		if ( ! $complete ) {
			return null;
		}

		$structure = $this->loadGatedStructure( $courseId, true, $userId, false, true );
		$flat      = $this->flattenLessons( $structure );
		if ( array() === $flat ) {
			return null;
		}

		$completedLessonIds = $this->progressRepository->getCompletedLessonIds( $userId, $courseId );
		$progressPct        = null !== $summary ? $summary->pctComplete : 100.0;

		return new StudentPlayerContextDto(
			$course->id,
			$course->title,
			$progressPct,
			true,
			true,
			$structure,
			$flat[0],
			null,
			null,
			$completedLessonIds,
			true,
		);
	}

	public function getPlayerContext( int $courseId, int $lessonId, int $userId, int $preferredQuizId = 0, bool $draftPreview = false ): StudentPlayerContextDto {
		$course = $this->courseRepository->findById( $courseId );

		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		if ( ! $this->canViewCourseOnFrontend( $userId, $course->status, $course->authorId ) ) {
			throw new NotFoundException( 'Course not found.' );
		}

		$canEdit      = $this->canEditorPreviewCourse( $userId, $course->status, $course->authorId );
		$draftPreview = $draftPreview && $canEdit;
		$publicBrowse = $course->enrollmentType->allowsPublicBrowse();
		$enrolled     = $userId > 0 && $this->progressRepository->isUserEnrolled( $userId, $courseId );
		// Enrolled staff learn for real. Unenrolled editors get a student preview:
		// published lessons and the same locks, with nothing saved. Builder Preview
		// (mint_preview) is a separate page and still shows drafts with locks off.
		$studentPreview = $draftPreview || ( $canEdit && ! $enrolled );

		if ( ! $canEdit && CourseAccessRules::isAfterAccessEnd( $course->settings, $this->clock->now() ) ) {
			$exception = new ForbiddenException( 'This course has closed.' );
			$exception->forReason( ForbiddenException::REASON_CLOSED );
			throw $exception;
		}

		if ( $enrolled || $studentPreview ) {
			$this->assertCourseAccessWindow( $course, $userId, $canEdit );
		}

		$structure      = $this->loadGatedStructure(
			$courseId,
			$enrolled || $studentPreview || $publicBrowse,
			$userId,
			$draftPreview,
			$draftPreview ? false : $enrolled,
			$draftPreview ? false : $studentPreview
		);
		$draftLessonIds = array();
		$draftQuizIds   = array();
		if ( $draftPreview ) {
			$annotated      = $this->annotateDraftPreviewStructure( $structure, $courseId );
			$structure      = $annotated['structure'];
			$draftLessonIds = $annotated['draftLessonIds'];
			$draftQuizIds   = $annotated['draftQuizIds'];
		}
		$flat    = $this->flattenLessons( $structure );
		$current = $this->findLessonInStructure( $structure, $lessonId );

		if ( null === $current ) {
			throw new NotFoundException( 'Lesson not found.' );
		}

		if ( ! $enrolled && ! $studentPreview && ! $current->isPreview && ! $publicBrowse ) {
			$exception = new ForbiddenException( 'Enroll in this course to access this lesson.' );
			$exception->forReason( ForbiddenException::REASON_ENROLLMENT );
			throw $exception;
		}

		if ( ! $draftPreview && $current->isDripLocked ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text drip/progression copy; stripped below before reaching clients.
			$message   = preg_replace(
				'/[\r\n\t\x00-\x08\x0B\x0C\x0E-\x1F<>]/',
				'',
				(string) ( $current->dripMessage ?? '' )
			);
			$reason    = is_string( $current->lockReason ) && '' !== $current->lockReason
				? $current->lockReason
				: ForbiddenException::REASON_DRIP;
			$exception = new ForbiddenException( '' !== $message ? $message : 'This lesson is not available yet.' );
			$exception->forReason( $reason );
			throw $exception;
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( ! $this->lessonHasAccessibleContent( $current, $enrolled || $studentPreview || $publicBrowse ) ) {
			$exception = new ForbiddenException( 'This lesson is not available.' );
			$exception->forReason( ForbiddenException::REASON_UNAVAILABLE );
			throw $exception;
		}

		$progressPct        = 0.0;
		$isCourseComplete   = false;
		$completedLessonIds = array();
		$isCurrentComplete  = false;

		if ( $enrolled && ! $draftPreview ) {
			$summary = $this->progressRepository->getSummary( $userId, $courseId );

			if ( null !== $summary ) {
				$progressPct      = $summary->pctComplete;
				$isCourseComplete = $summary->isCourseComplete();
			}

			$completedLessonIds = $this->progressRepository->getCompletedLessonIds( $userId, $courseId );
			$isCurrentComplete  = in_array( $lessonId, $completedLessonIds, true );
		}

		$index = $this->lessonIndex( $flat, $lessonId );

		$quiz             = null;
		$quizRequired     = false;
		$hasPassedQuiz    = true;
		$quizAttemptsUsed = 0;
		$lastQuizResult   = array();

		if ( null !== $this->quizService && $userId > 0 ) {
			// Same published quizzes as a student. Draft preview includes drafts.
			$quizDtos      = $this->quizService->listByLessonId( $lessonId, $userId, true, $draftPreview );
			$withQuestions = array();
			foreach ( $quizDtos as $quizDto ) {
				if ( array() !== $quizDto->questions ) {
					$withQuestions[] = $quizDto;
				}
			}

			if ( array() !== $withQuestions ) {
				$selected     = $this->selectPlayerQuiz( $withQuestions, $preferredQuizId, $userId, $draftPreview );
				$quiz         = $selected;
				$quizRequired = true;
				if ( ! $draftPreview ) {
					$hasPassedQuiz    = $this->quizService->hasPassedLessonQuiz( $userId, $lessonId );
					$quizAttemptsUsed = $this->quizService->countUserAttempts( $selected->id, $userId );
					// Reload restores the latest stored result (passed, failed, or pending essays).
					if ( $quizAttemptsUsed > 0 ) {
						$grade = $this->quizService->getLatestAttemptGrade( $userId, $selected->id );
						if ( null !== $grade ) {
							$lastQuizResult = $grade->toArray();
						}
					}
				}
			}
		} elseif ( null !== $this->quizService && $userId <= 0 && $current->isPreview ) {
			$quizDtos      = $this->quizService->listPublishedPreviewLessonQuizzes( $lessonId );
			$withQuestions = array();
			foreach ( $quizDtos as $quizDto ) {
				if ( array() !== $quizDto->questions ) {
					$withQuestions[] = $quizDto;
				}
			}

			if ( array() !== $withQuestions ) {
				$quiz          = $withQuestions[0];
				$quizRequired  = true;
				$hasPassedQuiz = false;
			}
		}

		return new StudentPlayerContextDto(
			$course->id,
			$course->title,
			$progressPct,
			$enrolled,
			$isCourseComplete,
			$structure,
			$current,
			$index > 0 ? $flat[ $index - 1 ]->id : null,
			$index >= 0 && $index < count( $flat ) - 1 ? $flat[ $index + 1 ]->id : null,
			$completedLessonIds,
			$isCurrentComplete,
			$quiz,
			$quizRequired,
			$hasPassedQuiz,
			$course->settings->studentComplete && $enrolled && ! $draftPreview,
			$draftPreview,
			$quizAttemptsUsed,
			$studentPreview,
			$draftPreview,
			$draftLessonIds,
			$draftQuizIds,
			$lastQuizResult,
		);
	}

	/**
	 * Prefer mint_quiz when it belongs to the lesson; else first incomplete; else first.
	 *
	 * @param list<QuizDto> $withQuestions
	 */
	private function selectPlayerQuiz(
		array $withQuestions,
		int $preferredQuizId,
		int $userId,
		bool $isEditorPreview,
	): QuizDto {
		if ( $preferredQuizId > 0 ) {
			foreach ( $withQuestions as $quizDto ) {
				if ( $quizDto->id === $preferredQuizId ) {
					return $quizDto;
				}
			}
		}

		if ( ! $isEditorPreview && null !== $this->quizService ) {
			foreach ( $withQuestions as $quizDto ) {
				if ( ! $this->quizService->hasPassed( $userId, $quizDto->id ) ) {
					return $quizDto;
				}
			}
		}

		return $withQuestions[0];
	}

	/**
	 * @return list<StudentCourseItemDto>
	 */
	private function buildCourseItems( int $userId ): array {
		$result = $this->enrollmentRepository->listByUser(
			$userId,
			1,
			self::MAX_COURSES,
			null,
		);

		$items     = array();
		$summaries = $this->summariesForEnrollments( $userId, $result['enrollments'] );

		foreach ( $result['enrollments'] as $enrollment ) {
			if ( EnrollmentStatus::Cancelled === $enrollment->status ) {
				continue;
			}

			$item = $this->buildCourseItemFromEnrollment( $enrollment, $userId, $summaries[ $enrollment->courseId ] ?? null );

			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * @param list<Enrollment> $enrollments
	 * @return array<int, ProgressSummary>
	 */
	private function summariesForEnrollments( int $userId, array $enrollments ): array {
		$courseIds = array();
		foreach ( $enrollments as $enrollment ) {
			if ( EnrollmentStatus::Cancelled === $enrollment->status ) {
				continue;
			}
			$courseIds[] = $enrollment->courseId;
		}

		return $this->progressRepository->getSummariesForUser( $userId, $courseIds );
	}

	private function buildCourseItemFromEnrollment( Enrollment $enrollment, int $userId, ?ProgressSummary $summary ): ?StudentCourseItemDto {
		$course = $this->courseRepository->findById( $enrollment->courseId );

		if ( null === $course || ! $this->isCourseVisibleInStudentLibrary( $course->status ) ) {
			return null;
		}

		$progressPct  = null !== $summary ? $summary->pctComplete : 0.0;
		$isComplete   = null !== $enrollment->completedAt || EnrollmentStatus::Completed === $enrollment->status;
		$structure    = $this->loadGatedStructure( $course->id, true, $userId, false, true );
		$flat         = $this->flattenLessons( $structure );
		$lastLessonId = $this->publishedResumeLessonId( null !== $summary ? $summary->lastLessonId : null, $flat );
		$completedIds = $this->progressRepository->getCompletedLessonIds( $userId, $course->id );

		return new StudentCourseItemDto(
			$course->id,
			$course->title,
			$course->slug,
			$progressPct,
			$lastLessonId,
			$this->firstAccessibleLessonId( $flat ),
			$isComplete,
			$course->featuredImageId,
			$course->enrollmentType->value,
			count( $flat ),
			count( $completedIds ),
		);
	}

	private function canSelfEnroll( int $userId, Course $course, bool $isEnrolled ): bool {
		if ( CourseStatus::Published !== $course->status || $isEnrolled || $userId <= 0 ) {
			return false;
		}

		if ( CourseAccessRules::isAfterAccessEnd( $course->settings, $this->clock->now() ) ) {
			return false;
		}

		return $course->enrollmentType->allowsSelfEnroll();
	}

	private function assertCourseAccessWindow( Course $course, int $userId, bool $staff = false ): void {
		$now = $this->clock->now();

		if ( CourseAccessRules::isBeforeAccessStart( $course->settings, $now ) ) {
			$exception = new ForbiddenException( 'This course has not opened yet.' );
			$exception->forReason( ForbiddenException::REASON_UNAVAILABLE );
			throw $exception;
		}

		if ( ! $staff && CourseAccessRules::isAfterAccessEnd( $course->settings, $now ) ) {
			$exception = new ForbiddenException( 'This course has closed.' );
			$exception->forReason( ForbiddenException::REASON_CLOSED );
			throw $exception;
		}

		$enrollment = $this->enrollmentRepository->findByUserAndCourse( $userId, $course->id );
		if (
			null !== $enrollment
			&& ( EnrollmentStatus::Active === $enrollment->status || EnrollmentStatus::Completed === $enrollment->status )
			&& CourseAccessRules::isEnrollmentExpired( $enrollment->expiresAt, $now )
		) {
			$exception = new ForbiddenException( 'Your access to this course has expired.' );
			$exception->forReason( ForbiddenException::REASON_EXPIRED );
			throw $exception;
		}
	}

	/**
	 * Mark draft lessons/quizzes and treat draft quizzes as player quizzes.
	 *
	 * @return array{structure: CourseStructureDto, draftLessonIds: list<int>, draftQuizIds: list<int>}
	 */
	private function annotateDraftPreviewStructure( CourseStructureDto $structure, int $courseId ): array {
		$lessonIds = array();
		foreach ( $structure->sections as $section ) {
			foreach ( $section->lessons as $lesson ) {
				$lessonIds[] = $lesson->id;
			}
		}

		$lessonStates = array();
		if ( null !== $this->lessonRepository && $courseId > 0 ) {
			$lessonStates = $this->lessonRepository->publicationStatesByCourseId( $courseId );
		}

		$quizzesByLesson = array();
		if ( null !== $this->quizRepository && array() !== $lessonIds ) {
			$quizzesByLesson = $this->quizRepository->outlineQuizzesByLessonIds( $lessonIds );
		}

		$draftLessonIds = array();
		$draftQuizIds   = array();
		$sections       = array();

		foreach ( $structure->sections as $section ) {
			$lessons = array();
			foreach ( $section->lessons as $lesson ) {
				if ( 'draft' === ( $lessonStates[ $lesson->id ] ?? '' ) ) {
					$draftLessonIds[] = $lesson->id;
				}

				$hasQuiz       = $lesson->hasQuiz;
				$primaryQuizId = $lesson->primaryQuizId;
				foreach ( $quizzesByLesson[ $lesson->id ] ?? array() as $quiz ) {
					$quizState = (string) ( $quiz['state'] ?? 'other' );
					if ( 'published' !== $quizState && 'draft' !== $quizState ) {
						continue;
					}
					$quizId = (int) ( $quiz['id'] ?? 0 );
					if ( 'draft' === $quizState && $quizId > 0 ) {
						$draftQuizIds[] = $quizId;
					}
					if ( ! $hasQuiz && $quizId > 0 ) {
						$hasQuiz       = true;
						$primaryQuizId = $quizId;
					}
				}

				$lessons[] = new CourseStructureLessonDto(
					$lesson->id,
					$lesson->sectionId,
					$lesson->title,
					$lesson->slug,
					$lesson->content,
					$lesson->videoUrl,
					$lesson->attachmentId,
					$lesson->isPreview,
					$lesson->availableAfterDays,
					$lesson->isDripLocked,
					$lesson->dripMessage,
					$lesson->sortOrder,
					$lesson->createdAt,
					$lesson->updatedAt,
					$lesson->featuredImageId,
					$lesson->featuredImageUrl,
					$lesson->lockReason,
					$hasQuiz,
					$primaryQuizId,
				);
			}

			$sections[] = new CourseStructureSectionDto(
				$section->id,
				$section->title,
				$section->sortOrder,
				$section->createdAt,
				$lessons,
			);
		}

		return array(
			'structure'      => new CourseStructureDto(
				$structure->courseId,
				$structure->title,
				$structure->slug,
				$structure->status,
				$sections,
			),
			'draftLessonIds' => $draftLessonIds,
			'draftQuizIds'   => $draftQuizIds,
		);
	}

	private function loadGatedStructure( int $courseId, bool $canBrowseContent, int $userId, bool $skipDrip = false, ?bool $isReallyEnrolled = null, bool $lockLikeLearner = false ): CourseStructureDto {
		$course = $this->courseRepository->findById( $courseId );

		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		$reallyEnrolled = null !== $isReallyEnrolled ? $isReallyEnrolled : $canBrowseContent;
		$enrolledAt     = $this->resolveEnrollmentDate( $userId, $courseId, $reallyEnrolled );
		// Student preview has no enrollment row. Drip uses "enrolled just now",
		// the same clock a new learner would have. Drafts stay hidden.
		if ( null === $enrolledAt && $lockLikeLearner && ! $reallyEnrolled ) {
			$enrolledAt = $this->clock->now();
		}
		$locksApply = $reallyEnrolled || $lockLikeLearner;
		// Learners, including enrolled students, see published lessons only.
		// Draft preview and builder preview pass $skipDrip and include drafts.
		// A course with no published lesson opens the empty player screen.
		$publishedOnly = ! $skipDrip;
		$rows          = $this->sectionRepository->loadStructureRows( $courseId, $publishedOnly );
		// Same order as LessonAccessService / curriculum display (ungrouped first).
		$orderedLessonIds = CourseLessonSequence::orderedLessonIds( $rows );

		$completedLessonIds = ( $reallyEnrolled && $userId > 0 )
			? $this->progressRepository->getCompletedLessonIds( $userId, $courseId )
			: array();

		/** @var array<int, CourseStructureSectionDto> $sectionsById */
		$sectionsById = array();

		foreach ( $rows as $row ) {
			$section = $row['section'];
			$lesson  = $row['lesson'];

			if ( ! isset( $sectionsById[ $section->id ] ) ) {
				$sectionsById[ $section->id ] = new CourseStructureSectionDto(
					$section->id,
					$section->title,
					$section->sortOrder,
					$section->createdAt->format( 'c' ),
					array(),
				);
			}

			if ( null === $lesson ) {
				continue;
			}

			$existing  = $sectionsById[ $section->id ];
			$lessons   = $existing->lessons;
			$lessons[] = $this->gateLesson(
				$lesson,
				$canBrowseContent,
				$enrolledAt,
				$skipDrip,
				$course,
				$orderedLessonIds,
				$completedLessonIds,
				$locksApply,
			);

			$sectionsById[ $section->id ] = new CourseStructureSectionDto(
				$existing->id,
				$existing->title,
				$existing->sortOrder,
				$existing->createdAt,
				$lessons,
			);
		}

		$sections = array_values( $sectionsById );

		usort(
			$sections,
			static function ( CourseStructureSectionDto $a, CourseStructureSectionDto $b ): int {
				if ( 0 === $a->id && 0 !== $b->id ) {
					return -1;
				}
				if ( 0 !== $a->id && 0 === $b->id ) {
					return 1;
				}

				return $a->sortOrder <=> $b->sortOrder;
			}
		);

		foreach ( $sections as $index => $section ) {
			$lessons = $section->lessons;
			usort(
				$lessons,
				static fn( CourseStructureLessonDto $a, CourseStructureLessonDto $b ): int => $a->sortOrder <=> $b->sortOrder
			);
			$sections[ $index ] = new CourseStructureSectionDto(
				$section->id,
				$section->title,
				$section->sortOrder,
				$section->createdAt,
				$lessons,
			);
		}

		return new CourseStructureDto(
			$course->id,
			$course->title,
			$course->slug,
			$course->status->value,
			$sections,
		);
	}

	/**
	 * @param list<int> $orderedLessonIds
	 * @param list<int> $completedLessonIds
	 */
	private function gateLesson(
		Lesson $lesson,
		bool $canBrowseContent,
		?\DateTimeImmutable $enrolledAt,
		bool $skipDrip = false,
		?Course $course = null,
		array $orderedLessonIds = array(),
		array $completedLessonIds = array(),
		bool $reallyEnrolled = false,
	): CourseStructureLessonDto {
		$dripState = $skipDrip || ! $reallyEnrolled
			? array(
				'locked'  => false,
				'message' => null,
			)
			: $this->resolveDripState( $lesson, $reallyEnrolled, $enrolledAt, $completedLessonIds );

		$progressionLocked  = false;
		$progressionMessage = null;
		if ( ! $skipDrip && $reallyEnrolled && null !== $course ) {
			$progressionLocked = CourseAccessRules::isLessonBlockedByProgression(
				$course->settings,
				$lesson->id,
				$orderedLessonIds,
				$completedLessonIds
			);
			if ( $progressionLocked ) {
				$progressionMessage = 'Finish the previous lesson first.';
			}
		}

		$locked     = $dripState['locked'] || $progressionLocked;
		$lockMsg    = $dripState['locked'] ? $dripState['message'] : $progressionMessage;
		$lockReason = null;
		if ( $dripState['locked'] ) {
			$lockReason = ForbiddenException::REASON_DRIP;
		} elseif ( $progressionLocked ) {
			$lockReason = ForbiddenException::REASON_PROGRESSION;
		}
		$canAccess     = ( ( $canBrowseContent || $lesson->isPreview ) && ! $locked );
		$primaryQuizId = null !== $this->quizService
			? $this->quizService->primaryPublishedQuizIdForLesson( $lesson->id )
			: 0;
		$hasQuiz       = $primaryQuizId > 0;

		return new CourseStructureLessonDto(
			$lesson->id,
			$lesson->sectionId,
			$lesson->title,
			$lesson->slug,
			$canAccess ? $lesson->content : '',
			$canAccess ? $lesson->videoUrl : null,
			$canAccess ? $lesson->attachmentId : null,
			$lesson->isPreview,
			$lesson->availableAfterDays,
			$locked,
			$lockMsg,
			$lesson->sortOrder,
			$lesson->createdAt->format( 'c' ),
			$lesson->updatedAt->format( 'c' ),
			$canAccess ? $lesson->featuredImageId : null,
			'',
			$lockReason,
			$hasQuiz,
			$primaryQuizId,
		);
	}

	/**
	 * @return array{locked: bool, message: ?string}
	 */
	/**
	 * @param list<int> $completedLessonIds
	 * @return array{locked: bool, message: ?string}
	 */
	private function resolveDripState( \MintLMS\Domain\Lesson\Lesson $lesson, bool $isEnrolled, ?\DateTimeImmutable $enrolledAt, array $completedLessonIds = array() ): array {
		$now = $this->clock->now();

		if ( in_array( $lesson->id, $completedLessonIds, true ) ) {
			return array(
				'locked'  => false,
				'message' => null,
			);
		}

		if ( ! DripAccessEvaluator::isLocked( $lesson->availableAfterDays, $enrolledAt, $now, $isEnrolled ) ) {
			return array(
				'locked'  => false,
				'message' => null,
			);
		}

		$opensAt = DripAccessEvaluator::availableAt( $lesson->availableAfterDays, $enrolledAt );

		return array(
			'locked'  => true,
			'message' => null !== $opensAt
				? 'opens_at:' . $opensAt->getTimestamp()
				: 'This lesson is not available yet.',
		);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function quizzesOutlineForLesson( int $lessonId, int $userId, bool $isEditorPreview ): array {
		$quizzes = array();

		if ( null === $this->quizService || $userId <= 0 || $lessonId <= 0 ) {
			return $quizzes;
		}

		try {
			$quizDtos = $this->quizService->listByLessonId( $lessonId, $userId, true, $isEditorPreview );
		} catch ( ForbiddenException | NotFoundException $exception ) {
			return $quizzes;
		}

		foreach ( $quizDtos as $quizDto ) {
			$questions     = array();
			$questionCount = count( $quizDto->questions );

			foreach ( $quizDto->questions as $question ) {
				$text = trim( wp_strip_all_tags( (string) $question->prompt ) );
				if ( '' === $text ) {
					$text = \MintLMS\Infrastructure\PostType\PostTypes::questionContentsTitle( $question->id, $question->prompt );
				}
				if ( '' === trim( $text ) ) {
					$text = 'Untitled question';
				}
				$questions[] = array(
					'id'   => $question->id,
					'text' => $text,
				);
			}

			$quizzes[] = array(
				'id'        => $quizDto->id,
				'title'     => '' !== trim( $quizDto->title ) ? $quizDto->title : 'Quiz',
				'meta'      => 1 === $questionCount
					? '1 question'
					: $questionCount . ' questions',
				'questions' => $questions,
			);
		}

		return $quizzes;
	}

	/**
	 * Published course-overview outline: every visible lesson includes its published quizzes.
	 *
	 * Guests and learners see published quizzes only. Draft flags stay on the editor outline.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function buildStudentCourseContentOutline( CourseStructureDto $structure, bool $canBrowseContent ): array {
		if ( null === $this->quizRepository ) {
			return $this->buildContentOutline( $structure, 0, false, $canBrowseContent );
		}

		$lessonIds = array();
		foreach ( $structure->sections as $section ) {
			foreach ( $section->lessons as $lesson ) {
				$lessonIds[] = $lesson->id;
			}
		}

		$quizzesByLesson = $this->quizRepository->outlineQuizzesByLessonIds( $lessonIds );
		$quizIds         = array();
		foreach ( $quizzesByLesson as $quizzes ) {
			foreach ( $quizzes as $quiz ) {
				if ( 'published' === (string) ( $quiz['state'] ?? '' ) ) {
					$quizIds[] = (int) ( $quiz['id'] ?? 0 );
				}
			}
		}

		$questionCounts = array();
		if ( array() !== $quizIds ) {
			$questionCounts = $this->quizRepository->questionCountsByQuizIds( $quizIds );
		}

		$outline = array();
		foreach ( $structure->sections as $section ) {
			$lessons = array();

			foreach ( $section->lessons as $lesson ) {
				$quizzes = array();
				foreach ( $quizzesByLesson[ $lesson->id ] ?? array() as $quiz ) {
					if ( 'published' !== (string) ( $quiz['state'] ?? '' ) ) {
						continue;
					}

					$quizId         = (int) ( $quiz['id'] ?? 0 );
					$publishedCount = (int) ( $questionCounts[ $quizId ]['published'] ?? 0 );
					$quizzes[]      = array(
						'id'            => $quizId,
						'title'         => (string) ( $quiz['title'] ?? '' ),
						'meta'          => '',
						'questionCount' => $publishedCount,
						'questions'     => array(),
					);
				}

				$accessible = ! $lesson->isDripLocked && ( $canBrowseContent || $lesson->isPreview );
				$lessons[]  = array(
					'id'          => $lesson->id,
					'title'       => $lesson->title,
					'meta'        => '',
					'accessible'  => $accessible,
					'isPreview'   => $lesson->isPreview,
					'lockReason'  => $lesson->lockReason,
					'lockMessage' => $lesson->dripMessage,
					'quizzes'     => $quizzes,
				);
			}

			$outline[] = array(
				'id'      => $section->id,
				'title'   => $section->title,
				'meta'    => '',
				'lessons' => $lessons,
			);
		}

		return $outline;
	}

	/**
	 * Nested Section → Lesson → Quiz → Question outline for the S3 course overview.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function buildContentOutline( CourseStructureDto $structure, int $userId, bool $isEditorPreview, bool $canBrowseContent = true ): array {
		$outline = array();

		foreach ( $structure->sections as $section ) {
			$lessons = array();

			foreach ( $section->lessons as $lesson ) {
				$quizzes = $userId > 0
					? $this->quizzesOutlineForLesson( $lesson->id, $userId, $isEditorPreview )
					: array();

				$quizCount = count( $quizzes );
				$metaParts = array();
				if ( $quizCount > 0 ) {
					$metaParts[] = 1 === $quizCount ? '1 quiz' : $quizCount . ' quizzes';
				}

				$accessible = $isEditorPreview
					|| ( ! $lesson->isDripLocked && ( $canBrowseContent || $lesson->isPreview ) );

				$lessons[] = array(
					'id'          => $lesson->id,
					'title'       => $lesson->title,
					'meta'        => array() === $metaParts ? 'No quiz yet' : implode( ' · ', $metaParts ),
					'accessible'  => $accessible,
					'isPreview'   => $lesson->isPreview,
					'lockReason'  => $lesson->lockReason,
					'lockMessage' => $lesson->dripMessage,
					'quizzes'     => $quizzes,
				);
			}

			$lessonCount = count( $lessons );
			$outline[]   = array(
				'id'      => $section->id,
				'title'   => $section->title,
				'meta'    => 1 === $lessonCount ? '1 lesson' : $lessonCount . ' lessons',
				'lessons' => $lessons,
			);
		}

		return $outline;
	}

	/**
	 * Editor course-content table: published and draft groups, lessons, and quizzes.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function buildEditorContentOutline( CourseStructureDto $structure ): array {
		$outline   = array();
		$lessonIds = array();

		foreach ( $structure->sections as $section ) {
			foreach ( $section->lessons as $lesson ) {
				$lessonIds[] = $lesson->id;
			}
		}

		$batch = $this->editorContentBatch( $structure->courseId, $lessonIds );

		foreach ( $structure->sections as $section ) {
			$lessons = array();

			foreach ( $section->lessons as $lesson ) {
				$lessonState = $batch['lessonStates'][ $lesson->id ] ?? $this->lessonPublicationState( $lesson->id, false );
				if ( 'published' !== $lessonState && 'draft' !== $lessonState ) {
					continue;
				}

				$quizzes = array();
				foreach ( $batch['quizzesByLesson'][ $lesson->id ] ?? array() as $quiz ) {
					$quizState = (string) ( $quiz['state'] ?? 'other' );
					if ( 'published' !== $quizState && 'draft' !== $quizState ) {
						continue;
					}

					$quizId         = (int) ( $quiz['id'] ?? 0 );
					$publishedCount = (int) ( $batch['questionCounts'][ $quizId ]['published'] ?? 0 );
					$draftCount     = (int) ( $batch['questionCounts'][ $quizId ]['draft'] ?? 0 );
					$questions      = array();
					foreach ( $batch['questionsByQuiz'][ $quizId ] ?? array() as $question ) {
						$questions[] = array(
							'id'      => (int) ( $question['id'] ?? 0 ),
							'text'    => (string) ( $question['text'] ?? '' ),
							'isDraft' => 'draft' === (string) ( $question['state'] ?? '' ),
						);
					}
					$quizzes[] = array(
						'id'                 => $quizId,
						'title'              => (string) ( $quiz['title'] ?? '' ),
						'meta'               => '',
						'isDraft'            => 'draft' === $quizState,
						'questionCount'      => $publishedCount + $draftCount,
						'draftQuestionCount' => $draftCount,
						'questions'          => $questions,
					);
				}

				$lessons[] = array(
					'id'         => $lesson->id,
					'title'      => $lesson->title,
					'meta'       => '',
					'accessible' => true,
					'isDraft'    => 'draft' === $lessonState,
					'isPreview'  => $lesson->isPreview,
					'quizzes'    => $quizzes,
				);
			}

			if ( 0 === $section->id && array() === $lessons ) {
				continue;
			}

			$outline[] = array(
				'id'      => $section->id,
				'title'   => $section->title,
				'meta'    => '',
				'lessons' => $lessons,
			);
		}

		return $outline;
	}

	/**
	 * Batched publication data for the editor course page.
	 *
	 * @param list<int> $lessonIds Lesson ids in course order.
	 * @return array{
	 *   courseId: int,
	 *   lessonStates: array<int, string>,
	 *   quizzesByLesson: array<int, list<array{id: int, lessonId: int, title: string, state: string}>>,
	 *   questionCounts: array<int, array{published: int, draft: int}>,
	 *   questionsByQuiz: array<int, list<array{id: int, text: string, state: string}>>
	 * }
	 */
	private function editorContentBatch( int $courseId, array $lessonIds ): array {
		if ( null !== $this->editorContentBatch && $this->editorContentBatch['courseId'] === $courseId && $courseId > 0 ) {
			return $this->editorContentBatch;
		}

		$lessonStates = array();
		if ( null !== $this->lessonRepository && $courseId > 0 ) {
			$lessonStates = $this->lessonRepository->publicationStatesByCourseId( $courseId );
		}

		$quizzesByLesson = array();
		$quizIds         = array();
		if ( null !== $this->quizRepository && array() !== $lessonIds ) {
			$quizzesByLesson = $this->quizRepository->outlineQuizzesByLessonIds( $lessonIds );
			foreach ( $quizzesByLesson as $quizzes ) {
				foreach ( $quizzes as $quiz ) {
					$quizIds[] = (int) ( $quiz['id'] ?? 0 );
				}
			}
		}

		$questionCounts  = array();
		$questionsByQuiz = array();
		if ( null !== $this->quizRepository && array() !== $quizIds ) {
			$questionCounts  = $this->quizRepository->questionCountsByQuizIds( $quizIds );
			$questionsByQuiz = $this->quizRepository->outlineQuestionsByQuizIds( $quizIds );
		}

		$batch = array(
			'courseId'        => $courseId,
			'lessonStates'    => $lessonStates,
			'quizzesByLesson' => $quizzesByLesson,
			'questionCounts'  => $questionCounts,
			'questionsByQuiz' => $questionsByQuiz,
		);

		if ( $courseId > 0 ) {
			$this->editorContentBatch = $batch;
		}

		return $batch;
	}

	/**
	 * Published lesson and quiz counts for student overview CTAs.
	 *
	 * @return array{
	 *   hasDraftContent: bool,
	 *   draftLessonCount: int,
	 *   draftQuizCount: int,
	 *   draftQuestionCount: int,
	 *   publishedLessonCount: int,
	 *   publishedQuizCount: int,
	 *   previewDraftLessonId: int
	 * }
	 */
	private function studentPublicationCounts( int $courseId ): array {
		$publishedRows      = $this->sectionRepository->loadStructureRows( $courseId, true );
		$publishedLessonIds = array();

		foreach ( $publishedRows as $row ) {
			$lesson = $row['lesson'] ?? null;
			if ( null !== $lesson ) {
				$publishedLessonIds[ (int) $lesson->id ] = true;
			}
		}

		$publishedQuizCount = 0;
		if ( null !== $this->quizRepository ) {
			foreach ( array_keys( $publishedLessonIds ) as $lessonId ) {
				foreach ( $this->quizRepository->findAllByLessonId( (int) $lessonId, true ) as $quiz ) {
					if ( 'published' === $this->quizPublicationState( $quiz->id ) ) {
						++$publishedQuizCount;
					}
				}
			}
		}

		return array(
			'hasDraftContent'      => false,
			'draftLessonCount'     => 0,
			'draftQuizCount'       => 0,
			'draftQuestionCount'   => 0,
			'publishedLessonCount' => count( $publishedLessonIds ),
			'publishedQuizCount'   => $publishedQuizCount,
			'previewDraftLessonId' => 0,
		);
	}

	/**
	 * @return 'published'|'draft'|'other'
	 */
	private function lessonPublicationState( int $lessonId, bool $inPublishedStructure ): string {
		if ( null !== $this->lessonRepository ) {
			return $this->lessonRepository->publicationState( $lessonId );
		}

		return $inPublishedStructure ? 'published' : 'other';
	}

	/**
	 * @return 'published'|'draft'|'other'
	 */
	private function quizPublicationState( int $quizId ): string {
		if ( null !== $this->quizRepository ) {
			return $this->quizRepository->quizPublicationState( $quizId );
		}

		return 'other';
	}

	private function canEditorPreviewCourse( int $userId, CourseStatus $status, int $authorId ): bool {
		if ( $userId <= 0 || null === $this->authorization || CourseStatus::Trashed === $status ) {
			return false;
		}

		return $this->authorization->canEditCourse( $userId, $authorId );
	}

	private function canViewCourseOnFrontend( int $userId, CourseStatus $status, int $authorId ): bool {
		if ( CourseStatus::Published === $status || CourseStatus::Archived === $status ) {
			return true;
		}

		return $this->canEditorPreviewCourse( $userId, $status, $authorId );
	}

	private function isCourseVisibleInStudentLibrary( CourseStatus $status ): bool {
		return CourseStatus::Published === $status || CourseStatus::Archived === $status;
	}

	private function resolveEnrollmentDate( int $userId, int $courseId, bool $isEnrolled ): ?\DateTimeImmutable {
		if ( ! $isEnrolled || $userId <= 0 ) {
			return null;
		}

		$enrollment = $this->enrollmentRepository->findByUserAndCourse( $userId, $courseId );

		return $enrollment?->enrolledAt;
	}

	/**
	 * Published quizzes for a finished course after lesson access has closed.
	 *
	 * @return list<QuizDto>
	 */
	private function publishedQuizzesForCompletedCourse( int $lessonId, int $userId, ForbiddenException|NotFoundException $exception ): array {
		if ( ! $exception instanceof ForbiddenException || ForbiddenException::REASON_CLOSED !== $exception->reason() ) {
			return array();
		}

		$courseId = $this->courseIdForLesson( $lessonId );
		$summary  = $courseId > 0 ? $this->progressRepository->getSummary( $userId, $courseId ) : null;
		$complete = $courseId > 0 && (
			$this->progressRepository->isEnrollmentCompleted( $userId, $courseId )
			|| ( null !== $summary && $summary->isCourseComplete() )
		);

		if ( null === $this->quizRepository || $userId <= 0 || ! $complete ) {
			return array();
		}

		$quizzes = array();
		foreach ( $this->quizRepository->findAllByLessonId( $lessonId, true ) as $quiz ) {
			$questions = $this->quizRepository->findQuestionsByQuizId( $quiz->id, true );
			$quizzes[] = QuizDto::fromQuiz( $quiz, $questions, false );
		}

		return $quizzes;
	}

	private function courseIdForLesson( int $lessonId ): int {
		if ( null === $this->lessonRepository ) {
			return 0;
		}

		$lesson = $this->lessonRepository->findById( $lessonId );

		return null !== $lesson ? (int) $lesson->courseId : 0;
	}

	private function lessonHasAccessibleContent( CourseStructureLessonDto $lesson, bool $isEnrolled ): bool {
		if ( $lesson->isDripLocked ) {
			return false;
		}

		if ( $isEnrolled || $lesson->isPreview ) {
			return true;
		}

		return false;
	}

	/**
	 * @param list<CourseStructureLessonDto> $lessons Published lessons in player order.
	 */
	private function publishedResumeLessonId( ?int $lastLessonId, array $lessons ): ?int {
		if ( null === $lastLessonId || $lastLessonId <= 0 ) {
			return null;
		}

		foreach ( $lessons as $lesson ) {
			if ( (int) $lesson->id === $lastLessonId ) {
				return $lastLessonId;
			}
		}

		return null;
	}

	/**
	 * @param list<CourseStructureLessonDto> $lessons
	 */
	private function firstLessonId( array $lessons ): ?int {
		if ( array() === $lessons ) {
			return null;
		}

		return $lessons[0]->id;
	}

	/**
	 * @param list<CourseStructureLessonDto> $lessons
	 */
	private function firstAccessibleLessonId( array $lessons ): ?int {
		foreach ( $lessons as $lesson ) {
			if ( ! $lesson->isDripLocked && ( '' !== $lesson->content || null !== $lesson->videoUrl ) ) {
				return $lesson->id;
			}
		}

		return $this->firstLessonId( $lessons );
	}

	/**
	 * @return list<CourseStructureLessonDto>
	 */
	private function flattenLessons( CourseStructureDto $structure ): array {
		$lessons = array();

		foreach ( $structure->sections as $section ) {
			foreach ( $section->lessons as $lesson ) {
				$lessons[] = $lesson;
			}
		}

		return $lessons;
	}

	private function findLessonInStructure( CourseStructureDto $structure, int $lessonId ): ?CourseStructureLessonDto {
		foreach ( $structure->sections as $section ) {
			foreach ( $section->lessons as $lesson ) {
				if ( $lesson->id === $lessonId ) {
					return $lesson;
				}
			}
		}

		return null;
	}

	/**
	 * @param list<CourseStructureLessonDto> $lessons
	 */
	private function lessonIndex( array $lessons, int $lessonId ): int {
		foreach ( $lessons as $index => $lesson ) {
			if ( $lesson->id === $lessonId ) {
				return $index;
			}
		}

		return -1;
	}

	/**
	 * @param array<string, int> $dayCounts
	 * @return list<StudentDashboardWeekDayDto>
	 */
	private function buildWeekDayDtos(
		\DateTimeImmutable $weekStart,
		array $dayCounts,
		string $todayKey,
	): array {
		$labels = array(
			__( 'Mon', 'mint-lms' ),
			__( 'Tue', 'mint-lms' ),
			__( 'Wed', 'mint-lms' ),
			__( 'Thu', 'mint-lms' ),
			__( 'Fri', 'mint-lms' ),
			__( 'Sat', 'mint-lms' ),
			__( 'Sun', 'mint-lms' ),
		);
		$days   = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$day    = $weekStart->modify( '+' . $i . ' days' );
			$key    = $day->format( 'Y-m-d' );
			$days[] = new StudentDashboardWeekDayDto(
				$key,
				$labels[ $i ],
				(int) ( $dayCounts[ $key ] ?? 0 ),
				$key === $todayKey,
			);
		}

		return $days;
	}

	/**
	 * @param list<StudentDashboardWeekDayDto> $days
	 */
	private function bestDayLabel( array $days ): ?string {
		$best = null;
		foreach ( $days as $day ) {
			if ( null === $best || $day->count > $best->count ) {
				$best = $day;
			}
		}
		if ( null === $best || $best->count <= 0 ) {
			return null;
		}

		if ( 1 === $best->count ) {
			return sprintf(
				/* translators: 1: weekday short label, 2: lesson count */
				__( '%1$s, %2$d lesson', 'mint-lms' ),
				$best->label,
				$best->count
			);
		}

		return sprintf(
			/* translators: 1: weekday short label, 2: lesson count */
			__( '%1$s, %2$d lessons', 'mint-lms' ),
			$best->label,
			$best->count
		);
	}

	private function courseTitleInitial( string $title ): string {
		$trimmed = trim( $title );
		if ( '' === $trimmed ) {
			return '?';
		}
		if ( 1 === preg_match( '/\p{L}|\p{N}/u', $trimmed, $matches ) ) {
			return mb_strtoupper( $matches[0] );
		}

		return '?';
	}

	private function personInitials( string $name ): string {
		$parts = preg_split( '/\s+/', trim( $name ) );
		if ( false === $parts || array() === $parts ) {
			return '?';
		}
		if ( 1 === count( $parts ) ) {
			return strtoupper( mb_substr( $parts[0], 0, 2 ) );
		}

		return strtoupper( mb_substr( $parts[0], 0, 1 ) . mb_substr( $parts[ count( $parts ) - 1 ], 0, 1 ) );
	}

	private function timeOfDayGreeting(): string {
		$hour = (int) ( function_exists( 'wp_date' ) ? wp_date( 'G' ) : gmdate( 'G' ) );
		if ( $hour < 12 ) {
			return __( 'Good morning', 'mint-lms' );
		}
		if ( $hour < 17 ) {
			return __( 'Good afternoon', 'mint-lms' );
		}

		return __( 'Good evening', 'mint-lms' );
	}

	/**
	 * @param list<CourseStructureLessonDto> $flat
	 * @param array<int, true>               $completedSet
	 */
	private function resolveContinueLesson( array $flat, array $completedSet ): ?CourseStructureLessonDto {
		foreach ( $flat as $lesson ) {
			if ( ! isset( $completedSet[ (int) $lesson->id ] ) ) {
				return $lesson;
			}
		}

		return null;
	}

	private function buildPlayerLessonUrl( string $playerUrl, int $courseId, ?int $lessonId ): string {
		$args = array();
		if ( $courseId > 0 ) {
			$args['mint_course']    = (string) $courseId;
			$args['mintlms_course'] = (string) $courseId;
		}
		if ( null !== $lessonId && $lessonId > 0 ) {
			$args['mint_lesson'] = (string) $lessonId;
		}

		return array() === $args ? $playerUrl : add_query_arg( $args, $playerUrl );
	}

	/**
	 * @param array<string, mixed>|null           $continuePack
	 * @param list<StudentDashboardCourseCardDto> $courseCards
	 * @return array{headline: string, sub: string, steps: list<StudentDashboardStepDto>}
	 */
	private function buildDashboardNextSteps( ?array $continuePack, int $userId, array $courseCards = array() ): array {
		if ( null === $continuePack ) {
			if ( array() !== $courseCards ) {
				foreach ( $courseCards as $card ) {
					if ( ! $card->isComplete ) {
						return array(
							'headline' => __( 'No open courses right now', 'mint-lms' ),
							'sub'      => __( 'Find more courses in the catalog when you are ready.', 'mint-lms' ),
							'steps'    => array(),
						);
					}
				}

				return array(
					'headline' => __( 'Nice work, your courses are complete', 'mint-lms' ),
					'sub'      => __( 'Browse the catalog when you are ready for the next one.', 'mint-lms' ),
					'steps'    => array(),
				);
			}

			return array(
				'headline' => __( 'Enroll in a course to start', 'mint-lms' ),
				'sub'      => __( 'Browse the catalog and open your first lesson.', 'mint-lms' ),
				'steps'    => array(),
			);
		}

		/** @var list<CourseStructureLessonDto> $flat */
		$flat         = $continuePack['flat'];
		$completedSet = $continuePack['completedSet'];
		$continue     = $continuePack['continue'];
		$steps        = array();
		$doneLabels   = array();
		foreach ( $flat as $lesson ) {
			if ( isset( $completedSet[ (int) $lesson->id ] ) ) {
				$doneLabels[] = (string) $lesson->title;
			}
		}
		$recentDone = array_slice( $doneLabels, -2 );
		$n          = 1;
		foreach ( $recentDone as $label ) {
			$steps[] = new StudentDashboardStepDto( $n, $label, 'done' );
			++$n;
		}

		$currentTitle = null !== $continue ? (string) $continue->title : '';
		if ( '' !== $currentTitle ) {
			$steps[] = new StudentDashboardStepDto( $n, $currentTitle, 'now' );
			++$n;
		}

		$quizStepLabel = __( 'Pass the quiz to continue', 'mint-lms' );
		$passHint      = 70;
		$headline      = __( 'Keep going in your course', 'mint-lms' );
		$sub           = __( 'Finish the current lesson, then continue through the curriculum.', 'mint-lms' );

		if ( null !== $continue && null !== $this->quizService ) {
			$lessonId = (int) $continue->id;
			if ( $this->quizService->lessonRequiresQuizPass( $lessonId ) ) {
				try {
					$quizzes = $this->quizService->listByLessonId( $lessonId, $userId, true, false );
				} catch ( ForbiddenException | NotFoundException $exception ) {
					$quizzes = array();
				}
				foreach ( $quizzes as $quiz ) {
					if ( array() === $quiz->questions ) {
						continue;
					}
					$passHint      = (int) $quiz->passPercent;
					$quizStepLabel = sprintf(
						/* translators: %d: pass percent */
						__( 'Pass the quiz (%d%% or more)', 'mint-lms' ),
						$passHint
					);
					$headline = __( 'Pass one quiz to unlock the next group', 'mint-lms' );
					$sub      = sprintf(
						/* translators: %d: pass percent */
						__( 'Finish the lesson, then score %d%% or more on its quiz.', 'mint-lms' ),
						$passHint
					);
					break;
				}
				$steps[] = new StudentDashboardStepDto( $n, $quizStepLabel, '' );
			} else {
				$next = null;
				foreach ( $flat as $index => $lesson ) {
					if ( (int) $lesson->id === (int) $continue->id && isset( $flat[ $index + 1 ] ) ) {
						$next = $flat[ $index + 1 ];
						break;
					}
				}
				if ( null !== $next ) {
					$steps[] = new StudentDashboardStepDto( $n, (string) $next->title, '' );
				}
			}
		}

		return array(
			'headline' => $headline,
			'sub'      => $sub,
			'steps'    => array_slice( $steps, 0, 4 ),
		);
	}

	/**
	 * @param list<array<string, mixed>> $allItems
	 * @return list<StudentDashboardComingUpDto>
	 */
	private function buildDashboardComingUp( array $allItems, \DateTimeImmutable $nowLocal, int $userId ): array {
		$items = array();

		foreach ( $allItems as $pack ) {
			if ( $pack['isComplete'] ) {
				continue;
			}
			/** @var list<CourseStructureLessonDto> $flat */
			$flat         = $pack['flat'];
			$completedSet = $pack['completedSet'];
			$enrolledAt   = $pack['enrolledAt'] instanceof \DateTimeImmutable ? $pack['enrolledAt'] : null;
			/** @var Course $course */
			$course = $pack['course'];

			foreach ( $flat as $lesson ) {
				$lessonId = (int) $lesson->id;
				if ( isset( $completedSet[ $lessonId ] ) ) {
					continue;
				}

				$unlockAt = null;
				if (
					null !== $enrolledAt
					&& null !== $lesson->availableAfterDays
					&& $lesson->availableAfterDays > 0
				) {
					$candidate = $enrolledAt->modify( '+' . (int) $lesson->availableAfterDays . ' days' );
					if ( $candidate > $nowLocal ) {
						$unlockAt = $candidate;
					}
				}

				if ( null !== $this->quizService && $userId > 0 ) {
					try {
						$quizzes = $this->quizService->listByLessonId( $lessonId, $userId, true, false );
					} catch ( ForbiddenException | NotFoundException $exception ) {
						$quizzes = array();
					}
					foreach ( $quizzes as $quiz ) {
						if ( array() === $quiz->questions ) {
							continue;
						}
						if ( $this->quizService->hasPassed( $userId, (int) $quiz->id ) ) {
							continue;
						}
						$qCount = count( $quiz->questions );
						if ( 1 === $qCount ) {
							$detail = sprintf(
								/* translators: 1: question count, 2: pass percent */
								__( '%1$d question. Pass mark %2$d%%.', 'mint-lms' ),
								$qCount,
								(int) $quiz->passPercent
							);
						} else {
							$detail = sprintf(
								/* translators: 1: question count, 2: pass percent */
								__( '%1$d questions. Pass mark %2$d%%.', 'mint-lms' ),
								$qCount,
								(int) $quiz->passPercent
							);
						}
						$items[] = array(
							'at'     => $unlockAt,
							'title'  => (string) $quiz->title,
							'detail' => $detail,
						);
						break;
					}
				}

				if ( null !== $unlockAt ) {
					$items[] = array(
						'at'     => $unlockAt,
						'title'  => (string) $lesson->title,
						'detail' => sprintf(
							/* translators: %s: course title */
							__( 'Opens in %s. Keep going.', 'mint-lms' ),
							$course->title
						),
					);
				}

				if ( count( $items ) >= 6 ) {
					break 2;
				}
			}
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				$aAt = $a['at'] instanceof \DateTimeImmutable ? $a['at']->getTimestamp() : PHP_INT_MAX;
				$bAt = $b['at'] instanceof \DateTimeImmutable ? $b['at']->getTimestamp() : PHP_INT_MAX;
				return $aAt <=> $bAt;
			}
		);

		$out   = array();
		$shown = 0;
		foreach ( $items as $item ) {
			if ( $shown >= 3 ) {
				break;
			}
			$at = $item['at'] instanceof \DateTimeImmutable ? $item['at'] : null;
			if ( null !== $at ) {
				$dayNumber = $at->format( 'j' );
				$weekday   = function_exists( 'wp_date' )
					? (string) wp_date( 'D', $at->getTimestamp() )
					: $at->format( 'D' );
			} else {
				$dayNumber = (string) ( $shown + 1 );
				$weekday   = __( 'Next', 'mint-lms' );
			}
			$out[] = new StudentDashboardComingUpDto(
				$dayNumber,
				$weekday,
				(string) $item['title'],
				(string) $item['detail'],
			);
			++$shown;
		}

		return $out;
	}
}
