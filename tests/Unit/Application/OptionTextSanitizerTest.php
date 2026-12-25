<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Quiz\OptionTextSanitizer;
use MintLMS\Infrastructure\Quiz\WpOptionTextSanitizer;
use PHPUnit\Framework\TestCase;

final class OptionTextSanitizerTest extends TestCase
{
    /**
     * @return list<array{0: string}>
     */
    public static function keptOptionText(): array
    {
        return [
            ['<div>'],
            ['a < b'],
            ['< BLOOD >'],
            ['Tom & Jerry'],
        ];
    }

    /**
     * @dataProvider keptOptionText
     */
    public function test_option_text_keeps_angle_brackets_and_ampersands(string $text): void
    {
        $plain = new OptionTextSanitizer();
        $wp = new WpOptionTextSanitizer();

        $this->assertSame($text, $plain->sanitize($text));
        $this->assertSame($text, $wp->sanitize($text));
    }

    public function test_control_characters_and_extra_whitespace_are_removed(): void
    {
        $sanitizer = new WpOptionTextSanitizer();

        $this->assertSame('a b', $sanitizer->sanitize("a\n\tb"));
        $this->assertSame('<div>', $sanitizer->sanitize("  <div>\x07  "));
    }
}
