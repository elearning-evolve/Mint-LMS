<?php
declare(strict_types=1);

namespace MintLMS\Application\Student\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * My Learning dashboard aggregates (real enrollments + attempts).
 */
final readonly class StudentDashboardDto {

	/**
	 * @param list<StudentDashboardCourseCardDto> $courses
	 * @param list<StudentDashboardWeekDayDto>     $thisWeekDays
	 * @param list<StudentDashboardWeekDayDto>     $lastWeekDays
	 * @param list<StudentDashboardStepDto>        $nextSteps
	 * @param list<StudentDashboardComingUpDto>    $comingUp
	 */
	public function __construct(
		public string $dateLabel,
		public string $greeting,
		public string $firstName,
		public string $displayName,
		public string $initials,
		// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.continueFound -- Public dashboard field read by the student template.
		public ?StudentDashboardContinueDto $continue,
		public int $coursesInProgress,
		public int $lessonsFinished,
		public ?float $averageQuizScore,
		public ?int $passMarkPercent,
		public bool $isPassingAverage,
		public int $daysStudiedThisWeek,
		public array $thisWeekDays,
		public array $lastWeekDays,
		public int $thisWeekTotal,
		public int $lastWeekTotal,
		public ?string $thisWeekBestDayLabel,
		public ?string $lastWeekBestDayLabel,
		public array $courses,
		public string $nextStepsHeadline,
		public string $nextStepsSub,
		public array $nextSteps,
		public array $comingUp,
		public string $catalogUrl,
		public ?string $myCoursesUrl,
	) {
	}
}
