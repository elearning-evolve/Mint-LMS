<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$mintContentLessonTitle       = is_string( $mintContentLessonTitle ?? null ) ? $mintContentLessonTitle : '';
$mintContentLessonUrl         = is_string( $mintContentLessonUrl ?? null ) ? $mintContentLessonUrl : '';
$mintContentLessonMeta        = is_string( $mintContentLessonMeta ?? null ) ? $mintContentLessonMeta : '';
$mintContentLessonDraft       = ! empty( $mintContentLessonDraft );
$mintContentLessonPreview     = ! empty( $mintContentLessonPreview );
$mintContentLessonCanExpand   = ! empty( $mintContentLessonCanExpand );
$mintContentLessonOpen        = ! empty( $mintContentLessonOpen );
$mintContentLessonLocked      = ! empty( $mintContentLessonLocked );
$mintContentLessonTip         = is_string( $mintContentLessonTip ?? null ) ? $mintContentLessonTip : '';
$mintContentLessonShowTip     = ! isset( $mintContentLessonShowTip ) || ! empty( $mintContentLessonShowTip );
$mintContentLessonTitleButton = is_string( $mintContentLessonTitleButton ?? null ) ? $mintContentLessonTitleButton : '';
$mintContentLessonQuizzes     = is_array( $mintContentLessonQuizzes ?? null ) ? $mintContentLessonQuizzes : array();

$mint_content_lesson_title_html = static function () use ( $mintContentLessonTitle, $mintContentLessonUrl, $mintContentLessonTitleButton ): void {
	if ( '' !== $mintContentLessonUrl ) {
		echo '<a href="' . esc_url( $mintContentLessonUrl ) . '" class="mint-s3-quiz-name-link" @click.stop>' . esc_html( $mintContentLessonTitle ) . '</a>';
		return;
	}
	if ( '' !== $mintContentLessonTitleButton ) {
		echo '<button type="button" class="mint-s3-quiz-name-link" @click.stop="' . esc_attr( $mintContentLessonTitleButton ) . '">' . esc_html( $mintContentLessonTitle ) . '</button>';
		return;
	}
	echo esc_html( $mintContentLessonTitle );
};

$mint_content_lesson_summary = static function () use ( $mint_content_lesson_title_html, $mintContentLessonMeta, $mintContentLessonDraft, $mintContentLessonPreview, $mintContentLessonCanExpand, $mintContentLessonLocked, $mintContentLessonTip, $mintContentLessonShowTip ): void {
	?>
	<span class="mint-s3b-stack__icon" aria-hidden="true">
		<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
	</span>
	<div class="mint-s3b-stack__quiz-copy">
		<div class="mint-s3b-stack__quiz-title"><?php $mint_content_lesson_title_html(); ?></div>
		<div class="mint-s3b-stack__quiz-meta">
			<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></span>
			<?php if ( '' !== $mintContentLessonMeta ) : ?>
				<span><?php echo esc_html( $mintContentLessonMeta ); ?></span>
			<?php endif; ?>
			<?php if ( $mintContentLessonLocked && $mintContentLessonShowTip && '' !== $mintContentLessonTip ) : ?>
				<span><?php echo esc_html( $mintContentLessonTip ); ?></span>
			<?php endif; ?>
			<?php if ( $mintContentLessonPreview ) : ?>
				<span class="q-chip"><?php esc_html_e( 'Preview', 'mint-lms' ); ?></span>
			<?php endif; ?>
			<?php if ( $mintContentLessonDraft ) : ?>
				<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
			<?php endif; ?>
		</div>
	</div>
	<?php
	if ( $mintContentLessonCanExpand ) {
		require MINTLMS_PATH . 'templates/student/partials/content-expand.php';
	}
};
?>
<div class="mint-s3-rail--lesson">
	<?php if ( $mintContentLessonCanExpand ) : ?>
		<details class="mint-s3-lesson mint-s3b-stack__item<?php echo $mintContentLessonLocked ? ' locked' : ''; ?>"<?php echo $mintContentLessonOpen ? ' open' : ''; ?><?php echo $mintContentLessonLocked ? ' aria-disabled="true"' : ''; ?><?php echo '' !== $mintContentLessonTip ? ' data-tip="' . esc_attr( $mintContentLessonTip ) . '"' : ''; ?>>
			<summary class="mint-s3-row">
				<?php $mint_content_lesson_summary(); ?>
			</summary>
			<div class="mint-s3-lesson__body">
				<?php
				foreach ( $mintContentLessonQuizzes as $mintContentQuiz ) {
					if ( ! is_array( $mintContentQuiz ) ) {
						continue;
					}
					$mintContentQuizTitle       = (string) ( $mintContentQuiz['title'] ?? __( 'Quiz', 'mint-lms' ) );
					$mintContentQuizUrl         = (string) ( $mintContentQuiz['url'] ?? '' );
					$mintContentQuizStartUrl    = (string) ( $mintContentQuiz['startUrl'] ?? '' );
					$mintContentQuizMeta        = (string) ( $mintContentQuiz['meta'] ?? '' );
					$mintContentQuizDraft       = ! empty( $mintContentQuiz['isDraft'] );
					$mintContentQuizDraftCount  = (int) ( $mintContentQuiz['draftQuestionCount'] ?? $mintContentQuiz['draftCount'] ?? 0 );
					$mintContentQuizCanExpand   = ! empty( $mintContentQuiz['canExpand'] );
					$mintContentQuizOpen        = ! empty( $mintContentQuiz['open'] );
					$mintContentQuizQuestions   = is_array( $mintContentQuiz['questions'] ?? null ) ? $mintContentQuiz['questions'] : array();
					$mintContentQuizLocked      = ! empty( $mintContentQuiz['locked'] );
					$mintContentQuizTip         = (string) ( $mintContentQuiz['tip'] ?? '' );
					$mintContentQuizShowDrafts  = ! empty( $mintContentQuiz['showDrafts'] );
					$mintContentQuizTitleButton = (string) ( $mintContentQuiz['titleButton'] ?? '' );
					require MINTLMS_PATH . 'templates/student/partials/content-quiz.php';
				}
				?>
			</div>
		</details>
	<?php else : ?>
		<div class="mint-s3-lesson mint-s3b-stack__item<?php echo $mintContentLessonLocked ? ' locked' : ''; ?>"<?php echo $mintContentLessonLocked ? ' aria-disabled="true"' : ''; ?><?php echo '' !== $mintContentLessonTip ? ' data-tip="' . esc_attr( $mintContentLessonTip ) . '"' : ''; ?>>
			<div class="mint-s3-row">
				<?php $mint_content_lesson_summary(); ?>
			</div>
		</div>
	<?php endif; ?>
</div>
