<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Certificate;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Certificate\CertificateDownloadAccess;
use MintLMS\Application\Certificate\CertificateService;
use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Frontend\TemplateLoader;

final class CertificateDownloadHandler {

	public function __construct(
		private CertificateService $certificateService,
		private TemplateLoader $templateLoader,
		private ?AuthorizationInterface $authorization = null,
		private ?CourseRepositoryInterface $courseRepository = null,
	) {
		unset( $this->templateLoader );
	}

	public function register(): void {
		add_action( 'wp_ajax_mintlms_certificate', array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_mintlms_certificate', array( $this, 'handle' ) );
	}

	public function handle(): void {
		$courseId = isset( $_GET['course_id'] ) ? absint( wp_unslash( (string) $_GET['course_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$userId   = isset( $_GET['user_id'] ) ? absint( wp_unslash( (string) $_GET['user_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $courseId <= 0 || $userId <= 0 ) {
			wp_die( esc_html__( 'Invalid certificate request.', 'mint-lms' ), '', array( 'response' => 400 ) );
		}

		if ( ! check_ajax_referer( 'mintlms_certificate_' . $userId . '_' . $courseId, '_wpnonce', false ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'mint-lms' ), '', array( 'response' => 403 ) );
		}

		$currentUserId = get_current_user_id();
		$isAdmin       = $currentUserId > 0 && ( current_user_can( 'manage_options' ) || current_user_can( 'manage_mintlms' ) );
		$isInstructor  = $this->isCourseInstructor( $currentUserId, $courseId );

		if ( ! CertificateDownloadAccess::canDownload( $currentUserId, $userId, $isAdmin, $isInstructor ) ) {
			wp_die( esc_html__( 'You are not allowed to view this certificate.', 'mint-lms' ), '', array( 'response' => 403 ) );
		}

		try {
			$pdf = $this->certificateService->generatePdf( $userId, $courseId );
		} catch ( ForbiddenException $exception ) {
			wp_die( esc_html( $exception->getMessage() ), '', array( 'response' => 403 ) );
		}

		$filename = sanitize_file_name( $pdf['filename'] );
		if ( '' === $filename ) {
			$filename = 'certificate-course.pdf';
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . (string) strlen( $pdf['bytes'] ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF download.
		echo $pdf['bytes'];
		exit;
	}

	private function isCourseInstructor( int $actorUserId, int $courseId ): bool {
		if ( $actorUserId <= 0 || null === $this->authorization || null === $this->courseRepository ) {
			return false;
		}

		$course = $this->courseRepository->findById( $courseId );

		return null !== $course && $this->authorization->canEditCourse( $actorUserId, $course->authorId );
	}
}
