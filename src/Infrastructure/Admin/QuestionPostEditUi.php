<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Admin;

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Infrastructure\PostType\QuestionLinkResolver;

/**
 * Native WP question editor (Gutenberg / classic) ↔ Mint question builder.
 *
 * Default Add New / Edit surface is WordPress. Mint builder opens via sidebar link.
 */
final class QuestionPostEditUi {

	public function register(): void {
		add_filter( 'use_block_editor_for_post_type', array( $this, 'enableBlockEditor' ), 10, 2 );
		add_action( 'add_meta_boxes', array( $this, 'registerBuilderMetaBox' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'renderSubmitBoxLink' ) );
		add_action( 'load-post.php', array( $this, 'repairAdminTitleBeforeEdit' ) );
		add_action( 'admin_init', array( $this, 'repairAdminTitlesOnQuestionsList' ) );
	}

	/**
	 * Before WP editor loads, force post_title to the Mint title name (LearnDash-style).
	 */
	public function repairAdminTitleBeforeEdit(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post ID on already-authorized edit screen.
		$postId = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( $postId <= 0 ) {
			return;
		}

		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post || PostTypes::QUESTION !== $post->post_type ) {
			return;
		}

		PostTypes::syncQuestionAdminTitle( $postId );
	}

	/**
	 * Repair mismatched titles when viewing the native Questions list table.
	 */
	public function repairAdminTitlesOnQuestionsList(): void {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		// Screen is not always ready on admin_init; use query args (same as WP list table).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		$postType = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( PostTypes::QUESTION !== $postType ) {
			return;
		}
		// Skip when a specific post is open (handled by repairAdminTitleBeforeEdit).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['post'] ) || isset( $_GET['action'] ) ) {
			return;
		}
		unset( $page );

		$query = new \WP_Query(
			array(
				'post_type'              => PostTypes::QUESTION,
				'post_status'            => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page'         => 100,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $query->posts as $questionId ) {
			PostTypes::syncQuestionAdminTitle( (int) $questionId );
		}
	}

	/**
	 * @param bool   $use_block_editor Whether the post type uses the block editor.
	 * @param string $post_type        Post type slug.
	 */
	public function enableBlockEditor( bool $use_block_editor, string $post_type ): bool {
		if ( PostTypes::QUESTION === $post_type ) {
			return true;
		}

		return $use_block_editor;
	}

	public function registerBuilderMetaBox(): void {
		add_meta_box(
			'mintlms-question-builder-link',
			__( 'Mint LMS', 'mint-lms' ),
			array( $this, 'renderBuilderMetaBox' ),
			PostTypes::QUESTION,
			'side',
			'high'
		);
	}

	/**
	 * @param \WP_Post $post Post being edited.
	 */
	public function renderBuilderMetaBox( \WP_Post $post ): void {
		NativeBuilderGate::render(
			$post,
			array(
				'pending' => __( 'Save the question as a draft or publish it first, then open it in Mint LMS Builder.', 'mint-lms' ),
				'label'   => __( 'Open Question In Mint LMS Builder', 'mint-lms' ),
				'url'     => self::questionBuilderUrl( (int) $post->ID ),
			)
		);
	}

	public function renderSubmitBoxLink( \WP_Post $post ): void {
		if ( PostTypes::QUESTION !== $post->post_type || $post->ID <= 0 ) {
			return;
		}

		echo '<div class="misc-pub-section mint-lms-question-submitbox">';
		NativeBuilderGate::render(
			$post,
			array(
				'pending' => __( 'Save the question as a draft or publish it first, then open it in Mint LMS Builder.', 'mint-lms' ),
				'label'   => __( 'Open Question In Mint LMS Builder', 'mint-lms' ),
				'url'     => self::questionBuilderUrl( (int) $post->ID ),
			)
		);
		echo '</div>';
	}

	/**
	 * Routes through the quiz resolver with question_id so Mint opens the question surface.
	 */
	public static function questionBuilderUrl( int $questionId ): string {
		if ( $questionId <= 0 ) {
			return PostTypes::listUrl( PostTypes::QUESTION );
		}

		$quizId = ( new QuestionLinkResolver() )->findQuizId( $questionId );

		if ( $quizId <= 0 ) {
			return admin_url( 'admin.php?page=mint-lms-edit-quiz&question_id=' . $questionId );
		}

		return admin_url(
			'admin.php?page=mint-lms-edit-quiz&quiz_id=' . $quizId
			. '&question_id=' . $questionId
		);
	}
}
