<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Application\Exception\ValidationException;
use MintLMS\Infrastructure\I18n\AiEditMessages;
use PHPUnit\Framework\TestCase;

final class AiEditMessagesTest extends TestCase
{
    public function test_field_errors_are_returned_instead_of_the_fallback(): void
    {
        $one = new ValidationException(
            'Validation failed.',
            array('section_id' => 'Lesson group does not belong to this course.')
        );
        $this->assertSame(
            'section_id: Lesson group does not belong to this course.',
            AiEditMessages::validation($one)
        );

        $many = new ValidationException(
            'Validation failed.',
            array(
                'correct_answer' => 'Correct answer must match one of the options.',
                'title' => 'Title is required.',
            )
        );
        $this->assertSame(
            'correct_answer: Correct answer must match one of the options.; title: Title is required.',
            AiEditMessages::validation($many)
        );
    }

    public function test_validation_failed_stays_when_there_are_no_field_errors(): void
    {
        $exception = new ValidationException('Validation failed.');
        $this->assertSame('Validation failed.', AiEditMessages::validation($exception));
    }
}
