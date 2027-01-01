<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Contract\QuizStudentQueryInterface;
use MintLMS\Application\Quiz\Dto\QuizDto;
use MintLMS\Application\Quiz\Dto\QuizGradeDto;
use MintLMS\Application\Quiz\Dto\QuizQuestionDto;
use MintLMS\Application\Student\StudentExperienceService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseSettings;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Enrollment\Enrollment;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Progress\ProgressSummary;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\Section;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Domain\Shared\UserId;
use PHPUnit\Framework\TestCase;

final class StudentExperienceServiceTest extends TestCase
{
    private CourseRepositoryInterface $courseRepository;

    private SectionRepositoryInterface $sectionRepository;

    private EnrollmentRepositoryInterface $enrollmentRepository;

    private ProgressRepositoryInterface $progressRepository;

    private Clock $clock;

    private StudentExperienceService $service;

    protected function setUp(): void
    {
        $this->courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $this->sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $this->enrollmentRepository = $this->createMock(EnrollmentRepositoryInterface::class);
        $this->progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $this->clock = $this->createMock(Clock::class);
        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-05 00:00:00'));

        $this->service = new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
        );
    }

    public function test_dashboard_excludes_completed_courses(): void
    {
        $userId = 7;
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');

        $this->enrollmentRepository
            ->method('listByUser')
            ->with($userId, 1, 100, null)
            ->willReturn([
                'enrollments' => [
                    new Enrollment(1, $userId, 10, EnrollmentStatus::Active, $now, null, null),
                    new Enrollment(2, $userId, 20, EnrollmentStatus::Completed, $now, null, $now),
                ],
                'total' => 2,
            ]);

        $this->courseRepository
            ->method('findById')
            ->willReturnMap([
                [10, $this->sampleCourse(10, 'In Progress Course')],
                [20, $this->sampleCourse(20, 'Done Course')],
            ]);

        $this->progressRepository
            ->expects($this->once())
            ->method('getSummariesForUser')
            ->with($userId, [10, 20])
            ->willReturn([
                10 => new ProgressSummary(UserId::fromInt($userId), 10, 1, 4, 25.0, 101, $now),
                20 => new ProgressSummary(UserId::fromInt($userId), 20, 2, 3, 66.67, 201, $now),
            ]);
        $this->progressRepository->expects($this->never())->method('getSummary');

        $this->sectionRepository
            ->method('loadStructureRows')
            ->willReturn($this->sampleStructureRows());

        $this->progressRepository
            ->method('getCompletedLessonIds')
            ->willReturn([]);

        $courses = $this->service->getDashboardCourses($userId);

        $this->assertCount(1, $courses);
        $this->assertSame(10, $courses[0]->courseId);
        $this->assertSame(101, $courses[0]->lastLessonId);
    }

    public function test_enrolled_reload_restores_latest_quiz_result(): void
    {
        $userId = 7;
        $course = $this->sampleCourse(10, 'Sample Course');
        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);

        $quizQuery = $this->createMock(QuizStudentQueryInterface::class);
        $quizDto = new QuizDto(
            55,
            100,
            10,
            'Lesson quiz',
            80,
            0,
            [new QuizQuestionDto(1, 'mcq', 'Pick one', ['A', 'B'], null, 0)],
        );
        $quizQuery->method('listByLessonId')->with(100, $userId, true, false)->willReturn([$quizDto]);
        $quizQuery->method('hasPassedLessonQuiz')->with($userId, 100)->willReturn(false);
        $quizQuery->method('countUserAttempts')->with(55, $userId)->willReturn(1);
        $quizQuery->method('getLatestAttemptGrade')->with($userId, 55)->willReturn(
            new QuizGradeDto(40.0, false, true, 1, 0, [], true, 0.0, 2.0, 15)
        );

        $service = new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            $quizQuery,
        );

        $context = $service->getPlayerContext(10, 100, $userId);

        $this->assertFalse($context->hasPassedQuiz);
        $this->assertSame(1, $context->quizAttemptsUsed);
        $this->assertTrue($context->lastQuizResult['pendingEssay']);
        $this->assertFalse($context->lastQuizResult['passed']);
        $this->assertSame(15, $context->lastQuizResult['timeSpentSeconds']);
    }

    public function test_dashboard_counts_completed_enrollments(): void
    {
        $userId = 7;
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $this->enrollmentRepository
            ->method('listByUser')
            ->with($userId, 1, 100, null)
            ->willReturn([
                'enrollments' => [
                    new Enrollment(2, $userId, 20, EnrollmentStatus::Completed, $now, null, $now),
                ],
                'total' => 1,
            ]);
        $this->courseRepository->method('findById')->with(20)->willReturn($this->sampleCourse(20, 'Done Course'));
        $this->progressRepository
            ->method('getSummariesForUser')
            ->willReturn([
                20 => new ProgressSummary(UserId::fromInt($userId), 20, 2, 2, 100.0, 101, $now),
            ]);
        $this->progressRepository->method('countLessonCompletionsByDay')->willReturn([]);
        $this->sectionRepository->method('loadStructureRows')->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([100, 101]);

        $dashboard = $this->service->getStudentDashboard($userId, '/player', '/catalog');

        $this->assertCount(1, $dashboard->courses);
        $this->assertTrue($dashboard->courses[0]->isComplete);
        $this->assertSame(0, $dashboard->coursesInProgress);
        $this->assertNull($dashboard->continue);
    }

    public function test_my_courses_completed_filter(): void
    {
        $userId = 7;
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');

        $this->enrollmentRepository
            ->method('listByUser')
            ->willReturn([
                'enrollments' => [
                    new Enrollment(1, $userId, 10, EnrollmentStatus::Active, $now, null, null),
                    new Enrollment(2, $userId, 20, EnrollmentStatus::Completed, $now, null, $now),
                ],
                'total' => 2,
            ]);

        $this->courseRepository
            ->method('findById')
            ->willReturnMap([
                [10, $this->sampleCourse(10, 'In Progress Course')],
                [20, $this->sampleCourse(20, 'Done Course')],
            ]);

        $this->progressRepository
            ->expects($this->once())
            ->method('getSummariesForUser')
            ->with($userId, [10, 20])
            ->willReturn([
                10 => new ProgressSummary(UserId::fromInt($userId), 10, 1, 4, 25.0, 101, $now),
                20 => new ProgressSummary(UserId::fromInt($userId), 20, 2, 3, 66.67, 201, $now),
            ]);
        $this->progressRepository->expects($this->never())->method('getSummary');

        $this->sectionRepository
            ->method('loadStructureRows')
            ->willReturn($this->sampleStructureRows());

        $this->progressRepository
            ->method('getCompletedLessonIds')
            ->willReturn([]);

        $completed = $this->service->getMyCourses($userId, 'completed');

        $this->assertCount(1, $completed);
        $this->assertSame(20, $completed[0]->courseId);
        $this->assertTrue($completed[0]->isComplete);
    }

    public function test_course_overview_strips_non_preview_content_for_guests(): void
    {
        // Free (not Open): Open allows public browse so full content is visible to guests.
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Free);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());

        $overview = $this->service->getCourseOverview(10, 0);

        $this->assertFalse($overview->isEnrolled);
        $this->assertFalse($overview->isLoggedIn);

        $lessons = $overview->structure->sections[0]->lessons;
        $this->assertSame('', $lessons[0]->content);
        $this->assertNull($lessons[0]->videoUrl);
        $this->assertSame('Preview body', $lessons[1]->content);
        $this->assertTrue($overview->curriculumVisible);
        $this->assertNotSame([], $overview->contentOutline);
    }

    public function test_free_course_shows_lesson_list_to_guests_without_access(): void
    {
        $course = $this->sampleCourse(10, 'Free Course', EnrollmentType::Free);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());

        $overview = $this->service->getCourseOverview(10, 0);

        $this->assertTrue($overview->curriculumVisible);
        $this->assertNotSame([], $overview->contentOutline);
        $this->assertFalse($overview->contentOutline[0]['lessons'][0]['accessible']);
        $this->assertFalse($overview->contentOutline[0]['lessons'][0]['isPreview']);
        $this->assertTrue($overview->contentOutline[0]['lessons'][1]['isPreview']);
        $this->assertSame('', $overview->structure->sections[0]->lessons[0]->content);
    }

    public function test_enrolled_only_lesson_list_hides_curriculum_from_guests(): void
    {
        $settings = CourseSettings::fromArray(array('lessonListVisibility' => 'enrolled'));
        $course   = $this->sampleCourse(10, 'Hidden List', EnrollmentType::Free, $settings);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());

        $overview = $this->service->getCourseOverview(10, 0);

        $this->assertFalse($overview->curriculumVisible);
        $this->assertSame([], $overview->contentOutline);
    }

    public function test_player_context_blocks_non_preview_lesson_for_guest(): void
    {
        // Free courses do not allow public browse — guest must enroll.
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Free);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);

        $this->expectException(ForbiddenException::class);

        $this->service->getPlayerContext(10, 100, 0);
    }

    public function test_player_context_allows_preview_lesson_for_guest(): void
    {
        $course = $this->sampleCourse(10, 'Sample Course');

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);

        $context = $this->service->getPlayerContext(10, 101, 0);

        $this->assertFalse($context->isEnrolled);
        $this->assertSame(101, $context->currentLesson->id);
        $this->assertSame('Preview body', $context->currentLesson->content);
    }

    public function test_player_context_blocks_drip_locked_lesson(): void
    {
        $userId = 7;
        $course = $this->sampleCourse(10, 'Sample Course');
        $enrolledAt = new \DateTimeImmutable('2026-01-01 00:00:00');

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->dripStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->enrollmentRepository
            ->method('findByUserAndCourse')
            ->with($userId, 10)
            ->willReturn(new Enrollment(1, $userId, 10, EnrollmentStatus::Active, $enrolledAt, null, null));

        try {
            $this->service->getPlayerContext(10, 100, $userId);
            $this->fail('Expected drip lock.');
        } catch (ForbiddenException $exception) {
            $opensAt = $enrolledAt->modify('+7 days')->getTimestamp();
            $this->assertSame(ForbiddenException::REASON_DRIP, $exception->reason());
            $this->assertSame('opens_at:' . $opensAt, $exception->getMessage());
        }
    }

    public function test_completed_lesson_stays_open_when_drip_is_added_later(): void
    {
        $userId = 7;
        $course = $this->sampleCourse(10, 'Sample Course');
        $enrolledAt = new \DateTimeImmutable('2026-01-01 00:00:00');

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->dripStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([100]);
        $this->enrollmentRepository
            ->method('findByUserAndCourse')
            ->with($userId, 10)
            ->willReturn(new Enrollment(1, $userId, 10, EnrollmentStatus::Active, $enrolledAt, null, null));

        $context = $this->service->getPlayerContext(10, 100, $userId);

        $this->assertSame(100, $context->currentLesson->id);
        $this->assertFalse($context->currentLesson->isDripLocked);
    }

    public function test_closed_course_blocks_enrolled_completed_and_guest_learners(): void
    {
        $settings = CourseSettings::fromArray(['accessEndAt' => '2026-01-04']);
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Open, $settings);
        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());

        $this->progressRepository->method('isUserEnrolled')->willReturnCallback(
            static fn (int $userId): bool => 7 === $userId || 8 === $userId
        );
        $this->enrollmentRepository->method('findByUserAndCourse')->willReturnCallback(
            static function (int $userId, int $courseId): ?Enrollment {
                if (7 === $userId) {
                    return new Enrollment(1, 7, $courseId, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null);
                }
                if (8 === $userId) {
                    return new Enrollment(2, 8, $courseId, EnrollmentStatus::Completed, new \DateTimeImmutable('2026-01-01 00:00:00'), null, new \DateTimeImmutable('2026-01-03 00:00:00'));
                }
                return null;
            }
        );

        foreach ([7, 8, 0] as $userId) {
            try {
                $this->service->getPlayerContext(10, 101, $userId);
                $this->fail('Expected closed course for user ' . $userId);
            } catch (ForbiddenException $exception) {
                $this->assertSame(ForbiddenException::REASON_CLOSED, $exception->reason());
                $this->assertSame('This course has closed.', $exception->getMessage());
            }
        }
    }

    public function test_closed_course_overview_hides_join_and_keeps_progress(): void
    {
        $settings = CourseSettings::fromArray(['accessEndAt' => '2026-01-04']);
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Free, $settings);
        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->with(7, 10)->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([101]);

        $overview = $this->service->getCourseOverview(10, 7);

        $this->assertTrue($overview->isClosed);
        $this->assertFalse($overview->canEnroll);
        $this->assertSame([101], $overview->completedLessonIds);
    }

    public function test_completed_student_can_open_completion_after_the_course_closes(): void
    {
        $settings = CourseSettings::fromArray(['accessEndAt' => '2026-01-04']);
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Open, $settings);
        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->with(8, 10)->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(
            new ProgressSummary(UserId::fromInt(8), 10, 1, 1, 100.0, 100, new \DateTimeImmutable('2026-01-03 00:00:00'))
        );
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([100]);
        $this->enrollmentRepository->method('findByUserAndCourse')->willReturn(
            new Enrollment(2, 8, 10, EnrollmentStatus::Completed, new \DateTimeImmutable('2026-01-01 00:00:00'), null, new \DateTimeImmutable('2026-01-03 00:00:00'))
        );

        $context = $this->service->closedCourseCompletionContext(10, 8);

        $this->assertNotNull($context);
        $this->assertTrue($context->isCourseComplete);
        $this->assertSame('Sample Course', $context->courseTitle);

        try {
            $this->service->getPlayerContext(10, 100, 8);
            $this->fail('Lessons must stay closed after the course closes.');
        } catch (ForbiddenException $exception) {
            $this->assertSame(ForbiddenException::REASON_CLOSED, $exception->reason());
        }
    }

    public function test_unfinished_student_cannot_open_completion_after_the_course_closes(): void
    {
        $settings = CourseSettings::fromArray(['accessEndAt' => '2026-01-04']);
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Open, $settings);
        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->progressRepository->method('isUserEnrolled')->with(7, 10)->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(
            new ProgressSummary(UserId::fromInt(7), 10, 0, 1, 0.0, 100, new \DateTimeImmutable('2026-01-03 00:00:00'))
        );
        $this->enrollmentRepository->method('findByUserAndCourse')->willReturn(
            new Enrollment(1, 7, 10, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null)
        );

        $this->assertNull($this->service->closedCourseCompletionContext(10, 7));
    }

    public function test_dashboard_does_not_call_an_unfinished_closed_course_complete(): void
    {
        $userId = 7;
        $settings = CourseSettings::fromArray(['accessEndAt' => '2026-01-04']);
        $course = $this->sampleCourse(10, 'Closed Course', EnrollmentType::Open, $settings);
        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->willReturn($this->sampleStructureRows());
        $this->enrollmentRepository->method('listByUser')->willReturn([
            'enrollments' => [
                new Enrollment(1, $userId, 10, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null),
            ],
            'total' => 1,
        ]);
        $this->progressRepository->method('getSummariesForUser')->willReturn([
            10 => new ProgressSummary(UserId::fromInt($userId), 10, 0, 1, 0.0, 100, new \DateTimeImmutable('2026-01-03 00:00:00')),
        ]);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);
        $this->progressRepository->method('countLessonCompletionsByDay')->willReturn([]);

        $dashboard = $this->service->getStudentDashboard($userId, 'https://example.com/player', 'https://example.com/catalog');

        $this->assertCount(1, $dashboard->courses);
        $this->assertTrue($dashboard->courses[0]->isClosed);
        $this->assertFalse($dashboard->courses[0]->isComplete);
        $this->assertSame('No open courses right now', $dashboard->nextStepsHeadline);
    }

    public function test_later_closing_date_restores_lesson_access(): void
    {
        $settings = CourseSettings::fromArray(['accessEndAt' => '2026-01-10']);
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Open, $settings);
        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([101]);
        $this->enrollmentRepository
            ->method('findByUserAndCourse')
            ->willReturn(new Enrollment(1, 7, 10, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null));

        $context = $this->service->getPlayerContext(10, 100, 7);

        $this->assertSame(100, $context->currentLesson->id);
        $this->assertSame([101], $context->completedLessonIds);
    }

    public function test_instructor_can_open_a_closed_course(): void
    {
        $settings = CourseSettings::fromArray(['accessEndAt' => '2026-01-04']);
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Open, $settings);
        $authorization = $this->createMock(\MintLMS\Application\Contract\AuthorizationInterface::class);
        $authorization->method('canEditCourse')->willReturn(true);
        $service = new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            null,
            $authorization,
        );

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);

        $context = $service->getPlayerContext(10, 100, 3);

        $this->assertSame(100, $context->currentLesson->id);
    }

    public function test_lesson_preview_allows_enrolled_student(): void
    {
        $userId = 7;
        $course = $this->sampleCourse(10, 'Sample Course');

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);

        $preview = $this->service->getLessonBuilderPreview(10, 100, $userId);

        $this->assertSame('Locked lesson', $preview['title']);
        $this->assertSame('Sample Course', $preview['courseTitle']);
        $this->assertSame(100, $preview['lessonId']);
    }

    public function test_lesson_preview_blocks_guest_for_non_preview_lesson(): void
    {
        $course = $this->sampleCourse(10, 'Sample Course', EnrollmentType::Free);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);

        $this->expectException(ForbiddenException::class);

        $this->service->getLessonBuilderPreview(10, 100, 0);
    }

    public function test_player_context_includes_quiz_when_present(): void
    {
        $userId = 7;
        $course = $this->sampleCourse(10, 'Sample Course');

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);

        $quizQuery = $this->createMock(QuizStudentQueryInterface::class);
        $quizDto = new QuizDto(
            55,
            100,
            10,
            'Lesson quiz',
            70,
            0,
            [
                new QuizQuestionDto(1, 'mcq', 'Pick one', ['A', 'B'], null, 0),
            ],
        );
        $quizQuery->method('listByLessonId')->with(100, $userId, true, false)->willReturn([$quizDto]);
        $quizQuery->method('hasPassed')->with($userId, 55)->willReturn(false);
        $quizQuery->method('hasPassedLessonQuiz')->with($userId, 100)->willReturn(false);
        $quizQuery->method('lessonRequiresQuizPass')->willReturnCallback(
            static fn( int $lessonId ): bool => 100 === $lessonId
        );
        $quizQuery->method('primaryPublishedQuizIdForLesson')->willReturnCallback(
            static fn( int $lessonId ): int => 100 === $lessonId ? 55 : 0
        );
        $quizQuery->method('countUserAttempts')->with(55, $userId)->willReturn(0);

        $service = new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            $quizQuery,
        );

        $context = $service->getPlayerContext(10, 100, $userId);

        $this->assertTrue($context->quizRequired);
        $this->assertFalse($context->hasPassedQuiz);
        $this->assertNotNull($context->quiz);
        $this->assertSame(55, $context->quiz->id);
        $this->assertTrue($context->currentLesson->hasQuiz);
    }

    public function test_player_context_honors_preferred_quiz_and_lesson_pass_gate(): void
    {
        $userId = 7;
        $course = $this->sampleCourse(10, 'Sample Course');

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);

        $first = new QuizDto(
            55,
            100,
            10,
            'Quiz A',
            70,
            0,
            [new QuizQuestionDto(1, 'mcq', 'Pick one', ['A', 'B'], null, 0)],
        );
        $second = new QuizDto(
            66,
            100,
            10,
            'Quiz B',
            70,
            1,
            [new QuizQuestionDto(2, 'true_false', 'True?', ['True', 'False'], null, 0)],
        );

        $quizQuery = $this->createMock(QuizStudentQueryInterface::class);
        $quizQuery->method('listByLessonId')->with(100, $userId, true, false)->willReturn([$first, $second]);
        $quizQuery->method('hasPassed')->willReturnMap([
            [$userId, 55, true],
            [$userId, 66, false],
        ]);
        // Completion gate is lesson-wide (all quizzes), not the displayed one only.
        $quizQuery->method('hasPassedLessonQuiz')->with($userId, 100)->willReturn(false);
        $quizQuery->method('lessonRequiresQuizPass')->willReturnCallback(
            static fn( int $lessonId ): bool => 100 === $lessonId
        );
        $quizQuery->method('primaryPublishedQuizIdForLesson')->willReturnCallback(
            static fn( int $lessonId ): int => 100 === $lessonId ? 55 : 0
        );
        $quizQuery->method('countUserAttempts')->with(66, $userId)->willReturn(1);

        $service = new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            $quizQuery,
        );

        $context = $service->getPlayerContext(10, 100, $userId, 66);

        $this->assertSame(66, $context->quiz?->id);
        $this->assertTrue($context->quizRequired);
        $this->assertFalse($context->hasPassedQuiz);
        $this->assertSame(1, $context->quizAttemptsUsed);
    }

    public function test_enrolled_learner_does_not_see_draft_lesson(): void
    {
        $userId = 7;
        $course = $this->sampleCourse(10, 'Sample Course');
        $published = $this->sampleStructureRows();

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);
        $this->enrollmentRepository
            ->method('findByUserAndCourse')
            ->willReturn(new Enrollment(1, $userId, 10, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null));
        $this->sectionRepository
            ->expects($this->atLeastOnce())
            ->method('loadStructureRows')
            ->with(10, true)
            ->willReturn($published);

        $context = $this->service->getPlayerContext(10, 100, $userId);
        $ids = [];
        foreach ($context->structure->sections as $section) {
            foreach ($section->lessons as $lesson) {
                $ids[] = $lesson->id;
            }
        }

        $this->assertSame([100, 101], $ids);
        $this->assertSame(101, $context->nextLessonId);

        $this->expectException(NotFoundException::class);
        $this->service->getPlayerContext(10, 202, $userId);
    }

    public function test_unpublished_course_is_not_found(): void
    {
        $draft = new Course(
            10,
            'Draft',
            'draft',
            '',
            null,
            CourseStatus::Draft,
            EnrollmentType::Open,
            1,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
        );

        $this->courseRepository->method('findById')->with(10)->willReturn($draft);

        $this->expectException(NotFoundException::class);

        $this->service->getCourseOverview(10, 0);
    }

    public function test_enrolled_student_sees_enabled_course_materials(): void
    {
        $settings = CourseSettings::fromArray([
            'materialsEnabled' => true,
            'materialsContent' => '<p>Download the workbook.</p>',
        ]);
        $course = $this->sampleCourse(10, 'Materials Course', EnrollmentType::Free, $settings);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->with(7, 10)->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);

        $overview = $this->service->getCourseOverview(10, 7);

        $this->assertTrue($overview->isEnrolled);
        $this->assertSame('<p>Download the workbook.</p>', $overview->materialsHtml);
    }

    public function test_guest_without_course_content_access_does_not_see_materials(): void
    {
        $settings = CourseSettings::fromArray([
            'materialsEnabled' => true,
            'materialsContent' => '<p>Download the workbook.</p>',
            'lessonListVisibility' => 'everyone',
        ]);
        $course = $this->sampleCourse(10, 'Materials Course', EnrollmentType::Free, $settings);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());

        $overview = $this->service->getCourseOverview(10, 0);

        $this->assertTrue($overview->curriculumVisible);
        $this->assertSame('', $overview->materialsHtml);
    }

    public function test_guest_with_public_browse_sees_course_materials(): void
    {
        $settings = CourseSettings::fromArray([
            'materialsEnabled' => true,
            'materialsContent' => '<p>Download the workbook.</p>',
        ]);
        $course = $this->sampleCourse(10, 'Open Materials', EnrollmentType::Open, $settings);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());

        $overview = $this->service->getCourseOverview(10, 0);

        $this->assertSame('<p>Download the workbook.</p>', $overview->materialsHtml);
    }

    public function test_disabled_course_materials_are_hidden_from_enrolled_students(): void
    {
        $settings = CourseSettings::fromArray([
            'materialsEnabled' => false,
            'materialsContent' => '<p>Download the workbook.</p>',
        ]);
        $course = $this->sampleCourse(10, 'Materials Course', EnrollmentType::Free, $settings);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->with(7, 10)->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);

        $overview = $this->service->getCourseOverview(10, 7);

        $this->assertSame('', $overview->materialsHtml);
    }

    public function test_editor_preview_sees_course_materials(): void
    {
        $authorization = $this->createMock(\MintLMS\Application\Contract\AuthorizationInterface::class);
        $authorization->method('canEditCourse')->with(3, 1)->willReturn(true);

        $service = new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            null,
            $authorization,
        );

        $settings = CourseSettings::fromArray([
            'materialsEnabled' => true,
            'materialsContent' => '<p>Editor notes.</p>',
        ]);
        $course = $this->sampleCourse(10, 'Materials Course', EnrollmentType::Free, $settings);

        $this->courseRepository->method('findById')->with(10)->willReturn($course);
        $this->sectionRepository->method('loadStructureRows')->with(10, $this->anything())->willReturn($this->sampleStructureRows());
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);

        $overview = $service->getCourseOverview(10, 3);

        $this->assertTrue($overview->isEditorPreview);
        $this->assertSame('<p>Editor notes.</p>', $overview->materialsHtml);
    }

    private function sampleCourse(int $id, string $title, EnrollmentType $enrollmentType = EnrollmentType::Open, ?CourseSettings $settings = null): Course
    {
        return new Course(
            $id,
            $title,
            'course-' . $id,
            'Description',
            null,
            CourseStatus::Published,
            $enrollmentType,
            1,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            $settings ?? new CourseSettings(),
        );
    }

    /**
     * @return list<array{section: Section, lesson: Lesson|null}>
     */
    private function sampleStructureRows(): array
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $section = new Section(1, 10, 'Section 1', 0, $now);

        return [
            [
                'section' => $section,
                'lesson' => new Lesson(
                    100,
                    1,
                    10,
                    'Locked lesson',
                    'locked-lesson',
                    'Secret content',
                    'https://example.com/video.mp4',
                    55,
                    false,
                    null,
                    0,
                    $now,
                    $now,
                ),
            ],
            [
                'section' => $section,
                'lesson' => new Lesson(
                    101,
                    1,
                    10,
                    'Preview lesson',
                    'preview-lesson',
                    'Preview body',
                    null,
                    null,
                    true,
                    null,
                    1,
                    $now,
                    $now,
                ),
            ],
        ];
    }

    public function test_catalog_includes_published_lesson_and_quiz_counts(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $course = new Course(
            10,
            'Blood',
            'blood',
            '',
            null,
            CourseStatus::Published,
            EnrollmentType::Free,
            1,
            $now,
            $now,
        );

        $this->courseRepository
            ->method('list')
            ->willReturn([
                'courses' => [$course],
                'total' => 1,
            ]);

        $section = new Section(1, 10, 'Section 1', 0, $now);
        $lesson = new Lesson(100, 1, 10, 'Lesson', 'lesson', '', null, null, false, null, 0, $now, $now);
        $this->sectionRepository
            ->method('loadStructureRows')
            ->with(10, true)
            ->willReturn([
                [
                    'section' => $section,
                    'lesson' => $lesson,
                ],
            ]);

        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $quizRepository
            ->method('findAllByLessonId')
            ->with(100, true)
            ->willReturn([
                new Quiz(55, 100, 10, 'Quiz', 80, 0),
                new Quiz(56, 100, 10, 'Draft quiz', 80, 1),
            ]);
        $quizRepository
            ->method('quizPublicationState')
            ->willReturnCallback(static fn(int $quizId): string => 55 === $quizId ? 'published' : 'draft');

        $service = new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            null,
            null,
            null,
            $quizRepository,
        );

        $catalog = $service->getPublishedCatalogCourses();

        $this->assertCount(1, $catalog);
        $this->assertSame(1, $catalog[0]->lessonCount);
        $this->assertSame(1, $catalog[0]->quizCount);
        $this->assertSame('', $catalog[0]->description);
    }

    /**
     * @return list<array{section: Section, lesson: Lesson|null}>
     */
    private function dripStructureRows(): array
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $section = new Section(1, 10, 'Section 1', 0, $now);

        return [
            [
                'section' => $section,
                'lesson' => new Lesson(
                    100,
                    1,
                    10,
                    'Drip lesson',
                    'drip-lesson',
                    'Secret content',
                    null,
                    null,
                    false,
                    7,
                    0,
                    $now,
                    $now,
                ),
            ],
        ];
    }
}
