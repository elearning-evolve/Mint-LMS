<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\I18n;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Exception\ValidationException;

/**
 * Turns Application AI edit codes into translated plain messages.
 */
final class AiEditMessages {

	public static function publishedLocked( string $objectType, string $state ): string {
		$published = 'published' === $state;

		if ( 'course' === $objectType ) {
			return $published
				? __( 'This course is published. Mint LMS only lets AI edit drafts.', 'mint-lms' )
				: __( 'This course is not a draft. Mint LMS only lets AI edit drafts.', 'mint-lms' );
		}
		if ( 'lesson' === $objectType ) {
			return $published
				? __( 'This lesson is published. Mint LMS only lets AI edit drafts.', 'mint-lms' )
				: __( 'This lesson is not a draft. Mint LMS only lets AI edit drafts.', 'mint-lms' );
		}
		if ( 'quiz' === $objectType ) {
			return $published
				? __( 'This quiz is published. Mint LMS only lets AI edit drafts.', 'mint-lms' )
				: __( 'This quiz is not a draft. Mint LMS only lets AI edit drafts.', 'mint-lms' );
		}
		if ( 'question' === $objectType ) {
			return $published
				? __( 'This question is published. Mint LMS only lets AI edit drafts.', 'mint-lms' )
				: __( 'This question is not a draft. Mint LMS only lets AI edit drafts.', 'mint-lms' );
		}

		return $published
			? __( 'This lesson group is published. Mint LMS only lets AI edit drafts.', 'mint-lms' )
			: __( 'This lesson group is not a draft. Mint LMS only lets AI edit drafts.', 'mint-lms' );
	}

	public static function quizHasAttempts(): string {
		return __( 'Students have already taken this quiz, so answers and scoring cannot be changed.', 'mint-lms' );
	}

	public static function validation( ValidationException $exception ): string {
		$code = $exception->getMessage();
		if ( 'unknown_item' === $code ) {
			return __( 'Unknown item.', 'mint-lms' );
		}
		if ( 'quiz_id_required' === $code ) {
			return __( 'quiz_id is required.', 'mint-lms' );
		}
		if ( 'ai_edits_unavailable' === $code ) {
			return __( 'AI edits are not available.', 'mint-lms' );
		}

		$errors = $exception->errors();
		if ( isset( $errors['object'] ) && 'invalid' === $errors['object'] ) {
			return __( 'Unknown item.', 'mint-lms' );
		}
		if ( isset( $errors['quiz_id'] ) && 'required' === $errors['quiz_id'] ) {
			return __( 'quiz_id is required.', 'mint-lms' );
		}
		if ( isset( $errors['ai'] ) && 'unavailable' === $errors['ai'] ) {
			return __( 'AI edits are not available.', 'mint-lms' );
		}

		return '' !== $code ? $code : __( 'Validation failed.', 'mint-lms' );
	}
}
