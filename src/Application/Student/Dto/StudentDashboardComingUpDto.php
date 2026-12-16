<?php
declare(strict_types=1);

namespace MintLMS\Application\Student\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class StudentDashboardComingUpDto {

	public function __construct(
		public string $dayNumber,
		public string $weekday,
		public string $title,
		public string $detail,
	) {
	}
}
