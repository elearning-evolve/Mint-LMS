<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Student\Dto\StudentCourseOverviewDto;

/** @var StudentCourseOverviewDto $overview */
$overview         = $overview;
$previewDraftsUrl = is_string( $previewDraftsUrl ?? null ) ? $previewDraftsUrl : '';
$showEditorDrafts = $overview->canEditCourse && $overview->hasDraftContent;
?>
<div class="mint-flex mint-min-h-[50vh] mint-items-center mint-justify-center mint-px-4 mint-py-16">
	<div class="mint-w-full mint-max-w-md mint-text-center">
		<?php if ( $showEditorDrafts ) : ?>
			<p class="mint-text-sm mint-leading-relaxed mint-text-ink" role="status">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: draft lesson count, 2: draft quiz count */
						__( 'This course has %1$d draft lessons and %2$d draft quizzes. Students will see them after you publish them.', 'mint-lms' ),
						$overview->draftLessonCount,
						$overview->draftQuizCount
					)
				);
				?>
			</p>
			<?php if ( '' !== $previewDraftsUrl ) : ?>
				<p class="mint-mt-6">
					<a href="<?php echo esc_url( $previewDraftsUrl ); ?>" class="cta mint-no-underline"><?php esc_html_e( 'Preview drafts', 'mint-lms' ); ?></a>
				</p>
			<?php endif; ?>
		<?php else : ?>
			<p class="mint-text-sm mint-leading-relaxed mint-text-ink" role="status"><?php esc_html_e( 'This course has no lessons yet.', 'mint-lms' ); ?></p>
		<?php endif; ?>
	</div>
</div>
