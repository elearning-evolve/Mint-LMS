<?php
declare(strict_types=1);

namespace MintLMS\Application\Quiz\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class CreateQuestionDto {

	/**
	 * @param list<string>        $options
	 * @param list<int|null>|null $optionMedia
	 */
	public function __construct(
		public string $type,
		public string $prompt,
		public array $options,
		public string $correctAnswer,
		public ?array $optionMedia = null,
	) {
	}
}
