<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiQuestionNormalizer;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Contract\ProgressLifecycleInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Course\CourseService;
use MintLMS\Application\Exception\ValidationException;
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

final class AiQuestionNormalizerTest extends TestCase
{
    public function test_mcq_case_insensitive_match_stores_exact_option_text(): void
    {
        $normalized = AiQuestionNormalizer::normalize(
            array(
                'type'           => 'mcq',
                'prompt'         => 'Capital of France?',
                'options'        => array( 'Paris', 'Lyon' ),
                'correct_answer' => ' paris ',
            ),
            0
        );

        $this->assertSame( 'Paris', $normalized['correct_answer'] );
        $this->assertSame( array( 'Paris', 'Lyon' ), $normalized['options'] );
    }

    public function test_mcq_no_match_errors(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('questions[1].correct_answer does not match any option');

        AiQuestionNormalizer::normalize(
            array(
                'type'           => 'mcq',
                'prompt'         => 'Capital of France?',
                'options'        => array( 'Paris', 'Lyon' ),
                'correct_answer' => 'Berlin',
            ),
            1
        );
    }

    public function test_mcq_multi_keeps_correct_answers_as_a_list(): void
    {
        $normalized = AiQuestionNormalizer::normalize(
            array(
                'type'           => 'mcq_multi',
                'prompt'         => 'Pick the primes.',
                'options'        => array( 'Two', 'Three', 'Four' ),
                'correct_answer' => array( 'two', 'THREE' ),
            ),
            0
        );

        $this->assertSame( 'mcq_multi', $normalized['type'] );
        $this->assertSame( '["Three","Two"]', $normalized['correct_answer'] );
    }

    public function test_essay_has_no_options_or_correct_answer(): void
    {
        $normalized = AiQuestionNormalizer::normalize(
            array(
                'type'           => 'essay',
                'prompt'         => 'Explain photosynthesis.',
                'options'        => array( 'Ignore me' ),
                'correct_answer' => 'should be cleared',
            ),
            0
        );

        $this->assertSame( 'essay', $normalized['type'] );
        $this->assertSame( array(), $normalized['options'] );
        $this->assertSame( '', $normalized['correct_answer'] );
    }

    public function test_unknown_type_errors(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('questions[0].type must be one of: mcq, mcq_multi, true_false, essay');

        AiQuestionNormalizer::normalize(
            array(
                'type'   => 'matching',
                'prompt' => 'Match these.',
            ),
            0
        );
    }

    public function test_fewer_than_two_options_errors(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('questions[0].options must have at least 2 options');

        AiQuestionNormalizer::normalize(
            array(
                'type'           => 'mcq',
                'prompt'         => 'Only one choice.',
                'options'        => array( 'Paris' ),
                'correct_answer' => 'Paris',
            ),
            0
        );
    }

    public function test_both_create_paths_use_the_same_normalizer(): void
    {
        $input = array(
            'type'           => 'mcq',
            'prompt'         => 'Capital of France?',
            'options'        => array( 'Paris', 'Lyon' ),
            'correct_answer' => 'PARIS',
        );

        $direct = AiQuestionNormalizer::normalize( $input, 0 );

        $structure = ( new AiStructureDraftNormalizer() )->normalize(
            array(
                'root' => 'quiz',
                'quiz' => array(
                    'title'     => 'Geo',
                    'questions' => array( $input ),
                ),
            )
        );

        $this->assertSame( $direct, $structure['quiz']['questions'][0] );

        $captured = null;
        $this->draftService( $this->quizServiceCapturing( $captured ) )->createQuestionDraft(
            5,
            'mcq',
            'Capital of France?',
            array( 'Paris', 'Lyon' ),
            'PARIS',
            2
        );

        $this->assertInstanceOf( QuizQuestion::class, $captured );
        $this->assertSame( $direct['options'], $captured->options );
        $this->assertSame( $direct['correct_answer'], $captured->correctAnswer );
    }

