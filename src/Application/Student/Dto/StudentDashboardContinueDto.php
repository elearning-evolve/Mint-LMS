<?php
declare(strict_types=1);

namespace MintLMS\Application\Student\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class StudentDashboardContinueDto {

	public function __construct(
		public int $courseId,
		public string $courseTitle,
		public int $lessonId,
		public string $lessonTitle,
		public int $lessonsDone,
		public int $lessonsTotal,
		public int $lessonsLeft,
		public int $progressPct,
		public bool $quizAfterLesson,
		public string $continueUrl,
		public string $lessonTitleForNextUp,
		public int $lessonsLeftForNextUp,
	) {
	}
}
