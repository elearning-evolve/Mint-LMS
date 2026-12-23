<?php
declare(strict_types=1);

namespace MintLMS\Http\Rest;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Content\ContentPublishReadiness;

/**
 * Turns Application publish reason codes into translated response text.
 */
final class ContentPublishMessages {

	/**
	 * @param list<array{id: int, type: string, title: string, reason: string, count?: int}> $skipped Skipped items with reason codes.
	 * @return list<array{id: int, type: string, title: string, reason: string}>
	 */
	public static function translateSkipped( array $skipped ): array {
		$out = array();
		foreach ( $skipped as $item ) {
			$item['reason'] = self::reasonText(
				(string) ( $item['reason'] ?? '' ),
				(string) ( $item['type'] ?? '' ),
				(int) ( $item['count'] ?? 0 )
			);
			unset( $item['count'] );
			$out[] = $item;
		}

		return $out;
	}

	public static function reasonText( string $code, string $type = '', int $count = 0 ): string {
		if ( ContentPublishReadiness::REASON_CANNOT_PUBLISH === $code ) {
			if ( 'lesson' === $type ) {
				return __( 'You cannot publish this lesson.', 'mint-lms' );
			}
			if ( 'quiz' === $type ) {
				return __( 'You cannot publish this quiz.', 'mint-lms' );
			}

			return __( 'You cannot publish this question.', 'mint-lms' );
		}

		if ( ContentPublishReadiness::REASON_ANSWER_TYPE_MISSING === $code ) {
			return __( 'Choose an answer type first', 'mint-lms' );
		}

		if ( ContentPublishReadiness::REASON_QUESTION_TEXT_MISSING === $code ) {
			return __( 'Write your question', 'mint-lms' );
		}

		if ( ContentPublishReadiness::REASON_QUIZ_INCOMPLETE === $code ) {
			$incomplete = max( 1, $count );

			return sprintf(
				/* translators: %d: number of questions */
				_n(
					'Choose an answer type for %d incomplete question before publishing.',
					'Choose an answer type for %d incomplete questions before publishing.',
					$incomplete,
					'mint-lms'
				),
				$incomplete
			);
		}

		if ( ContentPublishReadiness::REASON_PUBLISH_FAILED === $code ) {
			if ( 'lesson' === $type ) {
				return __( 'Could not publish this lesson.', 'mint-lms' );
			}
			if ( 'quiz' === $type ) {
				return __( 'Could not publish this quiz.', 'mint-lms' );
			}
			if ( 'question' === $type ) {
				return __( 'Could not publish this question.', 'mint-lms' );
			}

			return __( 'Could not publish this.', 'mint-lms' );
		}

		return $code;
	}
}
