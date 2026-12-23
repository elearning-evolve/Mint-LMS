<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ProgressLifecycleInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\CourseStructureService;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Application\Section\SectionService;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\Section;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Infrastructure\Ai\AiAbilitiesRegistrar;
use MintLMS\Infrastructure\Ai\AiStructureDraftNormalizer;
use PHPUnit\Framework\TestCase;

final class AiCreateDraftCleaningTest extends TestCase
{
    public function test_unknown_keys_are_not_applied_and_are_reported_as_warnings(): void
    {
        $this->stubAbilityGlobals();
        $savedCourses = array();
        $savedLessons = array();
        $registrar = new AiAbilitiesRegistrar(
            $this->draftService($savedCourses, $savedLessons),
            new AiStructureDraftNormalizer(),
            $this->readService()
        );

        $result = $registrar->executeCreateStructure(
            array(
                'root'   => 'course',
                'lesons' => array(
                    array( 'title' => 'Should not be created' ),
                ),
                'status' => 'publish',
                'course' => array(
                    'title'         => 'Safety Course',
                    'status'        => 'publish',
                    'lesson_groups' => array(
                        array(
                            'title'   => 'Group One',
                            'lessons' => array(
                                array(
                                    'title'  => 'Lesson One',
                                    'status' => 'publish',
                                ),
                                array(
                                    'title'  => 'Lesson Two',
                                    'status' => 'publish',
                                ),
                            ),
                        ),
                    ),
                ),
            )
        );

        $this->assertIsArray($result);
        $this->assertSame('draft', $result['status']);
        $this->assertTrue($result['persisted']);
        $this->assertSame(CourseStatus::Draft, $savedCourses[0]->status);
        $this->assertCount(2, $savedLessons);
        $this->assertSame('Lesson One', $savedLessons[0]->title);
        $this->assertSame('Lesson Two', $savedLessons[1]->title);
        $this->assertSame(
            array(
                'lesons was ignored.',
                'status was ignored: AI content is always created as draft.',
                'course.status was ignored: AI content is always created as draft.',
                'course.lesson_groups[0].lessons[0].status was ignored: AI content is always created as draft.',
                'course.lesson_groups[0].lessons[1].status was ignored: AI content is always created as draft.',
            ),
            $result['warnings']
        );
    }

    public function test_valid_structure_input_returns_an_empty_warnings_list(): void
    {
        $this->stubAbilityGlobals();
        $savedCourses = array();
        $savedLessons = array();
        $registrar = new AiAbilitiesRegistrar(
            $this->draftService($savedCourses, $savedLessons),
            new AiStructureDraftNormalizer(),
            $this->readService()
        );

        $result = $registrar->executeCreateStructure(
            array(
                'root'   => 'course',
                'course' => array(
                    'title' => 'Valid Course',
                ),
            )
        );

        $this->assertIsArray($result);
        $this->assertSame(array(), $result['warnings']);
        $this->assertSame('draft', $result['status']);
        $this->assertSame(CourseStatus::Draft, $savedCourses[0]->status);
    }

    public function test_ai_titles_are_cleaned_and_slugs_come_from_the_cleaned_title(): void
    {
        $savedCourses = array();
        $savedLessons = array();
        $savedQuizzes = array();
        $service = $this->draftService($savedCourses, $savedLessons, $savedQuizzes);

        $spaced = $service->createCourseDraft('  Intro  to   PHP  ', 'Desc', 2);
        $html = $service->createCourseDraft('<b>Hello</b> World', 'Desc', 2);
        $longTitle = str_repeat('A', 300);
        $long = $service->createCourseDraft($longTitle, 'Desc', 2);
        $lesson = $service->createLessonDraft('  Lesson  Title  ', 'Body', 2);
        $quiz = $service->createQuizDraft('<i>Quiz</i>  Title', 2);

        $this->assertSame('Intro to PHP', $spaced['title']);
        $this->assertSame('intro-to-php', $savedCourses[0]->slug);
        $this->assertSame('Hello World', $html['title']);
        $this->assertSame('hello-world', $savedCourses[1]->slug);
        $this->assertSame($longTitle, $long['title']);
        $this->assertSame(300, strlen($long['title']));
        $this->assertSame(str_repeat('a', 300), $savedCourses[2]->slug);
        $this->assertSame('Lesson Title', $lesson['title']);
        $this->assertSame('lesson-title', $this->lessonSlugByTitle($savedLessons, 'Lesson Title'));
        $this->assertSame('Quiz Title', $quiz['title']);
        $this->assertArrayNotHasKey('slug', $quiz);
        $this->assertSame('Quiz Title', $savedQuizzes[0]->title);
    }

