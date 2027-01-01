<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class StudentQuizTimerTest extends TestCase
{
	public function test_timer_starts_on_click_and_restart_resets(): void {
		$script  = __DIR__ . '/student-quiz-timer.mjs';
		$command = 'node ' . escapeshellarg( $script );
		exec( $command, $output, $status );

		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertStringContainsString( 'student quiz timer checks passed', implode( "\n", $output ) );
	}
}
