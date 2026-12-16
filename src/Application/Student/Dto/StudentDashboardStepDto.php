<?php
declare(strict_types=1);

namespace MintLMS\Application\Student\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class StudentDashboardStepDto {

	public function __construct(
		public int $number,
		public string $label,
		public string $state,
	) {
	}
}
