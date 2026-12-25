<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Quiz\QuestionAnswerCodec;
use MintLMS\Domain\Quiz\QuizQuestion;
use PHPUnit\Framework\TestCase;

final class QuestionAnswerCodecTest extends TestCase
{
    public function test_empty_list_round_trips_as_all_false_key(): void
    {
        $this->assertSame( '[]', QuestionAnswerCodec::encodeMulti( array() ) );
        $this->assertSame( array(), QuestionAnswerCodec::decodeMulti( '[]' ) );
        $this->assertSame(
            '[]',
            QuestionAnswerCodec::normalizeForType(
                QuizQuestion::TYPE_TRUE_FALSE,
                array(),
                array( 'Ice is a gas.' )
            )
        );
        $this->assertNotSame( '', QuestionAnswerCodec::encodeMulti( array() ) );
    }

    public function test_true_false_keeps_legacy_true_false_and_statement_keys(): void
    {
        $statement = array( 'Water boils at 100 C at sea level.' );

        $this->assertSame(
            'true',
            QuestionAnswerCodec::normalizeForType( QuizQuestion::TYPE_TRUE_FALSE, 'true', $statement )
        );
        $this->assertSame(
            'false',
            QuestionAnswerCodec::normalizeForType( QuizQuestion::TYPE_TRUE_FALSE, 'FALSE', $statement )
        );
        $this->assertSame(
            '["Water boils at 100 C at sea level."]',
            QuestionAnswerCodec::normalizeForType(
                QuizQuestion::TYPE_TRUE_FALSE,
                '["Water boils at 100 C at sea level."]',
                $statement
            )
        );
        $this->assertSame(
            '[]',
            QuestionAnswerCodec::normalizeForType(
                QuizQuestion::TYPE_TRUE_FALSE,
                '[]',
                array( 'Ice is a gas.', 'Water is dry.' )
            )
        );
    }
}
