<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Certificate\CertificateDefaults;
use PHPUnit\Framework\TestCase;

final class CertificateMigrationTest extends TestCase
{
    public function test_untouched_default_becomes_classic_design(): void
    {
        $this->assertTrue(CertificateDefaults::isUntouchedTemplate(CertificateDefaults::migrationDefaultTemplate()));
        $this->assertTrue(CertificateDefaults::isUntouchedTemplate(CertificateDefaults::providerDefaultTemplate()));
        $this->assertTrue(CertificateDefaults::isUntouchedTemplate(CertificateDefaults::settingsFallbackTemplate()));
        $this->assertTrue(CertificateDefaults::isUntouchedTemplate(''));
    }

    public function test_edited_template_is_not_treated_as_default(): void
    {
        $edited = CertificateDefaults::migrationDefaultTemplate() . '<p>Edited by the site owner.</p>';

        $this->assertFalse(CertificateDefaults::isUntouchedTemplate($edited));
        $this->assertSame(
            $edited,
            $edited
        );
    }
}
