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
	<div class="lv-card">
		<?php if ( $showEditorDrafts ) : ?>
			<span class="lv-kicker"><?php esc_html_e( 'Drafts', 'mint-lms' ); ?></span>
			<div class="lv-body">
				<p role="status">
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
			</div>
			<?php if ( '' !== $previewDraftsUrl ) : ?>
				<div class="lv-action">
					<a href="<?php echo esc_url( $previewDraftsUrl ); ?>" class="lv-cta mint-no-underline"><?php esc_html_e( 'Preview drafts', 'mint-lms' ); ?></a>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<span class="lv-kicker"><?php esc_html_e( 'Course', 'mint-lms' ); ?></span>
			<div class="lv-body">
				<p role="status"><?php esc_html_e( 'This course has no lessons yet.', 'mint-lms' ); ?></p>
			</div>
		<?php endif; ?>
	</div>
</div>
