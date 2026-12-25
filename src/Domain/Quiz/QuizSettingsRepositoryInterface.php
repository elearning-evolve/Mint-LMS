<?php
declare(strict_types=1);

namespace MintLMS\Domain\Quiz;

defined( 'ABSPATH' ) || exit;

interface QuizSettingsRepositoryInterface {

	/**
	 * @return array<string, mixed>
	 */
	public function readQuizSettings( int $quizId ): array;

	/**
	 * @param array<string, mixed> $settings
	 */
	public function saveQuizSettings( int $quizId, array $settings ): void;

	/**
	 * Keep the builder points field in step with the question row.
	 */
	public function saveQuestionPointsSetting( int $questionId, int $points ): void;
}
