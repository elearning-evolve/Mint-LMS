<?php
declare(strict_types=1);

namespace MintLMS\Frontend;

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\Setup\PageSettings;

final class StudentAssetLoader {

	private const ENQUEUE_PRIORITY = 999;

	/** @var list<string> */
	private const SHORTCODES = array(
		'mint_lms_dashboard',
		'mint_lms_my_courses',
		'mint_lms_catalog',
		'mint_lms_course',
		'mint_lms_player',
		'mint_lms_certificate',
	);

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueueStudentAssets' ), self::ENQUEUE_PRIORITY );
	}

	public function enqueueStudentAssets(): void {
		if ( ! $this->shouldEnqueueStudentAssets() ) {
			return;
		}

		wp_enqueue_style(
			'mint-lms-student-font',
			'https://api.fontshare.com/v2/css?f%5B%5D=general-sans@400,500,600,700&display=swap',
			array(),
			null // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Third-party font CDN.
		);

		wp_enqueue_style(
			'mint-lms-student',
			MINTLMS_URL . 'assets/dist/student.css',
			array( 'mint-lms-student-font' ),
			MINTLMS_VERSION
		);

		wp_add_inline_style(
			'mint-lms-student',
			'#mint-lms-root.mint-lms-student{isolation:isolate;position:relative;z-index:0}'
		);

		wp_enqueue_script(
			'mint-lms-student',
			MINTLMS_URL . 'assets/dist/student.js',
			array(),
			MINTLMS_VERSION,
			true
		);

		wp_localize_script(
			'mint-lms-student',
			'mintLmsStudent',
			array(
				'restUrl' => esc_url_raw( rest_url( 'mintlms/v1' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'markComplete'             => __( 'Mark complete', 'mint-lms' ),
					'completed'                => __( 'Completed', 'mint-lms' ),
					'marking'                  => __( 'Saving…', 'mint-lms' ),
					'completeError'            => __( 'Could not mark lesson complete.', 'mint-lms' ),
					'studentPreviewNotSaved'   => __( 'Student preview does not save progress.', 'mint-lms' ),
					'courseComplete'           => __( 'Course complete!', 'mint-lms' ),
					'continue'                 => __( 'Continue', 'mint-lms' ),
					'finishCourse'             => __( 'Finish course', 'mint-lms' ),
					'finishCourseHint'         => __( 'This was the last lesson. Open your course complete page.', 'mint-lms' ),
					'quizRequired'             => __( 'Pass the quiz before marking this lesson complete.', 'mint-lms' ),
					'startQuiz'                => __( 'Start Quiz', 'mint-lms' ),
					'nextLesson'               => __( 'Next lesson', 'mint-lms' ),
					'watchVideo'               => __( 'Watch the lesson video first.', 'mint-lms' ),
					'submitQuiz'               => __( 'Submit quiz', 'mint-lms' ),
					'submittingQuiz'           => __( 'Submitting…', 'mint-lms' ),
					'quizPassed'               => __( 'Quiz passed! You can now mark this lesson complete.', 'mint-lms' ),
					'quizPassedOnly'           => __( 'Quiz passed.', 'mint-lms' ),
					'quizPreviewPassed'        => __( 'Preview passed. This attempt was not saved.', 'mint-lms' ),
					'quizPreviewNotSaved'      => __( 'Preview only. Results are not recorded.', 'mint-lms' ),
					'quizFailed'               => __( 'Quiz not passed.', 'mint-lms' ),
					'quizRetry'                => __( 'Review the lesson and try again.', 'mint-lms' ),
					'quizSubmitError'          => __( 'Could not submit quiz.', 'mint-lms' ),
					'quizPending'              => __( 'Submitted. Essay answers need grading.', 'mint-lms' ),
					'quizEssayPending'         => __( 'Your essays are waiting for your instructor. You can continue once they are graded.', 'mint-lms' ),
					'quizEssayRetake'          => __( 'Retake the quiz to submit your essays.', 'mint-lms' ),
					// translators: %d: quiz pass mark as a percentage.
					'quizNeedPass'             => __( 'You need %d%% to pass.', 'mint-lms' ),
					'quizTimeRanOut'           => __( 'Time ran out', 'mint-lms' ),
					// translators: %d: number of quiz attempts allowed.
					'quizAttemptsUsed'         => __( 'You have used all %d attempts.', 'mint-lms' ),
					'quizTimeLeft'             => __( 'Time left', 'mint-lms' ),
					'essayPreviewUnscored'     => __( 'Essay answers are not scored until you enroll.', 'mint-lms' ),
					'essayPreviewUnscoredHint' => __( 'Enroll in this course to submit essay answers for review.', 'mint-lms' ),
					'answerRequired'           => __( 'Answer this question before continuing.', 'mint-lms' ),
					'correct'                  => __( 'Correct', 'mint-lms' ),
					'incorrect'                => __( 'Incorrect', 'mint-lms' ),
					'pending'                  => __( 'Pending', 'mint-lms' ),
					'restartQuiz'              => __( 'Restart Quiz', 'mint-lms' ),
					'viewQuestions'            => __( 'View Questions', 'mint-lms' ),
					'hideQuestions'            => __( 'Hide Questions', 'mint-lms' ),
					'quizKicker'               => __( 'Quiz', 'mint-lms' ),
					'questionKicker'           => __( 'Question', 'mint-lms' ),
					'resultsKicker'            => __( 'Results', 'mint-lms' ),
					'untitledQuestion'         => __( 'Untitled question', 'mint-lms' ),
					'multipleChoice'           => __( 'Multiple choice', 'mint-lms' ),
					'selectAll'                => __( 'Select all that apply.', 'mint-lms' ),
					'trueFalse'                => __( 'True / False', 'mint-lms' ),
					'essay'                    => __( 'Essay', 'mint-lms' ),
					'essayAwaiting'            => __( 'Awaiting instructor review', 'mint-lms' ),
					'essayAwaitingHint'        => __( 'This written answer is not auto-scored. An instructor will read it and mark it.', 'mint-lms' ),
					'essayGradedOk'            => __( 'Instructor marked this correct', 'mint-lms' ),
					'essayGradedFail'          => __( 'Instructor marked this incorrect', 'mint-lms' ),
					'essayGradedHint'          => __( 'This essay has been graded.', 'mint-lms' ),
					'essayYourAnswer'          => __( 'Your written answer', 'mint-lms' ),
					'essayEmpty'               => __( 'No answer submitted.', 'mint-lms' ),
					'essayFileSubmitted'       => __( 'File uploaded for review.', 'mint-lms' ),
					'chooseFile'               => __( 'Choose file', 'mint-lms' ),
					'uploading'                => __( 'Uploading…', 'mint-lms' ),
					'uploadError'              => __( 'Could not upload file.', 'mint-lms' ),
					'essayEnrolRequired'       => __( 'Enroll in this course to upload your essay.', 'mint-lms' ),
					'trueLabel'                => __( 'True', 'mint-lms' ),
					'falseLabel'               => __( 'False', 'mint-lms' ),
					// translators: 1: answered count, 2: question count.
					'questionsAnswered'        => __( '%1$s of %2$s questions answered', 'mint-lms' ),
					'reviewSaved'              => __( 'Thanks. Your review was saved.', 'mint-lms' ),
					'reviewError'              => __( 'Could not save review.', 'mint-lms' ),
					'reviewStarsRequired'      => __( 'Select a star rating before submitting your review.', 'mint-lms' ),
					'opensInNewTab'            => __( 'Opens in a new tab', 'mint-lms' ),
				),
			)
		);
	}

	private function shouldEnqueueStudentAssets(): bool {
		if ( is_admin() ) {
			return false;
		}

		$previewMode = isset( $_GET['mint_preview'] ) ? sanitize_key( (string) wp_unslash( $_GET['mint_preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $previewMode, array( 'lesson', 'quiz', 'question' ), true ) ) {
			return true;
		}

		if ( isset( $_GET['mint_lesson'] ) || isset( $_GET['mint_quiz'] ) || isset( $_GET['mint_course'] ) || isset( $_GET['mintlms_course'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		$post = get_post();

		if ( null === $post ) {
			return false;
		}

		$pageSettings = new PageSettings();
		$mintPageIds  = array_filter(
			array(
				$pageSettings->getDashboardPageId(),
				$pageSettings->getCatalogPageId(),
				$pageSettings->getPlayerPageId(),
			)
		);

		if ( in_array( (int) $post->ID, $mintPageIds, true ) ) {
			return true;
		}

		$content = (string) $post->post_content;

		foreach ( self::SHORTCODES as $shortcode ) {
			if ( has_shortcode( $content, $shortcode ) ) {
				return true;
			}
		}

		return str_contains( $content, 'mint_lms_' );
	}
}
