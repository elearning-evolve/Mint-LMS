<?php
declare(strict_types=1);

namespace MintLMS\Application\Student\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregates for the course-complete screen (real student attempts).
 */
final readonly class StudentCourseCompletionStatsDto {

	public function __construct(
		public int $lessonsCompleted,
		public int $lessonsTotal,
		public int $sectionCount,
		public int $quizzesPassed,
		public int $quizzesTotal,
		public ?int $passMarkPercent,
		public ?float $averageGradePercent,
		public int $lessonsProgressPct,
		public int $quizzesProgressPct,
		public int $gradeProgressPct,
	) {
	}
}
