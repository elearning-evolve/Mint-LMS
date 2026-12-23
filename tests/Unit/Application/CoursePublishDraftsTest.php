<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ContentStatusRefreshInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class CoursePublishDraftsTest extends TestCase
{
    private CourseRepositoryInterface $courses;

    private LessonRepositoryInterface $lessons;

    private QuizRepositoryInterface $quizzes;

    private AuthorizationInterface $authorization;

    private ContentStatusRefreshInterface $refresh;

    private CourseService $service;

    protected function setUp(): void
    {
        $this->courses = $this->createMock(CourseRepositoryInterface::class);
        $this->lessons = $this->createMock(LessonRepositoryInterface::class);
        $this->quizzes = $this->createMock(QuizRepositoryInterface::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->refresh = $this->createMock(ContentStatusRefreshInterface::class);
        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));

        $this->service = new CourseService(
            $this->courses,
            $this->authorization,
            $clock,
            null,
            null,
            null,
            $this->lessons,
            $this->quizzes,
            $this->refresh
        );
    }

    public function test_draft_counts_only_this_course_drafts(): void
    {
        $this->allowViewer();
        $this->stubOutline(
            [
                ['id' => 11, 'title' => 'Draft lesson', 'authorId' => 2, 'state' => 'draft'],
                ['id' => 12, 'title' => 'Live lesson', 'authorId' => 2, 'state' => 'published'],
                ['id' => 13, 'title' => 'Archived lesson', 'authorId' => 2, 'state' => 'other'],
            ],
            [
                11 => [
                    ['id' => 21, 'lessonId' => 11, 'title' => 'Draft quiz', 'authorId' => 2, 'state' => 'draft'],
                    ['id' => 22, 'lessonId' => 11, 'title' => 'Live quiz', 'authorId' => 2, 'state' => 'published'],
                    ['id' => 23, 'lessonId' => 11, 'title' => 'Archived quiz', 'authorId' => 2, 'state' => 'other'],
                ],
            ],
            [
                21 => [
                    ['id' => 31, 'text' => 'Draft question', 'authorId' => 2, 'state' => 'draft'],
                    ['id' => 32, 'text' => 'Live question', 'authorId' => 2, 'state' => 'published'],
                    ['id' => 33, 'text' => 'Archived question', 'authorId' => 2, 'state' => 'other'],
                ],
                22 => [
                    ['id' => 34, 'text' => 'Draft on live quiz', 'authorId' => 2, 'state' => 'draft'],
                ],
            ]
        );

        $counts = $this->service->draftCounts(1, 2);

        $this->assertSame(['lessons' => 1, 'quizzes' => 1, 'questions' => 2], $counts);
    }

    public function test_publish_without_include_drafts_changes_only_the_course(): void
    {
        $this->allowPublisher();
        $this->courses->method('findById')->with(1)->willReturn($this->draftCourse());
        $this->courses->expects($this->once())->method('save')->willReturnArgument(0);
        $this->lessons->expects($this->never())->method('publishDraft');
        $this->quizzes->expects($this->never())->method('publishQuiz');
        $this->quizzes->expects($this->never())->method('publishQuestion');
        $this->refresh->expects($this->never())->method('beginCourseRefreshBatch');

        $result = $this->service->publish(1, 2);

        $this->assertSame('published', $result->status);
    }

    public function test_publish_with_include_drafts_publishes_valid_items_and_skips_the_rest(): void
    {
        $this->allowPublisher();
        $this->courses->method('findById')->with(1)->willReturn($this->draftCourse());
        $this->courses->method('save')->willReturnArgument(0);
        $this->stubOutline(
            [
                ['id' => 11, 'title' => 'Mine', 'authorId' => 2, 'state' => 'draft'],
                ['id' => 12, 'title' => 'Theirs', 'authorId' => 9, 'state' => 'draft'],
                ['id' => 13, 'title' => 'Archived', 'authorId' => 2, 'state' => 'other'],
            ],
            [
                11 => [
                    ['id' => 21, 'lessonId' => 11, 'title' => 'Ready quiz', 'authorId' => 2, 'state' => 'draft'],
                    ['id' => 22, 'lessonId' => 11, 'title' => 'Incomplete quiz', 'authorId' => 2, 'state' => 'draft'],
                ],
                12 => [
                    ['id' => 23, 'lessonId' => 12, 'title' => 'Other author quiz', 'authorId' => 9, 'state' => 'draft'],
                ],
            ],
            [
                21 => [
                    ['id' => 31, 'text' => 'Ready question', 'authorId' => 2, 'state' => 'draft'],
                    ['id' => 32, 'text' => 'Empty question', 'authorId' => 2, 'state' => 'draft'],
                ],
                22 => [
                    ['id' => 33, 'text' => 'Pending question', 'authorId' => 2, 'state' => 'draft'],
                ],
                23 => [
                    ['id' => 34, 'text' => 'Other author question', 'authorId' => 9, 'state' => 'draft'],
                ],
            ]
        );

        $this->authorization->method('canEditPost')->willReturnCallback(
            static fn (int $userId, int $postId): bool => 2 === $userId && ! in_array($postId, [12, 23, 34], true)
        );
        $this->quizzes->method('publishQuestionsByQuizIds')->willReturn([
            21 => [
                ['id' => 31, 'title' => 'Ready question', 'prompt' => 'Ready question', 'state' => 'draft', 'answerTypePending' => false],
                ['id' => 32, 'title' => 'Empty question', 'prompt' => 'New Question', 'state' => 'draft', 'answerTypePending' => false],
            ],
            22 => [
                ['id' => 33, 'title' => 'Pending question', 'prompt' => 'Pending question', 'state' => 'draft', 'answerTypePending' => true],
            ],
            23 => [
                ['id' => 34, 'title' => 'Other author question', 'prompt' => 'Other author question', 'state' => 'draft', 'answerTypePending' => false],
            ],
        ]);

        $this->lessons->expects($this->once())->method('publishDraft')->with(11)->willReturn(true);
        $this->quizzes->expects($this->once())->method('publishQuiz')->with(21)->willReturn(true);
        $this->quizzes->expects($this->once())->method('publishQuestion')->with(31)->willReturn(true);
        $this->refresh->expects($this->once())->method('beginCourseRefreshBatch')->with(1);
        $this->refresh->expects($this->once())->method('endCourseRefreshBatch')->with(1);

        $result = $this->service->publishIncludingDrafts(1, 2);

        $this->assertSame('published', $result['course']->status);
        $this->assertSame(['lessons' => 1, 'quizzes' => 1, 'questions' => 1], $result['published']);
        $skippedIds = array_map(static fn (array $row): int => $row['id'], $result['skipped']);
        $this->assertContains(12, $skippedIds);
        $this->assertContains(22, $skippedIds);
        $this->assertContains(23, $skippedIds);
        $this->assertContains(32, $skippedIds);
        $this->assertContains(33, $skippedIds);
        $this->assertContains(34, $skippedIds);
        $this->assertNotContains(13, $skippedIds);

        $reasons = [];
        foreach ($result['skipped'] as $row) {
            $reasons[$row['id']] = $row['reason'];
        }
        $this->assertSame('cannot_publish', $reasons[12]);
        $this->assertSame('quiz_incomplete', $reasons[22]);
        $this->assertSame('cannot_publish', $reasons[23]);
        $this->assertSame('question_text_missing', $reasons[32]);
        $this->assertSame('answer_type_missing', $reasons[33]);
        $this->assertSame('cannot_publish', $reasons[34]);
        foreach ($result['skipped'] as $row) {
            $this->assertContains(
                $row['reason'],
                ['cannot_publish', 'answer_type_missing', 'question_text_missing', 'publish_failed', 'quiz_incomplete']
            );
        }
    }

    public function test_publish_all_matches_single_quiz_cascade_for_the_same_questions(): void
    {
        $this->allowPublisher();
        $this->courses->method('findById')->with(1)->willReturn($this->draftCourse());
        $this->courses->method('save')->willReturnArgument(0);
        $this->authorization->method('canEditPost')->willReturn(true);
        $questions = [
            ['id' => 31, 'title' => 'Ready question', 'prompt' => 'Ready question', 'state' => 'draft', 'answerTypePending' => false],
            ['id' => 32, 'title' => 'Empty question', 'prompt' => 'New Question', 'state' => 'draft', 'answerTypePending' => false],
            ['id' => 35, 'title' => 'Blank question', 'prompt' => '', 'state' => 'draft', 'answerTypePending' => false],
        ];
        $this->stubOutline(
            [['id' => 11, 'title' => 'Mine', 'authorId' => 2, 'state' => 'published']],
            [11 => [['id' => 21, 'lessonId' => 11, 'title' => 'Ready quiz', 'authorId' => 2, 'state' => 'draft']]],
            [21 => [
                ['id' => 31, 'text' => 'Ready question', 'authorId' => 2, 'state' => 'draft'],
                ['id' => 32, 'text' => 'Empty question', 'authorId' => 2, 'state' => 'draft'],
                ['id' => 35, 'text' => 'Blank question', 'authorId' => 2, 'state' => 'draft'],
            ]]
        );
        $this->quizzes->method('publishQuestionsByQuizIds')->willReturn([21 => $questions]);
        $this->quizzes->expects($this->once())->method('publishQuiz')->with(21)->willReturn(true);
        $this->quizzes->expects($this->exactly(2))->method('publishQuestion')->with(31)->willReturn(true);

        $readiness = new \MintLMS\Application\Content\ContentPublishReadiness($this->authorization, $this->quizzes);
        $cascade = $readiness->publishReadyDraftQuestions(2, $questions);
        $result = $this->service->publishIncludingDrafts(1, 2);

        $this->assertSame([31], $cascade['published']);
        $this->assertSame(['questions' => 1, 'quizzes' => 1, 'lessons' => 0], [
            'questions' => $result['published']['questions'],
            'quizzes' => $result['published']['quizzes'],
            'lessons' => $result['published']['lessons'],
        ]);
        $this->assertSame(
            array_map(static fn (array $row): array => [$row['id'], $row['reason']], $cascade['skipped']),
            array_values(array_map(
                static fn (array $row): array => [$row['id'], $row['reason']],
                array_filter($result['skipped'], static fn (array $row): bool => 'question' === $row['type'])
            ))
        );
    }

    private function allowViewer(): void
    {
        $this->courses->method('findById')->with(1)->willReturn($this->draftCourse());
        $this->authorization->method('canViewCourse')->with(2, 2)->willReturn(true);
    }

    private function allowPublisher(): void
    {
        $this->authorization->method('canPublishCourse')->with(2, 2)->willReturn(true);
    }

    /**
     * @param list<array{id: int, title: string, authorId: int, state: string}> $lessons
     * @param array<int, list<array{id: int, lessonId: int, title: string, authorId: int, state: string}>> $quizzes
     * @param array<int, list<array{id: int, text: string, authorId: int, state: string}>> $questions
     */
    private function stubOutline(array $lessons, array $quizzes, array $questions): void
    {
        $this->lessons->method('outlineByCourseId')->with(1)->willReturn($lessons);
        $this->quizzes->method('outlineQuizzesByLessonIds')->willReturn($quizzes);
        $this->quizzes->method('outlineQuestionsByQuizIds')->willReturn($questions);
    }

    private function draftCourse(): Course
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');

        return new Course(
            1,
            'Sample',
            'sample',
            'Description',
            null,
            CourseStatus::Draft,
            EnrollmentType::Free,
            2,
            $now,
            $now,
        );
    }
}
