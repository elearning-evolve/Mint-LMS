<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BuilderSettingsDeepLinkTest extends TestCase
{
	public function test_settings_query_opens_quiz_or_lesson_settings(): void {
		$script  = __DIR__ . '/builder-settings-deep-link.mjs';
		$command = 'node ' . escapeshellarg( $script );
		exec( $command, $output, $status );

		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertStringContainsString( 'builder settings deep link checks passed', implode( "\n", $output ) );
	}
}
