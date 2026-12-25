<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\EssaySubmissionRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class QuizServiceResetAttemptsTest extends TestCase
{
    public function test_reset_attempts_deletes_quiz_essay_submissions(): void
    {
        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $clock = $this->createMock(Clock::class);
        $progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $userLookup = $this->createMock(UserLookupInterface::class);
        $essayRepository = $this->createMock(EssaySubmissionRepositoryInterface::class);

        $quiz = new Quiz(5, 0, 10, 'Quiz', 70, 0);
        $course = new Course(
            10,
            'Course',
            'course',
            '',
            null,
            CourseStatus::Published,
            EnrollmentType::Free,
            1,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
        );

        $quizRepository->expects($this->once())->method('findById')->with(5)->willReturn($quiz);
        $courseRepository->expects($this->once())->method('findById')->with(10)->willReturn($course);
        $authorization->expects($this->once())->method('canEditCourse')->with(3, 1)->willReturn(true);
        $quizRepository->expects($this->once())->method('deleteAttemptsByQuizId')->with(5);
        $essayRepository->expects($this->once())->method('deleteByQuizId')->with(5);

        $service = new QuizService(
            $quizRepository,
            $lessonRepository,
            $courseRepository,
            $authorization,
            $clock,
            $progressRepository,
            $userLookup,
            null,
            $essayRepository,
        );

        $service->resetAttempts(5, 3);
    }
}
