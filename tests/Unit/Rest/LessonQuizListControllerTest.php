<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Rest;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Http\Rest\Controller\QuizController;
use PHPUnit\Framework\TestCase;

final class LessonQuizListControllerTest extends TestCase
{
    private QuizRepositoryInterface $quizRepository;

    private LessonRepositoryInterface $lessonRepository;

    private AuthorizationInterface $authorization;

    private QuizController $controller;

    protected function setUp(): void
    {
        $this->quizRepository   = $this->createMock(QuizRepositoryInterface::class);
        $this->lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $this->authorization    = $this->createMock(AuthorizationInterface::class);
        $clock                  = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));

        $service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->createMock(CourseRepositoryInterface::class),
            $this->authorization,
            $clock,
            $this->createMock(ProgressRepositoryInterface::class),
            $this->createMock(UserLookupInterface::class),
        );

        $this->authorization->method('getCurrentUserId')->willReturn(7);
        $this->controller = new QuizController($service, $this->authorization);
    }

    public function test_list_by_lesson_returns_every_quiz_with_questions(): void
    {
        $this->allowManagedLessonWithTwoQuizzes();

        $response = $this->controller->listByLesson($this->request(10));
        $data     = $response->get_data();

        $this->assertSame(200, $response->get_status());
        $this->assertTrue($data['success']);
        $this->assertCount(2, $data['data']['items']);
        $this->assertSame(21, $data['data']['items'][0]['id']);
        $this->assertSame(22, $data['data']['items'][1]['id']);
        $this->assertSame(31, $data['data']['items'][0]['questions'][0]['id']);
        $this->assertSame(32, $data['data']['items'][1]['questions'][0]['id']);
    }

    public function test_list_by_lesson_missing_lesson_returns_404(): void
    {
        $this->lessonRepository->method('findById')->with(99)->willReturn(null);

        $response = $this->controller->listByLesson($this->request(99));
        $data     = $response->get_data();

        $this->assertSame(404, $response->get_status());
        $this->assertFalse($data['success']);
        $this->assertSame('not_found', $data['error']['code']);
    }

    public function test_list_by_lesson_forbidden_returns_403(): void
    {
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->standaloneLesson());
        $this->authorization->method('canCreateCourse')->with(7)->willReturn(true);
        $this->authorization->method('canViewAllContent')->with(7)->willReturn(false);
        $this->authorization->method('ownsPost')->with(7, 10)->willReturn(false);

        $response = $this->controller->listByLesson($this->request(10));
        $data     = $response->get_data();

        $this->assertSame(403, $response->get_status());
        $this->assertFalse($data['success']);
        $this->assertSame('forbidden', $data['error']['code']);
    }

    public function test_singular_lesson_quiz_still_returns_only_the_first_quiz(): void
    {
        $this->allowManagedLessonWithTwoQuizzes();

        $response = $this->controller->getByLesson($this->request(10));
        $data     = $response->get_data();

        $this->assertSame(200, $response->get_status());
        $this->assertTrue($data['success']);
        $this->assertSame(21, $data['data']['id']);
        $this->assertSame('First quiz', $data['data']['title']);
        $this->assertArrayNotHasKey('items', $data['data']);
    }

    private function allowManagedLessonWithTwoQuizzes(): void
    {
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->standaloneLesson());
        $this->authorization->method('canCreateCourse')->with(7)->willReturn(true);
        $this->authorization->method('canViewAllContent')->with(7)->willReturn(true);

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
    }

    private function standaloneLesson(): Lesson
    {
        $when = new \DateTimeImmutable('2026-01-15 10:00:00');

        return new Lesson(10, 0, 0, 'Standalone lesson', 'standalone-lesson', '', null, null, false, null, 0, $when, $when);
    }

    private function request(int $lessonId): \WP_REST_Request
    {
        $request = new \WP_REST_Request();
        $request->set_param('id', $lessonId);

        return $request;
    }
}
