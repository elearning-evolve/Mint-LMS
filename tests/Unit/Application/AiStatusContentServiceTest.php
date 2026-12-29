<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\AiEdit\AiEditContentService;
use MintLMS\Application\AiEdit\AiStatusContentService;
use MintLMS\Application\Contract\AiPublishedEditGateInterface;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ProgressLifecycleInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\CourseStructureService;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Application\Section\SectionService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseSettings;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Quiz\QuizSettingsRepositoryInterface;
use MintLMS\Domain\Section\Section;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Infrastructure\Ai\AiAbilitiesRegistrar;
use MintLMS\Infrastructure\Ai\AiStructureDraftNormalizer;
use PHPUnit\Framework\TestCase;

final class AiStatusContentServiceTest extends TestCase
{
    /** @var array<int, Course> */
    private array $courses = array();

    /** @var array<int, Lesson> */
    private array $lessons = array();

    /** @var array<int, Quiz> */
    private array $quizzes = array();

    /** @var array<int, QuizQuestion> */
    private array $questions = array();

    /** @var array<int, Section> */
    private array $sections = array();

    /** @var array<int, string> */
    private array $lessonStatus = array();

    /** @var array<int, string> */
    private array $quizStatus = array();

    /** @var array<int, string> */
    private array $questionStatus = array();

    private bool $canPublish = true;

    /** @var array<int, string> */
    private array $trashedBy = array();

    private AiEditContentService $edits;

    private AiAbilitiesRegistrar $registrar;

