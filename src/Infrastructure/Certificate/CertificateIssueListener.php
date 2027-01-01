<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Certificate;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Certificate\CertificateService;
use MintLMS\Domain\Event\CourseCompleted;

final class CertificateIssueListener {

	public function __construct(
		private CertificateService $certificateService,
	) {
	}

	public function register(): void {
		add_action( 'mintlms_course_completed', array( $this, 'onCourseCompleted' ) );
	}

	public function onCourseCompleted( CourseCompleted $event ): void {
		$this->certificateService->issueOnCompletion(
			$event->userId->toInt(),
			$event->courseId,
			$event->occurredAt()
		);
	}
}
