<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

/** @var MintLMS\Infrastructure\Admin\ViewRenderer $renderer */
/** @var int $courseId */

$inputClass = 'mint-cs-input';
?>
<div
	x-data="courseEdit(<?php echo esc_attr( (string) $courseId ); ?>)"
	x-init="init()"
>
	<div x-show="loading" x-cloak class="mint-pt-10">
		<?php
		echo $renderer->component( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ViewRenderer returns escaped component HTML.
			'skeleton',
			array( 'variant' => 'card' )
		);
		?>
	</div>

	<div x-show="error && !loading" x-cloak class="mint-pt-10">
		<?php
		$mintlms_retry_button = $renderer->component( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ViewRenderer returns escaped component HTML.
			'button',
			array(
				'variant' => 'secondary',
				'label'   => esc_html__( 'Try again', 'mint-lms' ),
				'type'    => 'button',
				'attrs'   => '@click="init()"',
			)
		);
		echo $renderer->component( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ViewRenderer returns escaped component HTML.
			'error-state',
			array(
				'title'        => esc_html__( 'Could not load course', 'mint-lms' ),
				'messageAttrs' => 'x-text="error"',
				'retry'        => $mintlms_retry_button, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ViewRenderer component HTML.
			)
		);
		?>
	</div>

	<div x-show="!loading && !error" x-cloak class="mint-cs-page">
		<?php
		$settingsUrl = admin_url( 'admin.php?page=mint-lms-builder&course_id=' . (int) $courseId . '&view=settings' );
		$builderUrl  = admin_url( 'admin.php?page=mint-lms-builder&course_id=' . (int) $courseId );
		$treeUrl     = admin_url( 'admin.php?page=mint-lms-builder&course_id=' . (int) $courseId . '&view=tree' );
		?>
		<nav class="mint-cs-switcher" aria-label="<?php echo esc_attr__( 'Course navigation', 'mint-lms' ); ?>">
			<a
				class="mint-cs-switcher__back"
				:href="coursesDashboardUrl()"
				@click="rememberCoursesTab(form.status)"
				title="<?php echo esc_attr__( 'Back to courses', 'mint-lms' ); ?>"
				aria-label="<?php echo esc_attr__( 'Back to courses', 'mint-lms' ); ?>"
			>
				<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
			</a>
			<div class="mint-cs-switcher__tabs">
				<a class="mint-cs-switcher__link is-active" href="<?php echo esc_url( $settingsUrl ); ?>" aria-current="page"><?php esc_html_e( 'Course Settings', 'mint-lms' ); ?></a>
				<a class="mint-cs-switcher__link" href="<?php echo esc_url( $builderUrl ); ?>"><?php esc_html_e( 'Course Builder', 'mint-lms' ); ?></a>
				<a class="mint-cs-switcher__link" href="<?php echo esc_url( $treeUrl ); ?>"><?php esc_html_e( 'Course Hierarchy', 'mint-lms' ); ?></a>
			</div>
			<div class="mint-cs-switcher__course">
				<span class="mint-cs-switcher__course-kicker"><?php esc_html_e( 'Course', 'mint-lms' ); ?></span>
				<span class="mint-cs-switcher__title" x-text="form.title || t('untitledCourseAlt')"></span>
				<span
					class="mint-status-chip"
					:class="courseStatusChipClass()"
					x-text="statusBadgeLabel()"
				></span>
			</div>
		</nav>

		<?php require MINTLMS_PATH . 'views/admin/courses/_edit-settings-body.php'; ?>
		<?php require MINTLMS_PATH . 'views/admin/courses/_edit-confirm-dialogs.php'; ?>
		<?php
		$mintlms_link_popover_id = 'mint-edit-link-popover';
		require MINTLMS_PATH . 'views/admin/courses/_link-popover.php';
		?>
	</div>
</div>
