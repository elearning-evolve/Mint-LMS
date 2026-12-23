<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiReadContentService;
use MintLMS\Application\Exception\ValidationException;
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
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Section\SectionRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Infrastructure\Ai\AiStructureDraftNormalizer;
use PHPUnit\Framework\TestCase;

final class AiTrueFalseDraftServiceTest extends TestCase
{
    public function test_single_true_statement_creates_true_false_with_one_statement(): void
    {
        $captured = null;
        $this->draftService($this->quizServiceCapturing($captured))->createQuestionDraft(
            5,
            'true_false',
            'Water boils at 100 C.',
            array(),
            'True',
            2
        );

        $this->assertInstanceOf(QuizQuestion::class, $captured);
        $this->assertSame(QuizQuestion::TYPE_TRUE_FALSE, $captured->type);
        $this->assertSame(array( 'Water boils at 100 C.' ), $captured->options);
        $this->assertSame('["Water boils at 100 C."]', $captured->correctAnswer);
        $this->assertNotSame(QuizQuestion::TYPE_MCQ, $captured->type);
    }

    public function test_single_false_statement_creates_true_false_with_one_statement(): void
    {
        $captured = null;
        $this->draftService($this->quizServiceCapturing($captured))->createQuestionDraft(
            5,
            'true_false',
            'Ice is a gas.',
            array(),
            'False',
            2,
            array(
                array(
                    'text'    => 'Ice is a gas.',
                    'is_true' => false,
                ),
            )
        );

        $this->assertInstanceOf(QuizQuestion::class, $captured);
        $this->assertSame(QuizQuestion::TYPE_TRUE_FALSE, $captured->type);
        $this->assertSame(array( 'Ice is a gas.' ), $captured->options);
        $this->assertSame('[]', $captured->correctAnswer);
    }

    public function test_two_statements_with_one_true_creates_true_false(): void
    {
        $captured = null;
        $this->draftService($this->quizServiceCapturing($captured))->createQuestionDraft(
            5,
            'true_false',
            'Mark each statement.',
            array(),
            '',
            2,
            array(
                array(
                    'text'    => 'Water boils at 100 C.',
                    'is_true' => true,
                ),
                array(
                    'text'    => 'Ice is a gas.',
                    'is_true' => false,
                ),
            )
        );

        $this->assertInstanceOf(QuizQuestion::class, $captured);
        $this->assertSame(QuizQuestion::TYPE_TRUE_FALSE, $captured->type);
        $this->assertSame(array( 'Water boils at 100 C.', 'Ice is a gas.' ), $captured->options);
        $this->assertSame('["Water boils at 100 C."]', $captured->correctAnswer);
    }

    public function test_all_false_multi_statement_saves_true_false(): void
    {
        $captured = null;
        $this->draftService($this->quizServiceCapturing($captured))->createQuestionDraft(
            5,
            'true_false',
            'Mark each statement.',
            array(),
            '',
            2,
            array(
                array(
                    'text'    => 'Ice is a gas.',
                    'is_true' => false,
                ),
                array(
                    'text'    => 'Water is dry.',
                    'is_true' => false,
                ),
            )
        );

        $this->assertInstanceOf(QuizQuestion::class, $captured);
        $this->assertSame(QuizQuestion::TYPE_TRUE_FALSE, $captured->type);
        $this->assertSame('[]', $captured->correctAnswer);
    }

    public function test_seven_statements_error(): void
    {
        $captured = null;
        $service = $this->draftService($this->quizServiceCapturing($captured));
        $statements = array();
        for ($i = 1; $i <= 7; $i++) {
            $statements[] = array(
                'text'    => 'Statement ' . $i,
                'is_true' => 1 === $i,
            );
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('statements must contain 1 to 6 statements');
        $service->createQuestionDraft(5, 'true_false', 'Mark each statement.', array(), '', 2, $statements);
    }

    public function test_create_question_draft_rejects_true_false_statement_names(): void
    {
        $captured = null;
        $service = $this->draftService($this->quizServiceCapturing($captured));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("statements[1].text cannot be 'True' or 'False'; write the statement itself.");
        $service->createQuestionDraft(
            5,
            'true_false',
            'Mark each statement.',
            array(),
            '',
            2,
            array(
                array(
                    'text'    => 'Water boils at 100 C.',
                    'is_true' => true,
                ),
                array(
                    'text'    => 'False',
                    'is_true' => false,
                ),
            )
        );
    }

    public function test_create_quiz_draft_maps_multiple_statements(): void
    {
        $normalizer = new AiStructureDraftNormalizer();
        $normalized = $normalizer->normalize(
            array(
                'root' => 'quiz',
                'quiz' => array(
                    'title'     => 'Science',
                    'questions' => array(
                        array(
                            'type'       => 'true_false',
                            'prompt'     => 'Mark each statement.',
                            'statements' => array(
                                array(
                                    'text'    => 'Water boils at 100 C.',
                                    'is_true' => true,
                                ),
                                array(
                                    'text'    => 'Ice is a gas.',
                                    'is_true' => false,
                                ),
                            ),
                        ),
                    ),
                ),
            )
        );

        $question = $normalized['quiz']['questions'][0];
        $this->assertSame(array( 'Water boils at 100 C.', 'Ice is a gas.' ), $question['options']);
        $this->assertSame('["Water boils at 100 C."]', $question['correct_answer']);
        $this->assertNotContains('True', $question['options']);
        $this->assertNotContains('False', $question['options']);
    }

    public function test_get_quiz_returns_statements_instead_of_encoded_answer(): void
    {
        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));