    protected function setUp(): void
    {
        $GLOBALS['mintlms_test_filters'] = array();
        $GLOBALS['mintlms_test_actions'] = array();
        $this->stubAbilityGlobals();

        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->courses[1] = new Course(1, 'Alpha', 'alpha', 'First course', null, CourseStatus::Draft, EnrollmentType::Free, 2, $now, $now, CourseSettings::defaults());
        $this->lessons[20] = new Lesson(20, 10, 1, 'Intro', 'intro', 'Body', null, null, false, null, 0, $now, $now);
        $this->quizzes[5] = new Quiz(5, 20, 1, 'Quiz', 70, 0);
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Paris', 'Lyon'), 'Paris', 0, 1);
        $this->quizzes[6] = new Quiz(6, 20, 1, 'Live quiz', 70, 1);
        $this->questions[9] = new QuizQuestion(9, 6, QuizQuestion::TYPE_MCQ, 'New Question', array('A', 'B'), 'A', 0, 1);
        $this->sections[10] = new Section(10, 1, 'Week 1', 0, $now);
        $this->lessonStatus[20] = 'draft';
        $this->quizStatus[5] = 'draft';
        $this->quizStatus[6] = 'publish';
        $this->questionStatus[8] = 'draft';
        $this->questionStatus[9] = 'draft';

        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $courseRepository->method('findById')->willReturnCallback(fn (int $id) => $this->courses[$id] ?? null);
        $courseRepository->method('save')->willReturnCallback(function (Course $course) {
            $this->courses[$course->id] = $course;
            return $course;
        });

        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $lessonRepository->method('findById')->willReturnCallback(fn (int $id) => $this->lessons[$id] ?? null);
        $lessonRepository->method('save')->willReturnCallback(function (Lesson $lesson) {
            $this->lessons[$lesson->id] = $lesson;
            return $lesson;
        });
        $lessonRepository->method('postStatus')->willReturnCallback(fn (int $id) => $this->lessonStatus[$id] ?? '');
        $lessonRepository->method('publicationState')->willReturnCallback(function (int $id) {
            $status = $this->lessonStatus[$id] ?? '';
            return 'publish' === $status ? 'published' : ('draft' === $status ? 'draft' : 'other');
        });
        $lessonRepository->method('publishDraft')->willReturnCallback(function (int $id) {
            if ('draft' !== ($this->lessonStatus[$id] ?? '')) {
                return false;
            }
            $this->lessonStatus[$id] = 'publish';
            return true;
        });
        $lessonRepository->method('unpublishToDraft')->willReturnCallback(function (int $id) {
            if ('publish' !== ($this->lessonStatus[$id] ?? '')) {
                return false;
            }
            $this->lessonStatus[$id] = 'draft';
            return true;
        });
        $lessonRepository->method('trash')->willReturnCallback(function (int $id) {
            $this->lessonStatus[$id] = 'trash';
            return true;
        });
        $lessonRepository->method('restoreToDraft')->willReturnCallback(function (int $id) {
            if ('trash' !== ($this->lessonStatus[$id] ?? '')) {
                return false;
            }
            $this->lessonStatus[$id] = 'draft';
            return true;
        });
        $lessonRepository->method('outlineByCourseId')->willReturnCallback(function (int $courseId) {
            $rows = array();
            foreach ($this->lessons as $lesson) {
                if ($lesson->courseId !== $courseId || 'trash' === ($this->lessonStatus[$lesson->id] ?? '')) {
                    continue;
                }
                $status = $this->lessonStatus[$lesson->id] ?? 'draft';
                $rows[] = array(
                    'id'       => $lesson->id,
                    'title'    => $lesson->title,
                    'authorId' => 2,
                    'state'    => 'publish' === $status ? 'published' : 'draft',
                );
            }
            return $rows;
        });
        $lessonRepository->method('findByCourseIdAndSectionId')->willReturnCallback(function (int $courseId, int $sectionId) {
            $rows = array();
            foreach ($this->lessons as $lesson) {
                if ($lesson->courseId === $courseId && $lesson->sectionId === $sectionId) {
                    $rows[] = $lesson;
                }
            }
            return $rows;
        });
        $lessonRepository->method('findBySectionId')->willReturnCallback(function (int $sectionId) {
            $rows = array();
            foreach ($this->lessons as $lesson) {
                if ($lesson->sectionId === $sectionId && 'trash' !== ($this->lessonStatus[$lesson->id] ?? '')) {
                    $rows[] = $lesson;
                }
            }
            return $rows;
        });
        $lessonRepository->method('findBySectionIdIncludingTrash')->willReturnCallback(function (int $sectionId) {
            $rows = array();
            foreach ($this->lessons as $lesson) {
                if ($lesson->sectionId === $sectionId) {
                    $rows[] = $lesson;
                }
            }
            return $rows;
        });

        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $sectionRepository->method('findById')->willReturnCallback(fn (int $id) => $this->sections[$id] ?? null);
        $sectionRepository->method('delete')->willReturnCallback(function (int $id) {
            if (! isset($this->sections[$id])) {
                return false;
            }
            unset($this->sections[$id]);
            return true;
        });

        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $quizRepository->method('findById')->willReturnCallback(fn (int $id) => $this->quizzes[$id] ?? null);
        $quizRepository->method('saveQuiz')->willReturnCallback(function (Quiz $quiz) {
            $this->quizzes[$quiz->id] = $quiz;
            return $quiz;
        });
        $quizRepository->method('saveQuestion')->willReturnCallback(function (QuizQuestion $question) {
            $this->questions[$question->id] = $question;
            return $question;
        });
        $quizRepository->method('findAllByLessonId')->willReturnCallback(function (int $lessonId) {
            $rows = array();
            foreach ($this->quizzes as $quiz) {
                if ($quiz->lessonId === $lessonId && 'trash' !== ($this->quizStatus[$quiz->id] ?? '')) {
                    $rows[] = $quiz;
                }
            }
            return $rows;
        });
        $quizRepository->method('findQuestionsByQuizId')->willReturnCallback(function (int $quizId) {
            $rows = array();
            foreach ($this->questions as $question) {
                if ($question->quizId === $quizId && 'trash' !== ($this->questionStatus[$question->id] ?? '')) {
                    $rows[] = $question;
                }
            }
            return $rows;
        });
        $quizRepository->method('findQuestionById')->willReturnCallback(function (int $id) {
            if (! isset($this->questions[$id]) || 'trash' === ($this->questionStatus[$id] ?? '')) {
                return null;
            }
            return $this->questions[$id];
        });
        $quizRepository->method('findQuestionQuizId')->willReturnCallback(function (int $id) {
            return isset($this->questions[$id]) ? $this->questions[$id]->quizId : null;
        });
        $quizRepository->method('quizPostStatus')->willReturnCallback(fn (int $id) => $this->quizStatus[$id] ?? '');
        $quizRepository->method('questionPostStatus')->willReturnCallback(fn (int $id) => $this->questionStatus[$id] ?? '');
        $quizRepository->method('quizPublicationState')->willReturnCallback(function (int $id) {
            $status = $this->quizStatus[$id] ?? '';
            return 'publish' === $status ? 'published' : ('draft' === $status ? 'draft' : 'other');
        });
        $quizRepository->method('questionPublicationState')->willReturnCallback(function (int $id) {
            $status = $this->questionStatus[$id] ?? '';
            return 'publish' === $status ? 'published' : ('draft' === $status ? 'draft' : 'other');
        });
        $quizRepository->method('publishQuiz')->willReturnCallback(function (int $id) {
            if ('draft' !== ($this->quizStatus[$id] ?? '')) {
                return false;
            }
            $this->quizStatus[$id] = 'publish';
            return true;
        });
        $quizRepository->method('publishQuestion')->willReturnCallback(function (int $id) {
            if ('draft' !== ($this->questionStatus[$id] ?? '')) {
                return false;
            }
            $this->questionStatus[$id] = 'publish';
            return true;
        });
        $quizRepository->method('unpublishQuiz')->willReturnCallback(function (int $id) {
            if ('publish' !== ($this->quizStatus[$id] ?? '')) {
                return false;
            }
            $this->quizStatus[$id] = 'draft';
            return true;
        });
        $quizRepository->method('unpublishQuestion')->willReturnCallback(function (int $id) {
            if ('publish' !== ($this->questionStatus[$id] ?? '')) {
                return false;
            }
            $this->questionStatus[$id] = 'draft';
            return true;
        });
        $quizRepository->method('trashQuiz')->willReturnCallback(function (int $id) {
            $this->quizStatus[$id] = 'trash';
            return true;
        });
        $quizRepository->method('trashQuestion')->willReturnCallback(function (int $id) {
            $this->questionStatus[$id] = 'trash';
            return true;
        });
        $quizRepository->method('restoreQuiz')->willReturnCallback(function (int $id) {
            if ('trash' !== ($this->quizStatus[$id] ?? '')) {
                return false;
            }
            $this->quizStatus[$id] = 'draft';
            return true;
        });
        $quizRepository->method('restoreQuestion')->willReturnCallback(function (int $id) {
            if ('trash' !== ($this->questionStatus[$id] ?? '')) {
                return false;
            }
            $this->questionStatus[$id] = 'draft';
            return true;
        });
        $quizRepository->method('markTrashedBy')->willReturnCallback(function (int $id, string $marker) {
            $this->trashedBy[$id] = $marker;
        });
        $quizRepository->method('clearTrashedBy')->willReturnCallback(function (int $id) {
            unset($this->trashedBy[$id]);
        });
        $quizRepository->method('findTrashedByMarker')->willReturnCallback(function (string $marker) {
            $found = array();
            foreach ($this->trashedBy as $id => $stored) {
                if ($stored !== $marker) {
                    continue;
                }
                if (isset($this->quizzes[$id]) && 'trash' === ($this->quizStatus[$id] ?? '')) {
                    $found[] = array('type' => 'quiz', 'id' => $id);
                } elseif (isset($this->questions[$id]) && 'trash' === ($this->questionStatus[$id] ?? '')) {
                    $found[] = array('type' => 'question', 'id' => $id);
                }
            }
            return $found;
        });
        $quizRepository->method('outlineQuizzesByLessonIds')->willReturnCallback(function (array $lessonIds) {
            $grouped = array();
            foreach ($this->quizzes as $quiz) {
                if (! in_array($quiz->lessonId, $lessonIds, true) || 'trash' === ($this->quizStatus[$quiz->id] ?? '')) {
                    continue;
                }
                $status = $this->quizStatus[$quiz->id] ?? 'draft';
                $grouped[$quiz->lessonId][] = array(
                    'id'       => $quiz->id,
                    'lessonId' => $quiz->lessonId,
                    'title'    => $quiz->title,
                    'authorId' => 2,
                    'state'    => 'publish' === $status ? 'published' : 'draft',
                );
            }
            return $grouped;
        });
        $quizRepository->method('outlineQuestionsByQuizIds')->willReturnCallback(function (array $quizIds) {
            $grouped = array();
            foreach ($this->questions as $question) {
                if (! in_array($question->quizId, $quizIds, true) || 'trash' === ($this->questionStatus[$question->id] ?? '')) {
                    continue;
                }
                $status = $this->questionStatus[$question->id] ?? 'draft';
                $grouped[$question->quizId][] = array(
                    'id'       => $question->id,
                    'text'     => $question->prompt,
                    'authorId' => 2,
                    'state'    => 'publish' === $status ? 'published' : 'draft',
                );
            }
            return $grouped;
        });
        $quizRepository->method('publishQuestionsByQuizIds')->willReturnCallback(function (array $quizIds) {
            $grouped = array();
            foreach ($this->questions as $question) {
                if (! in_array($question->quizId, $quizIds, true) || 'trash' === ($this->questionStatus[$question->id] ?? '')) {
                    continue;
                }
                $status = $this->questionStatus[$question->id] ?? 'draft';
                $grouped[$question->quizId][] = array(
                    'id'                => $question->id,
                    'title'             => $question->prompt,
                    'prompt'            => $question->prompt,
                    'state'             => 'publish' === $status ? 'published' : 'draft',
                    'answerTypePending' => 'New Question' === $question->prompt,
                );
            }
            return $grouped;
        });
        $quizRepository->method('questionPublishFieldsByIds')->willReturnCallback(function (array $ids) {
            $fields = array();
            foreach ($ids as $id) {
                $question = $this->questions[$id] ?? null;
                if (null === $question) {
                    continue;
                }
                $fields[$id] = array(
                    'prompt'            => $question->prompt,
                    'answerTypePending' => 'New Question' === $question->prompt,
                );
            }
            return $fields;
        });
        $quizRepository->method('countAttemptsByQuizId')->willReturn(0);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('canViewCourse')->willReturnCallback(static fn (int $userId, int $authorId) => $userId === $authorId);
        $authorization->method('canEditCourse')->willReturnCallback(static fn (int $userId, int $authorId) => $userId === $authorId);
        $authorization->method('canDeleteCourse')->willReturnCallback(static fn (int $userId, int $authorId) => $userId === $authorId);
        $authorization->method('canPublishCourse')->willReturnCallback(function (int $userId, int $authorId) {
            return $this->canPublish && $userId === $authorId;
        });
        $authorization->method('canEditPost')->willReturnCallback(static fn (int $userId) => 2 === $userId);

        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn($now);

        $courseService = new CourseService(
            $courseRepository,
            $authorization,
            $clock,
            null,
            null,
            null,
            $lessonRepository,
            $quizRepository
        );
        $sectionService = new SectionService($sectionRepository, $lessonRepository, $courseRepository, $authorization, $clock);
        $quizService = new QuizService(
            $quizRepository,
            $lessonRepository,
            $courseRepository,
            $authorization,
            $clock,
            $this->createMock(ProgressRepositoryInterface::class),
            $this->createMock(UserLookupInterface::class),
            null,
            null,
            null,
            null,
            null,
            $this->createMock(QuizSettingsRepositoryInterface::class)
        );
        $lessonService = new LessonService(
            $lessonRepository,
            $sectionRepository,
            $courseRepository,
            $authorization,
            $clock,
            $this->createMock(ProgressLifecycleInterface::class),
            $quizService
        );

        $publishedEditGate = new class() implements AiPublishedEditGateInterface {
            public function allows(string $ability, string $objectType, int $objectId, int $userId): bool {
                return (bool) apply_filters('mintlms_ai_can_edit_published', false, $ability, $objectType, $objectId, $userId);
            }
        };
        $this->edits = new AiEditContentService($courseService, $sectionService, $lessonService, $quizService, $this->createMock(ProgressRepositoryInterface::class), $publishedEditGate);
        $status = new AiStatusContentService($courseService, $lessonService, $quizService, $sectionService);
        $drafts = new AiDraftContentService($courseService, $sectionService, $lessonService, $quizService);
        $reads = new AiReadContentService(
            $courseService,
            new CourseStructureService($courseRepository, $sectionRepository, $authorization),
            $lessonService,
            $quizService,
            $quizRepository
        );
        $this->registrar = new AiAbilitiesRegistrar($drafts, new AiStructureDraftNormalizer(), $reads, $this->edits, $status);
    }

