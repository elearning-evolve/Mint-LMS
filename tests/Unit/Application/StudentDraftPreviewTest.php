<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\QuizStudentQueryInterface;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Quiz\Dto\QuizDto;
use MintLMS\Application\Quiz\Dto\QuizQuestionDto;
use MintLMS\Application\Student\StudentExperienceService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseSettings;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\Section;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class StudentDraftPreviewTest extends TestCase
{
    private CourseRepositoryInterface $courseRepository;

    private SectionRepositoryInterface $sectionRepository;

    private EnrollmentRepositoryInterface $enrollmentRepository;

    private ProgressRepositoryInterface $progressRepository;

    private LessonRepositoryInterface $lessonRepository;

    private QuizRepositoryInterface $quizRepository;

    private AuthorizationInterface $authorization;

    private QuizStudentQueryInterface $quizQuery;

    private Clock $clock;

    protected function setUp(): void
    {
        $this->courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $this->sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $this->enrollmentRepository = $this->createMock(EnrollmentRepositoryInterface::class);
        $this->progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $this->lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $this->quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->quizQuery = $this->createMock(QuizStudentQueryInterface::class);
        $this->clock = $this->createMock(Clock::class);
        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-05 00:00:00'));
    }

    public function test_draft_preview_is_ignored_for_non_editors(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->willReturn(false);
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);
        $this->sectionRepository
            ->expects($this->atLeastOnce())
            ->method('loadStructureRows')
            ->with(10, true)
            ->willReturn([$this->row(201, 0, 'Published lesson', null, true)]);

        $context = $this->service()->getPlayerContext(10, 201, 0, 0, true);

        $this->assertFalse($context->isDraftPreview);
        $this->assertFalse($context->isStudentPreview);
        $this->assertSame([], $context->draftLessonIds);
        $this->assertSame([], $context->draftQuizIds);

        $this->expectException(NotFoundException::class);
        $this->service()->getPlayerContext(10, 202, 0, 0, true);
    }

    public function test_editor_draft_preview_includes_drafts_and_skips_writes(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->with(7, 1)->willReturn(true);
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->sectionRepository
            ->method('loadStructureRows')
            ->willReturnCallback(
                function (int $courseId, bool $publishedOnly = false): array {
                    unset($courseId);

                    return $publishedOnly
                        ? [$this->row(201, 0, 'Published lesson')]
                        : [
                            $this->row(201, 0, 'Published lesson'),
                            $this->row(202, 0, 'Draft lesson', 7),
                        ];
                }
            );
        $this->lessonRepository->method('publicationStatesByCourseId')->with(10)->willReturn([
            201 => 'published',
            202 => 'draft',
        ]);
        $this->quizRepository->method('outlineQuizzesByLessonIds')->willReturn([
            201 => [],
            202 => [
                [
                    'id' => 301,
                    'lessonId' => 202,
                    'title' => 'Draft quiz',
                    'state' => 'draft',
                ],
            ],
        ]);
        $this->quizQuery
            ->expects($this->once())
            ->method('listByLessonId')
            ->with(202, 7, true, true)
            ->willReturn([
                new QuizDto(
                    301,
                    202,
                    10,
                    'Draft quiz',
                    70,
                    0,
                    [new QuizQuestionDto(401, 'mcq', 'Draft question', ['A', 'B'], null, 0)],
                ),
            ]);
        $this->quizQuery->expects($this->never())->method('hasPassedLessonQuiz');
        $this->quizQuery->expects($this->never())->method('countUserAttempts');

        $this->expectNoWrites();

        $context = $this->service()->getPlayerContext(10, 202, 7, 301, true);

        $this->assertTrue($context->isDraftPreview);
        $this->assertTrue($context->isStudentPreview);
        $this->assertTrue($context->isReviewMode);
        $this->assertFalse($context->canMarkComplete);
        $this->assertSame(202, $context->currentLesson->id);
        $this->assertFalse($context->currentLesson->isDripLocked);
        $this->assertSame([202], $context->draftLessonIds);
        $this->assertSame([301], $context->draftQuizIds);
        $this->assertTrue($context->currentLesson->hasQuiz);
        $this->assertSame(301, $context->quiz?->id);
        $this->assertSame([], $context->completedLessonIds);
        $this->assertSame(0.0, $context->progressPct);
    }

    private function expectNoWrites(): void
    {
        $this->progressRepository->expects($this->never())->method('completeLesson');
        $this->progressRepository->expects($this->never())->method('uncompleteLesson');
        $this->progressRepository->expects($this->never())->method('recalculateSummary');
        $this->progressRepository->expects($this->never())->method('onLessonDeleted');
        $this->progressRepository->expects($this->never())->method('getSummary');
        $this->progressRepository->expects($this->never())->method('getCompletedLessonIds');
        $this->enrollmentRepository->expects($this->never())->method('save');
        $this->quizRepository->expects($this->never())->method('saveAttempt');
        $this->quizRepository->expects($this->never())->method('updateAttemptScore');
        $this->quizRepository->expects($this->never())->method('deleteAttemptsByQuizId');
    }

    private function service(): StudentExperienceService
    {
        return new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            $this->quizQuery,
            $this->authorization,
            $this->lessonRepository,
            $this->quizRepository,
        );
    }

    /**
     * @return array{section: Section, lesson: Lesson}
     */
    private function row(int $lessonId, int $sectionId, string $title, ?int $availableAfterDays = null, bool $isPreview = false): array
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');

        return [
            'section' => new Section($sectionId, 10, 0 === $sectionId ? '' : 'Group', 0, $now),
            'lesson' => new Lesson(
                $lessonId,
                $sectionId,
                10,
                $title,
                'lesson-' . $lessonId,
                'Body ' . $lessonId,
                null,
                null,
                $isPreview,
                $availableAfterDays,
                0,
                $now,
                $now,
            ),
        ];
    }

    private function sampleCourse(): Course
    {
        return new Course(
            10,
            'Sample Course',
            'sample-course',
            'Description',
            null,
            CourseStatus::Published,
            EnrollmentType::Open,
            1,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new CourseSettings(),
        );
    }
}
