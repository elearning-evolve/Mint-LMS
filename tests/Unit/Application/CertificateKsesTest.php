<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Infrastructure\Certificate\CertificateHtmlSanitizer;
use PHPUnit\Framework\TestCase;

final class CertificateKsesTest extends TestCase
{
    public function test_script_is_stripped_from_custom_html(): void
    {
        $clean = CertificateHtmlSanitizer::sanitize('<div>Safe</div><script>alert(1)</script><img src="x" onerror="alert(1)">');

        $this->assertStringContainsString('Safe', $clean);
        $this->assertStringNotContainsString('<script', strtolower($clean));
        $this->assertStringNotContainsString('onerror', strtolower($clean));
        $this->assertStringNotContainsString('alert(1)', $clean);
    }
}
