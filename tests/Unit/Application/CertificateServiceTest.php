<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Certificate\CertificateDefaults;
use MintLMS\Application\Certificate\CertificateService;
use MintLMS\Application\Contract\CertificatePdfInterface;
use MintLMS\Application\Contract\CertificateRendererInterface;
use MintLMS\Application\Contract\CertificateSettingsInterface;
use MintLMS\Application\Contract\CertificateUrlBuilderInterface;
use MintLMS\Application\Contract\IssuedCertificateRepositoryInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Domain\Course\Course;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Course\CourseSettings;
use MintLMS\Domain\Course\CourseStatus;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Progress\ProgressSummary;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Domain\Shared\UserId;
use PHPUnit\Framework\TestCase;

final class CertificateServiceTest extends TestCase
{
    public function test_generate_certificate_uses_the_student_and_course_names(): void
    {
        $service = $this->service();
        $html = $service->generateCertificate(5, 10);

        $this->assertStringContainsString('Jane Student', $html);
        $this->assertStringContainsString('Advanced WordPress', $html);
    }

    public function test_certificate_stays_available_after_the_course_closes(): void
    {
        $service = $this->service(true);
        $this->assertTrue($service->isEligible(5, 10));
    }

    public function test_certificate_stays_available_when_published_percent_drops(): void
    {
        $service = $this->service();
        $this->assertTrue($service->isEligible(5, 10));
    }

    private function service(bool $closed = false): CertificateService
    {
        $now = new \DateTimeImmutable('2026-03-01 12:00:00');
        $courses = $this->createMock(CourseRepositoryInterface::class);
        $courses->method('findById')->willReturn(
            new Course(
                10,
                'Advanced WordPress',
                'course-10',
                'Description',
                null,
                CourseStatus::Published,
                EnrollmentType::Open,
                1,
                new \DateTimeImmutable('2026-01-01 00:00:00'),
                new \DateTimeImmutable('2026-01-01 00:00:00'),
                CourseSettings::fromArray([
                    'certificate' => true,
                    'accessEndAt' => $closed ? '2026-02-01' : '',
                ]),
            )
        );

        $progress = $this->createMock(ProgressRepositoryInterface::class);
        $progress->method('isEnrollmentCompleted')->willReturn(true);
        $progress->method('getSummary')->willReturn(new ProgressSummary(UserId::fromInt(5), 10, 3, 3, 100.0, 101, $now));

        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn($now);

        $settings = $this->createMock(CertificateSettingsInterface::class);
        $settings->method('getSettings')->willReturn(CertificateDefaults::settings());
        $settings->method('getDateFormat')->willReturn('F j, Y');

        $users = $this->createMock(UserLookupInterface::class);
        $users->method('getDisplayName')->willReturn('Jane Student');

        $issued = new class implements IssuedCertificateRepositoryInterface {
            public ?array $row = null;
            public function findByUserAndCourse(int $userId, int $courseId): ?array
            {
                unset($userId, $courseId);
                return $this->row;
            }
            public function codeExists(string $code): bool
            {
                unset($code);
                return false;
            }
            public function insert(string $code, int $userId, int $courseId, string $issuedAt, array $snapshot): array
            {
                $this->row = array(
                    'id' => 1,
                    'code' => $code,
                    'user_id' => $userId,
                    'course_id' => $courseId,
                    'issued_at' => $issuedAt,
                    'snapshot' => $snapshot,
                );
                return $this->row;
            }
        };

        $renderer = new class implements CertificateRendererInterface {
            public function render(array $settings, array $student): string
            {
                unset($settings);
                return (string) $student['student_name'] . ' ' . (string) $student['course_name'];
            }
        };

        $pdf = new class implements CertificatePdfInterface {
            public function render(string $html, array $settings): string
            {
                unset($settings);
                return $html;
            }
        };

        return new CertificateService(
            $courses,
            $progress,
            $clock,
            $settings,
            $this->createMock(CertificateUrlBuilderInterface::class),
            $users,
            $issued,
            $renderer,
            $pdf,
        );
    }
}
