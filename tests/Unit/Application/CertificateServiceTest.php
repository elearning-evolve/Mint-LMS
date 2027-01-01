<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Certificate\CertificateService;
use MintLMS\Application\Contract\CertificateTemplateProviderInterface;
use MintLMS\Application\Contract\CertificateUrlBuilderInterface;
use MintLMS\Application\Contract\HtmlEscaperInterface;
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
    private CourseRepositoryInterface $courseRepository;

    private ProgressRepositoryInterface $progressRepository;

    private Clock $clock;

    private CertificateTemplateProviderInterface $templateProvider;

    private CertificateUrlBuilderInterface $urlBuilder;

    private UserLookupInterface $userLookup;

    private HtmlEscaperInterface $htmlEscaper;

    protected function setUp(): void
    {
        $this->courseRepository = $this->createMock(CourseRepositoryInterface::class);
        $this->progressRepository = $this->createMock(ProgressRepositoryInterface::class);
        $this->clock = $this->createMock(Clock::class);
        $this->templateProvider = $this->createMock(CertificateTemplateProviderInterface::class);
        $this->urlBuilder = $this->createMock(CertificateUrlBuilderInterface::class);
        $this->userLookup = $this->createMock(UserLookupInterface::class);
        $this->htmlEscaper = $this->createMock(HtmlEscaperInterface::class);
        $this->htmlEscaper->method('escape')->willReturnCallback(
            static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
        );

        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-03-01 12:00:00'));
        $this->templateProvider->method('getDateFormat')->willReturn('F j, Y');
        $this->templateProvider->method('getTemplate')->willReturn(
            '<div>{{student_name}} completed {{course_name}} on {{completion_date}}</div>'
        );
    }

    public function test_generate_certificate_replaces_student_and_course_names(): void
    {
        $userId = 5;
        $courseId = 10;
        $now = new \DateTimeImmutable('2026-03-01 12:00:00');

        $this->courseRepository
            ->method('findById')
            ->with($courseId)
            ->willReturn($this->sampleCourse($courseId, 'Advanced WordPress'));

        $this->progressRepository
            ->method('getSummary')
            ->with($userId, $courseId)
            ->willReturn(new ProgressSummary(UserId::fromInt($userId), $courseId, 3, 3, 100.0, 101, $now));
        $this->progressRepository
            ->method('isEnrollmentCompleted')
            ->with($userId, $courseId)
            ->willReturn(true);

        $this->userLookup
            ->method('getDisplayName')
            ->with($userId)
            ->willReturn('Jane Student');

        $service = new CertificateService(
            $this->courseRepository,
            $this->progressRepository,
            $this->clock,
            $this->templateProvider,
            $this->urlBuilder,
            $this->userLookup,
            $this->htmlEscaper,
        );

        $html = $service->generateCertificate($userId, $courseId);

        $this->assertStringContainsString('Jane Student', $html);
        $this->assertStringContainsString('Advanced WordPress', $html);
    }

    public function test_certificate_stays_available_after_the_course_closes(): void
    {
        $userId = 5;
        $courseId = 10;
        $course = new Course(
            $courseId,
            'Advanced WordPress',
            'course-' . $courseId,
            'Description',
            null,
            CourseStatus::Published,
            EnrollmentType::Open,
            1,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            CourseSettings::fromArray([
                'certificate' => true,
                'accessEndAt' => '2026-02-01',
            ]),
        );

        $this->courseRepository->method('findById')->with($courseId)->willReturn($course);
        $this->progressRepository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(true);

        $service = new CertificateService(
            $this->courseRepository,
            $this->progressRepository,
            $this->clock,
            $this->templateProvider,
            $this->urlBuilder,
            $this->userLookup,
            $this->htmlEscaper,
        );

        $this->assertTrue($service->isEligible($userId, $courseId));
    }

    public function test_certificate_stays_available_when_published_percent_drops(): void
    {
        $userId = 5;
        $courseId = 10;
        $now = new \DateTimeImmutable('2026-03-01 12:00:00');

        $this->courseRepository
            ->method('findById')
            ->with($courseId)
            ->willReturn($this->sampleCourse($courseId, 'Advanced WordPress'));
        $this->progressRepository
            ->method('getSummary')
            ->willReturn(new ProgressSummary(UserId::fromInt($userId), $courseId, 2, 3, 66.67, 101, $now));
        $this->progressRepository
            ->method('isEnrollmentCompleted')
            ->with($userId, $courseId)
            ->willReturn(true);

        $service = new CertificateService(
            $this->courseRepository,
            $this->progressRepository,
            $this->clock,
            $this->templateProvider,
            $this->urlBuilder,
            $this->userLookup,
            $this->htmlEscaper,
        );

        $this->assertTrue($service->isEligible($userId, $courseId));
    }

    private function sampleCourse(int $id, string $title): Course
    {
        return new Course(
            $id,
            $title,
            'course-' . $id,
            'Description',
            null,
            CourseStatus::Published,
            EnrollmentType::Open,
            1,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new CourseSettings(true, true, true),
        );
    }
}
