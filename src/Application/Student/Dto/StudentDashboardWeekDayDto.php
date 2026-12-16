<?php
declare(strict_types=1);

namespace MintLMS\Application\Student\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class StudentDashboardWeekDayDto {

	public function __construct(
		public string $key,
		public string $label,
		public int $count,
		public bool $isToday,
	) {
	}
}
