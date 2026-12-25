<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

/**
 * Instructor lesson preview — S3B student-style lesson page.
 *
 * @var array<string, mixed> $preview
 */
$preview             = $preview;
$quizzes             = is_array( $preview['quizzes'] ?? null ) ? $preview['quizzes'] : array();
$courseTitle         = trim( (string) ( $preview['courseTitle'] ?? '' ) );
$lessonTitle         = trim( (string) ( $preview['title'] ?? '' ) );
$authorName          = trim( (string) ( $preview['authorName'] ?? '' ) );
$lessonBody          = trim( (string) ( $preview['content'] ?? '' ) );
$previousLessonTitle = trim( (string) ( $preview['previousLessonTitle'] ?? '' ) );
$featuredUrl         = is_string( $featuredUrl ?? null ) ? $featuredUrl : '';
$courseUrl           = is_string( $courseUrl ?? null ) ? $courseUrl : '';
$previousUrl         = is_string( $previousUrl ?? null ) ? $previousUrl : '';
$nextLessonUrl       = is_string( $nextLessonUrl ?? null ) ? $nextLessonUrl : '';
$nextQuizUrl         = is_string( $nextQuizUrl ?? null ) ? $nextQuizUrl : '';
$quizUrls            = is_array( $quizUrls ?? null ) ? $quizUrls : array();
$courseHasDrafts     = ! empty( $courseHasDrafts ?? false );
$displayLesson       = '' !== $lessonTitle ? $lessonTitle : __( 'Untitled lesson', 'mint-lms' );
unset( $nextQuizUrl ); // Quizzes are started from the list below — not a single "Next Quiz".
?>

