<?php
declare(strict_types=1);

namespace MintLMS\Application\Certificate;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\CertificatePdfInterface;
use MintLMS\Application\Contract\CertificateRendererInterface;
use MintLMS\Application\Contract\CertificateSettingsInterface;
use MintLMS\Application\Contract\CertificateUrlBuilderInterface;
use MintLMS\Application\Contract\IssuedCertificateRepositoryInterface;
use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Shared\Clock;

final class CertificateService {

	public function __construct(
		private CourseRepositoryInterface $courseRepository,
		private ProgressRepositoryInterface $progressRepository,
		private Clock $clock,
		private CertificateSettingsInterface $settings,
		private CertificateUrlBuilderInterface $urlBuilder,
		private UserLookupInterface $userLookup,
		private IssuedCertificateRepositoryInterface $issued,
		private CertificateRendererInterface $renderer,
		private CertificatePdfInterface $pdf,
		private ?EnrollmentRepositoryInterface $enrollments = null,
	) {
	}

	public function generateCertificate( int $userId, int $courseId ): string {
		$issued = $this->issuedForDownload( $userId, $courseId );

		return $this->renderer->render( $this->snapshotSettings( $issued['snapshot'] ), $this->snapshotStudent( $issued['snapshot'] ) );
	}

	/**
	 * @return array{bytes: string, filename: string}
	 */
	public function generatePdf( int $userId, int $courseId ): array {
		$issued   = $this->issuedForDownload( $userId, $courseId );
		$settings = $this->snapshotSettings( $issued['snapshot'] );
		$html     = $this->renderer->render( $settings, $this->snapshotStudent( $issued['snapshot'] ) );
		$slug     = isset( $issued['snapshot']['course_slug'] ) ? (string) $issued['snapshot']['course_slug'] : 'course';

		return array(
			'bytes'    => $this->pdf->render( $html, $settings ),
			'filename' => $this->pdfFilename( $slug ),
		);
	}

	/**
	 * Sample PDF for the settings screen. Does not issue a certificate.
	 *
	 * @param array<string, mixed> $settings Unsaved designer settings.
	 * @return array{bytes: string, filename: string}
	 */
	public function samplePdf( array $settings ): array {
		$student = $this->sampleStudent();
		$html    = $this->renderer->render( $settings, $student );

		return array(
			'bytes'    => $this->pdf->render( $html, $settings ),
			'filename' => 'certificate-sample.pdf',
		);
	}

	/**
	 * @param array<string, mixed> $settings Unsaved designer settings.
	 */
	public function previewHtml( array $settings ): string {
		return $this->renderer->render( $settings, $this->sampleStudent() );
	}

	/**
	 * Create the issued record when a student finishes and certificates are on.
	 */
	public function issueOnCompletion( int $userId, int $courseId, ?\DateTimeImmutable $completedAt = null ): void {
		if ( ! $this->isEligible( $userId, $courseId ) ) {
			return;
		}

		if ( null !== $this->issued->findByUserAndCourse( $userId, $courseId ) ) {
			return;
		}

		$this->issue( $userId, $courseId, $completedAt );
	}

	public function getCertificateUrl( int $userId, int $courseId ): string {
		$this->assertEligible( $userId, $courseId );

		return $this->urlBuilder->buildDownloadUrl( $userId, $courseId );
	}

	public function isEligible( int $userId, int $courseId ): bool {
		if ( $userId <= 0 || $courseId <= 0 ) {
			return false;
		}

		$course = $this->courseRepository->findById( $courseId );

		if ( null === $course || ! $course->settings->certificate ) {
			return false;
		}

		return $this->progressRepository->isEnrollmentCompleted( $userId, $courseId );
	}

	public function pdfFilename( string $slug ): string {
		$clean = strtolower( preg_replace( '/[^a-z0-9\-]+/', '-', $slug ) ?? '' );
		$clean = trim( $clean, '-' );
		if ( '' === $clean ) {
			$clean = 'course';
		}

		return 'certificate-' . $clean . '.pdf';
	}

