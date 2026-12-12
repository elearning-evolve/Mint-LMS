<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves and repairs quiz ↔ lesson ↔ course postmeta links.
 *
 * Read paths must not write. Persist only via ensureForBuilder().
 * Standalone / unattached quizzes use lesson_id = 0 (no disposable host lesson).
 */
final class QuizLinkResolver {

	/**
	 * Read-only links for admin list / API display.
	 * May derive courseId from the linked lesson without persisting.
	 *
	 * @return array{courseId: int, lessonId: int}
	 */
	public function readForList( int $quizId ): array {
		$courseId = (int) get_post_meta( $quizId, PostTypes::META_COURSE_ID, true );
		$lessonId = (int) get_post_meta( $quizId, PostTypes::META_LESSON_ID, true );

		if ( $lessonId > 0 && $courseId <= 0 ) {
			$courseId = (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true );
		}

		return array(
			'courseId' => $courseId,
			'lessonId' => $lessonId,
		);
	}

	/**
	 * Ensure quiz meta is consistent for the builder (may write meta).
	 * Never invents a disposable host lesson — lesson_id may remain 0.
	 *
	 * @param callable(): array{course_id: int, lesson_id: int}|null $orphanFactory Deprecated unused.
	 * @return array{course_id: int, lesson_id: int}|null
	 */
	public function ensureForBuilder( int $quizId, $orphanFactory = null ): ?array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$post = get_post( $quizId );
		if ( ! $post instanceof \WP_Post || PostTypes::QUIZ !== $post->post_type ) {
			return null;
		}

		$courseId = (int) get_post_meta( $quizId, PostTypes::META_COURSE_ID, true );
		$lessonId = (int) get_post_meta( $quizId, PostTypes::META_LESSON_ID, true );

		if ( $lessonId > 0 ) {
			$lesson = get_post( $lessonId );
			if ( $lesson instanceof \WP_Post && PostTypes::LESSON === $lesson->post_type ) {
				// Never resurrect a trashed host lesson into the course.
				if ( 'trash' === $lesson->post_status ) {
					$lessonId = 0;
				} elseif ( $courseId <= 0 ) {
					$courseId = (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true );
				}
			} else {
				$lessonId = 0;
			}
		}

		// Real lesson parent (course optional) — persist and return.
		if ( $lessonId > 0 ) {
			update_post_meta( $quizId, PostTypes::META_LESSON_ID, $lessonId );
			update_post_meta( $quizId, PostTypes::META_COURSE_ID, $courseId );

			return array(
				'course_id' => $courseId,
				'lesson_id' => $lessonId,
			);
		}

		// Unattached quiz: keep course membership if any; never create a fake lesson.
		update_post_meta( $quizId, PostTypes::META_LESSON_ID, 0 );
		update_post_meta( $quizId, PostTypes::META_COURSE_ID, $courseId );

		return array(
			'course_id' => $courseId,
			'lesson_id' => 0,
		);
	}
}
