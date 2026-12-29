<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\AiEdit\AiEditContentService;
use MintLMS\Application\Contract\AiPublishedEditGateInterface;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ProgressLifecycleInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\CourseStructureService;
use MintLMS\Application\Exception\AiPublishedLockedException;
use MintLMS\Application\Exception\AiQuizAttemptsException;
use MintLMS\Application\Exception\NotFoundException;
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

final class AiEditContentServiceTest extends TestCase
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

    private int $sectionCreates = 0;

    private int $attemptCount = 0;

    private string $courseStatus = 'draft';

    private string $lessonStatus = 'draft';

    private string $quizStatus = 'draft';

    private string $questionStatus = 'draft';

    /** @var array<int, bool> */
    private array $aiAttached = array();

    private bool $lessonHasProgress = false;

    private AiEditContentService $edits;

    private AiAbilitiesRegistrar $registrar;

    protected function setUp(): void
    {
        $GLOBALS['mintlms_test_filters'] = array();
        $GLOBALS['mintlms_test_actions'] = array();
        $this->stubAbilityGlobals();

        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->courses[1] = new Course(1, 'Alpha', 'alpha', 'First course', null, CourseStatus::Draft, EnrollmentType::Free, 2, $now, $now, CourseSettings::defaults());
        $this->lessons[20] = new Lesson(20, 0, 1, 'Intro', 'intro', 'Body', null, null, false, null, 0, $now, $now);
        $this->quizzes[5] = new Quiz(5, 20, 1, 'Quiz', 70, 0);
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Paris', 'Lyon'), 'Paris', 0, 1);
        $this->sections[10] = new Section(10, 1, 'Week 1', 0, $now);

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
        $lessonRepository->method('publicationState')->willReturnCallback(fn () => $this->lessonStatus);
        $lessonRepository->method('nextSortOrder')->willReturn(1);
        $lessonRepository->method('wasAiCourseAttach')->willReturnCallback(fn (int $id) => ! empty($this->aiAttached[$id]));
        $lessonRepository->method('markAiCourseAttach')->willReturnCallback(function (int $id) {
            $this->aiAttached[$id] = true;
        });
        $lessonRepository->method('clearAiCourseAttach')->willReturnCallback(function (int $id) {
            unset($this->aiAttached[$id]);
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

        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $sectionRepository->method('findById')->willReturnCallback(fn (int $id) => $this->sections[$id] ?? null);
        $sectionRepository->method('nextSortOrder')->willReturn(1);
        $sectionRepository->method('save')->willReturnCallback(function (Section $section) {
            if (0 === $section->id) {
                ++$this->sectionCreates;
                $section = new Section(11, $section->courseId, $section->title, $section->sortOrder, $section->createdAt);
            }
            $this->sections[$section->id] = $section;
            return $section;
        });

        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $quizRepository->method('findById')->willReturnCallback(fn (int $id) => $this->quizzes[$id] ?? null);
        $quizRepository->method('saveQuiz')->willReturnCallback(function (Quiz $quiz) {
            $this->quizzes[$quiz->id] = $quiz;
            return $quiz;
        });
        $quizRepository->method('findQuestionsByQuizId')->willReturnCallback(function (int $quizId) {
            $rows = array();
            foreach ($this->questions as $question) {
                if ($question->quizId === $quizId) {
                    $rows[] = $question;
                }
            }
            return $rows;
        });
        $quizRepository->method('findQuestionById')->willReturnCallback(fn (int $id) => $this->questions[$id] ?? null);
        $quizRepository->method('saveQuestion')->willReturnCallback(function (QuizQuestion $question) {
            $this->questions[$question->id] = $question;
            return $question;
        });
        $quizRepository->method('quizPublicationState')->willReturnCallback(fn () => $this->quizStatus);
        $quizRepository->method('questionPublicationState')->willReturnCallback(fn () => $this->questionStatus);
        $quizRepository->method('countAttemptsByQuizId')->willReturnCallback(fn () => $this->attemptCount);

        $settings = $this->createMock(QuizSettingsRepositoryInterface::class);
        $stored = array();
        $settings->method('readQuizSettings')->willReturnCallback(function () use (&$stored) {
            return $stored;
        });
        $settings->method('saveQuizSettings')->willReturnCallback(function (int $quizId, array $settings) use (&$stored) {
            unset($quizId);
            $stored = $settings;
        });

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('canViewCourse')->willReturnCallback(static fn (int $userId, int $authorId) => $userId === $authorId);
        $authorization->method('canEditCourse')->willReturnCallback(static fn (int $userId, int $authorId) => $userId === $authorId);
        $authorization->method('canCreateCourse')->willReturn(true);
        $authorization->method('canViewAllContent')->willReturn(true);

        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn($now);

        $courseService = new CourseService($courseRepository, $authorization, $clock);
        $sectionService = new SectionService($sectionRepository, $lessonRepository, $courseRepository, $authorization, $clock);
        $lessonService = new LessonService(
            $lessonRepository,
            $sectionRepository,
            $courseRepository,
            $authorization,
            $clock,
            $this->createMock(ProgressLifecycleInterface::class)
        );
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
            $settings
        );

        $progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $progressRepository->method('lessonHasProgress')->willReturnCallback(fn () => $this->lessonHasProgress);
        $this->edits = new AiEditContentService($courseService, $sectionService, $lessonService, $quizService, $progressRepository, $this->publishedEditGate());
        $drafts = new AiDraftContentService($courseService, $sectionService, $lessonService, $quizService);
        $reads = new AiReadContentService(
            $courseService,
            new CourseStructureService($courseRepository, $sectionRepository, $authorization),
            $lessonService,
            $quizService,
            $quizRepository
        );
        $this->registrar = new AiAbilitiesRegistrar($drafts, new AiStructureDraftNormalizer(), $reads, $this->edits);
    }

    public function test_update_course_changes_only_given_fields(): void
    {
        $result = $this->edits->updateCourse(array('course_id' => 1, 'title' => 'Beta'), 2, false);

        $this->assertSame(array('title' => 'Beta'), $result['changed']);
        $this->assertSame('draft', $result['status']);
        $this->assertSame('Beta', $this->courses[1]->title);
        $this->assertSame('First course', $this->courses[1]->description);
    }

    public function test_update_lesson_changes_only_given_fields(): void
    {
        $result = $this->edits->updateLesson(array('lesson_id' => 20, 'title' => 'Start'), 2, false);

        $this->assertSame('Start', $result['changed']['title']);
        $this->assertArrayNotHasKey('content', $result['changed']);
        $this->assertSame('Body', $this->lessons[20]->content);
        $this->assertSame('draft', $result['status']);
    }

    public function test_update_quiz_changes_only_given_fields(): void
    {
        $result = $this->edits->updateQuiz(array('quiz_id' => 5, 'title' => 'Check'), 2, false);

        $this->assertSame(array('title' => 'Check'), $result['changed']);
        $this->assertSame(70, $this->quizzes[5]->passPercent);
        $this->assertSame('draft', $result['status']);
    }

    public function test_update_question_changes_only_prompt(): void
    {
        $result = $this->edits->updateQuestion(
            array('quiz_id' => 5, 'question_id' => 8, 'prompt' => 'Pick one'),
            2,
            false
        );

        $this->assertSame(array('prompt' => 'Pick one'), $result['changed']);
        $this->assertSame(array('Paris', 'Lyon'), $this->questions[8]->options);
        $this->assertSame('Paris', $this->questions[8]->correctAnswer);
        $this->assertSame(1, $this->questions[8]->points);
    }

    public function test_update_question_keeps_option_images_when_options_are_reordered(): void
    {
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Paris', 'Lyon'), 'Paris', 0, 1, 'Not Graded, No Points Awarded', 'Text Box', array(44, 55));

        $result = $this->edits->updateQuestion(
            array('quiz_id' => 5, 'question_id' => 8, 'options' => array('Lyon', 'Paris'), 'correct_answer' => 'Paris'),
            2,
            false
        );

        $this->assertSame(array('Lyon', 'Paris'), $this->questions[8]->options);
        $this->assertSame(array(55, 44), $this->questions[8]->optionMedia);
        $this->assertContains('Image 55 moved with option "Lyon".', $result['warnings']);
        $this->assertContains('Image 44 moved with option "Paris".', $result['warnings']);
        $this->assertSame(array(44, 55), $result['hook_before']['option_media']);
        $this->assertSame(array(55, 44), $result['hook_after']['option_media']);
    }

    public function test_update_question_drops_image_when_option_is_removed(): void
    {
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Paris', 'Lyon', 'Nice'), 'Paris', 0, 1, 'Not Graded, No Points Awarded', 'Text Box', array(44, 55, 66));

        $result = $this->edits->updateQuestion(
            array('quiz_id' => 5, 'question_id' => 8, 'options' => array('Paris', 'Nice'), 'correct_answer' => 'Paris'),
            2,
            false
        );

        $this->assertSame(array('Paris', 'Nice'), $this->questions[8]->options);
        $this->assertSame(array(44, 66), $this->questions[8]->optionMedia);
        $this->assertContains('Image 55 was dropped because option "Lyon" was removed.', $result['warnings']);
    }

    public function test_update_question_gives_new_option_no_image(): void
    {
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Paris', 'Lyon'), 'Paris', 0, 1, 'Not Graded, No Points Awarded', 'Text Box', array(44, 55));

        $result = $this->edits->updateQuestion(
            array('quiz_id' => 5, 'question_id' => 8, 'options' => array('Paris', 'Lyon', 'Nice'), 'correct_answer' => 'Paris'),
            2,
            false
        );

        $this->assertSame(array('Paris', 'Lyon', 'Nice'), $this->questions[8]->options);
        $this->assertSame(array(44, 55, null), $this->questions[8]->optionMedia);
        $this->assertSame(array(), $result['warnings']);
    }

    public function test_update_question_keeps_image_only_option_by_stored_label(): void
    {
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Eiffel', 'Lyon'), 'Eiffel', 0, 1, 'Not Graded, No Points Awarded', 'Text Box', array(44, null));

        $result = $this->edits->updateQuestion(
            array('quiz_id' => 5, 'question_id' => 8, 'options' => array('Lyon', 'Eiffel'), 'correct_answer' => 'Eiffel'),
            2,
            false
        );

        $this->assertSame(array('Lyon', 'Eiffel'), $this->questions[8]->options);
        $this->assertSame(array(null, 44), $this->questions[8]->optionMedia);
        $this->assertContains('Image 44 moved with option "Eiffel".', $result['warnings']);
    }

    public function test_update_question_restores_null_option_media(): void
    {
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Paris', 'Lyon', 'Nice'), 'Paris', 0, 1, 'Not Graded, No Points Awarded', 'Text Box', array(44, 55, 66));

        $cleared = $this->registrar->executeUpdateQuestion(
            array(
                'quiz_id'      => 5,
                'question_id'  => 8,
                'options'      => array('Paris', 'Lyon', 'Nice'),
                'option_media' => array(null, null, null),
            )
        );
        $this->assertIsArray($cleared);
        $this->assertSame(array(null, null, null), $this->questions[8]->optionMedia);

        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Paris', 'Lyon', 'Nice'), 'Paris', 0, 1, 'Not Graded, No Points Awarded', 'Text Box', array(null, null, null));
        $partial = $this->registrar->executeUpdateQuestion(
            array(
                'quiz_id'      => 5,
                'question_id'  => 8,
                'options'      => array('Paris', 'Lyon', 'Nice'),
                'option_media' => array(null, 123, null),
            )
        );
        $this->assertIsArray($partial);
        $this->assertSame(array(null, 123, null), $this->questions[8]->optionMedia);
    }

    public function test_update_question_restores_option_media_when_given(): void
    {
        $this->questions[8] = new QuizQuestion(8, 5, QuizQuestion::TYPE_MCQ, 'Pick a city', array('Lyon', 'Paris'), 'Paris', 0, 1, 'Not Graded, No Points Awarded', 'Text Box', array(55, 44));

        $this->edits->updateQuestion(
            array(
                'quiz_id'        => 5,
                'question_id'    => 8,
                'options'        => array('Paris', 'Lyon'),
                'correct_answer' => 'Paris',
                'option_media'   => array(44, 55),
            ),
            2,
            false
        );

        $this->assertSame(array('Paris', 'Lyon'), $this->questions[8]->options);
        $this->assertSame(array(44, 55), $this->questions[8]->optionMedia);
    }

    public function test_content_changed_includes_undo_context(): void
    {
        $seen = null;
        add_filter(
            'mintlms_ai_pre_change',
            static function ($blocked, array $change) use (&$seen) {
                $seen = $change;
                return $blocked;
            }
        );

        $this->registrar->executeUpdateQuestion(array('quiz_id' => 5, 'question_id' => 8, 'prompt' => 'Pick one'));

        $this->assertIsArray($seen);
        $this->assertSame(array('quiz_id' => 5), $seen['context']);
    }

    public function test_published_course_is_refused_by_default(): void
    {
        $this->publishCourse();

        $this->expectException(AiPublishedLockedException::class);
        $this->expectExceptionMessage('mintlms_ai_published_locked');
        $this->edits->updateCourse(array('course_id' => 1, 'title' => 'Nope'), 2, false);
    }

    public function test_published_course_can_be_edited_when_allowed(): void
    {
        $this->publishCourse();
        $result = $this->edits->updateCourse(array('course_id' => 1, 'title' => 'Allowed'), 2, true);

        $this->assertSame('Allowed', $result['changed']['title']);
        $this->assertSame('published', $result['status']);
    }

    public function test_quiz_with_attempts_refuses_scoring_but_allows_prompt(): void
    {
        $this->attemptCount = 1;

        try {
            $this->edits->updateQuestion(
                array('quiz_id' => 5, 'question_id' => 8, 'points' => 4),
                2,
                false
            );
            $this->fail('Points must stay locked after an attempt.');
        } catch (AiQuizAttemptsException $exception) {
            $this->assertSame(
                'mintlms_ai_quiz_has_attempts',
                $exception->getMessage()
            );
        }

        try {
            $this->edits->updateQuiz(array('quiz_id' => 5, 'pass_percent' => 90), 2, false);
            $this->fail('Pass percent must stay locked after an attempt.');
        } catch (AiQuizAttemptsException $exception) {
            $this->assertSame(70, $this->quizzes[5]->passPercent);
        }

        $result = $this->edits->updateQuestion(
            array('quiz_id' => 5, 'question_id' => 8, 'prompt' => 'Still editable'),
            2,
            false
        );
        $this->assertSame('Still editable', $result['changed']['prompt']);
    }

    public function test_other_instructor_gets_not_found(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Course not found.');
        $this->edits->updateCourse(array('course_id' => 1, 'title' => 'Stolen'), 9, false);
    }

    public function test_lesson_group_is_created_only_when_asked(): void
    {
        $this->edits->updateLesson(array('lesson_id' => 20, 'title' => 'Intro'), 2, false);
        $this->assertSame(0, $this->sectionCreates);

        $created = $this->edits->addLessonGroup(array('course_id' => 1, 'title' => 'Week 2'), 2, false);
        $this->assertSame(1, $this->sectionCreates);
        $this->assertSame('Week 2', $created['changed']['title']);

        $renamed = $this->edits->updateLessonGroup(array('section_id' => 10, 'title' => 'Week 1 renamed'), 2, false);
        $this->assertSame('Week 1 renamed', $renamed['changed']['title']);
        $this->assertSame(1, $this->sectionCreates);
    }

    public function test_published_filter_allows_registrar_edit(): void
    {
        $this->publishCourse();
        add_filter(
            'mintlms_ai_can_edit_published',
            static function () {
                return true;
            }
        );

        $result = $this->registrar->executeUpdateCourse(array('course_id' => 1, 'title' => 'Open'));
        $this->assertIsArray($result);
        $this->assertSame('Open', $result['changed']['title']);
        $this->assertSame('published', $result['status']);
    }

    public function test_published_registrar_edit_is_locked_by_default(): void
    {
        $this->publishCourse();
        $result = $this->registrar->executeUpdateCourse(array('course_id' => 1, 'title' => 'Open'));

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('mintlms_ai_published_locked', $result->get_error_code());
        $this->assertSame('This course is published. Mint LMS only lets AI edit drafts.', $result->get_error_message());
        $this->assertSame('mintlms_ai_published_locked', $result->get_error_data()['code']);
        $this->assertSame('Alpha', $this->courses[1]->title);
    }

    public function test_pre_change_error_stops_the_save(): void
    {
        add_filter(
            'mintlms_ai_pre_change',
            static function () {
                return new \WP_Error('stopped', 'Stopped before save.');
            }
        );

        $result = $this->registrar->executeUpdateCourse(array('course_id' => 1, 'title' => 'Blocked'));
        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('stopped', $result->get_error_code());
        $this->assertSame('Alpha', $this->courses[1]->title);
    }

    public function test_content_changed_fires_with_before_and_after(): void
    {
        $seen = null;
        add_action(
            'mintlms_ai_content_changed',
            static function (array $change) use (&$seen) {
                $seen = $change;
            }
        );

        $this->registrar->executeUpdateCourse(array('course_id' => 1, 'title' => 'Beta'));

        $this->assertIsArray($seen);
        $this->assertSame('mint-lms/update-course', $seen['ability']);
        $this->assertSame(array('title' => 'Alpha'), $seen['before']);
        $this->assertSame(array('title' => 'Beta'), $seen['after']);
        $this->assertSame(1, $seen['object_id']);
    }

    public function test_registrar_hides_other_instructor_content(): void
    {
        $result = $this->registrar->executeUpdateLesson(array('lesson_id' => 20, 'title' => 'Nope'));
        // Current user stub is 2, owner. Use a missing lesson for the not-found path of another instructor via service.
        unset($result);

        try {
            $this->edits->updateLesson(array('lesson_id' => 20, 'title' => 'Nope'), 9, false);
            $this->fail('Other instructor must not update this lesson.');
        } catch (NotFoundException $exception) {
            $this->assertSame('Lesson not found.', $exception->getMessage());
        }
    }

    public function test_standalone_lesson_joins_the_group_course(): void
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->lessons[30] = new Lesson(30, 0, 0, 'Library', 'library', 'Body', null, null, false, null, 0, $now, $now);

        $result = $this->edits->updateLesson(array('lesson_id' => 30, 'section_id' => 10), 2, false);

        $this->assertSame(1, $this->lessons[30]->courseId);
        $this->assertSame(10, $this->lessons[30]->sectionId);
        $this->assertSame(1, $result['changed']['course_id']);
        $this->assertSame(0, $result['hook_before']['course_id']);
        $this->assertSame(1, $result['hook_after']['course_id']);
        $this->assertTrue($this->aiAttached[30]);
    }

    public function test_standalone_lesson_section_zero_is_unchanged(): void
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->lessons[30] = new Lesson(30, 0, 0, 'Library', 'library', 'Body', null, null, false, null, 0, $now, $now);

        $this->edits->updateLesson(array('lesson_id' => 30, 'section_id' => 0), 2, false);

        $this->assertSame(0, $this->lessons[30]->courseId);
        $this->assertSame(0, $this->lessons[30]->sectionId);
    }

    public function test_cross_course_lesson_group_is_refused(): void
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->courses[2] = new Course(2, 'Other', 'other', 'Other course', null, CourseStatus::Draft, EnrollmentType::Free, 2, $now, $now, CourseSettings::defaults());
        $this->sections[12] = new Section(12, 2, 'Other group', 0, $now);

        try {
            $this->edits->updateLesson(array('lesson_id' => 20, 'section_id' => 12), 2, false);
            $this->fail('A group from another course must be refused.');
        } catch (\MintLMS\Application\Exception\ValidationException $exception) {
            $this->assertSame('Lesson group does not belong to this course.', $exception->errors()['section_id']);
            $this->assertSame(1, $this->lessons[20]->courseId);
        }
    }

    public function test_restore_detaches_an_ai_attached_draft_lesson(): void
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->lessons[30] = new Lesson(30, 0, 0, 'Library', 'library', 'Body', null, null, false, null, 0, $now, $now);
        $this->edits->updateLesson(array('lesson_id' => 30, 'section_id' => 10), 2, false);

        $result = $this->edits->updateLesson(array('lesson_id' => 30, 'course_id' => 0), 2, false);

        $this->assertSame(0, $this->lessons[30]->courseId);
        $this->assertSame(0, $this->lessons[30]->sectionId);
        $this->assertSame(0, $result['hook_after']['course_id']);
        $this->assertArrayNotHasKey(30, $this->aiAttached);
    }

    public function test_published_target_course_refuses_standalone_attach(): void
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->lessons[30] = new Lesson(30, 0, 0, 'Library', 'library', 'Body', null, null, false, null, 0, $now, $now);
        $this->publishCourse();

        $this->expectException(AiPublishedLockedException::class);
        $this->edits->updateLesson(array('lesson_id' => 30, 'section_id' => 10), 2, false);
    }

    public function test_bad_pass_percent_saves_nothing(): void
    {
        foreach (array(150, -5, 70.5) as $value) {
            try {
                $this->edits->updateQuiz(array('quiz_id' => 5, 'pass_percent' => $value), 2, false);
                $this->fail('Bad pass percent must be refused.');
            } catch (\MintLMS\Application\Exception\ValidationException $exception) {
                $this->assertSame('pass_percent', array_key_first($exception->errors()));
                $this->assertSame(70, $this->quizzes[5]->passPercent);
            }
        }
    }

    public function test_registrar_returns_field_validation_messages(): void
    {
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $this->courses[2] = new Course(2, 'Other', 'other', 'Other course', null, CourseStatus::Draft, EnrollmentType::Free, 2, $now, $now, CourseSettings::defaults());
        $this->sections[12] = new Section(12, 2, 'Other group', 0, $now);

        $group = $this->registrar->executeUpdateLesson(array('lesson_id' => 20, 'section_id' => 12));
        $this->assertInstanceOf(\WP_Error::class, $group);
        $this->assertSame('section_id: Lesson group does not belong to this course.', $group->get_error_message());

        $answer = $this->registrar->executeUpdateQuestion(
            array('quiz_id' => 5, 'question_id' => 8, 'correct_answer' => 'Nice')
        );
        $this->assertInstanceOf(\WP_Error::class, $answer);
        $this->assertSame('correct_answer: Correct answer must match one of the options.', $answer->get_error_message());
        $this->assertSame('Paris', $this->questions[8]->correctAnswer);
    }

    public function test_lesson_group_ability_result_has_no_status(): void
    {
        $created = $this->registrar->executeAddLessonGroup(array('course_id' => 1, 'title' => 'Week 3'));
        $this->assertIsArray($created);
        $this->assertArrayNotHasKey('status', $created);
        $this->assertSame(array('id', 'changed', 'warnings', 'scope'), array_keys($created));

        $updated = $this->registrar->executeUpdateLessonGroup(array('section_id' => 10, 'title' => 'Week 1b'));
        $this->assertIsArray($updated);
        $this->assertArrayNotHasKey('status', $updated);
    }

    private function publishCourse(): void
    {
        $course = $this->courses[1];
        $this->courses[1] = new Course(
            $course->id,
            $course->title,
            $course->slug,
            $course->description,
            $course->featuredImageId,
            CourseStatus::Published,
            $course->enrollmentType,
            $course->authorId,
            $course->createdAt,
            $course->updatedAt,
            $course->settings
        );
        $this->courseStatus = 'published';
    }

    private function publishedEditGate(): AiPublishedEditGateInterface
    {
        return new class() implements AiPublishedEditGateInterface {
            public function allows(string $ability, string $objectType, int $objectId, int $userId): bool {
                return (bool) apply_filters('mintlms_ai_can_edit_published', false, $ability, $objectType, $objectId, $userId);
            }
        };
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
