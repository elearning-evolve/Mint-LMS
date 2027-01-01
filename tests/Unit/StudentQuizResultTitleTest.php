<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class StudentQuizResultTitleTest extends TestCase
{
	public function test_mixed_quiz_pending_heading_and_completed_lesson_pass_copy(): void {
		$script  = __DIR__ . '/student-quiz-result-title.mjs';
		$command = 'node ' . escapeshellarg( $script );
		exec( $command, $output, $status );

		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertStringContainsString( 'student quiz result title checks passed', implode( "\n", $output ) );
	}
}
