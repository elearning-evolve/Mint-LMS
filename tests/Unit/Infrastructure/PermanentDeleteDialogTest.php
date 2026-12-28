<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Infrastructure\Admin\AdminI18n;
use PHPUnit\Framework\TestCase;

final class PermanentDeleteDialogTest extends TestCase
{
	public function test_permanent_course_delete_dialog_names_what_is_removed(): void
	{
		$body = AdminI18n::strings()['deleteCourseBody'];

		$this->assertStringContainsString( 'lessons', $body );
		$this->assertStringContainsString( 'quizzes', $body );
		$this->assertStringContainsString( 'questions', $body );
		$this->assertStringContainsString( 'student enrollments and progress', $body );
		$this->assertStringContainsString( 'This cannot be undone.', $body );
	}
}
