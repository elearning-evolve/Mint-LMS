<?php
/**
 * Lesson Settings full-page view (course builder + standalone lesson shell).
 *
 * @package MintLMS
 */

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\Admin\SettingsSurface;
?>
<template x-if="lessonSettingsView && selectedLesson && selectedLesson.settings">
<div
	class="mint-cs-page mint-ls-page"
>
	<button
		type="button"
		class="mint-settings-page__back"
		x-show="!showLessonShellSwitcher()"
		x-cloak
		@click="closeLessonSettings()"
	>
		<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 4.5-6 5.5 6 5.5"/></svg>
		<?php esc_html_e( 'Back to lesson', 'mint-lms' ); ?>
	</button>

	<nav class="mint-cs-crumb" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'mint-lms' ); ?>" x-show="!showLessonShellSwitcher()" x-cloak>
		<a href="#" @click.prevent="closeLessonSettings()"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></a>
		<svg width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
		<span x-text="selectedLesson.title || t('newLesson')"></span>
	</nav>

	<h1 class="mint-cs-title"><?php esc_html_e( 'Lesson settings', 'mint-lms' ); ?></h1>

	<div class="mint-cs-layout">
		<aside class="mint-cs-sidenav" aria-label="<?php echo esc_attr__( 'Lesson settings sections', 'mint-lms' ); ?>">
			<div class="mint-cs-sidenav__kicker"><?php esc_html_e( 'Sections', 'mint-lms' ); ?></div>
			<a
				href="#mint-ls-display"
				class="mint-cs-sidenav__link"
				:class="lessonSettingsNavId === 'display' ? 'is-on' : ''"
				@click="goLessonSettingsSection('display', $event)"
			><span class="mint-cs-sidenav__num" aria-hidden="true">1</span><?php esc_html_e( 'Display and content', 'mint-lms' ); ?></a>
			<a
				href="#mint-ls-access"
				class="mint-cs-sidenav__link"
				:class="lessonSettingsNavId === 'access' ? 'is-on' : ''"
				@click="goLessonSettingsSection('access', $event)"
			><span class="mint-cs-sidenav__num" aria-hidden="true">2</span><?php esc_html_e( 'Lesson access', 'mint-lms' ); ?></a>
			<a
				href="#mint-ls-drip"
				class="mint-cs-sidenav__link"
				:class="lessonSettingsNavId === 'drip' ? 'is-on' : ''"
				@click="goLessonSettingsSection('drip', $event)"
			><span class="mint-cs-sidenav__num" aria-hidden="true">3</span><?php esc_html_e( 'After enrollment', 'mint-lms' ); ?></a>
			<div class="mint-cs-sidenav__foot">
				<strong><?php esc_html_e( 'Changes apply on save', 'mint-lms' ); ?></strong>
				<?php esc_html_e( 'Students see new lesson rules after you save.', 'mint-lms' ); ?>
			</div>
		</aside>

		<div class="mint-cs-main">
			<!-- 1. Display and content -->
			<section id="mint-ls-display" class="mint-cs-card" data-mint-ls-section="display">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">1</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'Display and content options', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Extra things students see or do in this lesson. Turn on only what you need.', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body">
					<div class="mint-settings-row">
						<div class="mint-settings-row__main">
							<div class="mint-settings-row__label"><?php esc_html_e( 'Lesson materials', 'mint-lms' ); ?></div>
							<p class="mint-settings-row__hint" x-show="selectedLesson.settings.materialsEnabled" x-cloak><?php esc_html_e( 'Shown on the lesson page', 'mint-lms' ); ?></p>
						</div>
						<div class="mint-settings-row__control">
							<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Downloads, notes or links shown with this lesson', 'mint-lms' ); ?>">?</span>
							<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.materialsEnabled ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.materialsEnabled ? 'true' : 'false'" @click="selectedLesson.settings.materialsEnabled = !selectedLesson.settings.materialsEnabled"><span class="mint-lesson-preview-toggle__knob"></span></button>
						</div>
					</div>
					<div class="mint-settings-nested" x-show="selectedLesson.settings.materialsEnabled" x-cloak>
						<div class="mint-settings-editor">
							<textarea class="mint-settings-editor__textarea" x-model="selectedLesson.settings.materialsContent" placeholder="<?php echo esc_attr__( 'Add downloads, notes or links for this lesson…', 'mint-lms' ); ?>" rows="6"></textarea>
							<p class="mint-settings-hint-text"><?php esc_html_e( 'Plain text or HTML is fine.', 'mint-lms' ); ?></p>
						</div>
					</div>
					<div class="mint-settings-divider"></div>

					<div class="mint-settings-row">
						<div class="mint-settings-row__main">
							<div class="mint-settings-row__label"><?php esc_html_e( 'Video progression', 'mint-lms' ); ?></div>
							<p class="mint-settings-row__hint" x-show="selectedLesson.settings.videoProgression" x-cloak><?php esc_html_e( 'Students must watch this self-hosted HTML5 video to progress (YouTube/Vimeo embeds are not tracked).', 'mint-lms' ); ?></p>
						</div>
						<div class="mint-settings-row__control">
							<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Tie a video to course progress', 'mint-lms' ); ?>">?</span>
							<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.videoProgression ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.videoProgression ? 'true' : 'false'" @click="selectedLesson.settings.videoProgression = !selectedLesson.settings.videoProgression"><span class="mint-lesson-preview-toggle__knob"></span></button>
						</div>
					</div>
					<div class="mint-settings-nested" x-show="selectedLesson.settings.videoProgression" x-cloak>
						<div class="mint-settings-subrow">
							<div class="mint-settings-subrow__label"><?php esc_html_e( 'Video URL', 'mint-lms' ); ?></div>
							<div class="mint-settings-row__control">
								<input type="text" class="mint-settings-input mint-settings-input--lg" x-model="selectedLesson.settings.videoUrl" @input="selectedLesson.videoUrl = selectedLesson.settings.videoUrl" placeholder="<?php echo esc_attr__( 'Paste a link, embed code or shortcode', 'mint-lms' ); ?>" />
							</div>
						</div>
						<div class="mint-settings-subrow mint-settings-subrow--top">
							<div class="mint-settings-subrow__label mint-settings-subrow__label--pad"><?php esc_html_e( 'When to show it', 'mint-lms' ); ?></div>
							<div class="mint-settings-choices">
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.videoTiming === 'before' ? 'is-selected' : ''" @click="selectedLesson.settings.videoTiming = 'before'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'Before the lesson steps', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Students watch the full video before they can open the lesson’s quizzes and steps.', 'mint-lms' ); ?></span></span>
								</button>
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.videoTiming === 'after' ? 'is-selected' : ''" @click="selectedLesson.settings.videoTiming = 'after'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'After the lesson steps', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'The video appears once the lesson’s steps are done. It must be watched in full to finish the lesson.', 'mint-lms' ); ?></span></span>
								</button>
							</div>
						</div>
						<div class="mint-settings-subrow">
							<div class="mint-settings-row__main">
								<div class="mint-settings-subrow__label"><?php esc_html_e( 'Start automatically', 'mint-lms' ); ?></div>
								<p class="mint-settings-row__hint" x-show="selectedLesson.settings.videoAutoplay" x-cloak><?php esc_html_e( 'Plays as soon as the page opens', 'mint-lms' ); ?></p>
							</div>
							<div class="mint-settings-row__control">
								<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Video starts on page load', 'mint-lms' ); ?>">?</span>
								<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.videoAutoplay ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.videoAutoplay ? 'true' : 'false'" @click="selectedLesson.settings.videoAutoplay = !selectedLesson.settings.videoAutoplay"><span class="mint-lesson-preview-toggle__knob"></span></button>
							</div>
						</div>
						<div class="mint-settings-subrow">
							<div class="mint-settings-row__main">
								<div class="mint-settings-subrow__label"><?php esc_html_e( 'Show video controls', 'mint-lms' ); ?></div>
								<p class="mint-settings-row__hint" x-show="selectedLesson.settings.videoControls" x-cloak><?php esc_html_e( 'Students can pause and skip', 'mint-lms' ); ?></p>
							</div>
							<div class="mint-settings-row__control">
								<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Let students pause, rewind and fast-forward', 'mint-lms' ); ?>">?</span>
								<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.videoControls ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.videoControls ? 'true' : 'false'" @click="selectedLesson.settings.videoControls = !selectedLesson.settings.videoControls"><span class="mint-lesson-preview-toggle__knob"></span></button>
							</div>
						</div>
						<?php if ( SettingsSurface::enabled( 'lesson.video_pause_hidden' ) ) : ?>
						<div class="mint-settings-subrow">
							<div class="mint-settings-subrow__label"><?php esc_html_e( 'Pause when tab is hidden', 'mint-lms' ); ?></div>
							<div class="mint-settings-row__control">
								<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Video pauses if students switch tabs', 'mint-lms' ); ?>">?</span>
								<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.videoPauseHidden ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.videoPauseHidden ? 'true' : 'false'" @click="selectedLesson.settings.videoPauseHidden = !selectedLesson.settings.videoPauseHidden"><span class="mint-lesson-preview-toggle__knob"></span></button>
							</div>
						</div>
						<?php endif; ?>
						<?php if ( SettingsSurface::enabled( 'lesson.video_resume' ) ) : ?>
						<div class="mint-settings-subrow">
							<div class="mint-settings-subrow__label"><?php esc_html_e( 'Resume where they left off', 'mint-lms' ); ?></div>
							<div class="mint-settings-row__control">
								<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Video continues from the last watched point', 'mint-lms' ); ?>">?</span>
								<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.videoResume ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.videoResume ? 'true' : 'false'" @click="selectedLesson.settings.videoResume = !selectedLesson.settings.videoResume"><span class="mint-lesson-preview-toggle__knob"></span></button>
							</div>
						</div>
						<?php endif; ?>
					</div>
					<?php if ( SettingsSurface::enabled( 'lesson.assignment_uploads' ) ) : ?>
					<div class="mint-settings-divider"></div>
					<div class="mint-settings-row">
						<div class="mint-settings-row__main">
							<div class="mint-settings-row__label"><?php esc_html_e( 'Assignment uploads', 'mint-lms' ); ?></div>
							<p class="mint-settings-row__hint" x-show="selectedLesson.settings.assignmentUploads" x-cloak><?php esc_html_e( 'Students upload a file to finish this lesson', 'mint-lms' ); ?></p>
						</div>
						<div class="mint-settings-row__control">
							<span class="mint-settings-hint mint-settings-hint--spacer" aria-hidden="true">?</span>
							<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.assignmentUploads ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.assignmentUploads ? 'true' : 'false'" @click="selectedLesson.settings.assignmentUploads = !selectedLesson.settings.assignmentUploads"><span class="mint-lesson-preview-toggle__knob"></span></button>
						</div>
					</div>
					<div class="mint-settings-nested" x-show="selectedLesson.settings.assignmentUploads" x-cloak>
						<div class="mint-settings-subrow">
							<div class="mint-settings-subrow__label"><?php esc_html_e( 'Allowed file types', 'mint-lms' ); ?></div>
							<div class="mint-settings-row__control">
								<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Separate types with commas', 'mint-lms' ); ?>">?</span>
								<input type="text" class="mint-settings-input mint-settings-input--md" x-model="selectedLesson.settings.allowedFileTypes" placeholder="<?php echo esc_attr__( 'pdf, xls, zip', 'mint-lms' ); ?>" />
							</div>
						</div>
						<div class="mint-settings-subrow">
							<div class="mint-settings-subrow__label"><?php esc_html_e( 'Max file size', 'mint-lms' ); ?></div>
							<div class="mint-settings-row__control">
								<span class="mint-settings-hint" title="<?php echo esc_attr__( 'For example 500M or 3G', 'mint-lms' ); ?>">?</span>
								<input type="text" class="mint-settings-input" style="width:120px" x-model="selectedLesson.settings.maxFileSize" placeholder="<?php echo esc_attr__( '3G', 'mint-lms' ); ?>" />
							</div>
						</div>
						<div class="mint-settings-subrow">
							<div class="mint-settings-row__main">
								<div class="mint-settings-subrow__label"><?php esc_html_e( 'Award points', 'mint-lms' ); ?></div>
								<p class="mint-settings-row__hint" x-show="selectedLesson.settings.awardPoints" x-cloak><?php esc_html_e( 'Points given when the assignment is approved', 'mint-lms' ); ?></p>
							</div>
							<div class="mint-settings-row__control">
								<span class="mint-settings-hint mint-settings-hint--spacer" aria-hidden="true">?</span>
								<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.awardPoints ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.awardPoints ? 'true' : 'false'" @click="selectedLesson.settings.awardPoints = !selectedLesson.settings.awardPoints"><span class="mint-lesson-preview-toggle__knob"></span></button>
							</div>
						</div>
						<div class="mint-settings-nested" x-show="selectedLesson.settings.awardPoints" x-cloak>
							<div class="mint-settings-subrow">
								<div class="mint-settings-subrow__label"><?php esc_html_e( 'Points', 'mint-lms' ); ?></div>
								<div class="mint-settings-row__control">
									<input type="number" class="mint-settings-input" style="width:90px" x-model.number="selectedLesson.settings.awardPointsValue" placeholder="10" />
									<span class="mint-settings-hint-text"><?php esc_html_e( 'points', 'mint-lms' ); ?></span>
								</div>
							</div>
						</div>
						<div class="mint-settings-subrow mint-settings-subrow--top">
							<div class="mint-settings-subrow__label mint-settings-subrow__label--pad"><?php esc_html_e( 'How it’s graded', 'mint-lms' ); ?></div>
							<div class="mint-settings-choices">
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.grading === 'auto' ? 'is-selected' : ''" @click="selectedLesson.settings.grading = 'auto'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'Approve automatically', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'No review needed. The assignment is approved and full points are given.', 'mint-lms' ); ?></span></span>
								</button>
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.grading === 'manual' ? 'is-selected' : ''" @click="selectedLesson.settings.grading = 'manual'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'I’ll review it', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'You or a group leader approve it. The lesson stays incomplete until it’s approved.', 'mint-lms' ); ?></span></span>
								</button>
								<div class="mint-settings-nested" x-show="selectedLesson.settings.grading === 'manual'" x-cloak style="margin-left:8px">
									<div class="mint-settings-subrow">
										<div class="mint-settings-subrow__label"><?php esc_html_e( 'Max files per student', 'mint-lms' ); ?></div>
										<div class="mint-settings-row__control">
											<span class="mint-settings-hint" title="<?php echo esc_attr__( 'How many files a student can upload', 'mint-lms' ); ?>">?</span>
											<input type="number" class="mint-settings-input" style="width:80px" x-model.number="selectedLesson.settings.maxFiles" placeholder="1" />
											<span class="mint-settings-hint-text"><?php esc_html_e( 'file(s)', 'mint-lms' ); ?></span>
										</div>
									</div>
									<div class="mint-settings-subrow">
										<div class="mint-settings-subrow__label"><?php esc_html_e( 'Let students delete files', 'mint-lms' ); ?></div>
										<div class="mint-settings-row__control">
											<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Students can remove a file they uploaded', 'mint-lms' ); ?>">?</span>
											<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.allowDeleteFiles ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.allowDeleteFiles ? 'true' : 'false'" @click="selectedLesson.settings.allowDeleteFiles = !selectedLesson.settings.allowDeleteFiles"><span class="mint-lesson-preview-toggle__knob"></span></button>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
					<?php endif; ?>
					<?php if ( SettingsSurface::enabled( 'lesson.min_time' ) ) : ?>
					<div class="mint-settings-divider"></div>
					<div class="mint-settings-row">
						<div class="mint-settings-row__main">
							<div class="mint-settings-row__label"><?php esc_html_e( 'Minimum time on lesson', 'mint-lms' ); ?></div>
							<p class="mint-settings-row__hint" x-show="selectedLesson.settings.minTimeEnabled" x-cloak><?php esc_html_e( 'Students can’t finish before this time', 'mint-lms' ); ?></p>
						</div>
						<div class="mint-settings-row__control">
							<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Forced lesson timer', 'mint-lms' ); ?>">?</span>
							<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.minTimeEnabled ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.minTimeEnabled ? 'true' : 'false'" @click="selectedLesson.settings.minTimeEnabled = !selectedLesson.settings.minTimeEnabled"><span class="mint-lesson-preview-toggle__knob"></span></button>
						</div>
					</div>
					<div class="mint-settings-nested" x-show="selectedLesson.settings.minTimeEnabled" x-cloak>
						<div class="mint-settings-subrow">
							<div class="mint-settings-subrow__label"><?php esc_html_e( 'Time required', 'mint-lms' ); ?></div>
							<div class="mint-settings-time">
								<input type="text" class="mint-settings-input mint-settings-input--time" maxlength="2" placeholder="HH" x-model="selectedLesson.settings.minTimeHours" />
								<span>:</span>
								<input type="text" class="mint-settings-input mint-settings-input--time" maxlength="2" placeholder="MM" x-model="selectedLesson.settings.minTimeMinutes" />
								<span>:</span>
								<input type="text" class="mint-settings-input mint-settings-input--time" maxlength="2" placeholder="SS" x-model="selectedLesson.settings.minTimeSeconds" />
							</div>
						</div>
					</div>
					<?php endif; ?>
				</div>
			</section>

			<!-- 2. Lesson access -->
			<section id="mint-ls-access" class="mint-cs-card" data-mint-ls-section="access">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">2</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'Lesson access settings', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Decide who can open this lesson and when.', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body">
					<div class="mint-settings-row">
						<div class="mint-settings-row__main">
							<div class="mint-settings-row__label"><?php esc_html_e( 'Sample lesson', 'mint-lms' ); ?></div>
							<p class="mint-settings-row__hint" x-show="selectedLesson.isPreview" x-cloak><?php esc_html_e( 'Anyone can open this lesson, even without enrolling', 'mint-lms' ); ?></p>
						</div>
						<div class="mint-settings-row__control">
							<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Free preview for visitors', 'mint-lms' ); ?>">?</span>
							<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.isPreview ? 'is-on' : ''" :aria-pressed="selectedLesson.isPreview ? 'true' : 'false'" @click="togglePreview(); selectedLesson.settings.sampleLesson = selectedLesson.isPreview"><span class="mint-lesson-preview-toggle__knob"></span></button>
						</div>
					</div>
					<div class="mint-settings-divider"></div>
					<div class="mint-settings-row mint-settings-row--top">
						<div class="mint-settings-row__label mint-settings-row__label--pad"><?php esc_html_e( 'When students get it', 'mint-lms' ); ?></div>
						<div class="mint-settings-choices">
							<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.releaseSchedule === 'immediately' ? 'is-selected' : ''" @click="setLessonReleaseSchedule('immediately')">
								<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
								<span><span class="mint-settings-choice__title"><?php esc_html_e( 'Right away', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Available as soon as a student enrolls.', 'mint-lms' ); ?></span></span>
							</button>
							<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.releaseSchedule === 'enrollment' ? 'is-selected' : ''" @click="setLessonReleaseSchedule('enrollment')">
								<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
								<span><span class="mint-settings-choice__title"><?php esc_html_e( 'Days after enrolling', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Opens after a wait. Set the number of days in “Available after enrollment” below.', 'mint-lms' ); ?></span></span>
							</button>
							<?php if ( SettingsSurface::enabled( 'lesson.release_date' ) ) : ?>
							<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.releaseSchedule === 'specific_date' ? 'is-selected' : ''" @click="setLessonReleaseSchedule('specific_date')">
								<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
								<span><span class="mint-settings-choice__title"><?php esc_html_e( 'On a specific date', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Opens for everyone on the date you choose.', 'mint-lms' ); ?></span></span>
							</button>
							<div class="mint-settings-nested--indent" x-show="selectedLesson.settings.releaseSchedule === 'specific_date'" x-cloak>
								<input type="text" class="mint-settings-input mint-settings-input--date" x-model="selectedLesson.settings.releaseDate" placeholder="<?php echo esc_attr__( 'DD / MM / YYYY', 'mint-lms' ); ?>" />
							</div>
							<?php endif; ?>
						</div>
					</div>
					<?php if ( SettingsSurface::enabled( 'lesson.external' ) ) : ?>
					<div class="mint-settings-divider"></div>
					<div class="mint-settings-row">
						<div class="mint-settings-row__main">
							<div class="mint-settings-row__label"><?php esc_html_e( 'External lesson', 'mint-lms' ); ?></div>
							<p class="mint-settings-row__hint" x-show="selectedLesson.settings.externalLesson" x-cloak><?php esc_html_e( 'Happens live, on Zoom or in person.', 'mint-lms' ); ?></p>
						</div>
						<div class="mint-settings-row__control">
							<span class="mint-settings-hint" title="<?php echo esc_attr__( 'Live or in-person lessons', 'mint-lms' ); ?>">?</span>
							<button type="button" role="switch" class="mint-lesson-preview-toggle" :class="selectedLesson.settings.externalLesson ? 'is-on' : ''" :aria-pressed="selectedLesson.settings.externalLesson ? 'true' : 'false'" @click="selectedLesson.settings.externalLesson = !selectedLesson.settings.externalLesson"><span class="mint-lesson-preview-toggle__knob"></span></button>
						</div>
					</div>
					<div class="mint-settings-nested" x-show="selectedLesson.settings.externalLesson" x-cloak>
						<div class="mint-settings-subrow mint-settings-subrow--top">
							<div class="mint-settings-subrow__label mint-settings-subrow__label--pad"><?php esc_html_e( 'Where it happens', 'mint-lms' ); ?></div>
							<div class="mint-settings-choices">
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.externalType === 'virtual' ? 'is-selected' : ''" @click="selectedLesson.settings.externalType = 'virtual'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'Virtual', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Takes place online, for example on Zoom.', 'mint-lms' ); ?></span></span>
								</button>
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.externalType === 'person' ? 'is-selected' : ''" @click="selectedLesson.settings.externalType = 'person'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'In person', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Takes place at a physical location.', 'mint-lms' ); ?></span></span>
								</button>
							</div>
						</div>
						<div class="mint-settings-subrow mint-settings-subrow--top">
							<div class="mint-settings-subrow__label mint-settings-subrow__label--pad"><?php esc_html_e( 'Require attendance', 'mint-lms' ); ?></div>
							<div class="mint-settings-choices">
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.requireAttendance === 'yes' ? 'is-selected' : ''" @click="selectedLesson.settings.requireAttendance = 'yes'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'Yes', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Students can’t continue until you or a group leader mark them as attended.', 'mint-lms' ); ?></span></span>
								</button>
								<button type="button" class="mint-settings-choice" :class="selectedLesson.settings.requireAttendance === 'no' ? 'is-selected' : ''" @click="selectedLesson.settings.requireAttendance = 'no'">
									<span class="mint-settings-choice__dot" aria-hidden="true"><span class="mint-settings-choice__dot-inner"></span></span>
									<span><span class="mint-settings-choice__title"><?php esc_html_e( 'No', 'mint-lms' ); ?></span><span class="mint-settings-choice__copy"><?php esc_html_e( 'Students can continue without being marked as attended.', 'mint-lms' ); ?></span></span>
								</button>
							</div>
						</div>
					</div>
					<?php endif; ?>
				</div>
			</section>

			<!-- 3. Available after enrollment -->
			<section id="mint-ls-drip" class="mint-cs-card" data-mint-ls-section="drip">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">3</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'Available after enrollment', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'How long students wait after joining before this lesson opens.', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body">
					<div class="mint-settings-days mint-settings-days--stack">
						<div class="mint-settings-days__control" role="group" aria-label="<?php echo esc_attr__( 'Days after joining', 'mint-lms' ); ?>">
							<span class="mint-settings-days__lead"><?php esc_html_e( 'Wait', 'mint-lms' ); ?></span>
							<button type="button" class="mint-settings-days__step" @click="adjustLessonDripDays(-1)" aria-label="<?php echo esc_attr__( 'Decrease days', 'mint-lms' ); ?>">−</button>
							<input
								type="text"
								inputmode="numeric"
								class="mint-settings-days__input"
								:value="lessonDripDaysDisplay()"
								@input="onLessonDripDaysField($event)"
								aria-label="<?php echo esc_attr__( 'Number of days', 'mint-lms' ); ?>"
							/>
							<button type="button" class="mint-settings-days__step" @click="adjustLessonDripDays(1)" aria-label="<?php echo esc_attr__( 'Increase days', 'mint-lms' ); ?>">+</button>
							<span class="mint-settings-days__unit"><?php esc_html_e( 'days after they join', 'mint-lms' ); ?></span>
						</div>
						<div class="mint-settings-days__presets">
							<span class="mint-settings-days__presets-label"><?php esc_html_e( 'Presets', 'mint-lms' ); ?></span>
							<div class="mint-settings-days__chip-row" role="group" aria-label="<?php echo esc_attr__( 'Day presets', 'mint-lms' ); ?>">
								<button
									type="button"
									class="mint-settings-days__chip"
									:class="lessonDripDaysValue() === 0 ? 'is-active' : ''"
									:aria-pressed="lessonDripDaysValue() === 0 ? 'true' : 'false'"
									@click="setLessonDripDays('0')"
								><?php esc_html_e( 'Right away', 'mint-lms' ); ?></button>
								<button
									type="button"
									class="mint-settings-days__chip"
									:class="lessonDripDaysValue() === 3 ? 'is-active' : ''"
									:aria-pressed="lessonDripDaysValue() === 3 ? 'true' : 'false'"
									@click="setLessonDripDays('3')"
								><?php esc_html_e( '3 days', 'mint-lms' ); ?></button>
								<button
									type="button"
									class="mint-settings-days__chip"
									:class="lessonDripDaysValue() === 7 ? 'is-active' : ''"
									:aria-pressed="lessonDripDaysValue() === 7 ? 'true' : 'false'"
									@click="setLessonDripDays('7')"
								><?php esc_html_e( '7 days', 'mint-lms' ); ?></button>
								<button
									type="button"
									class="mint-settings-days__chip"
									:class="lessonDripDaysValue() === 14 ? 'is-active' : ''"
									:aria-pressed="lessonDripDaysValue() === 14 ? 'true' : 'false'"
									@click="setLessonDripDays('14')"
								><?php esc_html_e( '14 days', 'mint-lms' ); ?></button>
								<button
									type="button"
									class="mint-settings-days__chip"
									:class="lessonDripDaysValue() === 30 ? 'is-active' : ''"
									:aria-pressed="lessonDripDaysValue() === 30 ? 'true' : 'false'"
									@click="setLessonDripDays('30')"
								><?php esc_html_e( '30 days', 'mint-lms' ); ?></button>
							</div>
						</div>
						<p class="mint-settings-days__note" role="status" x-text="lessonDripDaysNote()"></p>
					</div>
				</div>
			</section>
		</div>
	</div>
</div>
</template>
