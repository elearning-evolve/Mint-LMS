<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class StudentPrepareQuestionsTest extends TestCase
{
	public function test_randomized_answers_keep_each_option_image_and_image_only_flag(): void {
		$script  = __DIR__ . '/student-prepare-questions.mjs';
		$command = 'node ' . escapeshellarg( $script );
		exec( $command, $output, $status );

		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertStringContainsString( 'student prepare questions checks passed', implode( "\n", $output ) );
	}
}