    public function test_structure_titles_are_cleaned_before_the_builder_slug_is_made(): void
    {
        $savedCourses = array();
        $savedLessons = array();
        $service = $this->draftService($savedCourses, $savedLessons);
        $normalizer = new AiStructureDraftNormalizer();

        $normalized = $normalizer->normalize(
            array(
                'root'   => 'course',
                'course' => array(
                    'title' => '  Intro  to   PHP  ',
                ),
            )
        );
        $created = $service->createFromStructure($normalized, 2);

        $this->assertSame('Intro to PHP', $normalized['course']['title']);
        $this->assertSame('Intro to PHP', $created['course']['title']);
        $this->assertSame('intro-to-php', $savedCourses[0]->slug);

        $htmlNormalized = $normalizer->normalize(
            array(
                'root'   => 'lesson',
                'lesson' => array(
                    'title' => '<b>Hello</b> World',
                ),
            )
        );
        $htmlCreated = $service->createFromStructure($htmlNormalized, 2);

        $this->assertSame('Hello World', $htmlNormalized['lesson']['title']);
        $this->assertSame('Hello World', $htmlCreated['lesson']['title']);
        $this->assertSame('hello-world', $this->lessonSlugByTitle($savedLessons, 'Hello World'));
    }

    public function test_empty_title_after_cleaning_names_the_field(): void
    {
        $savedCourses = array();
        $savedLessons = array();
        $service = $this->draftService($savedCourses, $savedLessons);

        try {
            $service->createCourseDraft('<b>  </b>', 'Desc', 2);
            $this->fail('Expected empty cleaned course title to fail.');
        } catch (ValidationException $e) {
            $this->assertSame('title is required.', $e->getMessage());
            $this->assertSame(array( 'title' => 'required' ), $e->errors());
        }

        try {
            ( new AiStructureDraftNormalizer() )->normalize(
                array(
                    'root'   => 'course',
                    'course' => array(
                        'title' => '<i></i>',
                    ),
                )
            );
            $this->fail('Expected empty cleaned structure title to fail.');
        } catch (ValidationException $e) {
            $this->assertSame('course.title is required.', $e->getMessage());
            $this->assertSame(array( 'title' => 'required' ), $e->errors());
        }
    }

