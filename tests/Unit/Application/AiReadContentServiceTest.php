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
            $quizService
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

        $result = $this->service->getCourse(1, 2);

        $this->assertArrayHasKey('course', $result);
        $this->assertArrayHasKey('sections', $result);
        $this->assertSame('Intro', $result['sections'][0]['lessons'][0]['title']);
        $this->assertArrayNotHasKey('content', $result['sections'][0]['lessons'][0]);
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
