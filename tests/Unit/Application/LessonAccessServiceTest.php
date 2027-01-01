<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Lesson\LessonAccessService;
use MintLMS\Domain\Enrollment\Enrollment;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class LessonAccessServiceTest extends TestCase
{
    private LessonRepositoryInterface $lessonRepository;

    private EnrollmentRepositoryInterface $enrollmentRepository;

    private ProgressRepositoryInterface $progressRepository;

    private Clock $clock;

    private LessonAccessService $service;

    protected function setUp(): void
    {
        $this->lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $this->enrollmentRepository = $this->createMock(EnrollmentRepositoryInterface::class);
        $this->progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $this->clock = $this->createMock(Clock::class);
        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-02 00:00:00'));
        $this->lessonRepository->method('publicationState')->willReturn('published');

        $this->service = new LessonAccessService(
            $this->lessonRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
        );
    }

    public function test_blocks_drip_locked_lesson(): void
    {
        $lesson = $this->sampleLesson(10, 5, 7);
        $this->lessonRepository->method('findById')->with(10)->willReturn($lesson);
        $this->progressRepository->method('isUserEnrolled')->with(3, 5)->willReturn(true);
        $this->enrollmentRepository
            ->method('findByUserAndCourse')
            ->with(3, 5)
            ->willReturn(new Enrollment(1, 3, 5, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null));

        try {
            $this->service->assertCanAccessLesson(3, 10);
            $this->fail('Expected ForbiddenException for drip lock.');
        } catch (ForbiddenException $exception) {
            $this->assertSame(ForbiddenException::REASON_DRIP, $exception->reason());
        }
    }

    public function test_blocks_unenrolled_access_with_enrollment_reason(): void
    {
        $lesson = $this->sampleLesson(10, 5, null);
        $this->lessonRepository->method('findById')->with(10)->willReturn($lesson);
        $this->progressRepository->method('isUserEnrolled')->with(3, 5)->willReturn(false);

        try {
            $this->service->assertCanAccessLesson(3, 10, false);
            $this->fail('Expected ForbiddenException for enrollment gate.');
        } catch (ForbiddenException $exception) {
            $this->assertSame(ForbiddenException::REASON_ENROLLMENT, $exception->reason());
        }
    }

    public function test_enrolled_learner_cannot_open_draft_private_or_archived_lesson(): void
    {
        $lesson = $this->sampleLesson(10, 5, null);
        $lessons = $this->createMock(LessonRepositoryInterface::class);
        $lessons->method('findById')->with(10)->willReturn($lesson);
        $lessons->method('publicationState')->with(10)->willReturn('other');
        $this->progressRepository->method('isUserEnrolled')->with(3, 5)->willReturn(true);

        $service = new LessonAccessService(
            $lessons,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
        );

        $this->expectException(\MintLMS\Application\Exception\NotFoundException::class);
        $service->assertCanAccessLesson(3, 10);
    }

    public function test_linear_progression_uses_published_lessons_only(): void
    {
        $sections = $this->createMock(\MintLMS\Domain\Section\SectionRepositoryInterface::class);
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $section = new \MintLMS\Domain\Section\Section(1, 5, 'Group', 0, $now);
        $sections
            ->expects($this->once())
            ->method('loadStructureRows')
            ->with(5, true)
            ->willReturn([
                ['section' => $section, 'lesson' => $this->sampleLesson(201, 5)],
                ['section' => $section, 'lesson' => $this->sampleLesson(203, 5)],
            ]);
        $this->progressRepository->method('getCompletedLessonIds')->with(3, 5)->willReturn([201]);

        $service = new LessonAccessService(
            $this->lessonRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            null,
            $sections,
        );

        $settings = new \MintLMS\Domain\Course\CourseSettings();
        $this->assertFalse($service->isProgressionLocked(3, 5, 203, $settings));
    }

    public function test_completed_lesson_is_not_drip_locked(): void
    {
        $lesson = $this->sampleLesson(10, 5, 7);
        $this->lessonRepository->method('findById')->with(10)->willReturn($lesson);
        $this->progressRepository->method('isUserEnrolled')->with(3, 5)->willReturn(true);
        $this->progressRepository->method('getCompletedLessonIds')->with(3, 5)->willReturn([10]);
        $this->enrollmentRepository
            ->method('findByUserAndCourse')
            ->with(3, 5)
            ->willReturn(new Enrollment(1, 3, 5, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null));

        $this->service->assertCanAccessLesson(3, 10);

        $this->assertFalse($this->service->isDripLocked(3, 10));
    }

    public function test_closed_course_blocks_enrolled_completed_and_guest(): void
    {
        $courses = $this->createMock(\MintLMS\Domain\Course\CourseRepositoryInterface::class);
        $courses->method('findById')->with(5)->willReturn($this->closedCourse());
        $service = new LessonAccessService(
            $this->lessonRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            $courses,
        );
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, 5, null, true));
        $this->progressRepository->method('isUserEnrolled')->willReturnCallback(
            static fn (int $userId): bool => 3 === $userId || 4 === $userId
        );

        foreach ([3, 4, 0] as $userId) {
            try {
                $service->assertCanAccessLesson($userId, 10);
                $this->fail('Expected closed course for user ' . $userId);
            } catch (ForbiddenException $exception) {
                $this->assertSame(ForbiddenException::REASON_CLOSED, $exception->reason());
            }
        }
    }

    public function test_instructor_can_open_closed_course(): void
    {
        $courses = $this->createMock(\MintLMS\Domain\Course\CourseRepositoryInterface::class);
        $courses->method('findById')->with(5)->willReturn($this->closedCourse());
        $service = new LessonAccessService(
            $this->lessonRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            $courses,
        );
        $GLOBALS['mintlms_test_user_caps'][9] = ['edit_mintlms_courses'];
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, 5));
        $this->progressRepository->method('isUserEnrolled')->with(9, 5)->willReturn(false);
        $this->enrollmentRepository->method('findByUserAndCourse')->willReturn(null);

        $service->assertCanAccessLesson(9, 10);

        $this->assertTrue(true);
    }

    public function test_allows_preview_without_enrollment(): void
    {
        $lesson = $this->sampleLesson(10, 5, 7, true);
        $this->lessonRepository->method('findById')->with(10)->willReturn($lesson);

        $this->service->assertCanAccessLesson(3, 10);

        $this->assertTrue(true);
    }

    private function closedCourse(): \MintLMS\Domain\Course\Course
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');

        return new \MintLMS\Domain\Course\Course(
            5,
            'Closed course',
            'closed-course',
            '',
            null,
            \MintLMS\Domain\Course\CourseStatus::Published,
            \MintLMS\Domain\Course\EnrollmentType::Open,
            9,
            $now,
            $now,
            \MintLMS\Domain\Course\CourseSettings::fromArray(['accessEndAt' => '2026-01-01']),
        );
    }

    private function sampleLesson(int $id, int $courseId, ?int $dripDays = null, bool $isPreview = false): Lesson
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');

        return new Lesson(
            $id,
            1,
            $courseId,
            'Lesson',
            'lesson-' . $id,
            'Content',
            null,
            null,
            $isPreview,
            $dripDays,
            0,
            $now,
            $now,
        );
    }
}
