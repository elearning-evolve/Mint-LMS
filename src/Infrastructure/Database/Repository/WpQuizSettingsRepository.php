<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Repository;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Quiz\QuizSettings;
use MintLMS\Domain\Quiz\QuizSettingsRepositoryInterface;
use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Infrastructure\Quiz\WpQuizSettingsSanitizer;

final class WpQuizSettingsRepository implements QuizSettingsRepositoryInterface {

	public function readQuizSettings( int $quizId ): array {
		$raw = get_post_meta( $quizId, PostTypes::META_QUIZ_SETTINGS, true );
		if ( ! is_array( $raw ) ) {
			return QuizSettings::defaults();
		}

		return array_merge( QuizSettings::defaults(), $raw );
	}

	public function saveQuizSettings( int $quizId, array $settings ): void {
		$sanitizer = new WpQuizSettingsSanitizer();
		update_post_meta( $quizId, PostTypes::META_QUIZ_SETTINGS, $sanitizer->sanitize( $settings ) );
	}

	public function saveQuestionPointsSetting( int $questionId, int $points ): void {
		if ( $questionId <= 0 ) {
			return;
		}

		$raw                = get_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, true );
		$settings           = is_array( $raw ) ? $raw : array();
		$settings['points'] = max( 0, $points );
		update_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, $settings );
	}
}
