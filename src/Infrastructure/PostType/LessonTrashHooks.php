<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\PostType;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\QuizLifecycleInterface;

/**
 * Cascade quiz/question trash when a lesson is moved to trash via native WP
 * (Posts list, bulk actions, etc.) — not only via Mint's ContentPostListController.
 */
final class LessonTrashHooks {

	public function __construct(
		private QuizLifecycleInterface $quizLifecycle,
	) {
	}

	public function register(): void {
		add_action( 'trashed_post', array( $this, 'onTrashedPost' ), 10, 1 );
	}

	/**
	 * @param int $postId Trashed post ID.
	 */
	public function onTrashedPost( int $postId ): void {
		if ( $postId <= 0 || PostTypes::LESSON !== get_post_type( $postId ) ) {
			return;
		}

		$this->quizLifecycle->onLessonTrashed( $postId );
	}
}
