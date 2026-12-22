<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$mintContentQuestionText  = is_string( $mintContentQuestionText ?? null ) ? $mintContentQuestionText : '';
$mintContentQuestionDraft = ! empty( $mintContentQuestionDraft );
?>
<div class="mint-s3-row mint-s3-row--nested">
	<span class="mint-s3b-stack__icon mint-s3b-stack__icon--quiz" aria-hidden="true">
		<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
	</span>
	<div class="mint-s3b-stack__quiz-copy">
		<div class="mint-s3b-stack__quiz-title"><?php echo esc_html( $mintContentQuestionText ); ?></div>
		<div class="mint-s3b-stack__quiz-meta">
			<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Question', 'mint-lms' ); ?></span>
			<?php if ( $mintContentQuestionDraft ) : ?>
				<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
			<?php endif; ?>
		</div>
	</div>
</div>
