<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use PHPUnit\Framework\TestCase;

final class CoursePublishDialogTest extends TestCase
{
    public function test_option_a_sends_include_drafts_false_and_option_b_sends_true(): void
    {
        $root = dirname(__DIR__, 3);
        $view = (string) file_get_contents($root . '/views/admin/courses/_builder-content.php');
        $js = (string) file_get_contents($root . '/assets/src/builder.js');

        $this->assertStringContainsString('id="mint-publish-option-course-only"', $view);
        $this->assertStringContainsString('@change="publishConfirm.includeDrafts = false"', $view);
        $this->assertStringContainsString('id="mint-publish-option-with-drafts"', $view);
        $this->assertStringContainsString('@change="publishConfirm.includeDrafts = true"', $view);
        $this->assertStringContainsString('@click="confirmPublishCourse()"', $view);
        $this->assertStringContainsString('const includeDrafts = !!this.publishConfirm.includeDrafts;', $js);
        $this->assertStringContainsString('await this.runPublishCourse(includeDrafts);', $js);
        $this->assertStringContainsString('body: JSON.stringify({ include_drafts: !!includeDrafts }),', $js);
        $this->assertStringNotContainsString('confirmPublishCourse(true)', $view);
        $this->assertStringNotContainsString('confirmPublishCourse(false)', $view);
    }
}
