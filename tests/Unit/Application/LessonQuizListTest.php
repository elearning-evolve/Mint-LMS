<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class LessonQuizListTest extends TestCase
{
    private QuizRepositoryInterface $quizRepository;

    private LessonRepositoryInterface $lessonRepository;

    private AuthorizationInterface $authorization;

    private QuizService $service;

    protected function setUp(): void
    {
        $this->quizRepository   = $this->createMock(QuizRepositoryInterface::class);
        $this->lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $this->authorization    = $this->createMock(AuthorizationInterface::class);
        $clock                  = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));

        $this->service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->createMock(CourseRepositoryInterface::class),
            $this->authorization,
            $clock,
            $this->createMock(ProgressRepositoryInterface::class),
            $this->createMock(UserLookupInterface::class),
        );
    }

    public function test_list_by_lesson_returns_every_quiz_with_questions(): void
    {
        $this->allowStandaloneLesson(10, 7);
        $first  = new Quiz(21, 10, 0, 'First quiz', 80, 0);
        $second = new Quiz(22, 10, 0, 'Second quiz', 80, 1);
        $this->quizRepository->method('findAllByLessonId')->with(10, false)->willReturn([$first, $second]);
        $this->quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            static function (int $quizId): array {
                if (21 === $quizId) {
                    return [new QuizQuestion(31, 21, QuizQuestion::TYPE_MCQ, 'First question', ['A', 'B'], 'A', 0)];
                }

                return [new QuizQuestion(32, 22, QuizQuestion::TYPE_TRUE_FALSE, 'Second question', ['true', 'false'], 'true', 0)];
            }
        );

        $quizzes = $this->service->listByLessonId(10, 7);

        $this->assertCount(2, $quizzes);
        $this->assertSame(21, $quizzes[0]->id);
        $this->assertSame(22, $quizzes[1]->id);
        $this->assertCount(1, $quizzes[0]->questions);
        $this->assertCount(1, $quizzes[1]->questions);
        $this->assertSame(31, $quizzes[0]->questions[0]->id);
        $this->assertSame(32, $quizzes[1]->questions[0]->id);
    }

    public function test_list_by_lesson_missing_lesson_is_not_found(): void
    {
        $this->lessonRepository->method('findById')->with(99)->willReturn(null);

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Lesson not found.');
        $this->service->listByLessonId(99, 7);
    }

    public function test_list_by_lesson_forbidden_when_user_cannot_manage_lesson(): void
    {
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->standaloneLesson(10));
        $this->authorization->method('canCreateCourse')->with(7)->willReturn(true);
        $this->authorization->method('canViewAllContent')->with(7)->willReturn(false);
        $this->authorization->method('ownsPost')->with(7, 10)->willReturn(false);

        $this->expectException(ForbiddenException::class);
        $this->service->listByLessonId(10, 7);
    }

    public function test_get_by_lesson_returns_only_the_first_quiz(): void
    {
        $this->allowStandaloneLesson(10, 7);
        $first  = new Quiz(21, 10, 0, 'First quiz', 80, 0);
        $second = new Quiz(22, 10, 0, 'Second quiz', 80, 1);
        $this->quizRepository->method('findAllByLessonId')->with(10, false)->willReturn([$first, $second]);
        $this->quizRepository->method('findQuestionsByQuizId')->willReturn([]);

        $quiz = $this->service->getByLessonId(10, 7);

        $this->assertNotNull($quiz);
        $this->assertSame(21, $quiz->id);
        $this->assertSame('First quiz', $quiz->title);
    }

    private function allowStandaloneLesson(int $lessonId, int $userId): void
    {
        $this->lessonRepository->method('findById')->with($lessonId)->willReturn($this->standaloneLesson($lessonId));
        $this->authorization->method('canCreateCourse')->with($userId)->willReturn(true);
        $this->authorization->method('canViewAllContent')->with($userId)->willReturn(true);
    }

    private function standaloneLesson(int $lessonId): Lesson
    {
        $when = new \DateTimeImmutable('2026-01-15 10:00:00');

        return new Lesson($lessonId, 0, 0, 'Standalone lesson', 'standalone-lesson', '', null, null, false, null, 0, $when, $when);
    }
}
