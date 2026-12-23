<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Admin;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Course\Dto\CreateCourseDto;
use MintLMS\Domain\Course\EnrollmentType;
use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Infrastructure\Setup\PageSettings;
use MintLMS\Plugin;

final class CourseBuilderPage {

	private const CREATE_NONCE_ACTION = 'mint_lms_create_course';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'registerPages' ) );
		add_action( 'load-admin_page_mint-lms-course-new', array( $this, 'createAndRedirect' ) );
		// Redirect before admin chrome prints (avoid headers-already-sent without output buffering).
		add_action( 'load-admin_page_mint-lms-builder', array( $this, 'maybeRedirectBuilder' ) );
		add_action( 'load-admin_page_mint-lms-course-edit', array( $this, 'maybeRedirectEdit' ) );
		add_action( 'load-admin_page_mint-lms-lesson-edit', array( $this, 'maybeRedirectLessonEdit' ) );
	}

	/**
	 * Blank native WP Course editor (empty title).
	 * Menu nopriv for users without edit_posts is cleared in AdminAccessGuard.
	 */
	public static function newCourseUrl(): string {
		return admin_url( 'post-new.php?post_type=' . PostTypes::COURSE );
	}

	/**
	 * Create a draft titled "Untitled Course", then open the native WP editor.
	 * Used by empty-dashboard “Create your first course”.
	 */
	public static function titledCourseUrl(): string {
		return wp_nonce_url(
			admin_url( 'admin.php?page=mint-lms-course-new' ),
			self::CREATE_NONCE_ACTION
		);
	}

	/**
	 * Same destination as titledCourseUrl(), without HTML `&amp;` encoding.
	 * wp_safe_redirect() must not receive an href-escaped URL.
	 */
	public static function titledCourseRedirectUrl(): string {
		return add_query_arg(
			'_wpnonce',
			wp_create_nonce( self::CREATE_NONCE_ACTION ),
			admin_url( 'admin.php?page=mint-lms-course-new' )
		);
	}

	public function registerPages(): void {
		add_submenu_page(
			'',
			__( 'Course Builder', 'mint-lms' ),
			__( 'Course Builder', 'mint-lms' ),
			'edit_mintlms_courses',
			'mint-lms-builder',
			array( $this, 'renderBuilder' )
		);

		add_submenu_page(
			'',
			__( 'Edit Course', 'mint-lms' ),
			__( 'Edit Course', 'mint-lms' ),
			'edit_mintlms_courses',
			'mint-lms-course-edit',
			array( $this, 'renderEdit' )
		);

		add_submenu_page(
			'',
			__( 'New Course', 'mint-lms' ),
			__( 'New Course', 'mint-lms' ),
			'edit_mintlms_courses',
			'mint-lms-course-new',
			array( $this, 'renderNew' )
		);

		add_submenu_page(
			'',
			__( 'Edit Lesson', 'mint-lms' ),
			__( 'Edit Lesson', 'mint-lms' ),
			'edit_mintlms_courses',
			'mint-lms-lesson-edit',
			array( $this, 'renderLessonEdit' )
		);
	}

	/**
	 * Create a draft course and send the user to Course settings.
	 */
	public function createAndRedirect(): void {
		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			wp_die( esc_html__( 'You do not have permission to create courses.', 'mint-lms' ) );
		}

		check_admin_referer( self::CREATE_NONCE_ACTION );

		$coursesUrl = PostTypes::listUrl( PostTypes::COURSE );

		try {
			$enrollmentRaw = ( new PageSettings() )->getDefaultEnrollment();
			$enrollment    = EnrollmentType::tryFrom( $enrollmentRaw ) ?? EnrollmentType::Free;

			$course = Plugin::courseService()->create(
				new CreateCourseDto(
					__( 'Untitled Course', 'mint-lms' ),
					null,
					'',
					null,
					$enrollment,
				),
				get_current_user_id()
			);

			wp_safe_redirect(
				admin_url( 'post.php?post=' . (int) $course->id . '&action=edit' )
			);
			exit;
		} catch ( \Throwable ) {
			wp_safe_redirect( add_query_arg( 'mint_create_error', '1', $coursesUrl ) );
			exit;
		}
	}

	public function renderNew(): void {
		// createAndRedirect() runs on load-*; this is only a fallback if that hook is skipped.
		$this->createAndRedirect();
	}

	public function maybeRedirectBuilder(): void {
		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			return;
		}

		$courseId = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $courseId <= 0 ) {
			wp_safe_redirect( PostTypes::listUrl( PostTypes::COURSE ) );
			exit;
		}
	}

	public function maybeRedirectEdit(): void {
		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			return;
		}

		$courseId = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $courseId <= 0 ) {
			wp_safe_redirect( PostTypes::listUrl( PostTypes::COURSE ) );
			exit;
		}

		// Course Settings lives on the builder shell (?view=settings) so Settings / Builder /
		// Hierarchy switch without a full page reload.
		wp_safe_redirect(
			admin_url(
				'admin.php?page=mint-lms-builder&course_id=' . $courseId . '&view=settings'
			)
		);
		exit;
	}

	public function maybeRedirectLessonEdit(): void {
		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			return;
		}

		$lessonId   = isset( $_GET['lesson_id'] ) ? absint( $_GET['lesson_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$quizId     = isset( $_GET['quiz_id'] ) ? absint( $_GET['quiz_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$questionId = isset( $_GET['question_id'] ) ? absint( $_GET['question_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only Overview shell flag.
		$view       = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : '';
		$isOverview = $this->isLessonEditOverviewView( $view );

		// Unattached quiz/question library editors (lesson_id = 0) stay on this page.
		// SPA Quizzes/Questions/Lessons Overview also uses this shell with ?view= and no content id.
		if ( $lessonId <= 0 ) {
			if ( $quizId > 0 || $questionId > 0 || $isOverview ) {
				return;
			}
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only chrome.
			$from = isset( $_GET['from'] )
				? MintBuilderReturnContext::sanitizeFrom( sanitize_text_field( wp_unslash( $_GET['from'] ) ) )
				: '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( 'quizzes' === $from ) {
				wp_safe_redirect( PostTypes::listUrl( PostTypes::QUIZ ) );
			} elseif ( 'questions' === $from ) {
				wp_safe_redirect( PostTypes::listUrl( PostTypes::QUESTION ) );
			} else {
				wp_safe_redirect( PostTypes::listUrl( PostTypes::LESSON ) );
			}
			exit;
		}

		$courseId = (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true );
		if ( $courseId <= 0 ) {
			return;
		}

		// Prefer mint_* (WP round-trip) then plain from/origin.
		$ctx    = MintBuilderReturnContext::read( $lessonId );
		$from   = $ctx['from'];
		$origin = $ctx['origin'];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect chrome.
		if ( '' === $from && isset( $_GET['from'] ) ) {
			$from = MintBuilderReturnContext::sanitizeFrom( sanitize_text_field( wp_unslash( $_GET['from'] ) ) );
		}
		if ( '' === $origin && isset( $_GET['origin'] ) ) {
			$origin = MintBuilderReturnContext::sanitizeOrigin( sanitize_text_field( wp_unslash( $_GET['origin'] ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Full Course hierarchy only for origin=builder. Lesson/Quiz/Question entry keeps library from=.
		if ( 'builder' === $origin ) {
			$from = '';
		} elseif ( '' === $from ) {
			if ( 'quiz' === $origin ) {
				$from = 'quizzes';
			} elseif ( 'question' === $origin ) {
				$from = 'questions';
			} else {
				$from = 'lessons';
			}
		}

		$url = 'admin.php?page=mint-lms-builder&course_id=' . $courseId
			. '&lesson_id=' . $lessonId;
		if ( '' !== $from ) {
			$url .= '&from=' . rawurlencode( $from );
		}
		if ( '' !== $origin ) {
			$url .= '&origin=' . rawurlencode( $origin );
		}
		// Preserve Overview / Settings / Hierarchy so refresh does not drop the active shell.
		if ( $isOverview || in_array( $view, array( 'settings', 'tree' ), true ) ) {
			$url .= '&view=' . rawurlencode( $view );
		}
		if ( isset( $_GET['settings'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$settingsView = sanitize_key( wp_unslash( (string) $_GET['settings'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $settingsView, array( 'lesson', 'quiz' ), true ) ) {
				$url .= '&settings=' . rawurlencode( $settingsView );
			}
		}
		if ( isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$url .= '&tab=' . sanitize_key( wp_unslash( (string) $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( isset( $_GET['quiz_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$url .= '&quiz_id=' . absint( $_GET['quiz_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( isset( $_GET['question_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$url .= '&question_id=' . absint( $_GET['question_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		wp_safe_redirect( admin_url( $url ) );
		exit;
	}

	/**
	 * SPA Overview shells on mint-lms-lesson-edit (?view=quizzes|questions|lessons|sections).
	 */
	private function isLessonEditOverviewView( string $view ): bool {
		return in_array( $view, array( 'quizzes', 'questions', 'lessons', 'sections' ), true );
	}

	public function renderBuilder(): void {
		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			wp_die( esc_html__( 'You do not have permission to access the course builder.', 'mint-lms' ) );
		}

		$courseId = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $courseId <= 0 ) {
			wp_die( esc_html__( 'Course not found.', 'mint-lms' ) );
		}

		$renderer = new ViewRenderer();
		$renderer->echo(
			'admin/courses/builder',
			array(
				'renderer' => $renderer,
				'courseId' => $courseId,
			)
		);
	}

	public function renderEdit(): void {
		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit courses.', 'mint-lms' ) );
		}

		$courseId = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $courseId <= 0 ) {
			wp_die( esc_html__( 'Course not found.', 'mint-lms' ) );
		}

		$renderer = new ViewRenderer();
		$renderer->echo(
			'admin/courses/edit',
			array(
				'renderer' => $renderer,
				'courseId' => $courseId,
			)
		);
	}

	public function renderLessonEdit(): void {
		if ( ! current_user_can( 'edit_mintlms_courses' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit lessons.', 'mint-lms' ) );
		}

		$lessonId   = isset( $_GET['lesson_id'] ) ? absint( $_GET['lesson_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$quizId     = isset( $_GET['quiz_id'] ) ? absint( $_GET['quiz_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$questionId = isset( $_GET['question_id'] ) ? absint( $_GET['question_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only Overview shell flag.
		$view       = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : '';
		$isOverview = $this->isLessonEditOverviewView( $view );

		// Standalone lesson, unattached quiz/question, or SPA Overview (?view=) with no content id.
		if ( $lessonId <= 0 && $quizId <= 0 && $questionId <= 0 && ! $isOverview ) {
			wp_die( esc_html__( 'Lesson not found.', 'mint-lms' ) );
		}

		// Linked lessons redirect on load-*; standalone lessons / library quizzes render here.
		$renderer = new ViewRenderer();
		$renderer->echo(
			'admin/layout-builder',
			array(
				'content' => $renderer->render(
					'admin/courses/_builder-content',
					array(
						'renderer' => $renderer,
						'courseId' => 0,
						'lessonId' => $lessonId,
					)
				),
			)
		);
	}
}
