<?php
declare(strict_types=1);

namespace MintLMS\Tests\Architecture;

use MintLMS\Infrastructure\Progress\ContentStatusProgressSync;
use PHPUnit\Framework\TestCase;

/**
 * Scheduling and clearing must use the same progress-refresh cron hook.
 */
final class CronHookTest extends TestCase
{
    public function test_schedule_and_clear_use_the_same_hook_constant(): void
    {
        $hook = ContentStatusProgressSync::CRON_HOOK;
        $this->assertSame('mintlms_refresh_progress_batch', $hook);

        $sync = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Infrastructure/Progress/ContentStatusProgressSync.php');
        $bootstrap = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Bootstrap.php');
        $uninstall = (string) file_get_contents(dirname(__DIR__, 2) . '/uninstall.php');

        $this->assertStringContainsString("public const CRON_HOOK = 'mintlms_refresh_progress_batch';", $sync);
        $this->assertStringContainsString('wp_next_scheduled( self::CRON_HOOK', $sync);
        $this->assertStringContainsString('wp_schedule_single_event( time() + 1, self::CRON_HOOK', $sync);
        $this->assertStringContainsString('add_action( self::CRON_HOOK', $sync);

        $this->assertStringContainsString('wp_clear_scheduled_hook( ContentStatusProgressSync::CRON_HOOK )', $bootstrap);
        $this->assertStringContainsString('wp_clear_scheduled_hook( ContentStatusProgressSync::CRON_HOOK )', $uninstall);
        $this->assertStringNotContainsString("wp_clear_scheduled_hook( 'mintlms_refresh_progress_batch' )", $bootstrap);
        $this->assertStringNotContainsString("wp_clear_scheduled_hook( 'mintlms_refresh_progress_batch' )", $uninstall);
    }
}
