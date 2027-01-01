<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ImageAttachmentAccessInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Quiz\Dto\CreateQuestionDto;
use MintLMS\Application\Quiz\Dto\SubmitQuizAttemptDto;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Domain\Lesson\LessonRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Quiz\EssaySubmission;
use MintLMS\Domain\Quiz\EssaySubmissionRepositoryInterface;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizAttempt;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class QuizServiceTest extends TestCase
{
    private QuizRepositoryInterface $quizRepository;

    private LessonRepositoryInterface $lessonRepository;

    private CourseRepositoryInterface $courseRepository;

    private AuthorizationInterface $authorization;

    private Clock $clock;

    private ProgressRepositoryInterface $progressRepository;

    private UserLookupInterface $userLookup;

    private QuizService $service;

    protected function setUp(): void
    {
        $this->quizRepository = $this->createMock(QuizRepositoryInterface::class);
        $this->lessonRepository = $this->createMock(LessonRepositoryInterface::class);
        $this->courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->clock = $this->createMock(Clock::class);
        $this->progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $this->userLookup = $this->createMock(UserLookupInterface::class);
        $this->service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
        );

        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));
        $this->lessonRepository->method('publicationState')->willReturnCallback(
            fn (int $lessonId): string => in_array($lessonId, $this->draftLessonIds, true) ? 'draft' : 'published'
        );
        $this->quizRepository->method('quizPublicationState')->willReturnCallback(
            function (int $quizId): string {
                if (in_array($quizId, $this->otherQuizIds, true)) {
                    return 'other';
                }

                return in_array($quizId, $this->draftQuizIds, true) ? 'draft' : 'published';
            }
        );
        $this->quizRepository->method('questionPublicationState')->willReturnCallback(
            fn (int $questionId): string => in_array($questionId, $this->draftQuestionIds, true) ? 'draft' : 'published'
        );
        $this->quizRepository->method('isQuizPublished')->willReturnCallback(
            fn (int $quizId): bool => !in_array($quizId, $this->draftQuizIds, true) && !in_array($quizId, $this->otherQuizIds, true)
        );
        $this->quizRepository->method('isQuestionPublished')->willReturnCallback(
            fn (int $questionId): bool => !in_array($questionId, $this->draftQuestionIds, true)
        );
    }

    /** @var list<int> */
    private array $draftLessonIds = [];

    /** @var list<int> */
    private array $draftQuizIds = [];

    /** @var list<int> */
    private array $otherQuizIds = [];

    /** @var list<int> */
    private array $draftQuestionIds = [];

    public function test_grade_attempt_all_correct_scores_100(): void
    {
        $questions = [
            $this->mcqQuestion(1, 'A'),
            $this->trueFalseQuestion(2, 'true'),
        ];

        $score = $this->service->gradeAttempt($questions, [
            1 => 'A',
            2 => 'true',
        ]);

        $this->assertSame(100.0, $score);
    }

    public function test_grade_attempt_half_correct_scores_50(): void
    {
        $questions = [
            $this->mcqQuestion(1, 'A'),
            $this->trueFalseQuestion(2, 'true'),
        ];

        $score = $this->service->gradeAttempt($questions, [
            1 => 'B',
            2 => 'true',
        ]);

        $this->assertSame(50.0, $score);
    }

    public function test_submit_attempt_passes_when_score_meets_threshold(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [
            $this->mcqQuestion(1, 'A'),
            $this->trueFalseQuestion(2, 'false'),
        ];

        // Quiz(id, lessonId, courseId, ...) — lesson 10, course 1.
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $this->quizRepository
            ->expects($this->once())
            ->method('saveAttempt')
            ->with($this->callback(static function (QuizAttempt $attempt): bool {
                return 7 === $attempt->userId
                    && 5 === $attempt->quizId
                    && 100.0 === $attempt->scorePercent
                    && true === $attempt->passed;
            }))
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                99,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
            ));

        $result = $this->service->submitAttempt(
            5,
            new SubmitQuizAttemptDto([
                1 => 'A',
                2 => 'false',
            ]),
            7
        );

        $this->assertTrue($result->passed);
        $this->assertSame(100.0, $result->scorePercent);
    }

    public function test_submit_attempt_fails_when_below_threshold(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [
            $this->mcqQuestion(1, 'A'),
            $this->trueFalseQuestion(2, 'false'),
        ];

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $this->quizRepository
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                100,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
            ));

        $result = $this->service->submitAttempt(
            5,
            new SubmitQuizAttemptDto([
                1 => 'B',
                2 => 'false',
            ]),
            7
        );

        $this->assertFalse($result->passed);
        $this->assertSame(50.0, $result->scorePercent);
    }

    public function test_late_submit_scores_zero_and_marks_time_ran_out(): void
    {
        $GLOBALS['mintlms_test_user_meta'] = [];
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        update_user_meta(7, 'mintlms_quiz_started_5', (string) ($now->getTimestamp() - 120));

        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn([
            $this->mcqQuestion(1, 'A'),
            $this->trueFalseQuestion(2, 'false'),
        ]);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $saved = null;
        $this->quizRepository
            ->method('saveAttempt')
            ->willReturnCallback(static function (QuizAttempt $attempt) use (&$saved): QuizAttempt {
                $saved = $attempt;
                return new QuizAttempt(
                    100,
                    $attempt->userId,
                    $attempt->quizId,
                    $attempt->scorePercent,
                    $attempt->passed,
                    $attempt->answers,
                    $attempt->completedAt,
                    $attempt->timeSpentSeconds,
                );
            });

        $timer = new \MintLMS\Application\Quiz\QuizTimerService($this->clock);
        $service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
            null,
            null,
            $timer,
        );

        $result = $service->submitAttempt(
            5,
            new SubmitQuizAttemptDto([1 => 'A', 2 => 'false'], 12, true),
            7,
            [
                'timeLimitEnabled' => true,
                'timeLimitMinutes' => '01',
                'questionCompletion' => true,
            ]
        );

        $this->assertNotNull($result->grade);
        $this->assertSame(0.0, $result->scorePercent);
        $this->assertFalse($result->passed);
        $this->assertTrue($result->grade->timeRanOut);
        $this->assertSame(0, $result->grade->correctCount);
        $this->assertInstanceOf(QuizAttempt::class, $saved);
        $this->assertSame([], $saved->answers);
        $this->assertSame(75, $result->timeSpentSeconds);
        $this->assertSame('', (string) get_user_meta(7, 'mintlms_quiz_started_5', true));
        $this->assertTrue($timer->attemptLate(7, 5, 100));
    }

    public function test_submit_within_grace_is_graded(): void
    {
        $GLOBALS['mintlms_test_user_meta'] = [];
        $now = new \DateTimeImmutable('2026-01-15 10:00:00');
        update_user_meta(7, 'mintlms_quiz_started_5', (string) ($now->getTimestamp() - 70));

        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn([
            $this->mcqQuestion(1, 'A'),
            $this->trueFalseQuestion(2, 'false'),
        ]);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $this->quizRepository
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                101,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
                $attempt->timeSpentSeconds,
            ));

        $timer = new \MintLMS\Application\Quiz\QuizTimerService($this->clock);
        $service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
            null,
            null,
            $timer,
        );

        $result = $service->submitAttempt(
            5,
            new SubmitQuizAttemptDto([1 => 'A', 2 => 'false'], 999, true),
            7,
            [
                'timeLimitEnabled' => true,
                'timeLimitMinutes' => '01',
                'questionCompletion' => true,
            ]
        );

        $this->assertNotNull($result->grade);
        $this->assertSame(100.0, $result->scorePercent);
        $this->assertTrue($result->passed);
        $this->assertTrue($result->grade->timeRanOut);
        $this->assertSame(70, $result->timeSpentSeconds);
        $this->assertFalse($timer->attemptLate(7, 5, 101));
        $this->assertTrue($timer->attemptTimedOut(7, 5, 101));
    }

    public function test_has_passed_delegates_to_repository(): void
    {
        $this->quizRepository->method('hasPassed')->with(3, 8)->willReturn(true);

        $this->assertTrue($this->service->hasPassed(3, 8));
    }

    public function test_start_timed_attempt_rejects_when_retakes_exhausted(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $this->quizRepository->method('countAttemptsByQuizAndUser')->with(5, 7)->willReturn(2);

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('No quiz retries remain.');

        // Retake budget is checked before the timer service runs.
        $this->service->startTimedAttempt(5, 7, [
            'restrictRetakes' => true,
            'retriesAllowed'  => 1,
            'timeLimitEnabled' => true,
            'timeLimitValue'  => 10,
            'timeLimitUnit'   => 'minutes',
        ]);
    }

    public function test_missing_prerequisite_quiz_does_not_block_submit(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $settings = $this->createMock(\MintLMS\Domain\Quiz\QuizSettingsRepositoryInterface::class);
        $service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
            null,
            null,
            null,
            null,
            null,
            $settings,
        );

        $this->quizRepository->method('findById')->willReturnCallback(
            static function (int $id) use ($quiz): ?Quiz {
                return 5 === $id ? $quiz : null;
            }
        );
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn([$this->mcqQuestion(1, 'A')]);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $settings->method('readQuizSettings')->with(5)->willReturn(['prerequisiteQuizId' => 8]);
        $this->quizRepository->method('hasPassed')->willReturn(false);
        $this->quizRepository
            ->expects($this->once())
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                99,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
            ));

        $result = $service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 7);

        $this->assertTrue($result->passed);
    }

    public function test_submit_attempt_requires_login(): void
    {
        $this->expectException(ForbiddenException::class);

        $this->service->submitAttempt(1, new SubmitQuizAttemptDto([]), 0);
    }

    public function test_submit_attempt_requires_enrollment_for_non_preview_lesson(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [$this->mcqQuestion(1, 'A')];

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(false);

        $this->expectException(ForbiddenException::class);

        $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 7);
    }

    public function test_submit_attempt_rejects_unpublished_quiz(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->expects($this->never())->method('findQuestionsByQuizId');
        $this->quizRepository->expects($this->never())->method('saveAttempt');
        $this->draftQuizIds = [5];

        $this->expectException(\MintLMS\Application\Exception\NotFoundException::class);
        $this->expectExceptionMessage('Quiz not found.');

        $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 7);
    }

    public function test_true_false_comparison_is_case_insensitive(): void
    {
        $question = $this->trueFalseQuestion(1, 'true');

        $this->assertTrue($this->service->isAnswerCorrect($question, 'true'));
        $this->assertFalse($this->service->isAnswerCorrect($question, 'false'));
    }

    public function test_one_statement_true_and_false_grade(): void
    {
        $trueQuestion = new QuizQuestion(
            1,
            5,
            QuizQuestion::TYPE_TRUE_FALSE,
            'Water boils at 100 C.',
            ['Water boils at 100 C.'],
            '["Water boils at 100 C."]',
            0,
        );
        $falseQuestion = new QuizQuestion(
            2,
            5,
            QuizQuestion::TYPE_TRUE_FALSE,
            'Ice is a gas.',
            ['Ice is a gas.'],
            '[]',
            1,
        );

        $this->assertTrue($this->service->isAnswerCorrect($trueQuestion, '["Water boils at 100 C."]'));
        $this->assertFalse($this->service->isAnswerCorrect($trueQuestion, '[]'));
        $this->assertTrue($this->service->isAnswerCorrect($falseQuestion, '[]'));
        $this->assertFalse($this->service->isAnswerCorrect($falseQuestion, '["Ice is a gas."]'));
        $this->assertFalse($this->service->isAnswerCorrect($falseQuestion, ''));
    }

    public function test_all_true_and_all_false_multi_grade(): void
    {
        $allTrue = new QuizQuestion(
            3,
            5,
            QuizQuestion::TYPE_TRUE_FALSE,
            'Mark each statement.',
            ['Water boils at 100 C.', 'Ice is solid.'],
            '["Ice is solid.","Water boils at 100 C."]',
            0,
        );
        $allFalse = new QuizQuestion(
            4,
            5,
            QuizQuestion::TYPE_TRUE_FALSE,
            'Mark each statement.',
            ['Ice is a gas.', 'Water is dry.'],
            '[]',
            1,
        );

        $this->assertTrue($this->service->isAnswerCorrect($allTrue, '["Water boils at 100 C.","Ice is solid."]'));
        $this->assertFalse($this->service->isAnswerCorrect($allTrue, '["Water boils at 100 C."]'));
        $this->assertTrue($this->service->isAnswerCorrect($allFalse, '[]'));
        $this->assertFalse($this->service->isAnswerCorrect($allFalse, '["Ice is a gas."]'));
    }

    public function test_true_false_marks_each_option(): void
    {
        $question = new QuizQuestion(
            1,
            5,
            QuizQuestion::TYPE_TRUE_FALSE,
            'What is the correct spelling of Trail?',
            ['Trail', 'Trails'],
            '["Trail"]',
            1,
        );

        $this->assertTrue($this->service->isAnswerCorrect($question, '["Trail"]'));
        $this->assertFalse($this->service->isAnswerCorrect($question, '["Trails"]'));
        $this->assertFalse($this->service->isAnswerCorrect($question, '["Trail","Trails"]'));
    }

    public function test_mcq_multi_requires_exact_set_match(): void
    {
        $question = new QuizQuestion(
            3,
            5,
            QuizQuestion::TYPE_MCQ_MULTI,
            'Pick all that apply',
            ['A', 'B', 'C'],
            '["A","C"]',
            0,
        );

        $this->assertTrue($this->service->isAnswerCorrect($question, '["C","A"]'));
        $this->assertFalse($this->service->isAnswerCorrect($question, '["A"]'));
        $this->assertFalse($this->service->isAnswerCorrect($question, 'A'));
    }

    public function test_grade_attempt_includes_essay_points_when_mode_awards_full(): void
    {
        $questions = [
            $this->mcqQuestion(1, 'A'),
            new QuizQuestion(
                2,
                5,
                QuizQuestion::TYPE_ESSAY,
                'Explain',
                [],
                '',
                1,
                1,
                \MintLMS\Domain\Quiz\EssayGradingMode::GRADED_FULL_POINTS
            ),
        ];

        $score = $this->service->gradeAttempt($questions, [
            1 => 'A',
            2 => 'Student essay text',
        ]);

        $this->assertSame(100.0, $score);
    }

    public function test_grade_attempt_essay_only_no_points_stays_pending_fail(): void
    {
        $questions = [
            new QuizQuestion(1, 5, QuizQuestion::TYPE_ESSAY, 'Explain A', [], '', 0, 1, \MintLMS\Domain\Quiz\EssayGradingMode::NOT_GRADED_NO_POINTS),
            new QuizQuestion(2, 5, QuizQuestion::TYPE_ESSAY, 'Explain B', [], '', 1, 1, \MintLMS\Domain\Quiz\EssayGradingMode::NOT_GRADED_NO_POINTS),
        ];

        $grade = $this->service->evaluateAttempt(
            $questions,
            [
                1 => 'Answer A',
                2 => 'Answer B',
            ],
            70,
            false
        );

        $this->assertSame(0.0, $grade->scorePercent);
        $this->assertFalse($grade->passed);
        $this->assertTrue($grade->pendingEssay);
        $this->assertFalse($grade->persisted);
    }

    public function test_grade_attempt_essay_only_auto_graded_full_points_passes(): void
    {
        $questions = [
            new QuizQuestion(1, 5, QuizQuestion::TYPE_ESSAY, 'Explain A', [], '', 0, 1, \MintLMS\Domain\Quiz\EssayGradingMode::GRADED_FULL_POINTS),
        ];

        $grade = $this->service->evaluateAttempt(
            $questions,
            [1 => 'Answer A'],
            70,
            false
        );

        $this->assertSame(100.0, $grade->scorePercent);
        $this->assertTrue($grade->passed);
        $this->assertFalse($grade->pendingEssay);
    }

    public function test_points_weighting_across_questions(): void
    {
        $questions = [
            new QuizQuestion(1, 5, QuizQuestion::TYPE_MCQ, 'Q1', ['A', 'B'], 'A', 0, 1),
            new QuizQuestion(2, 5, QuizQuestion::TYPE_MCQ, 'Q2', ['A', 'B'], 'A', 1, 3),
        ];

        $grade = $this->service->evaluateAttempt(
            $questions,
            [
                1 => 'A',
                2 => 'B',
            ],
            50,
            false
        );

        // 1 of 4 points → 25%.
        $this->assertSame(25.0, $grade->scorePercent);
        $this->assertFalse($grade->passed);
        $this->assertSame(1.0, $grade->pointsEarned);
        $this->assertSame(4.0, $grade->pointsPossible);
    }

    public function test_submit_attempt_rejects_editor_without_enrollment(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [$this->mcqQuestion(1, 'A')];

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn(
            new \MintLMS\Domain\Course\Course(
                1,
                'Course',
                'course',
                '',
                null,
                \MintLMS\Domain\Course\CourseStatus::Published,
                \MintLMS\Domain\Course\EnrollmentType::Free,
                7,
                new \DateTimeImmutable('2026-01-01 00:00:00'),
                new \DateTimeImmutable('2026-01-01 00:00:00'),
            )
        );
        $this->authorization->method('canEditCourse')->willReturn(true);
        $this->quizRepository->expects($this->never())->method('saveAttempt');

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Student preview does not save quiz attempts.');

        $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 7);
    }

    public function test_enrolled_editor_draft_preview_refuses_quiz_writes(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 7));
        $this->authorization->method('canEditCourse')->with(7, 7)->willReturn(true);
        $this->quizRepository->expects($this->never())->method('saveAttempt');
        $this->quizRepository->method('findQuestionById')->with(9)->willReturn(
            new QuizQuestion(9, 5, QuizQuestion::TYPE_ESSAY, 'Write', [], '', 0, 1, 'Not Graded, No Points Awarded', 'Upload')
        );

        try {
            $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 7, [], true);
            $this->fail('Draft preview submit must be refused.');
        } catch (ForbiddenException $exception) {
            $this->assertSame('Draft preview does not save quiz attempts.', $exception->getMessage());
        }

        try {
            $this->service->startTimedAttempt(5, 7, ['timeLimitEnabled' => true], true);
            $this->fail('Draft preview timer start must be refused.');
        } catch (ForbiddenException $exception) {
            $this->assertSame('Draft preview does not save quiz attempts.', $exception->getMessage());
        }

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Draft preview does not save quiz attempts.');
        $this->service->assertCanUploadEssay(5, 9, 7, true);
    }

    public function test_preview_lesson_upload_requires_enrollment(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionById')->with(9)->willReturn(
            new QuizQuestion(9, 5, QuizQuestion::TYPE_ESSAY, 'Upload', [], '', 0, 1, 'Not Graded, No Points Awarded', 'Upload')
        );
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, true));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(8, 99)->willReturn(false);

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Enroll in this course to upload your essay.');
        $this->service->assertCanUploadEssay(5, 9, 8);
    }

    public function test_preview_lesson_upload_keeps_editor_preview_message(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionById')->with(9)->willReturn(
            new QuizQuestion(9, 5, QuizQuestion::TYPE_ESSAY, 'Upload', [], '', 0, 1, 'Not Graded, No Points Awarded', 'Upload')
        );
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, true));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 7));
        $this->authorization->method('canEditCourse')->with(7, 7)->willReturn(true);

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Student preview does not save quiz attempts.');
        $this->service->assertCanUploadEssay(5, 9, 7);
    }

    public function test_unenrolled_user_can_start_quiz_on_preview_lesson(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, true));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(8, 99)->willReturn(false);

        $this->assertNull($this->service->startTimedAttempt(5, 8, []));
    }

    public function test_unenrolled_user_can_submit_quiz_on_preview_lesson(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [$this->mcqQuestion(1, 'A')];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, true));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(8, 99)->willReturn(false);
        $this->quizRepository
            ->expects($this->once())
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                102,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
            ));

        $result = $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 8);

        $this->assertTrue($result->passed);
    }

    public function test_unenrolled_preview_submit_saves_attempt_without_essay_submission(): void
    {
        $essays = $this->createMock(EssaySubmissionRepositoryInterface::class);
        $service = $this->serviceWithEssayRepository($essays);
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [
            $this->mcqQuestion(1, 'A'),
            new QuizQuestion(2, 5, QuizQuestion::TYPE_ESSAY, 'Explain', [], '', 1, 1),
        ];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, true));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(8, 99)->willReturn(false);
        $this->quizRepository
            ->expects($this->once())
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                103,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
            ));
        $essays->expects($this->never())->method('save');

        $result = $service->submitAttempt(
            5,
            new SubmitQuizAttemptDto([1 => 'A', 2 => 'A preview essay']),
            8,
            ['questionCompletion' => true]
        );

        $this->assertSame(103, $result->id);
    }

    public function test_enrolled_submit_creates_essay_submission(): void
    {
        $essays = $this->createMock(EssaySubmissionRepositoryInterface::class);
        $service = $this->serviceWithEssayRepository($essays);
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [
            $this->mcqQuestion(1, 'A'),
            new QuizQuestion(2, 5, QuizQuestion::TYPE_ESSAY, 'Explain', [], '', 1, 1),
        ];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $this->quizRepository
            ->expects($this->once())
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                104,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
            ));
        $essays
            ->expects($this->once())
            ->method('save')
            ->willReturnCallback(static fn (EssaySubmission $submission): EssaySubmission => $submission);

        $result = $service->submitAttempt(
            5,
            new SubmitQuizAttemptDto([1 => 'A', 2 => 'An enrolled essay']),
            7,
            ['questionCompletion' => true]
        );

        $this->assertSame(104, $result->id);
    }

    public function test_unenrolled_preview_scores_only_auto_graded_questions(): void
    {
        $essays = $this->createMock(EssaySubmissionRepositoryInterface::class);
        $service = $this->serviceWithEssayRepository($essays);
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [
            $this->mcqQuestion(1, 'A'),
            new QuizQuestion(2, 5, QuizQuestion::TYPE_ESSAY, 'Explain A', [], '', 1, 1),
            new QuizQuestion(3, 5, QuizQuestion::TYPE_ESSAY, 'Explain B', [], '', 2, 1),
        ];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, true));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(8, 99)->willReturn(false);
        $this->quizRepository
            ->expects($this->once())
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                105,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
                $attempt->timeSpentSeconds,
            ));
        $essays->expects($this->never())->method('save');

        $result = $service->submitAttempt(
            5,
            new SubmitQuizAttemptDto([1 => 'A'], 42),
            8,
            ['questionCompletion' => true]
        );

        $this->assertSame(100.0, $result->scorePercent);
        $this->assertTrue($result->passed);
        $this->assertNotNull($result->grade);
        $this->assertFalse($result->grade->pendingEssay);
        $this->assertSame(1.0, $result->grade->pointsPossible);
        $this->assertSame(1, $result->grade->gradedCount);
        $this->assertSame(1, $result->grade->correctCount);
        $this->assertSame(42, $result->timeSpentSeconds);
    }

    public function test_unenrolled_user_cannot_start_quiz_on_non_preview_lesson(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(false);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(8, 99)->willReturn(false);

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('You must be enrolled to start this quiz.');
        $this->service->startTimedAttempt(5, 8, []);
    }

    public function test_draft_preview_flag_is_ignored_for_non_editors(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $questions = [$this->mcqQuestion(1, 'A')];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn($questions);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(7, 99)->willReturn(false);
        $this->quizRepository
            ->expects($this->once())
            ->method('saveAttempt')
            ->willReturnCallback(static fn (QuizAttempt $attempt): QuizAttempt => new QuizAttempt(
                101,
                $attempt->userId,
                $attempt->quizId,
                $attempt->scorePercent,
                $attempt->passed,
                $attempt->answers,
                $attempt->completedAt,
            ));

        $result = $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 7, [], true);

        $this->assertTrue($result->passed);
    }

    public function test_private_or_archived_quiz_refuses_writes(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Private quiz', 70, 0);
        $this->otherQuizIds = [5];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(true);
        $this->quizRepository->expects($this->never())->method('saveAttempt');

        $this->expectException(\MintLMS\Application\Exception\NotFoundException::class);
        $this->expectExceptionMessage('Quiz not found.');
        $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 8);
    }

    public function test_draft_quiz_and_draft_question_refuse_writes_for_every_user(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Draft quiz', 70, 0);
        $this->draftQuizIds = [5];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->progressRepository->method('isUserEnrolled')->with(8, 1)->willReturn(true);
        $this->quizRepository->expects($this->never())->method('saveAttempt');

        try {
            $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 8);
            $this->fail('Draft quiz submit must be refused.');
        } catch (\MintLMS\Application\Exception\NotFoundException $exception) {
            $this->assertSame('Quiz not found.', $exception->getMessage());
        }

        $this->draftQuizIds = [];
        $this->draftQuestionIds = [1];
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn([$this->mcqQuestion(1, 'A')]);

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Draft questions cannot save attempts.');
        $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 8);
    }

    private function sampleCourse(int $courseId, int $authorId): \MintLMS\Domain\Course\Course
    {
        return new \MintLMS\Domain\Course\Course(
            $courseId,
            'Course',
            'course',
            '',
            null,
            \MintLMS\Domain\Course\CourseStatus::Published,
            \MintLMS\Domain\Course\EnrollmentType::Free,
            $authorId,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
        );
    }

    public function test_save_allows_one_true_false_statement_and_all_false(): void
    {
        $quiz = new Quiz(5, 0, 0, 'Quiz', 70, 0);
        $saved = [];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->authorization->method('canCreateCourse')->willReturn(true);
        $this->authorization->method('ownsPost')->willReturn(true);
        $this->quizRepository->method('nextQuestionSortOrder')->willReturn(0);
        $this->quizRepository->method('saveQuestion')->willReturnCallback(
            function (QuizQuestion $question) use (&$saved): QuizQuestion {
                $saved[] = $question;

                return new QuizQuestion(
                    count($saved),
                    $question->quizId,
                    $question->type,
                    $question->prompt,
                    $question->options,
                    $question->correctAnswer,
                    $question->sortOrder
                );
            }
        );
        $this->quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            function () use (&$saved): array {
                return $saved;
            }
        );

        $this->service->addQuestion(
            5,
            new \MintLMS\Application\Quiz\Dto\CreateQuestionDto(
                QuizQuestion::TYPE_TRUE_FALSE,
                'Ice is a gas.',
                ['Ice is a gas.'],
                '[]'
            ),
            2
        );
        $this->service->addQuestion(
            5,
            new \MintLMS\Application\Quiz\Dto\CreateQuestionDto(
                QuizQuestion::TYPE_TRUE_FALSE,
                'Mark each statement.',
                ['Ice is a gas.', 'Water is dry.'],
                '[]'
            ),
            2
        );

        $this->assertCount(2, $saved);
        $this->assertSame(['Ice is a gas.'], $saved[0]->options);
        $this->assertSame('[]', $saved[0]->correctAnswer);
        $this->assertSame('[]', $saved[1]->correctAnswer);
    }

    public function test_update_keeps_single_statement_true_false_and_all_false_and_mcq(): void
    {
        $quiz = new Quiz(5, 0, 0, 'Quiz', 70, 0);
        $stored = [
            11 => new QuizQuestion(11, 5, QuizQuestion::TYPE_TRUE_FALSE, 'Water boils at 100 C at sea level.', ['Water boils at 100 C at sea level.'], '["Water boils at 100 C at sea level."]', 0),
            12 => new QuizQuestion(12, 5, QuizQuestion::TYPE_TRUE_FALSE, 'Mark each statement.', ['Ice is a gas.', 'Water is dry.'], '[]', 1),
            13 => new QuizQuestion(13, 5, QuizQuestion::TYPE_MCQ, 'Pick one', ['Alpha', 'Beta'], 'Alpha', 2),
            14 => new QuizQuestion(14, 5, QuizQuestion::TYPE_TRUE_FALSE, 'Legacy classic', ['Water boils at 100 C at sea level.'], 'true', 3),
        ];
        $saved = [];

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->authorization->method('canCreateCourse')->willReturn(true);
        $this->authorization->method('ownsPost')->willReturn(true);
        $this->quizRepository->method('findQuestionById')->willReturnCallback(
            function (int $id) use (&$stored): ?QuizQuestion {
                return $stored[$id] ?? null;
            }
        );
        $this->quizRepository->method('saveQuestion')->willReturnCallback(
            function (QuizQuestion $question) use (&$saved, &$stored): QuizQuestion {
                $saved[$question->id] = $question;
                $stored[$question->id] = $question;

                return $question;
            }
        );
        $this->quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            function () use (&$stored): array {
                return array_values($stored);
            }
        );

        $this->service->updateQuestion(
            5,
            11,
            new \MintLMS\Application\Quiz\Dto\UpdateQuestionDto(
                QuizQuestion::TYPE_TRUE_FALSE,
                'Water boils at 100 C at sea level.',
                ['Water boils at 100 C at sea level.'],
                '["Water boils at 100 C at sea level."]'
            ),
            2
        );
        $this->service->updateQuestion(
            5,
            12,
            new \MintLMS\Application\Quiz\Dto\UpdateQuestionDto(
                QuizQuestion::TYPE_TRUE_FALSE,
                'Mark each statement.',
                ['Ice is a gas.', 'Water is dry.'],
                '[]'
            ),
            2
        );
        $this->service->updateQuestion(
            5,
            13,
            new \MintLMS\Application\Quiz\Dto\UpdateQuestionDto(
                QuizQuestion::TYPE_MCQ,
                'Pick one',
                ['Alpha', 'Beta'],
                'Alpha'
            ),
            2
        );
        $this->service->updateQuestion(
            5,
            14,
            new \MintLMS\Application\Quiz\Dto\UpdateQuestionDto(
                null,
                null,
                null,
                null
            ),
            2
        );

        $this->assertSame(['Water boils at 100 C at sea level.'], $saved[11]->options);
        $this->assertSame('["Water boils at 100 C at sea level."]', $saved[11]->correctAnswer);
        $this->assertSame(['Ice is a gas.', 'Water is dry.'], $saved[12]->options);
        $this->assertSame('[]', $saved[12]->correctAnswer);
        $this->assertSame(['Alpha', 'Beta'], $saved[13]->options);
        $this->assertSame('Alpha', $saved[13]->correctAnswer);
        $this->assertSame(['Water boils at 100 C at sea level.'], $saved[14]->options);
        $this->assertSame('true', $saved[14]->correctAnswer);
    }

    public function test_option_text_with_angle_brackets_saves_and_grades(): void
    {
        $quiz = new Quiz(5, 0, 0, 'Quiz', 70, 0);
        $saved = [];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->authorization->method('canCreateCourse')->willReturn(true);
        $this->authorization->method('ownsPost')->willReturn(true);
        $this->quizRepository->method('nextQuestionSortOrder')->willReturn(0);
        $this->quizRepository->method('saveQuestion')->willReturnCallback(
            function (QuizQuestion $question) use (&$saved): QuizQuestion {
                $saved[] = $question;

                return new QuizQuestion(
                    count($saved),
                    $question->quizId,
                    $question->type,
                    $question->prompt,
                    $question->options,
                    $question->correctAnswer,
                    $question->sortOrder
                );
            }
        );
        $this->quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            function () use (&$saved): array {
                return $saved;
            }
        );

        $cases = [
            ['<div>', '<p>'],
            ['a < b', 'a > b'],
            ['< BLOOD >', 'A'],
        ];

        foreach ($cases as $index => $options) {
            $this->service->addQuestion(
                5,
                new \MintLMS\Application\Quiz\Dto\CreateQuestionDto(
                    QuizQuestion::TYPE_MCQ,
                    'Pick the marked answer.',
                    $options,
                    $options[0]
                ),
                2
            );

            $this->assertSame($options, $saved[$index]->options);
            $this->assertSame($options[0], $saved[$index]->correctAnswer);
            $this->assertTrue($this->service->isAnswerCorrect($saved[$index], $options[0]));
            $this->assertFalse($this->service->isAnswerCorrect($saved[$index], $options[1]));
        }

        $this->service->addQuestion(
            5,
            new \MintLMS\Application\Quiz\Dto\CreateQuestionDto(
                QuizQuestion::TYPE_TRUE_FALSE,
                'Mark the statement.',
                ['< BLOOD >'],
                '["< BLOOD >"]'
            ),
            2
        );

        $statement = $saved[3];
        $this->assertSame(['< BLOOD >'], $statement->options);
        $this->assertSame('["< BLOOD >"]', $statement->correctAnswer);
        $this->assertTrue($this->service->isAnswerCorrect($statement, '["< BLOOD >"]'));
        $this->assertFalse($this->service->isAnswerCorrect($statement, '[]'));
    }

    public function test_add_question_stores_usable_option_images(): void
    {
        $quiz = new Quiz(5, 0, 0, 'Quiz', 70, 0);
        $saved = [];
        $images = $this->createMock(ImageAttachmentAccessInterface::class);
        $images->expects($this->once())
            ->method('usableImageIds')
            ->with([44], 2)
            ->willReturn([44 => true]);

        $service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
            null,
            null,
            null,
            $images,
        );

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->authorization->method('canCreateCourse')->willReturn(true);
        $this->authorization->method('ownsPost')->willReturn(true);
        $this->quizRepository->method('nextQuestionSortOrder')->willReturn(0);
        $this->quizRepository->method('saveQuestion')->willReturnCallback(
            function (QuizQuestion $question) use (&$saved): QuizQuestion {
                $saved[] = $question;

                return new QuizQuestion(
                    count($saved),
                    $question->quizId,
                    $question->type,
                    $question->prompt,
                    $question->options,
                    $question->correctAnswer,
                    $question->sortOrder,
                    $question->points,
                    $question->gradingMode,
                    $question->submitMethod,
                    $question->optionMedia,
                );
            }
        );
        $this->quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            function () use (&$saved): array {
                return $saved;
            }
        );

        $service->addQuestion(
            5,
            new CreateQuestionDto(
                QuizQuestion::TYPE_MCQ,
                'Pick a city',
                ['Paris', 'Lyon'],
                'Paris',
                [44, null],
            ),
            2
        );

        $this->assertCount(1, $saved);
        $this->assertSame([44, null], $saved[0]->optionMedia);
        $this->assertSame(['Paris', 'Lyon'], $saved[0]->options);
        $this->assertSame('Paris', $saved[0]->correctAnswer);
    }

    public function test_add_question_rejects_unusable_option_image_and_names_the_option(): void
    {
        $quiz = new Quiz(5, 0, 0, 'Quiz', 70, 0);
        $images = $this->createMock(ImageAttachmentAccessInterface::class);
        $images->method('usableImageIds')->willReturn([]);

        $service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
            null,
            null,
            null,
            $images,
        );

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->authorization->method('canCreateCourse')->willReturn(true);
        $this->authorization->method('ownsPost')->willReturn(true);
        $this->quizRepository->expects($this->never())->method('saveQuestion');

        try {
            $service->addQuestion(
                5,
                new CreateQuestionDto(
                    QuizQuestion::TYPE_MCQ,
                    'Pick a city',
                    ['Paris', 'Lyon'],
                    'Paris',
                    [99, null],
                ),
                2
            );
            $this->fail('Unusable option image must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame('Option 1 (Paris) cannot use that image.', $exception->errors()['option_media']);
        }
    }

    public function test_image_only_mcq_and_multi_grade_with_generated_labels(): void
    {
        $saved = [];
        $service = $this->imageQuestionService($saved, [
            11 => ['alt' => 'Red apple', 'title' => 'apple'],
            12 => ['alt' => '', 'title' => 'Green pear'],
            13 => ['alt' => '', 'title' => ''],
        ]);

        $service->addQuestion(
            5,
            new CreateQuestionDto(
                QuizQuestion::TYPE_MCQ,
                'Pick the fruit',
                ['', ''],
                'Red apple',
                [11, 12],
            ),
            2
        );
        $service->addQuestion(
            5,
            new CreateQuestionDto(
                QuizQuestion::TYPE_MCQ_MULTI,
                'Pick the fruit',
                ['', '', ''],
                '["Red apple","Green pear"]',
                [11, 12, 13],
            ),
            2
        );

        $this->assertSame(['Red apple', 'Green pear'], $saved[0]->options);
        $this->assertSame('Red apple', $saved[0]->correctAnswer);
        $this->assertTrue($service->isAnswerCorrect($saved[0], 'Red apple'));
        $this->assertFalse($service->isAnswerCorrect($saved[0], 'Green pear'));

        $this->assertSame(['Red apple', 'Green pear', 'Image 3'], $saved[1]->options);
        $this->assertTrue($service->isAnswerCorrect($saved[1], '["Green pear","Red apple"]'));
        $this->assertFalse($service->isAnswerCorrect($saved[1], '["Red apple"]'));
    }

    public function test_two_image_only_options_get_unique_labels(): void
    {
        $saved = [];
        $service = $this->imageQuestionService($saved, [
            21 => ['alt' => 'Same photo', 'title' => 'one'],
            22 => ['alt' => 'Same photo', 'title' => 'two'],
        ]);

        $service->addQuestion(
            5,
            new CreateQuestionDto(
                QuizQuestion::TYPE_MCQ,
                'Pick one',
                ['', ''],
                'Same photo',
                [21, 22],
            ),
            2
        );

        $this->assertSame(['Same photo', 'Same photo 2'], $saved[0]->options);
        $this->assertCount(2, array_unique($saved[0]->options));
    }

    public function test_removing_image_from_image_only_option_is_invalid_until_text_is_added(): void
    {
        $saved = [];
        $service = $this->imageQuestionService($saved, [
            31 => ['alt' => 'Red apple', 'title' => 'apple'],
            32 => ['alt' => 'Green pear', 'title' => 'pear'],
        ]);

        $service->addQuestion(
            5,
            new CreateQuestionDto(
                QuizQuestion::TYPE_MCQ,
                'Pick the fruit',
                ['', ''],
                'Red apple',
                [31, 32],
            ),
            2
        );

        $this->quizRepository->method('findQuestionById')->willReturnCallback(
            function () use (&$saved): ?QuizQuestion {
                return $saved[0] ?? null;
            }
        );

        try {
            $service->updateQuestion(
                5,
                1,
                new \MintLMS\Application\Quiz\Dto\UpdateQuestionDto(
                    null,
                    null,
                    ['', 'Green pear'],
                    'Red apple',
                    [null, 32],
                ),
                2
            );
            $this->fail('An image-only option must stay invalid after its image is removed.');
        } catch (ValidationException $exception) {
            $this->assertSame('Option 1 needs answer text or an image.', $exception->errors()['options']);
        }

        $service->updateQuestion(
            5,
            1,
            new \MintLMS\Application\Quiz\Dto\UpdateQuestionDto(
                null,
                null,
                ['Apple', 'Green pear'],
                'Apple',
                [null, 32],
            ),
            2
        );

        $this->assertSame(['Apple', 'Green pear'], $saved[1]->options);
    }

    /**
     * @param list<QuizQuestion> $saved
     * @param array<int, array{alt: string, title: string}> $labels
     */
    private function imageQuestionService(array &$saved, array $labels): QuizService
    {
        $quiz = new Quiz(5, 0, 0, 'Quiz', 70, 0);
        $images = $this->createMock(ImageAttachmentAccessInterface::class);
        $images->method('usableImageIds')->willReturnCallback(
            static function (array $ids) use ($labels): array {
                $usable = [];
                foreach ($ids as $id) {
                    if (isset($labels[$id])) {
                        $usable[$id] = true;
                    }
                }
                return $usable;
            }
        );
        $images->method('imageLabels')->willReturn($labels);

        $service = new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
            null,
            null,
            null,
            $images,
        );

        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->authorization->method('canCreateCourse')->willReturn(true);
        $this->authorization->method('ownsPost')->willReturn(true);
        $this->quizRepository->method('nextQuestionSortOrder')->willReturn(0);
        $this->quizRepository->method('saveQuestion')->willReturnCallback(
            function (QuizQuestion $question) use (&$saved): QuizQuestion {
                $id = $question->id > 0 ? $question->id : count($saved) + 1;
                $stored = new QuizQuestion(
                    $id,
                    $question->quizId,
                    $question->type,
                    $question->prompt,
                    $question->options,
                    $question->correctAnswer,
                    $question->sortOrder,
                    $question->points,
                    $question->gradingMode,
                    $question->submitMethod,
                    $question->optionMedia,
                );
                if ($question->id > 0) {
                    $saved[1] = $stored;
                } else {
                    $saved[] = $stored;
                }

                return $stored;
            }
        );
        $this->quizRepository->method('findQuestionsByQuizId')->willReturnCallback(
            function () use (&$saved): array {
                return array_values($saved);
            }
        );

        return $service;
    }

    private function mcqQuestion(int $id, string $correct): QuizQuestion
    {
        return new QuizQuestion(
            $id,
            5,
            QuizQuestion::TYPE_MCQ,
            'Pick one',
            ['A', 'B', 'C'],
            $correct,
            0,
        );
    }

    private function trueFalseQuestion(int $id, string $correct): QuizQuestion
    {
        return new QuizQuestion(
            $id,
            5,
            QuizQuestion::TYPE_TRUE_FALSE,
            'True or false?',
            ['True', 'False'],
            $correct,
            1,
        );
    }

    public function test_draft_preview_on_draft_quiz_returns_preview_only_and_saves_nothing(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Draft quiz', 70, 0);
        $this->draftQuizIds = [5];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 7));
        $this->authorization->method('canEditCourse')->with(7, 7)->willReturn(true);
        $this->quizRepository->expects($this->never())->method('saveAttempt');

        try {
            $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 7, [], true);
            $this->fail('Draft preview submit must be refused.');
        } catch (ForbiddenException $exception) {
            $this->assertSame('Draft preview does not save quiz attempts.', $exception->getMessage());
        }

        try {
            $this->service->startTimedAttempt(5, 7, ['timeLimitEnabled' => true], true);
            $this->fail('Draft preview timer start must be refused.');
        } catch (ForbiddenException $exception) {
            $this->assertSame('Draft preview does not save quiz attempts.', $exception->getMessage());
        }
    }

    public function test_learner_on_draft_quiz_still_gets_not_found(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Draft quiz', 70, 0);
        $this->draftQuizIds = [5];
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->courseRepository->method('findById')->with(1)->willReturn($this->sampleCourse(1, 99));
        $this->authorization->method('canEditCourse')->with(8, 99)->willReturn(false);
        $this->quizRepository->expects($this->never())->method('saveAttempt');

        $this->expectException(\MintLMS\Application\Exception\NotFoundException::class);
        $this->expectExceptionMessage('Quiz not found.');
        $this->service->submitAttempt(5, new SubmitQuizAttemptDto([1 => 'A']), 8, [], true);
    }

    public function test_latest_attempt_grade_restores_failed_pending_and_passed(): void
    {
        $quiz = new Quiz(5, 10, 1, 'Quiz', 80, 0);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);

        $failed = new QuizAttempt(11, 7, 5, 0.0, false, [1 => 'B'], new \DateTimeImmutable('2026-01-02 00:00:00'), 12);
        $this->quizRepository->method('findLatestAttempt')->with(7, 5)->willReturn($failed);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn([$this->mcqQuestion(1, 'A')]);
        $failedGrade = $this->service->getLatestAttemptGrade(7, 5);
        $this->assertNotNull($failedGrade);
        $this->assertFalse($failedGrade->passed);
        $this->assertFalse($failedGrade->pendingEssay);
        $this->assertSame(12, $failedGrade->timeSpentSeconds);

        $pendingQuizRepo = $this->createMock(QuizRepositoryInterface::class);
        $pendingService = new QuizService(
            $pendingQuizRepo,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
        );
        $pendingAttempt = new QuizAttempt(12, 7, 5, 0.0, false, [1 => 'A', 2 => 'Essay'], new \DateTimeImmutable('2026-01-03 00:00:00'), 20);
        $pendingQuizRepo->method('findLatestAttempt')->with(7, 5)->willReturn($pendingAttempt);
        $pendingQuizRepo->method('findById')->with(5)->willReturn($quiz);
        $pendingQuizRepo->method('findQuestionsByQuizId')->with(5, true)->willReturn([
            $this->mcqQuestion(1, 'A'),
            new QuizQuestion(2, 5, QuizQuestion::TYPE_ESSAY, 'Explain', [], '', 1, 1),
        ]);
        $pendingQuizRepo->method('quizPublicationState')->willReturn('published');
        $pendingQuizRepo->method('questionPublicationState')->willReturn('published');
        $pendingGrade = $pendingService->getLatestAttemptGrade(7, 5);
        $this->assertNotNull($pendingGrade);
        $this->assertTrue($pendingGrade->pendingEssay);
        $this->assertFalse($pendingGrade->passed);

        $passedRepo = $this->createMock(QuizRepositoryInterface::class);
        $passedService = new QuizService(
            $passedRepo,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
        );
        $passedAttempt = new QuizAttempt(13, 7, 5, 100.0, true, [1 => 'A'], new \DateTimeImmutable('2026-01-04 00:00:00'), 9);
        $passedRepo->method('findLatestAttempt')->with(7, 5)->willReturn($passedAttempt);
        $passedRepo->method('findById')->with(5)->willReturn($quiz);
        $passedRepo->method('findQuestionsByQuizId')->with(5, true)->willReturn([$this->mcqQuestion(1, 'A')]);
        $passedGrade = $passedService->getLatestAttemptGrade(7, 5);
        $this->assertNotNull($passedGrade);
        $this->assertTrue($passedGrade->passed);
        $this->assertSame(100.0, $passedGrade->scorePercent);
    }

    public function test_enrolled_reload_of_preview_essay_attempt_asks_for_a_retake(): void
    {
        $essays = $this->createMock(EssaySubmissionRepositoryInterface::class);
        $essays->method('findByAttemptId')->with(24)->willReturn([]);
        $service = $this->serviceWithEssayRepository($essays);
        $quiz = new Quiz(5, 10, 1, 'Quiz', 70, 0);
        $attempt = new QuizAttempt(24, 7, 5, 100.0, true, [1 => 'A', 2 => 'Preview essay'], new \DateTimeImmutable('2026-01-05 00:00:00'), 18);
        $this->quizRepository->method('findLatestAttempt')->with(7, 5)->willReturn($attempt);
        $this->quizRepository->method('findById')->with(5)->willReturn($quiz);
        $this->quizRepository->method('findQuestionsByQuizId')->with(5, true)->willReturn([
            $this->mcqQuestion(1, 'A'),
            new QuizQuestion(2, 5, QuizQuestion::TYPE_ESSAY, 'Explain', [], '', 1, 1),
        ]);
        $this->progressRepository->method('isUserEnrolled')->with(7, 1)->willReturn(true);

        $grade = $service->getLatestAttemptGrade(7, 5);

        $this->assertNotNull($grade);
        $this->assertFalse($grade->pendingEssay);
        $this->assertTrue($grade->essaysNeedRetake);
        $this->assertTrue($grade->passed);
        $this->assertSame(100.0, $grade->scorePercent);
    }

    public function test_essay_points_out_of_range_are_rejected(): void
    {
        $essays = $this->createMock(EssaySubmissionRepositoryInterface::class);
        $service = $this->serviceWithEssayRepository($essays);
        $submission = new EssaySubmission(
            4,
            11,
            2,
            7,
            5,
            EssaySubmission::STATUS_PENDING,
            5,
            0.0,
            'Answer',
            null,
            null,
            null,
            new \DateTimeImmutable('2026-01-02 00:00:00'),
        );
        $essays->method('findById')->with(4)->willReturn($submission);
        $this->quizRepository->method('findById')->with(5)->willReturn(new Quiz(5, 10, 1, 'Quiz', 70, 0));
        $this->lessonRepository->method('findById')->with(10)->willReturn($this->sampleLesson(10, false));
        $this->courseRepository->method('findById')->willReturn($this->sampleCourse(10, 7));
        $this->authorization->method('canEditCourse')->with(9, 7)->willReturn(true);
        $essays->expects($this->never())->method('updateGrade');

        try {
            $service->gradeEssaySubmission(4, 6.0, 9);
            $this->fail('Points above the question maximum must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame('Enter a score from 0 to 5.', $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Enter a score from 0 to 5.');
        $service->gradeEssaySubmission(4, -1.0, 9);
    }

    private function serviceWithEssayRepository(EssaySubmissionRepositoryInterface $essays): QuizService
    {
        return new QuizService(
            $this->quizRepository,
            $this->lessonRepository,
            $this->courseRepository,
            $this->authorization,
            $this->clock,
            $this->progressRepository,
            $this->userLookup,
            null,
            $essays,
        );
    }

    private function sampleLesson(int $id, bool $isPreview): Lesson
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');

        return new Lesson(
            $id,
            1,
            10,
            'Lesson',
            'lesson-' . $id,
            'Content',
            null,
            null,
            $isPreview,
            null,
            0,
            $now,
            $now,
        );
    }
}
