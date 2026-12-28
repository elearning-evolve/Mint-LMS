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

	public static function needsApproval(): string {
		return __( 'This change needs your approval. Publish, unpublish or trash it from the Mint LMS builder, or use an AI connector that supports Mint LMS approvals.', 'mint-lms' );
	}

	public static function quizIncomplete( int $count ): string {
		return self::publishReason( 'quiz_incomplete', 'quiz', $count );
	}

	/**
	 * @param list<array<string, mixed>> $skipped Skipped publish items with reason codes.
	 * @return list<array<string, mixed>>
	 */
	public static function skipped( array $skipped ): array {
		$out = array();
		foreach ( $skipped as $item ) {
			$item['reason'] = self::publishReason(
				(string) ( $item['reason'] ?? '' ),
				(string) ( $item['type'] ?? '' ),
				(int) ( $item['count'] ?? 0 )
			);
			unset( $item['count'] );
			$out[] = $item;
		}

		return $out;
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
		if ( 'ai_status_unavailable' === $code ) {
			return __( 'AI status changes are not available.', 'mint-lms' );
		}
		if ( in_array( $code, array( 'answer_type_missing', 'question_text_missing', 'publish_failed', 'unpublish_failed', 'restore_failed', 'cannot_publish' ), true ) ) {
			$errors = $exception->errors();
			$type   = isset( $errors['question'] ) ? 'question' : '';

			return self::publishReason( $code, $type, 0 );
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

		$parts = array();
		$codes = true;
		foreach ( $errors as $field => $message ) {
			if ( ! is_string( $field ) || '' === $field || ! is_string( $message ) || '' === $message ) {
				continue;
			}
			if ( str_contains( $message, ' ' ) ) {
				$codes = false;
			}
			$parts[] = $field . ': ' . self::translateField( $message );
		}
		if ( $codes && '' !== $code && 'Validation failed.' !== $code ) {
			return $code;
		}
		if ( array() !== $parts ) {
			return implode( '; ', $parts );
		}

		if ( '' !== $code && 'Validation failed.' !== $code ) {
			return $code;
		}

		return __( 'Validation failed.', 'mint-lms' );
	}

	private static function translateField( string $message ): string {
		return match ( $message ) {
			'Lesson group does not belong to this course.' => __( 'Lesson group does not belong to this course.', 'mint-lms' ),
			'Correct answer must match one of the options.' => __( 'Correct answer must match one of the options.', 'mint-lms' ),
			'Each correct answer must match one of the options.' => __( 'Each correct answer must match one of the options.', 'mint-lms' ),
			'Select at least one correct answer.' => __( 'Select at least one correct answer.', 'mint-lms' ),
			'Passing score must be a whole number from 0 to 100.' => __( 'Passing score must be a whole number from 0 to 100.', 'mint-lms' ),
			'course_id is restore only. Use 0 to return a lesson the AI attached to the standalone library.' => __( 'course_id is restore only. Use 0 to return a lesson the AI attached to the standalone library.', 'mint-lms' ),
			'course_id 0 cannot be sent with a lesson group.' => __( 'course_id 0 cannot be sent with a lesson group.', 'mint-lms' ),
			'course_id 0 can restore only a draft lesson the AI attached, and only when it has no student progress.' => __( 'course_id 0 can restore only a draft lesson the AI attached, and only when it has no student progress.', 'mint-lms' ),
			'Title is required.' => __( 'Title is required.', 'mint-lms' ),
			default => $message,
		};
	}

	private static function publishReason( string $code, string $type, int $count ): string {
		if ( 'cannot_publish' === $code ) {
			if ( 'lesson' === $type ) {
				return __( 'You cannot publish this lesson.', 'mint-lms' );
			}
			if ( 'quiz' === $type ) {
				return __( 'You cannot publish this quiz.', 'mint-lms' );
			}

			return __( 'You cannot publish this question.', 'mint-lms' );
		}
		if ( 'answer_type_missing' === $code ) {
			return __( 'Choose an answer type first', 'mint-lms' );
		}
		if ( 'question_text_missing' === $code ) {
			return __( 'Write your question', 'mint-lms' );
		}
		if ( 'quiz_incomplete' === $code ) {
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
		if ( 'publish_failed' === $code ) {
			return __( 'Could not publish this.', 'mint-lms' );
		}
		if ( 'unpublish_failed' === $code ) {
			return __( 'Could not move this back to draft.', 'mint-lms' );
		}
		if ( 'restore_failed' === $code ) {
			return __( 'Could not restore this.', 'mint-lms' );
		}

		return $code;
	}
}
