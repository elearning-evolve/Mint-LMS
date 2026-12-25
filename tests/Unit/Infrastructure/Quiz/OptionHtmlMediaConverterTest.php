<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure\Quiz;

use MintLMS\Infrastructure\Quiz\OptionHtmlMediaConverter;
use PHPUnit\Framework\TestCase;

final class OptionHtmlMediaConverterTest extends TestCase
{
    public function test_moves_old_image_html_when_the_attachment_url_resolves(): void
    {
        $converter = new OptionHtmlMediaConverter();
        $result = $converter->convert(
            'Paris <img src="https://example.com/wp-content/uploads/paris.jpg" alt="Paris" />',
            static fn (string $url): int => 'https://example.com/wp-content/uploads/paris.jpg' === $url ? 44 : 0
        );

        $this->assertTrue($result['changed']);
        $this->assertSame('Paris', $result['text']);
        $this->assertSame(44, $result['mediaId']);
        $this->assertSame('', $result['reason']);
    }

    public function test_leaves_plain_text_unchanged(): void
    {
        $converter = new OptionHtmlMediaConverter();
        $result = $converter->convert('Paris', static fn (string $url): int => 0);

        $this->assertFalse($result['changed']);
        $this->assertSame('Paris', $result['text']);
        $this->assertNull($result['mediaId']);
        $this->assertSame('', $result['reason']);
    }

    public function test_leaves_unresolved_image_html_unchanged(): void
    {
        $converter = new OptionHtmlMediaConverter();
        $option = 'Paris <img src="https://cdn.example.com/paris.jpg" alt="Paris" />';
        $result = $converter->convert($option, static fn (string $url): int => 0);

        $this->assertFalse($result['changed']);
        $this->assertSame($option, $result['text']);
        $this->assertSame('Image URL did not match a media attachment.', $result['reason']);
    }

    public function test_leaves_link_only_html_unchanged(): void
    {
        $converter = new OptionHtmlMediaConverter();
        $option = 'Notes <a href="https://example.com/file.pdf">file.pdf</a>';
        $result = $converter->convert($option, static fn (string $url): int => 12);

        $this->assertFalse($result['changed']);
        $this->assertSame($option, $result['text']);
        $this->assertSame('Option contains a link, not an image.', $result['reason']);
    }
}