    public function test_create_question_draft_errors_use_top_level_fields(): void
    {
        try {
            AiQuestionNormalizer::normalize(
                array(
                    'type'           => 'mcq',
                    'prompt'         => 'Capital?',
                    'options'        => array( 'Paris', 'Lyon' ),
                    'correct_answer' => 'Madrid',
                ),
                0,
                true
            );
            $this->fail( 'Mismatched answer must fail.' );
        } catch ( ValidationException $exception ) {
            $this->assertSame( 'correct_answer does not match any option', $exception->getMessage() );
            $this->assertStringNotContainsString( 'questions[0]', $exception->getMessage() );
        }

        try {
            AiQuestionNormalizer::normalize(
                array(
                    'type'       => 'true_false',
                    'prompt'     => 'Mark each statement.',
                    'statements' => array(
                        array(
                            'text'    => 'Water boils.',
                            'is_true' => true,
                        ),
                        array(
                            'text'    => '',
                            'is_true' => false,
                        ),
                    ),
                ),
                0,
                true
            );
            $this->fail( 'Empty statement must fail.' );
        } catch ( ValidationException $exception ) {
            $this->assertSame( 'statements[1].text is required', $exception->getMessage() );
        }
    }

    public function test_create_quiz_draft_errors_keep_questions_prefix(): void
    {
        try {
            AiQuestionNormalizer::normalize(
                array(
                    'type'           => 'mcq',
                    'prompt'         => 'Capital?',
                    'options'        => array( 'Paris', 'Lyon' ),
                    'correct_answer' => 'Madrid',
                ),
                0
            );
            $this->fail( 'Mismatched answer must fail.' );
        } catch ( ValidationException $exception ) {
            $this->assertSame( 'questions[0].correct_answer does not match any option', $exception->getMessage() );
        }
    }

    private function draftService( QuizService $quizzes ): AiDraftContentService
    {
        $clock = $this->createMock( Clock::class );
        $clock->method( 'now' )->willReturn( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $courseRepository  = $this->createMock( CourseRepositoryInterface::class );
        $sectionRepository = $this->createMock( SectionRepositoryInterface::class );
        $lessonRepository  = $this->createMock( LessonRepositoryInterface::class );
        $authorization     = $this->createMock( AuthorizationInterface::class );

        return new AiDraftContentService(
            new CourseService( $courseRepository, $authorization, $clock ),
            new SectionService( $sectionRepository, $lessonRepository, $courseRepository, $authorization, $clock ),
            new LessonService(
                $lessonRepository,
                $sectionRepository,
                $courseRepository,
                $authorization,
                $clock,
                $this->createMock( ProgressLifecycleInterface::class )
            ),
            $quizzes
        );
    }

    private function quizServiceCapturing( ?QuizQuestion &$captured ): QuizService
    {
        $clock = $this->createMock( Clock::class );
        $now   = new \DateTimeImmutable( '2026-01-15 10:00:00' );
        $clock->method( 'now' )->willReturn( $now );

        $quizRepository   = $this->createMock( QuizRepositoryInterface::class );
        $courseRepository = $this->createMock( CourseRepositoryInterface::class );
        $authorization    = $this->createMock( AuthorizationInterface::class );
        $quizRepository->method( 'findById' )->with( 5 )->willReturn( new Quiz( 5, 0, 1, 'Quiz', 80, 0 ) );
        $courseRepository->method( 'findById' )->with( 1 )->willReturn(
            new Course( 1, 'Course', 'course', 'Desc', null, CourseStatus::Published, EnrollmentType::Free, 2, $now, $now )
        );
        $authorization->method( 'canEditCourse' )->willReturn( true );
        $quizRepository->method( 'saveQuestion' )->willReturnCallback(
            function ( QuizQuestion $question ) use ( &$captured ): QuizQuestion {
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
        $quizRepository->method( 'findQuestionsByQuizId' )->willReturnCallback(
            function () use ( &$captured ): array {
                return $captured instanceof QuizQuestion ? array( $captured ) : array();
            }
        );

        return new QuizService(
            $quizRepository,
            $this->createMock( LessonRepositoryInterface::class ),
            $courseRepository,
            $authorization,
            $clock,
            $this->createMock( ProgressRepositoryInterface::class ),
            $this->createMock( UserLookupInterface::class )
        );
    }
}