	/**
	 * @return array{id: int, code: string, user_id: int, course_id: int, issued_at: string, snapshot: array<string, mixed>}
	 */
	private function issuedForDownload( int $userId, int $courseId ): array {
		$this->assertEligible( $userId, $courseId );

		$existing = $this->issued->findByUserAndCourse( $userId, $courseId );
		if ( null !== $existing ) {
			return $existing;
		}

		return $this->issue( $userId, $courseId, null );
	}

	/**
	 * @return array{id: int, code: string, user_id: int, course_id: int, issued_at: string, snapshot: array<string, mixed>}
	 */
	private function issue( int $userId, int $courseId, ?\DateTimeImmutable $completedAt ): array {
		$course = $this->courseRepository->findById( $courseId );
		if ( null === $course ) {
			throw new NotFoundException( 'Course not found.' );
		}

		$when = $completedAt ?? $this->completionDate( $userId, $courseId );
		$code = $this->uniqueCode();
		$date = $when->format( $this->settings->getDateFormat() );

		$snapshot = array(
			'settings'        => $this->settings->getSettings(),
			'student_name'    => $this->resolveStudentName( $userId ),
			'course_title'    => $course->title,
			'course_slug'     => $course->slug,
			'completion_date' => $date,
			'certificate_id'  => $code,
		);

		return $this->issued->insert( $code, $userId, $courseId, $when->format( 'Y-m-d H:i:s' ), $snapshot );
	}

	private function completionDate( int $userId, int $courseId ): \DateTimeImmutable {
		if ( null !== $this->enrollments ) {
			$enrollment = $this->enrollments->findByUserAndCourse( $userId, $courseId );
			if ( null !== $enrollment && null !== $enrollment->completedAt ) {
				return $enrollment->completedAt;
			}
		}

		$summary = $this->progressRepository->getSummary( $userId, $courseId );
		if ( null !== $summary ) {
			return $summary->updatedAt;
		}

		return $this->clock->now();
	}

	private function uniqueCode(): string {
		for ( $attempt = 0; $attempt < 8; $attempt++ ) {
			$code = strtoupper( bin2hex( random_bytes( 8 ) ) );
			if ( ! $this->issued->codeExists( $code ) ) {
				return $code;
			}
		}

		return strtoupper( bin2hex( random_bytes( 12 ) ) );
	}

	/**
	 * @param array<string, mixed> $snapshot Issued snapshot.
	 * @return array<string, mixed>
	 */
	private function snapshotSettings( array $snapshot ): array {
		$settings = $snapshot['settings'] ?? array();

		return is_array( $settings ) ? $settings : CertificateDefaults::settings();
	}

	/**
	 * @param array<string, mixed> $snapshot Issued snapshot.
	 * @return array<string, string>
	 */
	private function snapshotStudent( array $snapshot ): array {
		return array(
			'student_name'    => (string) ( $snapshot['student_name'] ?? '' ),
			'course_name'     => (string) ( $snapshot['course_title'] ?? '' ),
			'completion_date' => (string) ( $snapshot['completion_date'] ?? '' ),
			'certificate_id'  => (string) ( $snapshot['certificate_id'] ?? '' ),
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function sampleStudent(): array {
		return array(
			'student_name'    => 'Alex Rivera',
			'course_name'     => 'Sample Course',
			'completion_date' => $this->clock->now()->format( $this->settings->getDateFormat() ),
			'certificate_id'  => 'SAMPLE-CERT-ID',
		);
	}

	private function assertEligible( int $userId, int $courseId ): void {
		if ( ! $this->isEligible( $userId, $courseId ) ) {
			throw new ForbiddenException( 'Certificate is not available for this course.' );
		}
	}

	private function resolveStudentName( int $userId ): string {
		$name = $this->userLookup->getDisplayName( $userId );

		return null !== $name ? $name : 'Student';
	}
}
