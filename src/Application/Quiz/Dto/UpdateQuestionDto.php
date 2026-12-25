<?php
declare(strict_types=1);

namespace MintLMS\Application\Quiz\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class UpdateQuestionDto {

	/**
	 * @param list<string>|null   $options
	 * @param list<int|null>|null $optionMedia
	 */
	public function __construct(
		public ?string $type = null,
		public ?string $prompt = null,
		public ?array $options = null,
		public ?string $correctAnswer = null,
		public ?array $optionMedia = null,
		public ?int $points = null,
	) {
	}
}