    /**
     * @dataProvider statusAbilities
     */
    public function test_status_ability_is_refused_by_default(string $method, array $input): void
    {
        $result = $this->registrar->{$method}($input);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('mintlms_ai_needs_approval', $result->get_error_code());
        $this->assertSame(
            'This change needs your approval. Publish, unpublish or trash it from the Mint LMS builder, or use an AI connector that supports Mint LMS approvals.',
            $result->get_error_message()
        );
        $this->assertSame(CourseStatus::Draft, $this->courses[1]->status);
    }

    /**
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    public static function statusAbilities(): array
    {
        $input = array('object_type' => 'course', 'id' => 1);

        return array(
            array('executePublishContent', $input),
            array('executeUnpublishContent', $input),
            array('executeTrashContent', $input),
            array('executeRestoreContent', $input),
        );
    }

    public function test_status_ability_runs_when_filter_allows(): void
    {
        $this->allowStatus();

        $result = $this->registrar->executePublishContent(array('object_type' => 'course', 'id' => 1));

        $this->assertIsArray($result);
        $this->assertSame('publish', $result['post_status']);
        $this->assertSame(CourseStatus::Published, $this->courses[1]->status);
        $this->assertSame('draft', $this->lessonStatus[20]);
    }

    public function test_status_filter_receives_action_type_id_and_user(): void
    {
        $seen = null;
        add_filter(
            'mintlms_ai_can_change_status',
            static function (bool $allowed, string $action, string $objectType, int $objectId, int $userId) use (&$seen) {
                $seen = array($allowed, $action, $objectType, $objectId, $userId);
                return true;
            }
        );

        $this->registrar->executePublishContent(array('object_type' => 'lesson', 'id' => 20));

        $this->assertSame(array(false, 'publish', 'lesson', 20, 2), $seen);
    }

    public function test_capability_is_still_checked_when_filter_allows(): void
    {
        $this->allowStatus();
        $this->canPublish = false;

        $result = $this->registrar->executePublishContent(array('object_type' => 'course', 'id' => 1));

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('mintlms_ai_forbidden', $result->get_error_code());
        $this->assertSame(CourseStatus::Draft, $this->courses[1]->status);
    }

    public function test_publish_include_drafts_reports_children_and_skipped(): void
    {
        $this->allowStatus();
        $seen = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$seen) {
                $seen = $change;
            }
        );

        $result = $this->registrar->executePublishContent(
            array(
                'object_type'    => 'course',
                'id'             => 1,
                'include_drafts' => true,
            )
        );

        $this->assertIsArray($result);
        $this->assertSame(1, $result['published']['lessons']);
        $this->assertSame(1, $result['published']['quizzes']);
        $this->assertSame(1, $result['published']['questions']);
        $this->assertNotEmpty($result['skipped']);
        $this->assertSame(9, $result['skipped'][0]['id']);
        $this->assertSame('publish', $this->lessonStatus[20]);
        $this->assertSame('publish', $this->quizStatus[5]);
        $this->assertSame('publish', $this->questionStatus[8]);
        $this->assertSame('draft', $this->questionStatus[9]);

        $this->assertIsArray($seen);
        $this->assertSame('draft', $seen['before']['post_status']);
        $this->assertSame('publish', $seen['after']['post_status']);
        $children = $seen['after']['children'];
        $this->assertContains(
            array(
                'type'          => 'lesson',
                'id'            => 20,
                'before_status' => 'draft',
                'after_status'  => 'publish',
            ),
            $children
        );
        $this->assertContains(
            array(
                'type'          => 'question',
                'id'            => 8,
                'before_status' => 'draft',
                'after_status'  => 'publish',
            ),
            $children
        );
    }

    public function test_unpublish_course_does_not_change_children(): void
    {
        $this->allowStatus();
        $this->courses[1] = $this->withCourseStatus(CourseStatus::Published);
        $this->lessonStatus[20] = 'publish';

        $result = $this->registrar->executeUnpublishContent(array('object_type' => 'course', 'id' => 1));

        $this->assertIsArray($result);
        $this->assertSame('draft', $result['post_status']);
        $this->assertSame('publish', $this->lessonStatus[20]);
    }

    public function test_trash_then_restore_returns_draft_with_links(): void
    {
        $this->allowStatus();
        $before = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$before) {
                if ('mint-lms/trash-content' === $change['ability']) {
                    $before = $change['before'];
                }
            }
        );

        $trashed = $this->registrar->executeTrashContent(array('object_type' => 'lesson', 'id' => 20));
        $this->assertIsArray($trashed);
        $this->assertSame('trash', $this->lessonStatus[20]);
        $this->assertSame('trash', $this->quizStatus[5]);
        $this->assertSame('trash', $this->questionStatus[8]);
        $this->assertIsArray($before);
        $this->assertSame('draft', $before['post_status']);
        $this->assertSame(1, $before['course_id']);
        $this->assertSame(10, $before['section_id']);

        $restored = $this->registrar->executeRestoreContent(array('object_type' => 'lesson', 'id' => 20));
        $this->assertIsArray($restored);
        $this->assertSame('draft', $restored['post_status']);
        $this->assertSame('draft', $this->quizStatus[5]);
        $this->assertSame('draft', $this->questionStatus[8]);
        $this->assertSame(1, $restored['course_id']);
        $this->assertSame(10, $restored['section_id']);
        $this->assertSame(1, $this->lessons[20]->courseId);
        $this->assertSame(10, $this->lessons[20]->sectionId);
    }

    public function test_lesson_trash_records_children_and_restore_skips_already_trashed(): void
    {
        $this->allowStatus();
        $this->questionStatus[9] = 'trash';
        $after = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$after) {
                if ('mint-lms/trash-content' === $change['ability']) {
                    $after = $change['after'];
                }
            }
        );

        $this->registrar->executeTrashContent(array('object_type' => 'lesson', 'id' => 20));

        $this->assertIsArray($after);
        $this->assertContains(
            array(
                'type'            => 'quiz',
                'id'              => 5,
                'previous_status' => 'draft',
            ),
            $after['children']
        );
        $this->assertContains(
            array(
                'type'            => 'question',
                'id'              => 8,
                'previous_status' => 'draft',
            ),
            $after['children']
        );
        foreach ($after['children'] as $child) {
            $this->assertNotSame(9, $child['id']);
        }

        $this->registrar->executeRestoreContent(array('object_type' => 'lesson', 'id' => 20));
        $this->assertSame('draft', $this->quizStatus[5]);
        $this->assertSame('draft', $this->questionStatus[8]);
        $this->assertSame('trash', $this->questionStatus[9]);
    }

    public function test_quiz_publish_lists_questions_published_with_it(): void
    {
        $this->allowStatus();
        $seen = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$seen) {
                $seen = $change;
            }
        );

        $result = $this->registrar->executePublishContent(array('object_type' => 'quiz', 'id' => 5));

        $this->assertIsArray($result);
        $this->assertSame('publish', $this->quizStatus[5]);
        $this->assertSame('publish', $this->questionStatus[8]);
        $this->assertIsArray($seen);
        $this->assertSame(
            array(
                array(
                    'type'          => 'question',
                    'id'            => 8,
                    'before_status' => 'draft',
                    'after_status'  => 'publish',
                ),
            ),
            $seen['after']['children']
        );
    }

    public function test_empty_lesson_group_trash_deletes_group_and_records_before(): void
    {
        $this->allowStatus();
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->sections[11] = new Section(11, 1, 'Empty group', 2, $now);
        $before = null;
        $seenAction = null;
        add_filter(
            'mintlms_ai_can_change_status',
            static function (bool $allowed, string $action, string $objectType, int $objectId, int $userId) use (&$seenAction) {
                $seenAction = array($action, $objectType, $objectId, $userId);
                return true;
            }
        );
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$before) {
                $before = $change;
            }
        );

        $result = $this->registrar->executeTrashContent(array('object_type' => 'lesson_group', 'id' => 11));

        $this->assertIsArray($result);
        $this->assertArrayNotHasKey(11, $this->sections);
        $this->assertSame(array('trash', 'lesson_group', 11, 2), $seenAction);
        $this->assertIsArray($before);
        $this->assertSame(1, $before['before']['course_id']);
        $this->assertSame('Empty group', $before['before']['title']);
        $this->assertSame(2, $before['before']['order']);
        $this->assertSame(array('course_id' => 1), $before['context']);
    }

    public function test_lesson_group_trash_refuses_when_group_has_lessons(): void
    {
        $this->allowStatus();

        $result = $this->registrar->executeTrashContent(array('object_type' => 'lesson_group', 'id' => 10));

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame(
            'This lesson group still has lessons. Move or trash those lessons first.',
            $result->get_error_message()
        );
        $this->assertArrayHasKey(10, $this->sections);
        $this->assertSame('draft', $this->lessonStatus[20]);
    }

    public function test_lesson_group_trash_refuses_when_group_has_trashed_lessons(): void
    {
        $this->allowStatus();
        $this->lessonStatus[20] = 'trash';

        $result = $this->registrar->executeTrashContent(array('object_type' => 'lesson_group', 'id' => 10));

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame(
            'This lesson group still holds lessons, some in trash.',
            $result->get_error_message()
        );
        $this->assertArrayHasKey(10, $this->sections);
        $this->assertSame('trash', $this->lessonStatus[20]);
    }

    public function test_status_hooks_include_undo_context(): void
    {
        $this->allowStatus();
        $seen = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$seen) {
                $seen = $change;
            }
        );

        $this->registrar->executeTrashContent(array('object_type' => 'quiz', 'id' => 5));

        $this->assertIsArray($seen);
        $this->assertSame(array('lesson_id' => 20, 'course_id' => 1), $seen['context']);
        $this->assertSame('trash', $this->questionStatus[8]);
    }

    public function test_question_trash_before_keeps_quiz_link(): void
    {
        $this->allowStatus();
        $before = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$before) {
                $before = $change['before'];
            }
        );

        $this->registrar->executeTrashContent(array('object_type' => 'question', 'id' => 8));

        $this->assertIsArray($before);
        $this->assertSame(5, $before['quiz_id']);
        $this->assertSame('trash', $this->questionStatus[8]);

        $restored = $this->registrar->executeRestoreContent(array('object_type' => 'question', 'id' => 8));
        $this->assertIsArray($restored);
        $this->assertSame('draft', $restored['post_status']);
        $this->assertSame(5, $restored['quiz_id']);
    }

    public function test_update_before_values_restore_course_fields_and_keep_status(): void
    {
        $this->assertUpdateRestores(
            'executeUpdateCourse',
            array('course_id' => 1, 'title' => 'Beta', 'description' => 'Changed'),
            function () {
                $this->assertSame('Alpha', $this->courses[1]->title);
                $this->assertSame('First course', $this->courses[1]->description);
                $this->assertSame(CourseStatus::Draft, $this->courses[1]->status);
            },
            array('course_id' => 1)
        );
    }

    public function test_update_before_values_restore_lesson_fields_and_keep_status(): void
    {
        $this->assertUpdateRestores(
            'executeUpdateLesson',
            array('lesson_id' => 20, 'title' => 'Start', 'content' => 'New body'),
            function () {
                $this->assertSame('Intro', $this->lessons[20]->title);
                $this->assertSame('Body', $this->lessons[20]->content);
                $this->assertSame('draft', $this->lessonStatus[20]);
            },
            array('lesson_id' => 20)
        );
    }

    public function test_update_before_values_restore_quiz_fields_and_keep_status(): void
    {
        $this->assertUpdateRestores(
            'executeUpdateQuiz',
            array('quiz_id' => 5, 'title' => 'Check', 'pass_percent' => 80),
            function () {
                $this->assertSame('Quiz', $this->quizzes[5]->title);
                $this->assertSame(70, $this->quizzes[5]->passPercent);
                $this->assertSame('draft', $this->quizStatus[5]);
            },
            array('quiz_id' => 5)
        );
    }

    public function test_update_before_values_restore_question_fields_and_keep_status(): void
    {
        $this->assertUpdateRestores(
            'executeUpdateQuestion',
            array('quiz_id' => 5, 'question_id' => 8, 'prompt' => 'Pick one'),
            function () {
                $this->assertSame('Pick a city', $this->questions[8]->prompt);
                $this->assertSame('draft', $this->questionStatus[8]);
            },
            array('quiz_id' => 5, 'question_id' => 8)
        );
    }

    public function test_published_update_before_values_restore_when_edit_filter_allows(): void
    {
        $this->courses[1] = $this->withCourseStatus(CourseStatus::Published);
        add_filter(
            'mintlms_ai_can_edit_published',
            static function (bool $allowed, string $action, string $objectType, int $objectId, int $userId) {
                unset($allowed, $objectId, $userId);
                return 'mint-lms/update-course' === $action && 'course' === $objectType;
            }
        );

        $this->assertUpdateRestores(
            'executeUpdateCourse',
            array('course_id' => 1, 'title' => 'Live edit'),
            function () {
                $this->assertSame('Alpha', $this->courses[1]->title);
                $this->assertSame(CourseStatus::Published, $this->courses[1]->status);
            },
            array('course_id' => 1)
        );
    }

    /**
     * @param callable(): void $assertRestored
     * @param array<string, mixed> $ids
     */
    private function assertUpdateRestores(string $method, array $input, callable $assertRestored, array $ids): void
    {
        $before = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$before) {
                $before = $change['before'];
            }
        );

        $updated = $this->registrar->{$method}($input);
        $this->assertIsArray($updated);
        $this->assertIsArray($before);

        $GLOBALS['mintlms_test_actions'] = array();
        $restored = $this->registrar->{$method}(array_merge($ids, $before));
        $this->assertIsArray($restored);
        $assertRestored();
    }

    private function allowStatus(): void
    {
        add_filter(
            'mintlms_ai_can_change_status',
            static function () {
                return true;
            }
        );
    }

    private function withCourseStatus(CourseStatus $status): Course
    {
        $course = $this->courses[1];

        return new Course(
            $course->id,
            $course->title,
            $course->slug,
            $course->description,
            $course->featuredImageId,
            $status,
            $course->enrollmentType,
            $course->authorId,
            $course->createdAt,
            $course->updatedAt,
            $course->settings
        );
    }

    private function stubAbilityGlobals(): void
    {
        if (! function_exists('get_current_user_id')) {
            eval('function get_current_user_id() { return 2; }'); // phpcs:ignore
        }
        if (! function_exists('get_edit_post_link')) {
            eval('function get_edit_post_link( $id, $context = "display" ) { unset( $id, $context ); return ""; }'); // phpcs:ignore
        }
    }
}
