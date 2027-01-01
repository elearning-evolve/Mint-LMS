<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Certificate\CertificateDownloadAccess;
use PHPUnit\Framework\TestCase;

final class CertificateDownloadAccessTest extends TestCase
{
    public function test_student_can_download_their_own_certificate(): void
    {
        $this->assertTrue(CertificateDownloadAccess::canDownload(5, 5, false, false));
    }

    public function test_another_user_cannot_download_someone_elses_certificate(): void
    {
        $this->assertFalse(CertificateDownloadAccess::canDownload(8, 5, false, false));
    }

    public function test_admin_can_download_another_students_certificate(): void
    {
        $this->assertTrue(CertificateDownloadAccess::canDownload(1, 5, true, false));
    }

    public function test_logged_out_visitor_cannot_download(): void
    {
        $this->assertFalse(CertificateDownloadAccess::canDownload(0, 5, false, false));
    }
}
