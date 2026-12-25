<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BuilderQuestionLoadTest extends TestCase
{
    public function test_opening_saved_questions_keeps_options_and_correct_answers(): void
    {
        $script = __DIR__ . '/builder-question-load.mjs';
        $command = 'node ' . escapeshellarg($script);
        exec($command, $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertStringContainsString('builder question load checks passed', implode("\n", $output));
    }
}
