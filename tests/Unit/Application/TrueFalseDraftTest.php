<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Ai\TrueFalseDraft;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Quiz\QuestionAnswerCodec;
use PHPUnit\Framework\TestCase;

final class TrueFalseDraftTest extends TestCase
{
    public function test_single_statement_true_uses_the_prompt(): void
    {
        $shaped = TrueFalseDraft::shape(
            array( 'correct_answer' => 'True' ),
            'Water boils at 100 C at sea level.'
        );

        $this->assertSame( array( 'Water boils at 100 C at sea level.' ), $shaped['options'] );
        $this->assertSame( array( 'Water boils at 100 C at sea level.' ), $shaped['correct'] );
        $this->assertNotContains( 'True', $shaped['options'] );
        $this->assertNotContains( 'False', $shaped['options'] );
    }

    public function test_no_statements_is_true_sets_the_prompt_statement(): void
    {
        $shaped = TrueFalseDraft::shape(
            array( 'is_true' => true ),
            'Water boils at 100 C at sea level.'
        );

        $this->assertSame( array( 'Water boils at 100 C at sea level.' ), $shaped['options'] );
        $this->assertSame( array( 'Water boils at 100 C at sea level.' ), $shaped['correct'] );
    }

    public function test_single_statement_false_uses_the_prompt(): void
    {
        $shaped = TrueFalseDraft::shape(
            array( 'correct_answer' => 'False' ),
            'Water boils at 100 C at sea level.'
        );

        $this->assertSame( array( 'Water boils at 100 C at sea level.' ), $shaped['options'] );
        $this->assertSame( array(), $shaped['correct'] );
        $this->assertSame( '[]', QuestionAnswerCodec::encodeMulti( $shaped['correct'] ) );
    }

    public function test_multiple_statements_keep_text_and_truth(): void
    {
        $shaped = TrueFalseDraft::shape(
            array(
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
            'Mark each statement.'
        );

        $this->assertSame( array( 'Water boils at 100 C.', 'Ice is a gas.' ), $shaped['options'] );
        $this->assertSame( array( 'Water boils at 100 C.' ), $shaped['correct'] );
    }

    public function test_reserved_true_false_statement_names_error(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("questions[0].statements[0].text cannot be 'True' or 'False'; write the statement itself.");

        TrueFalseDraft::shape(
            array(
                'statements' => array(
                    array(
                        'text'    => 'True',
                        'is_true' => true,
                    ),
                    array(
                        'text'    => 'The sky is blue.',
                        'is_true' => true,
                    ),
                ),
            ),
            'Mark each statement.'
        );
    }

    public function test_stored_answers_round_trip_to_statements(): void
    {
        $statements = TrueFalseDraft::statementsFromStored(
            array( 'Water boils at 100 C.', 'Ice is a gas.' ),
            '["Water boils at 100 C."]'
        );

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
            $statements
        );
    }
}