    /**
     * @param list<Course> $savedCourses
     * @param list<Lesson> $savedLessons
     * @param list<Quiz>   $savedQuizzes
     */
    private function draftService(array &$savedCourses, array &$savedLessons, array &$savedQuizzes = array()): AiDraftContentService
    {
        $clock = $this->createMock(Clock::class);
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $clock->method('now')->willReturn($now);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('canCreateCourse')->willReturn(true);
        $authorization->method('canEditCourse')->willReturn(true);
        $authorization->method('canViewAllContent')->willReturn(true);
        $authorization->method('ownsPost')->willReturn(true);

        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $courseRepository->method('findBySlug')->willReturn(null);
        $courseRepository->method('findById')->willReturnCallback(
            function (int $id) use (&$savedCourses): ?Course {
                foreach ($savedCourses as $course) {
                    if ($course->id === $id) {
                        return $course;
                    }
                }

                return null;
            }
        );
        $courseRepository->method('save')->willReturnCallback(
            function (Course $course) use (&$savedCourses): Course {
                $saved = new Course(
                    count($savedCourses) + 1,
                    $course->title,
                    $course->slug,
                    $course->description,
                    $course->featuredImageId,
                    $course->status,
                    $course->enrollmentType,
                    $course->authorId,
                    $course->createdAt,
                    $course->updatedAt,
                    $course->settings
                );
                $savedCourses[] = $saved;

                return $saved;
            }
        );

        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $sectionRepository->method('nextSortOrder')->willReturn(0);
        $sectionRepository->method('findById')->willReturnCallback(
            static function (int $id) use ($now): Section {
                return new Section($id, 1, 'Group', 0, $now);
            }
        );
        $sectionRepository->method('save')->willReturnCallback(
            static function (Section $section) use ($now): Section {
                return new Section(10, $section->courseId, $section->title, $section->sortOrder, $now);
            }
        );

        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $lessonRepository->method('findBySlugAndCourseId')->willReturn(null);
        $lessonRepository->method('nextSortOrder')->willReturn(0);
        $lessonRepository->method('save')->willReturnCallback(
            function (Lesson $lesson) use (&$savedLessons): Lesson {
                $saved = new Lesson(
                    count($savedLessons) + 20,
                    $lesson->sectionId,
                    $lesson->courseId,
                    $lesson->title,
                    $lesson->slug,
                    $lesson->content,
                    $lesson->videoUrl,
                    $lesson->attachmentId,
                    $lesson->isPreview,
                    $lesson->availableAfterDays,
                    $lesson->sortOrder,
                    $lesson->createdAt,
                    $lesson->updatedAt,
                    $lesson->featuredImageId
                );
                $savedLessons[] = $saved;

                return $saved;
            }
        );

        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $quizRepository->method('saveQuiz')->willReturnCallback(
            function (Quiz $quiz) use (&$savedQuizzes): Quiz {
                $saved = new Quiz(count($savedQuizzes) + 30, $quiz->lessonId, $quiz->courseId, $quiz->title, $quiz->passPercent, $quiz->sortOrder);
                $savedQuizzes[] = $saved;

                return $saved;
            }
        );
        $quizRepository->method('findById')->willReturnCallback(
            function (int $id) use (&$savedQuizzes): ?Quiz {
                foreach ($savedQuizzes as $quiz) {
                    if ($quiz->id === $id) {
                        return $quiz;
                    }
                }

                return null;
            }
        );
        $quizRepository->method('findQuestionsByQuizId')->willReturn(array());

        return new AiDraftContentService(
            new CourseService($courseRepository, $authorization, $clock),
            new SectionService($sectionRepository, $lessonRepository, $courseRepository, $authorization, $clock),
            new LessonService(
                $lessonRepository,
                $sectionRepository,
                $courseRepository,
                $authorization,
                $clock,
                $this->createMock(ProgressLifecycleInterface::class)
            ),
            new QuizService(
                $quizRepository,
                $lessonRepository,
                $courseRepository,
                $authorization,
                $clock,
                $this->createMock(ProgressRepositoryInterface::class),
                $this->createMock(UserLookupInterface::class)
            )
        );
    }

    /**
     * @param list<Lesson> $savedLessons
     */
    private function lessonSlugByTitle(array $savedLessons, string $title): string
    {
        foreach ($savedLessons as $lesson) {
            if ($lesson->title === $title) {
                return $lesson->slug;
            }
        }

        $this->fail('No saved lesson titled ' . $title);
    }

    private function readService(): AiReadContentService
    {
        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));
        $authorization = $this->createMock(AuthorizationInterface::class);
        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $quizRepository = $this->createMock(QuizRepositoryInterface::class);

        return new AiReadContentService(
            new CourseService($courseRepository, $authorization, $clock),
            new CourseStructureService($courseRepository, $sectionRepository, $authorization),
            new LessonService(
                $lessonRepository,
                $sectionRepository,
                $courseRepository,
                $authorization,
                $clock,
                $this->createMock(ProgressLifecycleInterface::class)
            ),
            new QuizService(
                $quizRepository,
                $lessonRepository,
                $courseRepository,
                $authorization,
                $clock,
                $this->createMock(ProgressRepositoryInterface::class),
                $this->createMock(UserLookupInterface::class)
            ),
            $quizRepository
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
        if (! class_exists('WP_Error')) {
            eval('class WP_Error { public function __construct( $code = "", $message = "", $data = "" ) { unset( $code, $message, $data ); } }'); // phpcs:ignore
        }
    }
}
