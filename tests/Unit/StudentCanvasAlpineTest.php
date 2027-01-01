<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class StudentCanvasAlpineTest extends TestCase
{
	public function test_student_canvas_keeps_alpine_bindings_in_student_templates(): void {
		$script  = __DIR__ . '/student-canvas-alpine.php';
		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script );
		exec( $command, $output, $status );

		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertStringContainsString( 'student canvas alpine bindings kept', implode( "\n", $output ) );
	}
}
