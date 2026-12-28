<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ProgressLifecycleInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\CourseStructureService;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\Section;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Application\Contract\UserLookupInterface;
use PHPUnit\Framework\TestCase;

final class AiReadContentServiceTest extends TestCase
{
    private CourseRepositoryInterface $courseRepository;

    private SectionRepositoryInterface $sectionRepository;

    private LessonRepositoryInterface $lessonRepository;

    private QuizRepositoryInterface $quizRepository;

    private AuthorizationInterface $authorization;

    private Clock $clock;

    private AiReadContentService $service;

    protected function setUp(): void
    {
        $this->courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $this->sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $this->lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->clock = $this->createMock(Clock::class);
        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));

        $progressLifecycle = $this->createMock(ProgressLifecycleInterface::class);
        $this->quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $quizRepository = $this->quizRepository;
        $progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $userLookup = $this->createMock(UserLookupInterface::class);

        $courseService = new CourseService(
            $this->courseRepository,
            $this->authorization,
            $this->clock
        );
        $structureService = new CourseStructureService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->authorization
        );
        $lessonService = new LessonService(
            $this->lessonRepository,
            $this->sectionRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $progressLifecycle
        );
        $quizService = new QuizService(
            $quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $progressRepository,
            $userLookup
        );

        $this->service = new AiReadContentService(
            $courseService,
            $structureService,
            $lessonService,
            $quizService,
            $this->quizRepository
        );
    }

    public function test_list_courses_rejects_trashed_status(): void
    {
        $this->courseRepository->expects($this->never())->method('list');

        $this->expectException(ValidationException::class);

        $this->service->listCourses(1, 1, 20, 'trashed');
    }

    public function test_list_courses_rejects_unknown_status(): void
    {
        $this->courseRepository->expects($this->never())->method('list');

        $this->expectException(ValidationException::class);

        $this->service->listCourses(1, 1, 20, 'pending');
    }

    public function test_list_courses_clamps_per_page(): void
    {
        $this->authorization->method('canListCourses')->with(7)->willReturn(true);
        $this->authorization->method('canViewAllCourses')->with(7)->willReturn(true);

        $empty = ['courses' => [], 'total' => 0];
        $seenPerPage = [];
        $this->courseRepository
            ->expects($this->atLeastOnce())
            ->method('list')
            ->willReturnCallback(function (int $page, int $perPage) use ($empty, &$seenPerPage): array {
                unset($page);
                $seenPerPage[] = $perPage;

                return $empty;
            });

        $result = $this->service->listCourses(7, 1, 999, '', '');

        $this->assertContains(50, $seenPerPage);
        $this->assertSame(50, $result['perPage']);
        $this->assertSame([], $result['items']);
    }

    public function test_get_course_strips_lesson_content(): void
    {
        $course = $this->sampleCourse();
        $section = new Section(10, 1, 'Basics', 0, new \DateTimeImmutable('2026-01-15 10:00:00'));
        $lesson = new Lesson(
            20,
            10,
            1,
            'Intro',
            'intro',
            'SECRET BODY',
            null,
            null,
            false,
            null,
            0,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );

        $this->courseRepository->method('findById')->with(1)->willReturn($course);
        $this->authorization->method('canViewCourse')->with(2, 2)->willReturn(true);
        $this->sectionRepository
            ->method('loadStructureRows')
            ->with(1)
            ->willReturn([
                ['section' => $section, 'lesson' => $lesson],
            ]);
        $this->quizRepository->method('outlineQuizzesByLessonIds')->willReturn([]);

        $result = $this->service->getCourse(1, 2);

        $this->assertArrayHasKey('course', $result);
        $this->assertArrayHasKey('sections', $result);
        $this->assertSame('draft', $result['course']['status']);
        $this->assertSame('Intro', $result['sections'][0]['lessons'][0]['title']);
        $this->assertArrayNotHasKey('content', $result['sections'][0]['lessons'][0]);
        $this->assertArrayNotHasKey('hasQuiz', $result['sections'][0]['lessons'][0]);
        $this->assertArrayNotHasKey('primaryQuizId', $result['sections'][0]['lessons'][0]);
        $this->assertSame([], $result['sections'][0]['lessons'][0]['quizIds']);
    }

    public function test_get_course_returns_quiz_ids_including_drafts(): void
    {
        $course = $this->sampleCourse();
        $section = new Section(10, 1, 'Basics', 0, new \DateTimeImmutable('2026-01-15 10:00:00'));
        $lesson = new Lesson(
            20,
            10,
            1,
            'Intro',
            'intro',
            'Body',
            null,
            null,
            false,
            null,
            0,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );

        $this->courseRepository->method('findById')->with(1)->willReturn($course);
        $this->authorization->method('canViewCourse')->with(2, 2)->willReturn(true);
        $this->sectionRepository
            ->method('loadStructureRows')
            ->with(1)
            ->willReturn([
                ['section' => $section, 'lesson' => $lesson],
            ]);
        $this->quizRepository
            ->method('outlineQuizzesByLessonIds')
            ->with([20])
            ->willReturn([
                20 => [
                    [
                        'id' => 72345,
                        'lessonId' => 20,
                        'title' => 'Draft quiz',
                        'authorId' => 2,
                        'state' => 'draft',
                    ],
                ],
            ]);

        $result = $this->service->getCourse(1, 2);

        $this->assertSame([72345], $result['sections'][0]['lessons'][0]['quizIds']);
        $this->assertArrayNotHasKey('hasQuiz', $result['sections'][0]['lessons'][0]);
        $this->assertArrayNotHasKey('primaryQuizId', $result['sections'][0]['lessons'][0]);
    }

    public function test_forbidden_reads_return_not_found(): void
    {
        $course = $this->sampleCourse();
        $this->courseRepository->method('findById')->with(1)->willReturn($course);
        $this->authorization->method('canViewCourse')->willReturn(false);

        try {
            $this->service->getCourse(1, 9);
            $this->fail('Forbidden course read must look like not found.');
        } catch (NotFoundException $exception) {
            $this->assertSame('Course not found.', $exception->getMessage());
        }

        $lesson = new Lesson(
            20,
            10,
            1,
            'Intro',
            'intro',
            'Body',
            null,
            null,
            false,
            null,
            0,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );
        $this->lessonRepository->method('findById')->with(20)->willReturn($lesson);

        try {
            $this->service->getLesson(20, 9);
            $this->fail('Forbidden lesson read must look like not found.');
        } catch (NotFoundException $exception) {
            $this->assertSame('Lesson not found.', $exception->getMessage());
        }

        $quiz = new \MintLMS\Domain\Quiz\Quiz(5, 20, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->lessonRepository->method('findById')->with(20)->willReturn($lesson);
        $this->authorization->method('canEditCourse')->willReturn(false);

        try {
            $this->service->getQuiz(5, 9);
            $this->fail('Forbidden quiz read must look like not found.');
        } catch (NotFoundException $exception) {
            $this->assertSame('Quiz not found.', $exception->getMessage());
        }
    }

    public function test_get_course_returns_not_found_when_id_is_not_a_mint_course(): void
    {
        $this->courseRepository->method('findById')->with(999)->willReturn(null);

        $this->expectException(NotFoundException::class);

        $this->service->getCourse(999, 2);
    }

    public function test_get_lesson_returns_not_found_when_id_is_not_a_mint_lesson(): void
    {
        $this->lessonRepository->method('findById')->with(999)->willReturn(null);

        $this->expectException(NotFoundException::class);

        $this->service->getLesson(999, 2);
    }

    public function test_get_quiz_returns_not_found_when_id_is_not_a_mint_quiz(): void
    {
        $this->quizRepository->method('findById')->with(999)->willReturn(null);

        $this->expectException(NotFoundException::class);

        $this->service->getQuiz(999, 2);
    }

    public function test_reads_return_draft_or_published_status(): void
    {
        $course = $this->sampleCourse();
        $section = new Section(10, 1, 'Basics', 0, new \DateTimeImmutable('2026-01-15 10:00:00'));
        $lesson = new Lesson(
            20,
            10,
            1,
            'Intro',
            'intro',
            'Body',
            null,
            null,
            false,
            null,
            0,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );
        $quiz = new \MintLMS\Domain\Quiz\Quiz(5, 20, 1, 'Quiz', 70, 0);

        $this->courseRepository->method('findById')->with(1)->willReturn($course);
        $this->authorization->method('canViewCourse')->with(2, 2)->willReturn(true);
        $this->authorization->method('canEditCourse')->willReturn(true);
        $this->sectionRepository->method('loadStructureRows')->with(1)->willReturn([
            ['section' => $section, 'lesson' => $lesson],
        ]);
        $this->quizRepository->method('outlineQuizzesByLessonIds')->willReturn([]);
        $this->lessonRepository->method('findById')->with(20)->willReturn($lesson);
        $this->lessonRepository->method('postStatus')->with(20)->willReturn('publish');
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('quizPostStatus')->with(5)->willReturn('draft');
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, false)->willReturn([]);

        $courseRead = $this->service->getCourse(1, 2);
        $lessonRead = $this->service->getLesson(20, 2);
        $quizRead = $this->service->getQuiz(5, 2);

        $this->assertSame('draft', $courseRead['course']['status']);
        $this->assertSame('published', $lessonRead['status']);
        $this->assertSame(array(), $lessonRead['quizzes']);
        $this->assertSame('draft', $quizRead['status']);
    }

    public function test_get_lesson_lists_quizzes(): void
    {
        $lesson = new Lesson(
            20,
            10,
            1,
            'Intro',
            'intro',
            'Body',
            null,
            null,
            false,
            null,
            0,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse());
        $this->lessonRepository->method('findById')->with(20)->willReturn($lesson);
        $this->lessonRepository->method('postStatus')->with(20)->willReturn('draft');
        $this->authorization->method('canViewCourse')->willReturn(true);
        $this->quizRepository->method('outlineQuizzesByLessonIds')->with(array(20))->willReturn(
            array(
                20 => array(
                    array(
                        'id' => 5,
                        'lessonId' => 20,
                        'title' => 'Check',
                        'authorId' => 2,
                        'state' => 'draft',
                    ),
                ),
            )
        );

        $lessonRead = $this->service->getLesson(20, 2);

        $this->assertSame(
            array(
                array(
                    'id' => 5,
                    'title' => 'Check',
                    'status' => 'draft',
                ),
            ),
            $lessonRead['quizzes']
        );
    }

    public function test_get_quiz_returns_option_media_ids(): void
    {
        $quiz = new \MintLMS\Domain\Quiz\Quiz(5, 0, 0, 'Quiz', 70, 0);
        $question = new \MintLMS\Domain\Quiz\QuizQuestion(
            8,
            5,
            \MintLMS\Domain\Quiz\QuizQuestion::TYPE_MCQ,
            'Pick a city',
            ['Paris', 'Lyon'],
            'Paris',
            0,
            1,
            \MintLMS\Domain\Quiz\EssayGradingMode::NOT_GRADED_NO_POINTS,
            'Text Box',
            [44, null],
        );

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->authorization->method('canCreateCourse')->willReturn(true);
        $this->authorization->method('ownsPost')->willReturn(true);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, false)->willReturn([$question]);

        $result = $this->service->getQuiz(5, 2);

        $this->assertSame([44, null], $result['questions'][0]['option_media']);
        $this->assertSame(['Paris', 'Lyon'], $result['questions'][0]['options']);
        $this->assertArrayNotHasKey('optionMedia', $result['questions'][0]);
    }

    public function test_search_lessons_rejects_empty_query(): void
    {
        $this->lessonRepository->expects($this->never())->method('searchByTitle');

        $this->expectException(ValidationException::class);

        $this->service->searchLessons(2, '   ', null, 10);
    }

    private function sampleCourse(): Course
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');

        return new Course(
            1,
            'Sample Course',
            'sample-course',
            'Desc',
            null,
            CourseStatus::Draft,
            EnrollmentType::Free,
            2,
            $now,
            $now,
        );
    }
}