        $quizRepository->method('findById')->with(5)->willReturn(new Quiz(5, 0, 1, 'Quiz', 80, 0));
        $courseRepository->method('findById')->with(1)->willReturn(
            new Course(
                1,
                'Course',
                'course',
                'Desc',
                null,
                CourseStatus::Published,
                EnrollmentType::Free,
                2,
                $clock->now(),
                $clock->now()
            )
        );
        $authorization->method('canEditCourse')->willReturn(true);
        $quizRepository->method('findQuestionsByQuizId')->with(5, false)->willReturn(
            array(
                new QuizQuestion(
                    9,
                    5,
                    QuizQuestion::TYPE_TRUE_FALSE,
                    'Mark each statement.',
                    array( 'Water boils at 100 C.', 'Ice is a gas.' ),
                    '["Water boils at 100 C."]',
                    0
                ),
                new QuizQuestion(
                    10,
                    5,
                    QuizQuestion::TYPE_MCQ,
                    'Capital of France?',
                    array( 'Paris', 'Lyon' ),
                    'Paris',
                    1
                ),
                new QuizQuestion(
                    11,
                    5,
                    QuizQuestion::TYPE_MCQ_MULTI,
                    'Pick the primes.',
                    array( 'Two', 'Three', 'Four' ),
                    '["Three","Two"]',
                    2
                ),
                new QuizQuestion(
                    12,
                    5,
                    QuizQuestion::TYPE_ESSAY,
                    'Explain photosynthesis.',
                    array(),
                    '',
                    3
                ),
                new QuizQuestion(
                    13,
                    5,
                    QuizQuestion::TYPE_TRUE_FALSE,
                    'Ice is a gas.',
                    array( 'Ice is a gas.' ),
                    '[]',
                    4
                ),
            )
        );

        $quizService = new QuizService(
            $quizRepository,
            $lessonRepository,
            $courseRepository,
            $authorization,
            $clock,
            $this->createMock(ProgressRepositoryInterface::class),
            $this->createMock(UserLookupInterface::class)
        );
        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $service = new AiReadContentService(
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
            $quizService,
            $quizRepository
        );

        $result = $service->getQuiz(5, 2);
        $question = $result['questions'][0];

        $this->assertArrayNotHasKey('correctAnswer', $question);
        $this->assertArrayNotHasKey('correct_answer', $question);
        $this->assertSame(
            array(
                array(
                    'text'    => 'Water boils at 100 C.',
                    'is_true' => true,
                ),
                array(
                    'text'    => 'Ice is a gas.',
                    'is_true' => false,
                ),
            ),
            $question['statements']
        );

        $this->assertSame(array( 'Paris', 'Lyon' ), $result['questions'][1]['options']);
        $this->assertSame('Paris', $result['questions'][1]['correct_answer']);
        $this->assertSame(array( 'Three', 'Two' ), $result['questions'][2]['correct_answer']);
        $this->assertArrayNotHasKey('options', $result['questions'][3]);
        $this->assertArrayNotHasKey('correct_answer', $result['questions'][3]);
        $this->assertSame('Text Box', $result['questions'][3]['settings']['submitMethod']);
        $this->assertSame('Not Graded, No Points Awarded', $result['questions'][3]['settings']['gradingMode']);
        $this->assertSame(1, $result['questions'][3]['settings']['points']);
        $this->assertSame(QuizQuestion::TYPE_MCQ, $result['questions'][1]['type']);
        $this->assertArrayNotHasKey('statements', $result['questions'][1]);
        $this->assertSame(
            array(
                array(
                    'text'    => 'Ice is a gas.',
                    'is_true' => false,
                ),
            ),
            $result['questions'][4]['statements']
        );
    }

    private function draftService(QuizService $quizzes): AiDraftContentService
    {
        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));
        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $sectionRepository = $this->createMock(SectionRepositoryInterface::class);
        $lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $authorization = $this->createMock(AuthorizationInterface::class);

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
            $quizzes
        );
    }

    private function quizServiceCapturing(?QuizQuestion &$captured): QuizService
    {
        $clock = $this->createMock(Clock::class);
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        $clock->method('now')->willReturn($now);

        $quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $quizRepository->method('findById')->with(5)->willReturn(new Quiz(5, 0, 1, 'Quiz', 80, 0));
        $courseRepository->method('findById')->with(1)->willReturn(
            new Course(1, 'Course', 'course', 'Desc', null, CourseStatus::Published, EnrollmentType::Free, 2, $now, $now)
        );
        $authorization->method('canEditCourse')->willReturn(true);
        $quizRepository->method('saveQuestion')->willReturnCallback(
            function (QuizQuestion $question) use (&$captured): QuizQuestion {
                $captured = $question;

                return new QuizQuestion(
                    9,
                    $question->quizId,
                    $question->type,
                    $question->prompt,
                    $question->options,
                    $question->correctAnswer,
                    $question->sortOrder
                );
            }
        );
        $quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            function () use (&$captured): array {
                return $captured instanceof QuizQuestion ? array( $captured ) : array();
            }
        );

        return new QuizService(
            $quizRepository,
            $this->createMock(LessonRepositoryInterface::class),
            $courseRepository,
            $authorization,
            $clock,
            $this->createMock(ProgressRepositoryInterface::class),
            $this->createMock(UserLookupInterface::class)
        );
    }
}
