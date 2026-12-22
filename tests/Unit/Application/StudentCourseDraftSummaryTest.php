<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Contract\AuthorizationInterface;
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
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\Section;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class StudentCourseDraftSummaryTest extends TestCase
{
    private CourseRepositoryInterface $courseRepository;

    private SectionRepositoryInterface $sectionRepository;

    private EnrollmentRepositoryInterface $enrollmentRepository;

    private ProgressRepositoryInterface $progressRepository;

    private LessonRepositoryInterface $lessonRepository;

    private QuizRepositoryInterface $quizRepository;

    private AuthorizationInterface $authorization;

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
        $this->clock = $this->createMock(Clock::class);
        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-05 00:00:00'));
    }

    public function test_only_drafts_counts_draft_lessons_and_quizzes(): void
    {
        $this->stubCourseContent(
            publishedRows: [],
            allRows: [
                $this->row(201, 0),
                $this->row(202, 0),
            ],
            lessonStates: [
                201 => 'draft',
                202 => 'draft',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201)],
                202 => [],
            ],
            quizStates: [
                301 => 'draft',
            ],
        );

        $summary = $this->service()->courseContentPublicationSummary(10);

        $this->assertTrue($summary['hasDraftContent']);
        $this->assertSame(2, $summary['draftLessonCount']);
        $this->assertSame(1, $summary['draftQuizCount']);
        $this->assertSame(0, $summary['publishedLessonCount']);
        $this->assertSame(0, $summary['publishedQuizCount']);
        $this->assertSame(201, $summary['previewDraftLessonId']);
    }

    public function test_mixed_content_counts_drafts_and_published_separately(): void
    {
        $this->stubCourseContent(
            publishedRows: [
                $this->row(201, 1),
            ],
            allRows: [
                $this->row(201, 1),
                $this->row(202, 1),
            ],
            lessonStates: [
                201 => 'published',
                202 => 'draft',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201), $this->quiz(302, 201)],
                202 => [$this->quiz(303, 202)],
            ],
            quizStates: [
                301 => 'published',
                302 => 'draft',
                303 => 'draft',
            ],
        );

        $summary = $this->service()->courseContentPublicationSummary(10);

        $this->assertTrue($summary['hasDraftContent']);
        $this->assertSame(1, $summary['draftLessonCount']);
        $this->assertSame(2, $summary['draftQuizCount']);
        $this->assertSame(1, $summary['publishedLessonCount']);
        $this->assertSame(1, $summary['publishedQuizCount']);
        $this->assertSame(202, $summary['previewDraftLessonId']);
    }

    public function test_only_published_has_no_drafts(): void
    {
        $this->stubCourseContent(
            publishedRows: [
                $this->row(201, 1),
                $this->row(202, 1),
            ],
            allRows: [
                $this->row(201, 1),
                $this->row(202, 1),
            ],
            lessonStates: [
                201 => 'published',
                202 => 'published',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201)],
                202 => [],
            ],
            quizStates: [
                301 => 'published',
            ],
        );

        $summary = $this->service()->courseContentPublicationSummary(10);

        $this->assertFalse($summary['hasDraftContent']);
        $this->assertSame(0, $summary['draftLessonCount']);
        $this->assertSame(0, $summary['draftQuizCount']);
        $this->assertSame(2, $summary['publishedLessonCount']);
        $this->assertSame(1, $summary['publishedQuizCount']);
        $this->assertSame(0, $summary['previewDraftLessonId']);
    }

    public function test_draft_questions_alone_mark_the_course_as_having_drafts(): void
    {
        $this->stubCourseContent(
            publishedRows: [
                $this->row(201, 1),
            ],
            allRows: [
                $this->row(201, 1),
            ],
            lessonStates: [
                201 => 'published',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201)],
            ],
            quizStates: [
                301 => 'published',
            ],
            questionsByQuiz: [
                301 => [$this->question(401, 301)],
            ],
            questionStates: [
                401 => 'draft',
            ],
        );

        $summary = $this->service()->courseContentPublicationSummary(10);

        $this->assertTrue($summary['hasDraftContent']);
        $this->assertSame(0, $summary['draftLessonCount']);
        $this->assertSame(0, $summary['draftQuizCount']);
        $this->assertSame(1, $summary['draftQuestionCount']);
        $this->assertSame(201, $summary['previewDraftLessonId']);
    }

    public function test_editor_overview_exposes_draft_notice_fields(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->with(7, 1)->willReturn(true);
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);
        $this->stubCourseContent(
            publishedRows: [],
            allRows: [
                $this->row(201, 0),
            ],
            lessonStates: [
                201 => 'draft',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201)],
            ],
            quizStates: [
                301 => 'draft',
            ],
        );

        $overview = $this->service()->getCourseOverview(10, 7);

        $this->assertTrue($overview->canEditCourse);
        $this->assertTrue($overview->isEditorPreview);
        $this->assertTrue($overview->hasDraftContent);
        $this->assertSame(1, $overview->draftLessonCount);
        $this->assertSame(1, $overview->draftQuizCount);
        $this->assertSame(0, $overview->publishedLessonCount);
        $this->assertSame(201, $overview->previewDraftLessonId);
        $this->assertSame([], $overview->contentOutline);
        $this->assertNull($overview->firstLessonId);
        $this->assertNotSame([], $overview->editorContentOutline);
        $this->assertSame(0, $overview->editorContentOutline[0]['id']);
        $this->assertSame(201, $overview->editorContentOutline[0]['lessons'][0]['id']);
        $this->assertTrue($overview->editorContentOutline[0]['lessons'][0]['isDraft']);
        $this->assertSame(301, $overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['id']);
        $this->assertTrue($overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['isDraft']);
        $this->assertArrayHasKey('draftQuestionCount', $overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]);
    }

    public function test_student_overview_hides_draft_fields_and_keeps_published_outline(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->willReturn(false);
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);
        $this->stubCourseContent(
            publishedRows: [
                $this->row(201, 1),
            ],
            allRows: [
                $this->row(201, 1),
                $this->row(202, 1),
            ],
            lessonStates: [
                201 => 'published',
                202 => 'draft',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201)],
                202 => [$this->quiz(302, 202)],
            ],
            quizStates: [
                301 => 'published',
                302 => 'draft',
            ],
        );

        $overview = $this->service()->getCourseOverview(10, 0);

        $this->assertFalse($overview->canEditCourse);
        $this->assertFalse($overview->isEditorPreview);
        $this->assertFalse($overview->hasDraftContent);
        $this->assertSame(0, $overview->draftLessonCount);
        $this->assertSame(0, $overview->draftQuizCount);
        $this->assertSame(0, $overview->previewDraftLessonId);
        $this->assertSame(1, $overview->publishedLessonCount);
        $this->assertSame(201, $overview->firstLessonId);
        $this->assertNotSame([], $overview->contentOutline);
        $this->assertSame(201, $overview->contentOutline[0]['lessons'][0]['id']);
        $this->assertSame([], $overview->editorContentOutline);
        $this->assertArrayNotHasKey('isDraft', $overview->contentOutline[0]['lessons'][0]);
        $this->assertCount(1, $overview->contentOutline[0]['lessons'][0]['quizzes']);
        $this->assertSame(301, $overview->contentOutline[0]['lessons'][0]['quizzes'][0]['id']);
        $this->assertArrayNotHasKey('isDraft', $overview->contentOutline[0]['lessons'][0]['quizzes'][0]);
        $this->assertArrayNotHasKey('draftQuestionCount', $overview->contentOutline[0]['lessons'][0]['quizzes'][0]);
        $this->assertSame([], $overview->contentOutline[0]['lessons'][0]['quizzes'][0]['questions']);
        $encoded = (string) json_encode($overview->contentOutline);
        $this->assertStringNotContainsString('Prompt', $encoded);
        $this->assertStringNotContainsString('"text"', $encoded);
    }

    public function test_enrolled_learner_does_not_receive_editor_outline(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->willReturn(false);
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);
        $this->stubCourseContent(
            publishedRows: [
                $this->row(201, 1),
            ],
            allRows: [
                $this->row(201, 1),
                $this->row(202, 1),
            ],
            lessonStates: [
                201 => 'published',
                202 => 'draft',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201)],
                202 => [$this->quiz(302, 202)],
            ],
            quizStates: [
                301 => 'published',
                302 => 'draft',
            ],
        );

        $overview = $this->service()->getCourseOverview(10, 9);

        $this->assertTrue($overview->isEnrolled);
        $this->assertFalse($overview->canEditCourse);
        $this->assertFalse($overview->hasDraftContent);
        $this->assertSame([], $overview->editorContentOutline);
        $this->assertSame(201, $overview->contentOutline[0]['lessons'][0]['id']);
        $this->assertArrayNotHasKey('isDraft', $overview->contentOutline[0]['lessons'][0]);
        $this->assertCount(1, $overview->contentOutline[0]['lessons'][0]['quizzes']);
        $this->assertSame(301, $overview->contentOutline[0]['lessons'][0]['quizzes'][0]['id']);
        $this->assertArrayNotHasKey('isDraft', $overview->contentOutline[0]['lessons'][0]['quizzes'][0]);
    }

    public function test_student_outline_includes_published_quizzes_only(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->willReturn(false);
        $this->progressRepository->method('isUserEnrolled')->willReturn(true);
        $this->progressRepository->method('getSummary')->willReturn(null);
        $this->progressRepository->method('getCompletedLessonIds')->willReturn([]);
        $this->stubCourseContent(
            publishedRows: [
                $this->row(201, 0),
            ],
            allRows: [
                $this->row(201, 0),
            ],
            lessonStates: [
                201 => 'published',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201), $this->quiz(302, 201)],
            ],
            quizStates: [
                301 => 'published',
                302 => 'draft',
            ],
            questionsByQuiz: [
                301 => [$this->question(401, 301), $this->question(402, 301)],
                302 => [$this->question(403, 302)],
            ],
            questionStates: [
                401 => 'published',
                402 => 'published',
                403 => 'draft',
            ],
        );

        $overview = $this->service()->getCourseOverview(10, 9);
        $quizzes = $overview->contentOutline[0]['lessons'][0]['quizzes'];

        $this->assertCount(1, $quizzes);
        $this->assertSame(301, $quizzes[0]['id']);
        $this->assertSame(2, $quizzes[0]['questionCount']);
        $this->assertArrayNotHasKey('isDraft', $quizzes[0]);
        $this->assertArrayNotHasKey('draftQuestionCount', $quizzes[0]);
        $this->assertSame([], $quizzes[0]['questions']);
        $this->assertSame([], $overview->editorContentOutline);
    }

    public function test_editor_outline_keeps_course_order_and_ungrouped_first(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->with(7, 1)->willReturn(true);
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);
        $this->stubCourseContent(
            publishedRows: [
                $this->row(201, 1),
            ],
            allRows: [
                $this->row(201, 1),
                $this->row(203, 0),
                $this->row(202, 1),
            ],
            lessonStates: [
                201 => 'published',
                202 => 'draft',
                203 => 'draft',
            ],
            quizzesByLesson: [
                201 => [$this->quiz(301, 201)],
                202 => [$this->quiz(302, 202)],
                203 => [],
            ],
            quizStates: [
                301 => 'published',
                302 => 'draft',
            ],
        );

        $overview = $this->service()->getCourseOverview(10, 7);
        $outline = $overview->editorContentOutline;

        $this->assertCount(2, $outline);
        $this->assertSame(0, $outline[0]['id']);
        $this->assertSame(203, $outline[0]['lessons'][0]['id']);
        $this->assertTrue($outline[0]['lessons'][0]['isDraft']);
        $this->assertSame(1, $outline[1]['id']);
        $this->assertSame(201, $outline[1]['lessons'][0]['id']);
        $this->assertFalse($outline[1]['lessons'][0]['isDraft']);
        $this->assertFalse($outline[1]['lessons'][0]['quizzes'][0]['isDraft']);
        $this->assertSame(202, $outline[1]['lessons'][1]['id']);
        $this->assertTrue($outline[1]['lessons'][1]['isDraft']);
        $this->assertTrue($outline[1]['lessons'][1]['quizzes'][0]['isDraft']);
        $this->assertSame(201, $overview->firstLessonId);
        $this->assertCount(1, $overview->contentOutline);
        $this->assertSame(201, $overview->contentOutline[0]['lessons'][0]['id']);
    }

    public function test_editor_outline_uses_batched_repository_reads(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->authorization->method('canEditCourse')->with(7, 1)->willReturn(true);
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);
        $this->sectionRepository
            ->method('loadStructureRows')
            ->willReturnCallback(
                function (int $courseId, bool $publishedOnly = false): array {
                    unset($courseId);

                    return $publishedOnly ? [] : [$this->row(201, 0), $this->row(202, 0)];
                }
            );

        $this->lessonRepository->expects($this->once())->method('publicationStatesByCourseId')->with(10)->willReturn([
            201 => 'draft',
            202 => 'draft',
        ]);
        $this->lessonRepository->expects($this->never())->method('publicationState');

        $this->quizRepository->expects($this->exactly(2))->method('outlineQuizzesByLessonIds')->willReturn([
            201 => [
                [
                    'id' => 301,
                    'lessonId' => 201,
                    'title' => 'Quiz 301',
                    'state' => 'draft',
                ],
            ],
            202 => [],
        ]);
        $this->quizRepository->expects($this->once())->method('questionCountsByQuizIds')->with([301])->willReturn([
            301 => [
                'published' => 1,
                'draft' => 2,
            ],
        ]);
        $this->quizRepository->expects($this->never())->method('findAllByLessonId');
        $this->quizRepository->expects($this->never())->method('findQuestionsByQuizId');
        $this->quizRepository->expects($this->never())->method('quizPublicationState');
        $this->quizRepository->expects($this->never())->method('questionPublicationState');
        $this->quizRepository->expects($this->once())->method('outlineQuestionsByQuizIds')->with([301])->willReturn([
            301 => [
                [
                    'id' => 401,
                    'text' => 'Published prompt',
                    'state' => 'published',
                ],
                [
                    'id' => 402,
                    'text' => 'Draft prompt',
                    'state' => 'draft',
                ],
            ],
        ]);

        $overview = $this->service()->getCourseOverview(10, 7);

        $this->assertSame(3, $overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['questionCount']);
        $this->assertSame(2, $overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['draftQuestionCount']);
        $this->assertTrue($overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['isDraft']);
        $this->assertSame('Published prompt', $overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['questions'][0]['text']);
        $this->assertFalse($overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['questions'][0]['isDraft']);
        $this->assertTrue($overview->editorContentOutline[0]['lessons'][0]['quizzes'][0]['questions'][1]['isDraft']);
        $this->assertSame(2, $overview->draftQuestionCount);
        $this->assertSame([], $overview->contentOutline);
    }

    public function test_guest_does_not_receive_editor_draft_notice(): void
    {
        $this->courseRepository->method('findById')->with(10)->willReturn($this->sampleCourse());
        $this->progressRepository->method('isUserEnrolled')->willReturn(false);
        $this->stubCourseContent(
            publishedRows: [],
            allRows: [
                $this->row(201, 0),
            ],
            lessonStates: [
                201 => 'draft',
            ],
            quizzesByLesson: [
                201 => [],
            ],
            quizStates: [],
        );

        $overview = $this->service()->getCourseOverview(10, 0);

        $this->assertFalse($overview->canEditCourse);
        $this->assertFalse($overview->hasDraftContent);
        $this->assertSame(0, $overview->publishedLessonCount);
        $this->assertNull($overview->firstLessonId);
        $this->assertSame([], $overview->contentOutline);
    }

    private function service(): StudentExperienceService
    {
        return new StudentExperienceService(
            $this->courseRepository,
            $this->sectionRepository,
            $this->enrollmentRepository,
            $this->progressRepository,
            $this->clock,
            null,
            $this->authorization,
            $this->lessonRepository,
            $this->quizRepository,
        );
    }

    /**
     * @param list<array{section: Section, lesson: Lesson|null}> $publishedRows
     * @param list<array{section: Section, lesson: Lesson|null}> $allRows
     * @param array<int, string> $lessonStates
     * @param array<int, list<Quiz>> $quizzesByLesson
     * @param array<int, string> $quizStates
     * @param array<int, list<QuizQuestion>> $questionsByQuiz
     * @param array<int, string> $questionStates
     */
    private function stubCourseContent(
        array $publishedRows,
        array $allRows,
        array $lessonStates,
        array $quizzesByLesson,
        array $quizStates,
        array $questionsByQuiz = [],
        array $questionStates = [],
    ): void {
        $this->sectionRepository
            ->method('loadStructureRows')
            ->willReturnCallback(
                static function (int $courseId, bool $publishedOnly = false) use ($publishedRows, $allRows): array {
                    unset($courseId);

                    return $publishedOnly ? $publishedRows : $allRows;
                }
            );

        $this->lessonRepository
            ->method('publicationState')
            ->willReturnCallback(
                static function (int $lessonId) use ($lessonStates): string {
                    return $lessonStates[$lessonId] ?? 'other';
                }
            );

        $this->quizRepository
            ->method('findAllByLessonId')
            ->willReturnCallback(
                static function (int $lessonId, bool $publishedOnly = false) use ($quizzesByLesson, $quizStates): array {
                    $quizzes = $quizzesByLesson[$lessonId] ?? [];
                    if (!$publishedOnly) {
                        return $quizzes;
                    }

                    return array_values(
                        array_filter(
                            $quizzes,
                            static fn(Quiz $quiz): bool => 'published' === ($quizStates[$quiz->id] ?? 'other')
                        )
                    );
                }
            );

        $this->quizRepository
            ->method('quizPublicationState')
            ->willReturnCallback(
                static function (int $quizId) use ($quizStates): string {
                    return $quizStates[$quizId] ?? 'other';
                }
            );

        $this->quizRepository
            ->method('findQuestionsByQuizId')
            ->willReturnCallback(
                static function (int $quizId, bool $publishedOnly = false) use ($questionsByQuiz, $questionStates): array {
                    $questions = $questionsByQuiz[$quizId] ?? [];
                    if (!$publishedOnly) {
                        return $questions;
                    }

                    return array_values(
                        array_filter(
                            $questions,
                            static fn(QuizQuestion $question): bool => 'published' === ($questionStates[$question->id] ?? 'other')
                        )
                    );
                }
            );

        $this->quizRepository
            ->method('questionPublicationState')
            ->willReturnCallback(
                static function (int $questionId) use ($questionStates): string {
                    return $questionStates[$questionId] ?? 'other';
                }
            );

        $this->lessonRepository
            ->method('publicationStatesByCourseId')
            ->willReturnCallback(
                static function (int $courseId) use ($lessonStates): array {
                    unset($courseId);

                    return $lessonStates;
                }
            );

        $this->quizRepository
            ->method('outlineQuizzesByLessonIds')
            ->willReturnCallback(
                static function (array $lessonIds) use ($quizzesByLesson, $quizStates): array {
                    $grouped = [];
                    foreach ($lessonIds as $lessonId) {
                        $grouped[(int) $lessonId] = [];
                        foreach ($quizzesByLesson[(int) $lessonId] ?? [] as $quiz) {
                            $grouped[(int) $lessonId][] = [
                                'id' => $quiz->id,
                                'lessonId' => $quiz->lessonId,
                                'title' => $quiz->title,
                                'state' => $quizStates[$quiz->id] ?? 'other',
                            ];
                        }
                    }

                    return $grouped;
                }
            );

        $this->quizRepository
            ->method('questionCountsByQuizIds')
            ->willReturnCallback(
                static function (array $quizIds) use ($questionsByQuiz, $questionStates): array {
                    $counts = [];
                    foreach ($quizIds as $quizId) {
                        $published = 0;
                        $draft = 0;
                        foreach ($questionsByQuiz[(int) $quizId] ?? [] as $question) {
                            $state = $questionStates[$question->id] ?? 'other';
                            if ('published' === $state) {
                                ++$published;
                            } elseif ('draft' === $state) {
                                ++$draft;
                            }
                        }
                        $counts[(int) $quizId] = [
                            'published' => $published,
                            'draft' => $draft,
                        ];
                    }

                    return $counts;
                }
            );

        $this->quizRepository
            ->method('outlineQuestionsByQuizIds')
            ->willReturnCallback(
                static function (array $quizIds) use ($questionsByQuiz, $questionStates): array {
                    $grouped = [];
                    foreach ($quizIds as $quizId) {
                        $grouped[(int) $quizId] = [];
                        foreach ($questionsByQuiz[(int) $quizId] ?? [] as $question) {
                            $state = $questionStates[$question->id] ?? 'other';
                            if ('published' !== $state && 'draft' !== $state) {
                                continue;
                            }
                            $grouped[(int) $quizId][] = [
                                'id' => $question->id,
                                'text' => $question->prompt,
                                'state' => $state,
                            ];
                        }
                    }

                    return $grouped;
                }
            );
    }

    /**
     * @return array{section: Section, lesson: Lesson}
     */
    private function row(int $lessonId, int $sectionId): array
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $section = 0 === $sectionId
            ? new Section(0, 10, '', -1, $now)
            : new Section($sectionId, 10, 'Section 1', 0, $now);

        return [
            'section' => $section,
            'lesson' => new Lesson(
                $lessonId,
                $sectionId,
                10,
                'Lesson ' . $lessonId,
                'lesson-' . $lessonId,
                'Body',
                null,
                null,
                false,
                null,
                $lessonId,
                $now,
                $now,
            ),
        ];
    }

    private function quiz(int $quizId, int $lessonId): Quiz
    {
        return new Quiz($quizId, $lessonId, 10, 'Quiz ' . $quizId, 70, 0);
    }

    private function question(int $questionId, int $quizId): QuizQuestion
    {
        return new QuizQuestion($questionId, $quizId, QuizQuestion::TYPE_MCQ, 'Prompt', ['A', 'B'], 'A', 0);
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
