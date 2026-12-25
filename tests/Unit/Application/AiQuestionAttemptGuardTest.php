<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ProgressLifecycleInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Course\CourseStructureService;
use MintLMS\Application\Exception\AiQuizAttemptsException;
use MintLMS\Application\Lesson\LessonService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Application\Section\SectionService;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Infrastructure\Ai\AiAbilitiesRegistrar;
use MintLMS\Infrastructure\Ai\AiStructureDraftNormalizer;
use PHPUnit\Framework\TestCase;

final class AiQuestionAttemptGuardTest extends TestCase
{
    private int $attemptCount = 0;

    /** @var list<QuizQuestion> */
    private array $questions = array();

    private int $savedQuestions = 0;

    protected function tearDown(): void
    {
        $this->attemptCount = 0;
        $this->questions = array();
        $this->savedQuestions = 0;
    }

    public function test_create_question_draft_refuses_when_the_quiz_has_attempts(): void
    {
        $this->attemptCount = 1;
        $this->questions[] = new QuizQuestion(8, 30, 'mcq', 'Old', array('A', 'B'), 'A', 1);

        try {
            $this->drafts()->createQuestionDraft(30, 'essay', 'New prompt', array(), '', 2);
            $this->fail('Adding a question must stop after an attempt.');
        } catch (AiQuizAttemptsException $exception) {
            $this->assertSame('mintlms_ai_quiz_has_attempts', $exception->getMessage());
        }

        $this->assertSame(0, $this->savedQuestions);
        $this->assertCount(1, $this->questions);
    }

    public function test_create_question_ability_returns_the_attempt_code_and_message(): void
    {
        $this->stubAbilityGlobals();
        $this->attemptCount = 1;
        $registrar = new AiAbilitiesRegistrar(
            $this->drafts(),
            new AiStructureDraftNormalizer(),
            $this->reads()
        );

        $result = $registrar->executeCreateQuestion(
            array(
                'quiz_id' => 30,
                'type'    => 'essay',
                'prompt'  => 'New prompt',
            )
        );

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('mintlms_ai_quiz_has_attempts', $result->get_error_code());
        $this->assertSame(
            'Students have already taken this quiz, so answers and scoring cannot be changed.',
            $result->get_error_message()
        );
        $this->assertSame('mintlms_ai_quiz_has_attempts', $result->get_error_data()['code']);
        $this->assertSame(0, $this->savedQuestions);
    }

    public function test_structure_draft_does_not_add_questions_to_an_existing_quiz_with_attempts(): void
    {
        $this->attemptCount = 1;
        $this->questions[] = new QuizQuestion(8, 30, 'essay', 'Keep me', array(), '', 1);

        try {
            $this->drafts()->createFromStructure(
                array(
                    'root' => 'quiz',
                    'quiz' => array(
                        'id'        => 30,
                        'title'     => 'Existing quiz',
                        'questions' => array(
                            array(
                                'type'   => 'essay',
                                'prompt' => 'Should not be added',
                            ),
                        ),
                    ),
                ),
                2
            );
            $this->fail('Structure create must not add questions after an attempt.');
        } catch (AiQuizAttemptsException $exception) {
            $this->assertSame('mintlms_ai_quiz_has_attempts', $exception->getMessage());
        }

        $this->assertSame(0, $this->savedQuestions);
        $this->assertSame('Keep me', $this->questions[0]->prompt);
    }

    public function test_structure_ability_leaves_an_attempted_quiz_unchanged_when_the_payload_names_it(): void
    {
        $this->stubAbilityGlobals();
        $this->attemptCount = 1;
        $this->questions[] = new QuizQuestion(8, 30, 'essay', 'Keep me', array(), '', 1);
        $registrar = new AiAbilitiesRegistrar(
            $this->drafts(),
            new AiStructureDraftNormalizer(),
            $this->reads()
        );

        $result = $registrar->executeCreateStructure(
            array(
                'root' => 'quiz',
                'quiz' => array(
                    'id'        => 30,
                    'title'     => 'Brand new quiz',
                    'questions' => array(
                        array(
                            'type'   => 'essay',
                            'prompt' => 'New structure question',
                        ),
                    ),
                ),
            )
        );

        $this->assertIsArray($result);
        $existing = array_values(
            array_filter(
                $this->questions,
                static fn (QuizQuestion $question): bool => 30 === $question->quizId
            )
        );
        $this->assertCount(1, $existing);
        $this->assertSame('Keep me', $existing[0]->prompt);
        $this->assertNotSame(30, $result['quiz']['id']);
    }

    private function drafts(): AiDraftContentService
    {
        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('canCreateCourse')->willReturn(true);
        $authorization->method('canEditCourse')->willReturn(true);
        $authorization->method('canViewAllContent')->willReturn(true);
        $authorization->method('ownsPost')->willReturn(true);

        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);

        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $quizRepository->method('findById')->willReturnCallback(
            function (int $id): ?Quiz {
                if (30 === $id) {
                    return new Quiz(30, 0, 0, 'Existing quiz', 80, 0);
                }
                if ($id >= 31) {
                    return new Quiz($id, 0, 0, 'Brand new quiz', 80, 0);
                }

                return null;
            }
        );
        $quizRepository->method('countAttemptsByQuizId')->willReturnCallback(fn () => $this->attemptCount);
        $quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            function (int $quizId): array {
                $rows = array();
                foreach ($this->questions as $question) {
                    if ($question->quizId === $quizId) {
                        $rows[] = $question;
                    }
                }

                return $rows;
            }
        );
        $quizRepository->method('nextQuestionSortOrder')->willReturnCallback(fn () => count($this->questions) + 1);
        $quizRepository->method('saveQuiz')->willReturnCallback(
            function (Quiz $quiz): Quiz {
                return new Quiz(31, $quiz->lessonId, $quiz->courseId, $quiz->title, $quiz->passPercent, $quiz->sortOrder);
            }
        );
        $quizRepository->method('saveQuestion')->willReturnCallback(
            function (QuizQuestion $question): QuizQuestion {
                ++$this->savedQuestions;
                $saved = new QuizQuestion(
                    40 + $this->savedQuestions,
                    $question->quizId,
                    $question->type,
                    $question->prompt,
                    $question->options,
                    $question->correctAnswer,
                    $question->sortOrder
                );
                $this->questions[] = $saved;

                return $saved;
            }
        );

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

    private function reads(): \MintLMS\Application\Ai\AiReadContentService
    {
        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));
        $authorization = $this->createMock(AuthorizationInterface::class);
        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $quizRepository = $this->createMock(QuizRepositoryInterface::class);

        return new \MintLMS\Application\Ai\AiReadContentService(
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
    }
}
