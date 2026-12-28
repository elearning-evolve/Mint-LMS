<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Admin;

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\PostType\PostTypes;

/**
 * LearnDash-style native editor: persist only on Save draft / Publish.
 *
 * Gutenberg otherwise autosaves auto-drafts into real drafts (they then appear in lists).
 */
final class NativeEditorSaveGuard {

	public function register(): void {
		add_action( 'init', array( $this, 'disableAutosaveSupport' ), 20 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueueBlockEditorGuard' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'dequeueClassicAutosave' ) );
		add_filter( 'block_editor_settings_all', array( $this, 'slowAutosaveInterval' ), 10, 2 );
		add_action( 'wp_ajax_mintlms_discard_auto_draft', array( $this, 'discardAutoDraft' ) );
	}

	public function disableAutosaveSupport(): void {
		foreach ( PostTypes::all() as $postType ) {
			remove_post_type_support( $postType, 'autosave' );
		}
	}

	/**
	 * @param array<string, mixed> $settings Block editor settings.
	 * @param mixed                $context  Editor context.
	 * @return array<string, mixed>
	 */
	public function slowAutosaveInterval( array $settings, $context ): array {
		$post = is_object( $context ) && isset( $context->post ) ? $context->post : null;

		if ( $post instanceof \WP_Post && PostTypes::isContentType( $post->post_type ) ) {
			$settings['autosaveInterval'] = YEAR_IN_SECONDS;
		}

		return $settings;
	}

	public function enqueueBlockEditorGuard(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( null === $screen || ! PostTypes::isContentType( (string) $screen->post_type ) ) {
			return;
		}

		// Prefer query post ID over $GLOBALS['post'] (WPCS / no direct global read).
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only post ID for block-editor localize on already-authorized edit screen.
		$postId = 0;
		if ( isset( $_GET['post'] ) ) {
			$postId = absint( wp_unslash( $_GET['post'] ) );
		} elseif ( isset( $_GET['post_ID'] ) ) {
			$postId = absint( wp_unslash( $_GET['post_ID'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$post     = $postId > 0 ? get_post( $postId ) : null;
		$postId   = $post instanceof \WP_Post ? (int) $post->ID : 0;
		$status   = $post instanceof \WP_Post ? (string) $post->post_status : 'auto-draft';
		$postType = (string) $screen->post_type;
		$ctx      = MintBuilderReturnContext::read( $postId );

		$lessonBuilderUrl = admin_url( 'admin.php?page=mint-lms-lesson-edit&lesson_id=__ID__' );
		if ( 'builder' === $ctx['origin'] && PostTypes::LESSON === $postType && $postId > 0 ) {
			$courseId = (int) get_post_meta( $postId, PostTypes::META_COURSE_ID, true );
			if ( $courseId > 0 ) {
				$lessonBuilderUrl = admin_url(
					'admin.php?page=mint-lms-builder&course_id=' . $courseId . '&lesson_id=__ID__'
				);
			}
		} elseif ( '' === $ctx['from'] && '' === $ctx['origin'] ) {
			// Plain WP lesson open (no Mint round-trip): keep Lessons library chrome.
			$lessonBuilderUrl .= '&from=lessons';
		}
		$lessonBuilderUrl   = MintBuilderReturnContext::appendToUrl( $lessonBuilderUrl, $ctx['from'], $ctx['origin'] );
		$quizBuilderUrl     = add_query_arg(
			'_wpnonce',
			wp_create_nonce( 'mintlms_builder_edit_quiz' ),
			admin_url( 'admin.php?page=mint-lms-edit-quiz&quiz_id=__ID__' )
		);
		$questionBuilderUrl = add_query_arg(
			'_wpnonce',
			wp_create_nonce( 'mintlms_builder_ensure_question' ),
			admin_url( 'admin.php?page=mint-lms-edit-quiz&question_id=__ID__' )
		);
		$quizBuilderUrl     = MintBuilderReturnContext::appendToUrl( $quizBuilderUrl, $ctx['from'], $ctx['origin'] );
		$questionBuilderUrl = MintBuilderReturnContext::appendToUrl( $questionBuilderUrl, $ctx['from'], $ctx['origin'] );

		wp_enqueue_script(
			'mintlms-native-editor-save-guard',
			MINTLMS_URL . 'assets/js/native-editor-save-guard.js',
			array( 'wp-data', 'wp-dom-ready' ),
			MINTLMS_VERSION,
			true
		);

		wp_localize_script(
			'mintlms-native-editor-save-guard',
			'mintLmsNativeEditor',
			array(
				'postId'       => $postId,
				'status'       => $status,
				'postType'     => $postType,
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'discardNonce' => wp_create_nonce( 'mintlms_discard_auto_draft' ),
				'mintFrom'     => $ctx['from'],
				'mintOrigin'   => $ctx['origin'],
				'builderUrls'  => array(
					PostTypes::COURSE   => admin_url( 'admin.php?page=mint-lms-builder&course_id=__ID__' ),
					PostTypes::LESSON   => $lessonBuilderUrl,
					PostTypes::QUIZ     => $quizBuilderUrl,
					PostTypes::QUESTION => $questionBuilderUrl,
				),
			)
		);
	}

	public function dequeueClassicAutosave( string $hookSuffix ): void {
		if ( ! in_array( $hookSuffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( null === $screen || ! PostTypes::isContentType( (string) $screen->post_type ) ) {
			return;
		}

		wp_dequeue_script( 'autosave' );
		wp_deregister_script( 'autosave' );
	}

	public function discardAutoDraft(): void {
		if ( ! check_ajax_referer( 'mintlms_discard_auto_draft', 'nonce', false ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}

		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}

		$postId = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$post   = $postId > 0 ? get_post( $postId ) : null;

		if ( ! $post instanceof \WP_Post || ! PostTypes::isContentType( $post->post_type ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}

		if ( 'auto-draft' !== $post->post_status ) {
			wp_die( '', '', array( 'response' => 200 ) );
		}

		if ( ! current_user_can( 'delete_post', $postId ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}

		wp_delete_post( $postId, true );
		wp_die( '', '', array( 'response' => 200 ) );
	}
}
