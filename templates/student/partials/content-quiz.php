<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$mintContentQuizTitle       = is_string( $mintContentQuizTitle ?? null ) ? $mintContentQuizTitle : __( 'Quiz', 'mint-lms' );
$mintContentQuizUrl         = is_string( $mintContentQuizUrl ?? null ) ? $mintContentQuizUrl : '';
$mintContentQuizStartUrl    = is_string( $mintContentQuizStartUrl ?? null ) ? $mintContentQuizStartUrl : '';
$mintContentQuizMeta        = is_string( $mintContentQuizMeta ?? null ) ? $mintContentQuizMeta : '';
$mintContentQuizDraft       = ! empty( $mintContentQuizDraft );
$mintContentQuizDraftCount  = max( 0, (int) ( $mintContentQuizDraftCount ?? 0 ) );
$mintContentQuizCanExpand   = ! empty( $mintContentQuizCanExpand );
$mintContentQuizOpen        = ! empty( $mintContentQuizOpen );
$mintContentQuizQuestions   = is_array( $mintContentQuizQuestions ?? null ) ? $mintContentQuizQuestions : array();
$mintContentQuizLocked      = ! empty( $mintContentQuizLocked );
$mintContentQuizTip         = is_string( $mintContentQuizTip ?? null ) ? $mintContentQuizTip : '';
$mintContentQuizShowDrafts  = ! empty( $mintContentQuizShowDrafts );
$mintContentQuizTitleButton = is_string( $mintContentQuizTitleButton ?? null ) ? $mintContentQuizTitleButton : '';

$mint_content_quiz_title_html = static function () use ( $mintContentQuizTitle, $mintContentQuizUrl, $mintContentQuizTitleButton ): void {
	if ( '' !== $mintContentQuizUrl ) {
		echo '<a href="' . esc_url( $mintContentQuizUrl ) . '" class="mint-s3-quiz-name-link" @click.stop>' . esc_html( $mintContentQuizTitle ) . '</a>';
		return;
	}
	if ( '' !== $mintContentQuizTitleButton ) {
		echo '<button type="button" class="mint-s3-quiz-name-link" @click.stop="' . esc_attr( $mintContentQuizTitleButton ) . '">' . esc_html( $mintContentQuizTitle ) . '</button>';
		return;
	}
	echo esc_html( $mintContentQuizTitle );
};
?>
<div class="mint-s3-rail--quiz">
	<?php if ( $mintContentQuizCanExpand ) : ?>
		<details class="mint-s3-quiz mint-s3b-stack__item<?php echo $mintContentQuizLocked ? ' locked' : ''; ?>"<?php echo $mintContentQuizOpen ? ' open' : ''; ?><?php echo $mintContentQuizLocked ? ' aria-disabled="true"' : ''; ?><?php echo '' !== $mintContentQuizTip ? ' data-tip="' . esc_attr( $mintContentQuizTip ) . '"' : ''; ?>>
			<summary class="mint-s3b-stack__quiz">
				<span class="mint-s3b-stack__icon mint-s3b-stack__icon--quiz" aria-hidden="true">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/></svg>
				</span>
				<div class="mint-s3b-stack__quiz-copy">
					<div class="mint-s3b-stack__quiz-title">
						<?php $mint_content_quiz_title_html(); ?>
					</div>
					<div class="mint-s3b-stack__quiz-meta">
						<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
						<?php if ( '' !== $mintContentQuizMeta ) : ?>
							<span><?php echo esc_html( $mintContentQuizMeta ); ?></span>
						<?php endif; ?>
						<?php if ( $mintContentQuizShowDrafts && $mintContentQuizDraft ) : ?>
							<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
						<?php elseif ( $mintContentQuizShowDrafts && $mintContentQuizDraftCount > 0 ) : ?>
							<span class="mint-s3b-badge mint-s3b-badge--sm">
								<?php
								printf(
									/* translators: %d: draft question count */
									esc_html( _n( '%d draft question', '%d draft questions', $mintContentQuizDraftCount, 'mint-lms' ) ),
									(int) $mintContentQuizDraftCount
								);
								?>
							</span>
						<?php endif; ?>
					</div>
				</div>
				<span class="mint-s3-quiz-actions">
					<?php if ( '' !== $mintContentQuizStartUrl ) : ?>
						<a href="<?php echo esc_url( $mintContentQuizStartUrl ); ?>" class="mint-s3-quiz-start" @click.stop><?php esc_html_e( 'Start quiz', 'mint-lms' ); ?></a>
					<?php endif; ?>
					<?php require MINTLMS_PATH . 'templates/student/partials/content-expand.php'; ?>
				</span>
			</summary>
			<div class="mint-s3-quiz__body">
				<?php if ( array() === $mintContentQuizQuestions ) : ?>
					<div class="mint-s3-question">
						<div class="mint-text-[13px] mint-text-[#5C5C77]"><?php esc_html_e( 'No questions yet.', 'mint-lms' ); ?></div>
					</div>
				<?php else : ?>
					<?php foreach ( $mintContentQuizQuestions as $mintContentQuestion ) : ?>
						<?php
						$mintContentQuestionText  = is_array( $mintContentQuestion ) ? (string) ( $mintContentQuestion['text'] ?? '' ) : '';
						$mintContentQuestionDraft = $mintContentQuizShowDrafts && is_array( $mintContentQuestion ) && ! empty( $mintContentQuestion['isDraft'] );
						require MINTLMS_PATH . 'templates/student/partials/content-question.php';
						?>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</details>
	<?php else : ?>
		<div class="mint-s3-quiz mint-s3b-stack__item<?php echo $mintContentQuizLocked ? ' locked' : ''; ?>"<?php echo $mintContentQuizLocked ? ' aria-disabled="true"' : ''; ?><?php echo '' !== $mintContentQuizTip ? ' data-tip="' . esc_attr( $mintContentQuizTip ) . '"' : ''; ?>>
			<div class="mint-s3b-stack__quiz">
				<span class="mint-s3b-stack__icon mint-s3b-stack__icon--quiz" aria-hidden="true">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/></svg>
				</span>
				<div class="mint-s3b-stack__quiz-copy">
					<div class="mint-s3b-stack__quiz-title">
						<?php $mint_content_quiz_title_html(); ?>
					</div>
					<div class="mint-s3b-stack__quiz-meta">
						<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
						<?php if ( '' !== $mintContentQuizMeta ) : ?>
							<span><?php echo esc_html( $mintContentQuizMeta ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<span class="mint-s3-quiz-actions">
					<?php if ( '' !== $mintContentQuizStartUrl ) : ?>
						<a href="<?php echo esc_url( $mintContentQuizStartUrl ); ?>" class="mint-s3-quiz-start"><?php esc_html_e( 'Start quiz', 'mint-lms' ); ?></a>
					<?php endif; ?>
				</span>
			</div>
		</div>
	<?php endif; ?>
</div>
