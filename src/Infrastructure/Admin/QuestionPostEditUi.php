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
		add_action( 'load-post.php', array( $this, 'presentAdminTitleBeforeEdit' ) );
		add_filter( 'the_posts', array( $this, 'presentAdminTitlesInList' ), 10, 1 );
		add_filter( 'rest_prepare_' . PostTypes::QUESTION, array( $this, 'presentAdminTitleInRest' ), 10, 3 );
		add_action( 'save_post_' . PostTypes::QUESTION, array( $this, 'syncAdminTitleOnSave' ), 20, 3 );
		add_filter( 'enter_title_here', array( $this, 'titlePlaceholder' ), 10, 2 );
		add_filter( 'write_your_story', array( $this, 'classicBodyPlaceholder' ), 10, 2 );
		add_filter( 'block_editor_settings_all', array( $this, 'blockEditorPlaceholders' ), 10, 2 );
		add_action( 'edit_form_after_title', array( $this, 'renderEditorHint' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueueBlockEditorLabels' ) );
	}

	/**
	 * Classic + shared title field: not “Add title”, but Question title (admin label).
	 *
	 * @param string        $placeholder Default title placeholder.
	 * @param \WP_Post|null $post        Post being edited.
	 */
	public function titlePlaceholder( string $placeholder, $post = null ): string {
		if ( $post instanceof \WP_Post && PostTypes::QUESTION === $post->post_type ) {
			return __( 'Question title (for you — not shown to students)', 'mint-lms' );
		}

		return $placeholder;
	}

	/**
	 * Classic editor body placeholder.
	 *
	 * @param string        $placeholder Default body placeholder.
	 * @param \WP_Post|null $post        Post being edited.
	 */
	public function classicBodyPlaceholder( string $placeholder, $post = null ): string {
		if ( $post instanceof \WP_Post && PostTypes::QUESTION === $post->post_type ) {
			return __( 'What students see — write the question text…', 'mint-lms' );
		}

		return $placeholder;
	}

	/**
	 * Block editor title + body placeholders (avoids “description / write your story” feel).
	 *
	 * @param array<string, mixed> $settings Editor settings.
	 * @param mixed                $context  Editor context.
	 * @return array<string, mixed>
	 */
	public function blockEditorPlaceholders( array $settings, $context ): array {
		$post = is_object( $context ) && isset( $context->post ) ? $context->post : null;
		if ( ! $post instanceof \WP_Post || PostTypes::QUESTION !== $post->post_type ) {
			return $settings;
		}

		$settings['titlePlaceholder'] = __( 'Question title (for you — not shown to students)', 'mint-lms' );
		$settings['bodyPlaceholder']  = __( 'What students see — write the question text…', 'mint-lms' );

		return $settings;
	}

	/**
	 * Classic editor: short hint under the title so the body is not mistaken for a description.
	 *
	 * @param \WP_Post $post Post being edited.
	 */
	public function renderEditorHint( \WP_Post $post ): void {
		if ( PostTypes::QUESTION !== $post->post_type ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null !== $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}

		echo '<p class="description mint-lms-question-editor-hint" style="margin:8px 0 12px;">';
		echo esc_html__( 'Below: question text students see in the quiz. The title above is only for your lists and admin.', 'mint-lms' );
		echo '</p>';
	}

	/**
	 * Block editor: always-visible canvas labels (placeholders vanish once text exists).
	 */
	public function enqueueBlockEditorLabels(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || PostTypes::QUESTION !== (string) $screen->post_type ) {
			return;
		}

		$css_path = MINTLMS_PATH . 'assets/css/question-editor-labels.css';
		$js_path  = MINTLMS_PATH . 'assets/js/question-editor-labels.js';
		$css_ver  = is_readable( $css_path ) ? (string) filemtime( $css_path ) : MINTLMS_VERSION;
		$js_ver   = is_readable( $js_path ) ? (string) filemtime( $js_path ) : MINTLMS_VERSION;

		wp_enqueue_style(
			'mintlms-question-editor-labels',
			MINTLMS_URL . 'assets/css/question-editor-labels.css',
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'mintlms-question-editor-labels',
			MINTLMS_URL . 'assets/js/question-editor-labels.js',
			array( 'wp-dom-ready', 'wp-data' ),
			$js_ver,
			true
		);

		wp_localize_script(
			'mintlms-question-editor-labels',
			'mintLmsQuestionEditor',
			array(
				'titleLabel' => __( 'Question title — for your lists (students do not see this)', 'mint-lms' ),
				'bodyLabel'  => __( 'Question text — what students see in the quiz', 'mint-lms' ),
				'notice'     => __( 'Question title is only for you. The text below the title is what students see when they take the quiz.', 'mint-lms' ),
			)
		);
	}

	/**
	 * Show the Mint admin title on the editor GET without writing the post.
	 */
	public function presentAdminTitleBeforeEdit(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only editor load; persistence happens on save.
		$postId = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( $postId <= 0 || ! current_user_can( 'edit_post', $postId ) ) {
			return;
		}

		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post || PostTypes::QUESTION !== $post->post_type ) {
			return;
		}

		$this->applyPresentedTitle( $post );
	}

	/**
	 * Show Mint admin titles in the native Questions list without writing.
	 *
	 * @param list<\WP_Post>|mixed $posts Query posts.
	 * @return list<\WP_Post>|mixed
	 */
	public function presentAdminTitlesInList( $posts ) {
		if ( ! is_admin() || ! is_array( $posts ) ) {
			return $posts;
		}

		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post || PostTypes::QUESTION !== $post->post_type ) {
				continue;
			}
			if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
				continue;
			}
			$this->applyPresentedTitle( $post );
		}

		return $posts;
	}

	/**
	 * Block editor loads the question over REST GET; present the admin title without a write.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Question post.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public function presentAdminTitleInRest( $response, $post, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post ) {
			return $response;
		}
		if ( ! $request instanceof \WP_REST_Request || 'GET' !== $request->get_method() ) {
			return $response;
		}
		if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
			return $response;
		}

		$presented = PostTypes::presentedQuestionAdminFields( (int) $post->ID );
		if ( null === $presented ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}

		if ( isset( $data['title'] ) && is_array( $data['title'] ) ) {
			$data['title']['raw']      = $presented['title'];
			$data['title']['rendered'] = $presented['title'];
		}
		if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
			$data['content']['raw'] = $presented['content'];
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Persist the admin title after a nonce-protected question save.
	 *
	 * @param int      $postId Post ID.
	 * @param \WP_Post $post   Saved post.
	 * @param bool     $update Whether this is an update.
	 */
	public function syncAdminTitleOnSave( int $postId, \WP_Post $post, bool $update ): void {
		unset( $update );

		if ( wp_is_post_autosave( $postId ) || wp_is_post_revision( $postId ) ) {
			return;
		}
		if ( PostTypes::QUESTION !== $post->post_type || ! current_user_can( 'edit_post', $postId ) ) {
			return;
		}

		PostTypes::syncQuestionAdminTitle( $postId );
	}

	/**
	 * Mutate the in-memory post for this request only.
	 */
	private function applyPresentedTitle( \WP_Post $post ): void {
		$presented = PostTypes::presentedQuestionAdminFields( (int) $post->ID );
		if ( null === $presented ) {
			return;
		}

		$post->post_title   = $presented['title'];
		$post->post_content = $presented['content'];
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

		$ctx    = MintBuilderReturnContext::read( $questionId );
		$quizId = ( new QuestionLinkResolver() )->findQuizId( $questionId );

		$url = admin_url( 'admin.php?page=mint-lms-edit-quiz&question_id=' . $questionId );
		if ( $quizId > 0 ) {
			$url = add_query_arg( 'quiz_id', $quizId, $url );
		}

		// Always nonce: ensureForBuilder / quiz meta repair may write even when already linked.
		$url = wp_nonce_url( $url, 'mintlms_builder_ensure_question' );

		return MintBuilderReturnContext::appendToUrl( $url, $ctx['from'], $ctx['origin'] );
	}
}
