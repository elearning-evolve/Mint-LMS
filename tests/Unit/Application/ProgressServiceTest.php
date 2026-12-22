<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Event\DomainEventPublisher;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Progress\ProgressService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Enrollment\Enrollment;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Domain\Event\CourseCompleted;
use MintLMS\Domain\Event\DomainEvent;
use MintLMS\Domain\Event\LessonCompleted;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\CompleteLessonResult;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Progress\ProgressSummary;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Domain\Shared\UserId;
use PHPUnit\Framework\TestCase;

final class ProgressServiceTest extends TestCase
{
    private ProgressRepositoryInterface $repository;

    private DomainEventPublisher $events;

    private Clock $clock;

    private ProgressService $service;

    /** @var list<DomainEvent> */
    private array $publishedEvents = [];

    protected function setUp(): void
    {
        $this->repository = $this->createMock(ProgressRepositoryInterface::class);
        $this->clock = $this->createMock(Clock::class);
        $dispatcher = $this->createMock(\MintLMS\Application\Contract\EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (DomainEvent $event): void {
            $this->publishedEvents[] = $event;
        });
        $this->events = new DomainEventPublisher($dispatcher);
        $this->service = new ProgressService($this->repository, $this->events, $this->clock);

        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));
        $this->publishedEvents = [];
    }

    public function test_completing_lesson_twice_does_not_double_count(): void
    {
        $userId = 5;
        $lessonId = 10;
        $courseId = 1;
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $summary = $this->sampleSummary($userId, $courseId, 1, 2, 50.0);

        $this->repository->method('findLessonCourseId')->with($lessonId)->willReturn($courseId);
        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(true);

        $this->repository
            ->expects($this->exactly(2))
            ->method('completeLesson')
            ->with($userId, $lessonId, $courseId, $now)
            ->willReturnOnConsecutiveCalls(
                new CompleteLessonResult(true, $summary, false),
                new CompleteLessonResult(false, $summary, false),
            );

        $first = $this->service->completeLesson($userId, $lessonId);
        $second = $this->service->completeLesson($userId, $lessonId);

        $this->assertTrue($first->wasNewlyCompleted);
        $this->assertFalse($second->wasNewlyCompleted);
        $this->assertSame(1, $summary->lessonsDone);
        $this->assertCount(1, $this->publishedEvents);
        $this->assertInstanceOf(LessonCompleted::class, $this->publishedEvents[0]);
    }

    public function test_completing_last_lesson_marks_course_complete(): void
    {
        $userId = 3;
        $lessonId = 20;
        $courseId = 2;
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $summary = $this->sampleSummary($userId, $courseId, 2, 2, 100.0);

        $this->repository->method('findLessonCourseId')->with($lessonId)->willReturn($courseId);
        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(true);
        $this->repository
            ->method('completeLesson')
            ->willReturn(new CompleteLessonResult(true, $summary, true));

        $result = $this->service->completeLesson($userId, $lessonId);

        $this->assertTrue($result->courseJustCompleted);
        $this->assertTrue($result->summary->isCourseComplete());
        $this->assertCount(2, $this->publishedEvents);
        $this->assertInstanceOf(LessonCompleted::class, $this->publishedEvents[0]);
        $this->assertInstanceOf(CourseCompleted::class, $this->publishedEvents[1]);
    }

    public function test_progress_percent_correct_when_lessons_added_mid_course(): void
    {
        $userId = 7;
        $courseId = 4;
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $staleSummary = $this->sampleSummary($userId, $courseId, 2, 2, 100.0);
        $freshSummary = $this->sampleSummary($userId, $courseId, 2, 3, 66.67);

        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(true);
        $this->repository->method('getSummary')->with($userId, $courseId)->willReturn($staleSummary);
        $this->repository->method('countLessonsInCourse')->with($courseId)->willReturn(3);
        $this->repository->method('getCompletedLessonIds')->with($userId, $courseId)->willReturn([1, 2]);
        $this->repository->expects($this->never())->method('recalculateSummary');
        $this->repository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(false);

        $progress = $this->service->getProgressForUser($userId, $courseId);

        $this->assertSame(2, $progress->lessonsDone);
        $this->assertSame(3, $progress->lessonsTotal);
        $this->assertSame(66.67, $progress->pctComplete);
        $this->assertFalse($progress->isCourseComplete);
    }

    public function test_completed_course_stays_complete_when_a_lesson_is_added(): void
    {
        $userId = 7;
        $courseId = 4;
        $summary = $this->sampleSummary($userId, $courseId, 2, 2, 100.0);

        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(true);
        $this->repository->method('getSummary')->with($userId, $courseId)->willReturn($summary);
        $this->repository->method('countLessonsInCourse')->with($courseId)->willReturn(3);
        $this->repository->method('getCompletedLessonIds')->with($userId, $courseId)->willReturn([1, 2]);
        $this->repository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(true);
        $this->repository->expects($this->never())->method('recalculateSummary');
        $this->repository->expects($this->never())->method('markEnrollmentCompletedIfNeeded');

        $progress = $this->service->getProgressForUser($userId, $courseId);

        $this->assertSame(2, $progress->lessonsDone);
        $this->assertSame(3, $progress->lessonsTotal);
        $this->assertSame(66.67, $progress->pctComplete);
        $this->assertTrue($progress->isCourseComplete);
    }

    public function test_drafted_lesson_keeps_old_record_out_of_percent_and_leaves_completion(): void
    {
        $userId = 8;
        $courseId = 1;
        $staleSummary = $this->sampleSummary($userId, $courseId, 3, 3, 100.0);

        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(true);
        $this->repository->method('getSummary')->with($userId, $courseId)->willReturn($staleSummary);
        $this->repository->method('countLessonsInCourse')->with($courseId)->willReturn(2);
        $this->repository->method('getCompletedLessonIds')->with($userId, $courseId)->willReturn([201, 202]);
        $this->repository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(true);
        $this->repository->expects($this->never())->method('recalculateSummary');
        $this->repository->expects($this->never())->method('uncompleteLesson');
        $this->repository->expects($this->never())->method('completeLesson');
        $this->repository->expects($this->never())->method('markEnrollmentCompletedIfNeeded');

        $progress = $this->service->getProgressForUser($userId, $courseId);

        $this->assertSame(2, $progress->lessonsDone);
        $this->assertSame(2, $progress->lessonsTotal);
        $this->assertSame(100.0, $progress->pctComplete);
        $this->assertTrue($progress->isCourseComplete);
    }

    public function test_content_change_does_not_email_an_already_completed_learner(): void
    {
        $userId = 7;
        $courseId = 4;
        $enrollments = $this->createMock(EnrollmentRepositoryInterface::class);
        $service = new ProgressService(
            $this->repository,
            $this->events,
            $this->clock,
            null,
            null,
            null,
            null,
            null,
            null,
            $enrollments,
        );
        $summary = $this->sampleSummary($userId, $courseId, 2, 3, 66.67);

        $enrollments->method('listByCourse')->with($courseId, 1, 50, null)->willReturn([
            'enrollments' => [
                new Enrollment(1, $userId, $courseId, EnrollmentStatus::Completed, new \DateTimeImmutable('2026-01-01 00:00:00'), null, new \DateTimeImmutable('2026-01-10 09:00:00')),
            ],
            'total' => 1,
        ]);
        $this->repository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(true);
        $this->repository->expects($this->once())->method('recalculateSummary')->willReturn($summary);
        $this->repository->expects($this->never())->method('markEnrollmentCompletedIfNeeded');

        $service->refreshLearnersAfterContentChange($courseId);

        $this->assertSame([], $this->publishedEvents);
    }

    public function test_get_progress_does_not_write_summary(): void
    {
        $userId = 8;
        $courseId = 1;
        $staleSummary = $this->sampleSummary($userId, $courseId, 3, 3, 100.0);

        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(true);
        $this->repository->method('getSummary')->with($userId, $courseId)->willReturn($staleSummary);
        $this->repository->method('countLessonsInCourse')->with($courseId)->willReturn(2);
        $this->repository->method('getCompletedLessonIds')->with($userId, $courseId)->willReturn([201]);
        $this->repository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(true);
        $this->repository->expects($this->never())->method('recalculateSummary');
        $this->repository->expects($this->never())->method('completeLesson');
        $this->repository->expects($this->never())->method('markEnrollmentCompletedIfNeeded');

        $progress = $this->service->getProgressForUser($userId, $courseId);

        $this->assertSame(1, $progress->lessonsDone);
        $this->assertSame(2, $progress->lessonsTotal);
        $this->assertSame(50.0, $progress->pctComplete);
        $this->assertTrue($progress->isCourseComplete);
    }

    public function test_deleting_lesson_recalculates_progress(): void
    {
        $lessonId = 15;
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');

        $this->repository
            ->expects($this->once())
            ->method('onLessonDeleted')
            ->with($lessonId, $now);

        $this->service->onLessonDeleted($lessonId);
    }

    public function test_non_enrolled_user_cannot_complete(): void
    {
        $userId = 9;
        $lessonId = 11;
        $courseId = 5;

        $this->repository->method('findLessonCourseId')->with($lessonId)->willReturn($courseId);
        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(false);
        $this->repository->expects($this->never())->method('completeLesson');

        $this->expectException(ForbiddenException::class);

        $this->service->completeLesson($userId, $lessonId);
    }

    public function test_lesson_id_from_another_course_rejected(): void
    {
        $userId = 4;
        $lessonId = 8;
        $actualCourseId = 10;
        $claimedCourseId = 99;

        $this->repository->method('findLessonCourseId')->with($lessonId)->willReturn($actualCourseId);
        $this->repository->expects($this->never())->method('isUserEnrolled');
        $this->repository->expects($this->never())->method('completeLesson');

        $this->expectException(ForbiddenException::class);

        $this->service->completeLesson($userId, $lessonId, $claimedCourseId);
    }

    public function test_complete_throws_not_found_for_missing_lesson(): void
    {
        $this->repository->method('findLessonCourseId')->with(404)->willReturn(null);

        $this->expectException(NotFoundException::class);

        $this->service->completeLesson(1, 404);
    }

    public function test_enrolled_editor_draft_preview_refuses_progress_writes(): void
    {
        $repository = $this->createMock(ProgressRepositoryInterface::class);
        $lessons = $this->createMock(LessonRepositoryInterface::class);
        $courses = $this->createMock(CourseRepositoryInterface::class);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $service = new ProgressService(
            $repository,
            $this->events,
            $this->clock,
            null,
            null,
            $courses,
            null,
            $lessons,
            $authorization,
        );

        $repository->method('findLessonCourseId')->with(10)->willReturn(1);
        $repository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $lessons->method('publicationState')->with(10)->willReturn('published');
        $courses->method('findById')->with(1)->willReturn($this->sampleCourse(1, 7));
        $authorization->method('canEditCourse')->with(7, 7)->willReturn(true);
        $repository->expects($this->never())->method('completeLesson');
        $repository->expects($this->never())->method('uncompleteLesson');

        try {
            $service->completeLesson(7, 10, 1, true, true);
            $this->fail('Draft preview complete must be refused.');
        } catch (ForbiddenException $exception) {
            $this->assertSame('Draft preview does not save progress.', $exception->getMessage());
        }

        try {
            $service->markVideoWatched(7, 10, 1, true);
            $this->fail('Draft preview video watch must be refused.');
        } catch (ForbiddenException $exception) {
            $this->assertSame('Draft preview does not save progress.', $exception->getMessage());
        }

        try {
            $service->tryAutoCompleteLesson(7, 10, 1, true);
            $this->fail('Draft preview auto-complete must be refused.');
        } catch (ForbiddenException $exception) {
            $this->assertSame('Draft preview does not save progress.', $exception->getMessage());
        }

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Draft preview does not save progress.');
        $service->uncompleteLesson(7, 10, 1, true);
    }

    public function test_course_completes_from_published_lessons_when_a_draft_completion_remains(): void
    {
        $userId = 8;
        $courseId = 1;
        $staleSummary = $this->sampleSummary($userId, $courseId, 3, 3, 100.0);

        $this->repository->method('isUserEnrolled')->with($userId, $courseId)->willReturn(true);
        $this->repository->method('getSummary')->with($userId, $courseId)->willReturn($staleSummary);
        $this->repository->method('countLessonsInCourse')->with($courseId)->willReturn(2);
        $this->repository->method('getCompletedLessonIds')->with($userId, $courseId)->willReturn([201, 202]);
        $this->repository->expects($this->never())->method('recalculateSummary');
        $this->repository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(true);

        $progress = $this->service->getProgressForUser($userId, $courseId);

        $this->assertSame(2, $progress->lessonsDone);
        $this->assertSame(2, $progress->lessonsTotal);
        $this->assertSame(100.0, $progress->pctComplete);
        $this->assertTrue($progress->isCourseComplete);
    }

    public function test_archived_or_private_lesson_refuses_progress_writes(): void
    {
        $repository = $this->createMock(ProgressRepositoryInterface::class);
        $lessons = $this->createMock(LessonRepositoryInterface::class);
        $service = new ProgressService(
            $repository,
            $this->events,
            $this->clock,
            null,
            null,
            null,
            null,
            $lessons,
            null,
        );

        $repository->method('findLessonCourseId')->with(33)->willReturn(1);
        $repository->method('isUserEnrolled')->with(8, 1)->willReturn(true);
        $lessons->method('publicationState')->with(33)->willReturn('other');
        $repository->expects($this->never())->method('completeLesson');

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('This lesson is not available.');
        $service->completeLesson(8, 33, 1);
    }

    public function test_draft_lesson_refuses_progress_writes_for_every_user(): void
    {
        $repository = $this->createMock(ProgressRepositoryInterface::class);
        $lessons = $this->createMock(LessonRepositoryInterface::class);
        $service = new ProgressService(
            $repository,
            $this->events,
            $this->clock,
            null,
            null,
            null,
            null,
            $lessons,
            null,
        );

        $repository->method('findLessonCourseId')->with(22)->willReturn(1);
        $repository->method('isUserEnrolled')->with(8, 1)->willReturn(true);
        $lessons->method('publicationState')->with(22)->willReturn('draft');
        $repository->expects($this->never())->method('completeLesson');

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Draft lessons cannot save progress.');
        $service->completeLesson(8, 22, 1);
    }

    public function test_draft_preview_flag_is_ignored_for_non_editors(): void
    {
        $repository = $this->createMock(ProgressRepositoryInterface::class);
        $lessons = $this->createMock(LessonRepositoryInterface::class);
        $courses = $this->createMock(CourseRepositoryInterface::class);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $service = new ProgressService(
            $repository,
            $this->events,
            $this->clock,
            null,
            null,
            $courses,
            null,
            $lessons,
            $authorization,
        );
        $summary = $this->sampleSummary(8, 1, 1, 2, 50.0);

        $repository->method('findLessonCourseId')->with(10)->willReturn(1);
        $repository->method('isUserEnrolled')->with(8, 1)->willReturn(true);
        $lessons->method('publicationState')->with(10)->willReturn('published');
        $courses->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $authorization->method('canEditCourse')->with(8, 99)->willReturn(false);
        $repository
            ->expects($this->once())
            ->method('completeLesson')
            ->willReturn(new CompleteLessonResult(true, $summary, false));

        $result = $service->completeLesson(8, 10, 1, true, true);

        $this->assertTrue($result->wasNewlyCompleted);
    }

    public function test_get_progress_requires_enrollment(): void
    {
        $this->repository->method('isUserEnrolled')->with(2, 3)->willReturn(false);

        $this->expectException(ForbiddenException::class);

        $this->service->getProgressForUser(2, 3);
    }

    private function sampleCourse(int $courseId, int $authorId): Course
    {
        return new Course(
            $courseId,
            'Course',
            'course',
            '',
            null,
            CourseStatus::Published,
            EnrollmentType::Free,
            $authorId,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
        );
    }

    private function sampleSummary(
        int $userId,
        int $courseId,
        int $lessonsDone,
        int $lessonsTotal,
        float $pctComplete,
    ): ProgressSummary {
        return new ProgressSummary(
            UserId::fromInt($userId),
            $courseId,
            $lessonsDone,
            $lessonsTotal,
            $pctComplete,
            null,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );
    }
}
