<?php
declare(strict_types=1);

namespace MintLMS\Application\Quiz\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class SubmitQuizAttemptDto {

	/**
	 * @param array<int, string> $answers questionId => answer
	 */
	public function __construct(
		public array $answers,
		public int $timeSpentSeconds = 0,
		public bool $timeExpired = false,
	) {
	}
}
