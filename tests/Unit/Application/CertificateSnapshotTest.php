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
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class CertificateSnapshotTest extends TestCase
{
    public function test_later_template_edit_does_not_change_an_issued_certificate(): void
    {
        $settings = new class implements CertificateSettingsInterface {
            /** @var array<string, mixed> */
            public array $current;

            public function __construct()
            {
                $this->current = CertificateDefaults::settings();
                $this->current['title'] = 'Original title';
            }

            public function getSettings(): array
            {
                return $this->current;
            }

            public function getDateFormat(): string
            {
                return 'F j, Y';
            }
        };

        $issued = new class implements IssuedCertificateRepositoryInterface {
            /** @var array<string, mixed>|null */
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
                return (string) ($settings['title'] ?? '') . '|' . (string) ($student['student_name'] ?? '');
            }
        };

        $pdf = new class implements CertificatePdfInterface {
            public function render(string $html, array $settings): string
            {
                unset($settings);
                return $html;
            }
        };

        $courses = $this->createMock(CourseRepositoryInterface::class);
        $courses->method('findById')->willReturn(
            new Course(
                10,
                'Advanced WordPress',
                'advanced-wordpress',
                'Description',
                null,
                CourseStatus::Published,
                EnrollmentType::Open,
                1,
                new \DateTimeImmutable('2026-01-01 00:00:00'),
                new \DateTimeImmutable('2026-01-01 00:00:00'),
                new CourseSettings(true, true, true),
            )
        );

        $progress = $this->createMock(ProgressRepositoryInterface::class);
        $progress->method('isEnrollmentCompleted')->willReturn(true);

        $clock = $this->createMock(Clock::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-03-01 12:00:00'));

        $users = $this->createMock(UserLookupInterface::class);
        $users->method('getDisplayName')->willReturn('Jane Student');

        $urls = $this->createMock(CertificateUrlBuilderInterface::class);

        $service = new CertificateService(
            $courses,
            $progress,
            $clock,
            $settings,
            $urls,
            $users,
            $issued,
            $renderer,
            $pdf,
        );

        $first = $service->generateCertificate(5, 10);
        $settings->current['title'] = 'Changed title';
        $second = $service->generateCertificate(5, 10);

        $this->assertSame('Original title|Jane Student', $first);
        $this->assertSame($first, $second);
    }
}
