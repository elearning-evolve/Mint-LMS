<?php
declare(strict_types=1);

namespace MintLMS\Application\Student\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class StudentDashboardCourseCardDto {

	public function __construct(
		public int $courseId,
		public string $title,
		public string $initial,
		public string $authorName,
		public int $sectionCount,
		public int $lessonsDone,
		public int $lessonsTotal,
		public int $progressPct,
		public bool $isComplete,
		public string $statusLabel,
		public string $continueUrl,
		public bool $isPrimaryContinue,
		public bool $isClosed = false,
		public string $certificateUrl = '',
	) {
	}
}