<div class="mint-s3b-wrap">
	<article class="mint-s3-hero mint-s3-hero--wide">
		<div class="mint-s3b-kicker"><?php esc_html_e( 'Lesson preview', 'mint-lms' ); ?></div>
		<h1 class="mint-s3b-title"><?php echo esc_html( $displayLesson ); ?></h1>

		<?php if ( '' !== $featuredUrl ) : ?>
			<div class="mint-s3b-media-frame">
				<div class="mint-s3b-media">
					<img src="<?php echo esc_url( $featuredUrl ); ?>" alt="<?php echo esc_attr( $displayLesson ); ?>" />
				</div>
			</div>
		<?php endif; ?>

		<?php if ( '' !== $authorName ) : ?>
			<div class="mint-s3b-author">
				<?php esc_html_e( 'Written by', 'mint-lms' ); ?>
				<span class="mint-underline"><?php echo esc_html( $authorName ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( '' !== $courseTitle || '' !== $displayLesson ) : ?>
			<div class="mint-s3b-progress-row">
				<div class="mint-s3b-progress">
					<div class="mint-s3b-progress__crumb">
						<?php if ( '' !== $courseTitle ) : ?>
							<?php if ( '' !== $courseUrl ) : ?>
								<a href="<?php echo esc_url( $courseUrl ); ?>" class="mint-s3b-progress__crumb-link"><?php echo esc_html( $courseTitle ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $courseTitle ); ?>
							<?php endif; ?>
							<span aria-hidden="true"> › </span>
						<?php endif; ?>
						<?php echo esc_html( $displayLesson ); ?>
					</div>
					<div class="mint-s3b-progress__badge"><?php esc_html_e( 'In progress', 'mint-lms' ); ?></div>
				</div>
			</div>
		<?php endif; ?>
	</article>

	<section class="mint-s3-content">
		<div>
			<h2 class="mint-m-0 mint-text-xl mint-font-semibold mint-tracking-[-0.02em] mint-text-ink"><?php esc_html_e( 'Lesson content', 'mint-lms' ); ?></h2>
			<p class="mint-m-0 mint-mt-1 mint-text-sm mint-text-[#33334A]"><?php esc_html_e( 'Read the lesson, then open a quiz to review its questions.', 'mint-lms' ); ?></p>
		</div>

		<?php if ( '' !== $lessonBody ) : ?>
			<div class="mint-s3-desc-card">
				<div class="mint-course-overview__description mint-rich-text mint-text-[15px] mint-leading-6 mint-text-[#33334A] [&_p]:mint-mb-3 [&_p:last-child]:mint-mb-0">
					<?php echo \MintLMS\Infrastructure\Security\OutputKses::studentRichText( wpautop( $lessonBody ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted student rich text. ?>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( array() === $quizzes ) : ?>
			<div class="mint-s3-empty"><?php esc_html_e( 'No quizzes attached to this lesson yet.', 'mint-lms' ); ?></div>
		<?php else : ?>
			<?php
			$quizCount  = count( $quizzes );
			$lessonMeta = sprintf(
				/* translators: %d: quiz count */
				_n( '%d quiz', '%d quizzes', $quizCount, 'mint-lms' ),
				$quizCount
			);
			$mintContentLessonQuizzes = array();
			foreach ( $quizzes as $quiz ) {
				$quizTitle     = (string) ( $quiz['title'] ?? __( 'Quiz', 'mint-lms' ) );
				$quizId        = (int) ( $quiz['id'] ?? 0 );
				$quizPreview   = $quizId > 0 && isset( $quizUrls[ $quizId ] ) ? (string) $quizUrls[ $quizId ] : '';
				$questions     = is_array( $quiz['questions'] ?? null ) ? $quiz['questions'] : array();
				$questionCount = count( $questions );
				$quizMeta      = trim( (string) ( $quiz['meta'] ?? '' ) );
				if ( '' === $quizMeta ) {
					$quizMeta = sprintf(
						/* translators: %d: question count */
						_n( '%d question', '%d questions', $questionCount, 'mint-lms' ),
						$questionCount
					);
				}
				$questionRows = array();
				foreach ( $questions as $question ) {
					$questionRows[] = array(
						'text'    => is_array( $question ) ? (string) ( $question['text'] ?? '' ) : '',
						'isDraft' => false,
					);
				}
				$mintContentLessonQuizzes[] = array(
					'title'      => $quizTitle,
					'url'        => $quizPreview,
					'startUrl'   => $quizPreview,
					'meta'       => $quizMeta,
					'canExpand'  => true,
					'open'       => true,
					'questions'  => $questionRows,
					'showDrafts' => false,
				);
			}
			$mintContentLessonTitle       = $displayLesson;
			$mintContentLessonUrl         = '';
			$mintContentLessonMeta        = $lessonMeta;
			$mintContentLessonDraft       = false;
			$mintContentLessonCanExpand   = true;
			$mintContentLessonOpen        = true;
			$mintContentLessonLocked      = false;
			$mintContentLessonTip         = '';
			$mintContentLessonTitleButton = '';
			?>
			<div class="mint-s3-curriculum">
				<?php require MINTLMS_PATH . 'templates/student/partials/content-lesson.php'; ?>
			</div>
		<?php endif; ?>

		<div class="mint-s3b-nav">
			<?php if ( '' !== $previousUrl ) : ?>
				<a href="<?php echo esc_url( $previousUrl ); ?>" class="mint-s3b-nav__prev">‹ <?php esc_html_e( 'Previous Lesson', 'mint-lms' ); ?></a>
			<?php else : ?>
				<span></span>
			<?php endif; ?>

			<?php if ( '' !== $courseUrl ) : ?>
				<div class="mint-s3b-nav__back-wrap">
					<a href="<?php echo esc_url( $courseUrl ); ?>" class="mint-s3b-nav__back"><?php esc_html_e( 'Back to Course', 'mint-lms' ); ?></a>
					<?php if ( $courseHasDrafts ) : ?>
						<p class="mint-s3b-nav__draft-note"><?php esc_html_e( 'Draft items are hidden on the course page until you publish them.', 'mint-lms' ); ?></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<span></span>
			<?php endif; ?>

			<?php if ( '' !== $nextLessonUrl ) : ?>
				<a href="<?php echo esc_url( $nextLessonUrl ); ?>" class="mint-s3b-nav__next"><?php esc_html_e( 'Next Lesson', 'mint-lms' ); ?> ›</a>
			<?php else : ?>
				<span></span>
			<?php endif; ?>
		</div>

		<?php if ( '' !== $previousUrl && '' !== $previousLessonTitle ) : ?>
			<div class="mint-s3b-nav__hint">— <?php echo esc_html( $previousLessonTitle ); ?></div>
		<?php endif; ?>
	</section>
</div>
