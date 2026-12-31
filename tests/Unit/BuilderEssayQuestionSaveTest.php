<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Essay saves must not read option media from a null prepared payload.
 * That TypeError stopped Save changes before the REST request was sent.
 */
final class BuilderEssayQuestionSaveTest extends TestCase
{
    public function test_essay_save_does_not_read_option_image_flags_when_prepare_is_skipped(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/src/builder.js');
        $start  = strpos($source, 'async saveQuizQuestion(question)');
        $this->assertNotFalse($start);

        $chunk = substr($source, $start, 4500);
        $this->assertStringContainsString("type === 'essay' ? null : this.prepareQuestionOptionsForSave(question)", $chunk);
        $this->assertMatchesRegularExpression(
            '/if\s*\(\s*prepared\s*\)\s*\{\s*settings\.optionImageOnly\s*=\s*prepared\.optionImageOnly;/',
            $chunk
        );
        $this->assertDoesNotMatchRegularExpression(
            '/const settings = this\.normalizeQuestionSettings\(question\.settings, \(question\.options \|\| \[\]\)\.length\);\s*settings\.optionImageOnly = prepared\.optionImageOnly;/',
            $chunk
        );
    }

    public function test_essay_settings_include_submit_method_grading_and_points(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/src/builder.js');
        $this->assertStringContainsString("this.activeQuestion.settings.submitMethod = method === 'Upload' ? 'Upload' : 'Text Box';", $source);
        $this->assertStringContainsString('this.activeQuestion.settings.gradingMode = mode;', $source);
        $this->assertStringContainsString('this.activeQuestion.settings.points = next;', $source);
        $this->assertStringContainsString('settings,', $source);
    }
}
