<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Progress\VideoWatchNonce;
use MintLMS\Application\Student\Dto\StudentPlayerContextDto;
use MintLMS\Frontend\StudentCopy;

/** @var StudentPlayerContextDto $context */
/** @var callable(int): string $lessonUrl */
$context          = $context;
$lessonUrl        = $lessonUrl;
$dashboardUrl     = $dashboardUrl ?? home_url( '/' );
$attachmentUrl    = $attachmentUrl ?? null;
$videoEmbed       = $videoEmbed ?? '';
$quizPreviewUrl   = is_string( $quizPreviewUrl ?? null ) ? $quizPreviewUrl : '';
$lessonSettings   = is_array( $lessonSettings ?? null ) ? $lessonSettings : array();
$videoTiming      = ( $lessonSettings['videoTiming'] ?? 'before' ) === 'after' ? 'after' : 'before';
$showVideoBefore  = '' !== $videoEmbed && 'before' === $videoTiming;
$showVideoAfter   = '' !== $videoEmbed && 'after' === $videoTiming;
$materialsHtml    = ! empty( $lessonSettings['materialsEnabled'] )
	? (string) ( $lessonSettings['materialsContent'] ?? '' )
	: '';
$videoProgression = ! empty( $lessonSettings['videoProgression'] ) && str_contains( $videoEmbed, '<video' );

$completedIds     = $context->completedLessonIds;
$lesson           = $context->currentLesson;
$pct              = (int) round( $context->progressPct );
$orderedLessonIds = array();
$total_lessons    = 0;
$done_lessons     = count( $completedIds );
$prev_title       = '';
$current_section  = '';
$lesson_index     = 0;
$section_index    = 0;
$open_section_id  = null;

foreach ( $context->structure->sections as $si => $section ) {
	foreach ( $section->lessons as $sectionLesson ) {
		$orderedLessonIds[] = (int) $sectionLesson->id;
		++$total_lessons;
		if ( (int) $sectionLesson->id === (int) $lesson->id ) {
			$lesson_index    = $total_lessons;
			$current_section = '' !== trim( $section->title ) ? $section->title : __( 'Course', 'mint-lms' );
			$open_section_id = (int) $section->id;
			$section_index   = (int) $si;
		}
	}
}

if ( null !== $context->previousLessonId ) {
	foreach ( $context->structure->sections as $section ) {
		foreach ( $section->lessons as $sectionLesson ) {
			if ( (int) $sectionLesson->id === (int) $context->previousLessonId ) {
				$prev_title = $sectionLesson->title;
				break 2;
			}
		}
	}
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only focus flag for student player UX.
$mint_focus = isset( $_GET['mint_focus'] ) ? sanitize_key( wp_unslash( (string) $_GET['mint_focus'] ) ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only quiz deep-link.
$mint_quiz_param = isset( $_GET['mint_quiz'] ) ? absint( wp_unslash( $_GET['mint_quiz'] ) ) : 0;
$is_logged_in    = is_user_logged_in();
$quiz_essay_only = false;
if ( null !== $context->quiz && array() !== $context->quiz->questions ) {
	$quiz_essay_only = true;
	foreach ( $context->quiz->questions as $quiz_question ) {
		if ( 'essay' !== $quiz_question->type ) {
			$quiz_essay_only = false;
			break;
		}
	}
}
$block_essay_quiz   = $quiz_essay_only && $is_logged_in && ! $context->isEnrolled && empty( $context->isStudentPreview );
$start_quiz_phase   = $is_logged_in && ( 'quiz' === $mint_focus || $mint_quiz_param > 0 ) && ! empty( $context->quizRequired ) && ! $block_essay_quiz;
$has_quiz_result    = array() !== ( is_array( $context->lastQuizResult ) ? $context->lastQuizResult : array() );
$next_lesson_url    = null !== $context->nextLessonId ? $lessonUrl( (int) $context->nextLessonId ) : '';
$leave_url          = is_string( $leaveUrl ?? null ) ? (string) $leaveUrl : $dashboardUrl;
$enrollCtaUrl       = is_string( $enrollCtaUrl ?? null ) ? $enrollCtaUrl : '';
$enrollCtaLabel     = is_string( $enrollCtaLabel ?? null ) ? $enrollCtaLabel : '';
$lesson_box_svg     = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20v-5"/></svg>';
$glyphs             = array(
	'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#33334A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20v-5"/></svg>',
	'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#33334A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/></svg>',
	'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#33334A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg>',
);
$player_base_url    = is_string( $playerBaseUrl ?? null ) && '' !== $playerBaseUrl ? $playerBaseUrl : home_url( '/' );
$complete_url       = add_query_arg(
	array(
		'mint_course'   => (string) $context->courseId,
		'mint_lesson'   => (string) $lesson->id,
		'mint_complete' => '1',
	),
	$player_base_url
);
$player_config      = array(
	'courseId'         => (int) $context->courseId,
	'lessonId'         => (int) $lesson->id,
	'completeUrl'      => $complete_url,
	'progressPct'      => (float) $context->progressPct,
	'isComplete'       => (bool) $context->isCurrentLessonComplete,
	'completedIds'     => array_map( 'intval', $completedIds ),
	'orderedLessonIds' => array_map( 'intval', $orderedLessonIds ),
	'isEnrolled'       => (bool) $context->isEnrolled,
	'studentPreview'   => ! empty( $context->isStudentPreview ),
	'draftPreview'     => ! empty( $context->isDraftPreview ),
	'quizRequired'     => (bool) $context->quizRequired,
	'hasPassedQuiz'    => (bool) $context->hasPassedQuiz,
	'hasQuizResult'    => (bool) $has_quiz_result,
	// A finished course opens the lesson itself so the student can review it.
	// A stored quiz result still shows under the lesson. mint_focus=quiz opens the quiz.
	'quizPhase'        => (bool) ( $start_quiz_phase || ( $has_quiz_result && empty( $context->isCourseComplete ) ) ),
	'videoProgression' => (bool) $videoProgression,
	'watchNonce'       => $videoProgression ? wp_create_nonce( VideoWatchNonce::action( (int) $lesson->id ) ) : null,
	'autoComplete'     => (bool) ( $context->isEnrolled && ! $context->canMarkComplete && empty( $context->isReviewMode ) ),
	'nextLessonUrl'    => $next_lesson_url,
	'railCollapsed'    => false,
	'openSectionId'    => null !== $open_section_id ? (int) $open_section_id : null,
);
$player_config_json = wp_json_encode( $player_config );
if ( ! is_string( $player_config_json ) ) {
	$player_config_json = '{}';
}
$draft_lesson_ids = array_map( 'intval', is_array( $context->draftLessonIds ) ? $context->draftLessonIds : array() );
$draft_quiz_ids   = array_map( 'intval', is_array( $context->draftQuizIds ) ? $context->draftQuizIds : array() );
$lesson_is_draft  = ! empty( $context->isDraftPreview ) && in_array( (int) $lesson->id, $draft_lesson_ids, true );
?>
<div
	class="lview"
	x-data="mintCoursePlayer(<?php echo esc_attr( $player_config_json ); ?>)"
>
	<?php if ( ! empty( $context->isDraftPreview ) ) : ?>
		<div class="banner">
			<span></span>
			<span>
				<?php esc_html_e( 'Draft preview. Draft items are included and nothing is saved.', 'mint-lms' ); ?>
				<?php if ( '' !== $leave_url ) : ?>
					<a href="<?php echo esc_url( $leave_url ); ?>"><?php esc_html_e( 'Leave preview', 'mint-lms' ); ?></a>
				<?php endif; ?>
			</span>
		</div>
	<?php elseif ( ! empty( $context->isStudentPreview ) ) : ?>
		<div class="banner">
			<span></span>
			<span>
				<?php esc_html_e( 'Student preview', 'mint-lms' ); ?>
				<?php if ( '' !== $leave_url ) : ?>
					<a href="<?php echo esc_url( $leave_url ); ?>"><?php esc_html_e( 'Leave', 'mint-lms' ); ?></a>
				<?php endif; ?>
			</span>
		</div>
	<?php elseif ( ! empty( $context->isReviewMode ) ) : ?>
		<div class="banner">
			<span></span>
			<span><?php esc_html_e( 'Preview mode. This is how students see this lesson. Attempts and progress are not saved.', 'mint-lms' ); ?></span>
		</div>
	<?php endif; ?>

	<div class="lv-top">
		<a class="lv-back mint-no-underline" href="<?php echo esc_url( $leave_url ); ?>">
			<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#33334A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 4.5-6 5.5 6 5.5"/></svg>
			<?php esc_html_e( 'Course', 'mint-lms' ); ?>
		</a>
		<nav class="lv-crumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'mint-lms' ); ?>">
			<span id="lvGroup"><?php echo esc_html( $current_section ); ?></span>
			<span class="lv-sl" aria-hidden="true">&#8250;</span>
			<b><?php echo esc_html( $lesson->title ); ?></b>
		</nav>
	</div>

	<div class="lv-wrap" id="lvWrap" :class="{ collapsed: railCollapsed }">
		<aside class="lv-side">
			<div class="lv-side-head">
				<div class="lv-side-title"><?php esc_html_e( 'Course content', 'mint-lms' ); ?></div>
				<button
					class="lv-rail-btn"
					type="button"
					:aria-label="railCollapsed ? '<?php echo esc_js( __( 'Expand course content', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Collapse course content', 'mint-lms' ) ); ?>'"
					@click="railCollapsed = !railCollapsed"
				>
					<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :style="railCollapsed ? 'transform:rotate(180deg)' : ''"><path d="m12 5-5 5 5 5"/></svg>
				</button>
			</div>
			<div class="lv-summary">
				<div class="lv-side-prog">
					<?php
					printf(
						/* translators: 1: completed lessons, 2: total lessons */
						esc_html__( '%1$d of %2$d complete', 'mint-lms' ),
						(int) $done_lessons,
						(int) $total_lessons
					);
					?>
				</div>
				<div class="lv-side-bar"><i style="width:<?php echo esc_attr( (string) $pct ); ?>%"></i></div>
			</div>

			<div id="lvNav">
			<?php
			$rail_lesson_n = 0;
			$group_n       = 0;
			$tick_svg      = '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 10.5 3.2 3.2L15 7"/></svg>';
			$lock_svg      = '<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="#8E8EA6" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><rect x="5" y="9" width="10" height="7.5" rx="2"/><path d="M7.5 9V6.8a2.5 2.5 0 0 1 5 0V9"/></svg>';

			foreach ( $context->structure->sections as $si => $section ) :
				$sec_id = (int) $section->id;
				if ( $sec_id > 0 ) {
					++$group_n;
				}
				$sec_lessons = $section->lessons;
				$sec_total   = count( $sec_lessons );
				$sec_done    = 0;
				foreach ( $sec_lessons as $sl ) {
					if ( in_array( (int) $sl->id, $completedIds, true ) ) {
						++$sec_done;
					}
				}
				$sec_pct   = $sec_total > 0 ? (int) round( ( $sec_done / $sec_total ) * 100 ) : 0;
				$glyph     = $glyphs[ $si % count( $glyphs ) ];
				$is_open   = (int) $open_section_id === $sec_id || ( 0 === $sec_id && 0 === $open_section_id );
				$sec_title = '' !== trim( $section->title ) ? $section->title : __( 'Lessons', 'mint-lms' );
				$sec_tip   = sprintf(
					/* translators: 1: group title, 2: completed lessons, 3: total lessons */
					__( '%1$s · %2$d of %3$d done', 'mint-lms' ),
					$sec_title,
					$sec_done,
					$sec_total
				);
				?>
				<section
					class="lv-sec<?php echo $is_open ? ' open' : ''; ?>"
					:class="{ 'open': Number(openSectionId) === <?php echo (int) $sec_id; ?> }"
				>
					<button
						class="lv-sec-h"
						type="button"
						@click="openSectionId = Number(openSectionId) === <?php echo (int) $sec_id; ?> ? -1 : <?php echo (int) $sec_id; ?>"
						:aria-expanded="Number(openSectionId) === <?php echo (int) $sec_id; ?> ? 'true' : 'false'"
					>
						<span class="lv-sec-ico" style="--p:<?php echo esc_attr( (string) $sec_pct ); ?>%" data-tip="<?php echo esc_attr( $sec_tip ); ?>">
							<?php if ( $sec_id > 0 ) : ?>
								<b class="lv-num"><?php echo esc_html( (string) $group_n ); ?></b>
							<?php else : ?>
								<span class="lv-lesson-ico"><?php echo $lesson_box_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?></span>
							<?php endif; ?>
							<span class="lv-glyph"><?php echo $glyph; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?></span>
						</span>
						<span class="lv-sec-n"><?php echo esc_html( $sec_title ); ?></span>
						<span class="lv-sec-c"><?php echo esc_html( $sec_done . '/' . $sec_total ); ?></span>
						<svg class="lv-chev" width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#33334A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
					</button>
					<ol class="lv-tl">
						<?php
						foreach ( $sec_lessons as $sectionLesson ) :
							++$rail_lesson_n;
							$isCurrent        = $sectionLesson->id === $lesson->id;
							$accessible       = ( $context->isEnrolled || ! empty( $context->isStudentPreview ) || $sectionLesson->isPreview || ! empty( $context->isReviewMode ) ) && ! $sectionLesson->isDripLocked;
							$lessonId         = (int) $sectionLesson->id;
							$is_done          = in_array( $lessonId, $completedIds, true );
							$lesson_has_quiz  = ! empty( $sectionLesson->hasQuiz );
							$lock_reason      = is_string( $sectionLesson->lockReason ?? null ) && '' !== $sectionLesson->lockReason
								? $sectionLesson->lockReason
								: ForbiddenException::REASON_DRIP;
							$lock_message     = StudentCopy::lockMessage(
								$lock_reason,
								is_string( $sectionLesson->dripMessage ?? null ) ? (string) $sectionLesson->dripMessage : ''
							);
							$progression_lock = ForbiddenException::REASON_PROGRESSION === $lock_reason;
							$sub              = $lesson_has_quiz ? __( 'Quiz', 'mint-lms' ) : __( 'Lesson', 'mint-lms' );
							$it_class         = 'lv-it mint-no-underline';
							if ( $is_done ) {
								$it_class .= ' done';
							}
							if ( $isCurrent ) {
								$it_class .= ' on';
							}
							$lesson_is_draft_item = ! empty( $context->isDraftPreview ) && in_array( (int) $sectionLesson->id, $draft_lesson_ids, true );
							?>
							<li>
								<?php if ( $accessible ) : ?>
									<a
										class="<?php echo esc_attr( $it_class ); ?>"
										href="<?php echo esc_url( $lessonUrl( $sectionLesson->id ) ); ?>"
										:class="{
											on: <?php echo $isCurrent ? 'true' : 'false'; ?>,
											done: completedIds.includes(<?php echo (int) $lessonId; ?>)
										}"
									>
										<span class="lv-node">
											<template x-if="completedIds.includes(<?php echo (int) $lessonId; ?>)">
												<?php echo $tick_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
											</template>
											<template x-if="!completedIds.includes(<?php echo (int) $lessonId; ?>)">
												<span><?php echo esc_html( (string) $rail_lesson_n ); ?></span>
											</template>
										</span>
										<span class="lv-meta">
											<span class="lv-t"><?php echo esc_html( $sectionLesson->title ); ?></span>
											<span class="lv-sub">
												<?php echo esc_html( $sub ); ?>
												<?php if ( $lesson_is_draft_item ) : ?>
													<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
												<?php endif; ?>
											</span>
										</span>
									</a>
								<?php else : ?>
									<?php if ( $progression_lock ) : ?>
										<template x-if="lessonUnlocked(<?php echo (int) $lessonId; ?>)">
											<a class="lv-it mint-no-underline" href="<?php echo esc_url( $lessonUrl( $sectionLesson->id ) ); ?>">
												<span class="lv-node"><?php echo esc_html( (string) $rail_lesson_n ); ?></span>
												<span class="lv-meta">
													<span class="lv-t"><?php echo esc_html( $sectionLesson->title ); ?></span>
													<span class="lv-sub">
														<?php echo esc_html( $sub ); ?>
														<?php if ( $lesson_is_draft_item ) : ?>
															<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
														<?php endif; ?>
													</span>
												</span>
											</a>
										</template>
									<?php endif; ?>
									<div
										class="lv-it locked"
										<?php echo $progression_lock ? 'x-bind:hidden="lessonUnlocked(' . (int) $lessonId . ')"' : ''; ?>
										data-tip="<?php echo esc_attr( $lock_message ); ?>"
										title="<?php echo esc_attr( $lock_message ); ?>"
									>
										<span class="lv-node"><?php echo $lock_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
										<span class="lv-meta">
											<span class="lv-t"><?php echo esc_html( $sectionLesson->title ); ?></span>
											<span class="lv-sub">
												<?php echo esc_html( $sub ); ?>
												<?php if ( '' !== $lock_message ) : ?>
													<span><?php echo esc_html( $lock_message ); ?></span>
												<?php endif; ?>
												<?php if ( $lesson_is_draft_item ) : ?>
													<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
												<?php endif; ?>
											</span>
										</span>
									</div>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ol>
				</section>
			<?php endforeach; ?>
			</div>
		</aside>
		<div class="tipbox" id="mintLvTip" aria-hidden="true"></div>

		<main class="lv-main">
			<?php
			$step1_done = $context->isCurrentLessonComplete || $start_quiz_phase;
			$step2_done = ! empty( $context->hasPassedQuiz );
			$step2_cur  = $start_quiz_phase && ! $step2_done;
			$st_check   = '<svg class="st-check" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 10.5 3.2 3.2L15 7"/></svg>';
			?>
			<div class="steps-row">
				<div class="steps" aria-hidden="false">
					<span class="st<?php echo $step1_done ? ' done' : ' cur'; ?>" :class="(isComplete || quizPhase) ? 'done' : 'cur'">
						<span class="st-n">
							<span class="st-num"<?php echo $step1_done ? ' hidden' : ''; ?> x-bind:hidden="isComplete || quizPhase">1</span>
							<span class="st-check-wrap"<?php echo $step1_done ? '' : ' hidden'; ?> x-bind:hidden="!(isComplete || quizPhase)"><?php echo $st_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
						</span>
					</span>
					<?php if ( $context->quizRequired ) : ?>
						<span class="st-line<?php echo ( $step1_done || $step2_done ) ? ' done' : ''; ?>" :class="{ 'done': isComplete || hasPassedQuiz || quizPhase }"></span>
						<span class="st<?php echo $step2_done ? ' done' : ( $step2_cur ? ' cur' : '' ); ?>" :class="hasPassedQuiz ? 'done' : (quizPhase ? 'cur' : '')">
							<span class="st-n">
								<span class="st-num"<?php echo $step2_done ? ' hidden' : ''; ?> x-bind:hidden="hasPassedQuiz">2</span>
								<span class="st-check-wrap"<?php echo $step2_done ? '' : ' hidden'; ?> x-bind:hidden="!hasPassedQuiz"><?php echo $st_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></span>
							</span>
							<?php esc_html_e( 'Quiz', 'mint-lms' ); ?>
						</span>
					<?php endif; ?>
				</div>
				<div class="lv-prog">
					<span>
						<?php
						printf(
							/* translators: 1: completed lessons, 2: total lessons */
							esc_html__( '%1$d of %2$d done', 'mint-lms' ),
							(int) $done_lessons,
							(int) $total_lessons
						);
						?>
					</span>
					<div class="lv-bar"><i style="width:<?php echo esc_attr( (string) $pct ); ?>%" :style="'width:' + Math.round(progressPct) + '%'"></i></div>
				</div>
			</div>

			<article class="lv-card">
				<div class="lv-kicker">
					<?php
					printf(
						/* translators: 1: current lesson number, 2: total lessons */
						esc_html__( 'Lesson %1$d of %2$d', 'mint-lms' ),
						(int) $lesson_index,
						(int) $total_lessons
					);
					?>
				</div>
				<h2>
					<?php echo esc_html( $lesson->title ); ?>
					<?php if ( $lesson_is_draft ) : ?>
						<span class="mint-s3b-badge mint-s3b-badge--sm"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
					<?php endif; ?>
				</h2>

				<div class="lv-body mint-rich-text" x-show="!quizPhase">
					<?php if ( $showVideoBefore ) : ?>
						<div class="mint-aspect-video mint-w-full mint-overflow-hidden mint-rounded-xl" style="margin-bottom:16px">
							<?php echo \MintLMS\Infrastructure\Security\OutputKses::embed( (string) $videoEmbed ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted embed HTML. ?>
						</div>
					<?php endif; ?>

					<?php if ( '' !== $lesson->content ) : ?>
						<?php echo \MintLMS\Infrastructure\Security\OutputKses::studentRichText( wpautop( $lesson->content ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted student rich text. ?>
					<?php endif; ?>

					<?php if ( is_string( $attachmentUrl ) && '' !== $attachmentUrl ) : ?>
						<p>
							<a href="<?php echo esc_url( $attachmentUrl ); ?>" class="rd-btn mint-no-underline" download>
								<?php esc_html_e( 'Download attachment', 'mint-lms' ); ?>
							</a>
						</p>
					<?php endif; ?>

					<?php if ( $showVideoAfter ) : ?>
						<div class="mint-aspect-video mint-w-full mint-overflow-hidden mint-rounded-xl" style="margin-top:16px">
							<?php echo \MintLMS\Infrastructure\Security\OutputKses::embed( (string) $videoEmbed ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted embed HTML. ?>
						</div>
					<?php endif; ?>

					<?php if ( '' !== trim( wp_strip_all_tags( $materialsHtml ) ) || str_contains( $materialsHtml, '<img' ) ) : ?>
						<aside style="margin-top:18px;padding:16px;border:1px solid #D5F5E6;border-radius:16px;background:#F3FFFB">
							<div class="lv-kicker" style="margin:0"><?php esc_html_e( 'Lesson materials', 'mint-lms' ); ?></div>
							<div class="mint-rich-text" style="margin-top:10px"><?php echo \MintLMS\Infrastructure\Security\OutputKses::studentRichText( $materialsHtml ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted student rich text. ?></div>
						</aside>
					<?php endif; ?>
				</div>

				<?php
				$isReviewMode = ! empty( $context->isReviewMode );
				if ( ! $is_logged_in && ! empty( $context->currentLesson->isPreview ) && null !== $context->quiz && $context->quizRequired ) :
					$guest_lesson_url = $lessonUrl( (int) $lesson->id );
					$guest_login_url  = wp_login_url( $guest_lesson_url );
					?>
					<div class="lv-action">
						<div class="lv-act-row">
							<div class="lv-hint"><?php echo esc_html( $context->quiz->title ); ?></div>
							<a href="<?php echo esc_url( $guest_login_url ); ?>" class="lv-cta mint-no-underline"><?php esc_html_e( 'Log in to take this quiz', 'mint-lms' ); ?></a>
						</div>
						<?php if ( get_option( 'users_can_register' ) ) : ?>
							<p style="margin:8px 0 0;font-size:13px;color:#5C5C77">
								<a href="<?php echo esc_url( wp_registration_url() ); ?>" class="lv-ghost mint-no-underline"><?php esc_html_e( 'Create an account', 'mint-lms' ); ?></a>
							</p>
						<?php endif; ?>
					</div>
					<?php
				elseif ( $isReviewMode && null !== $context->quiz && '' !== $quizPreviewUrl && empty( $context->isStudentPreview ) ) :
					?>
					<div class="lv-action">
						<div class="lv-act-row">
							<div class="lv-hint"><?php echo esc_html( $context->quiz->title ); ?></div>
							<a href="<?php echo esc_url( $quizPreviewUrl ); ?>" class="lv-cta mint-no-underline"><?php esc_html_e( 'Start quiz', 'mint-lms' ); ?></a>
						</div>
					</div>
					<?php
				elseif ( $block_essay_quiz && null !== $context->quiz && $context->quizRequired ) :
					?>
					<div class="lv-action">
						<div class="lv-act-row">
							<div class="lv-hint"><?php esc_html_e( 'Enroll in this course to take this quiz.', 'mint-lms' ); ?></div>
							<?php if ( '' !== $enrollCtaUrl && '' !== $enrollCtaLabel ) : ?>
								<a href="<?php echo esc_url( $enrollCtaUrl ); ?>" class="lv-cta mint-no-underline"><?php echo esc_html( $enrollCtaLabel ); ?></a>
							<?php endif; ?>
						</div>
					</div>
					<?php
				elseif ( $is_logged_in && ( ! empty( $context->isStudentPreview ) || ! $isReviewMode ) && null !== $context->quiz && $context->quizRequired ) :
					$quiz_panel_open = $start_quiz_phase || ! empty( $context->hasPassedQuiz ) || $has_quiz_result;
					?>
					<div
						id="mint-player-quiz"
						class="lv-action mint-player-quiz-panel"
						x-ref="quizPanel"
						<?php echo $quiz_panel_open ? '' : 'hidden'; ?>
						x-bind:hidden="!(quizPhase || hasPassedQuiz || hasQuizResult)"
					>
						<?php
						$quiz            = $context->quiz;
						$quizRequired    = true;
						$hasPassedQuiz   = ! empty( $context->isStudentPreview ) ? false : $context->hasPassedQuiz;
						$lessonComplete  = ! empty( $context->isStudentPreview ) ? false : ! empty( $context->isCurrentLessonComplete );
						$isEnrolled      = ! empty( $context->isStudentPreview ) ? true : $context->isEnrolled;
						$isPreviewLesson = ! empty( $context->currentLesson->isPreview );
						$isReviewMode    = ! empty( $context->isStudentPreview );
						$attemptsUsed    = ! empty( $context->isStudentPreview ) ? 0 : $context->quizAttemptsUsed;
						$quizHeading     = false;
						$quizIsDraft     = ! empty( $context->isDraftPreview ) && in_array( (int) $quiz->id, $draft_quiz_ids, true );
						$isDraftPreview  = ! empty( $context->isDraftPreview );
						$lastQuizResult  = is_array( $context->lastQuizResult ) ? $context->lastQuizResult : array();
						require MINTLMS_PATH . 'templates/student/quiz.php';
						?>
					</div>
					<?php
				endif;

				$can_act           = ( $context->isEnrolled && $context->canMarkComplete ) || ! empty( $context->isStudentPreview );
				$auto_path         = $context->isEnrolled && ! $context->canMarkComplete && empty( $context->isReviewMode );
				$can_open_quiz     = $is_logged_in && ( $can_act || $auto_path || ! empty( $context->currentLesson->isPreview ) );
				$show_start_quiz   = $context->quizRequired && ! $context->hasPassedQuiz && ! $start_quiz_phase && ! $context->isCurrentLessonComplete && empty( $block_essay_quiz );
				$show_mark         = ! $context->isCurrentLessonComplete && ! $show_start_quiz && ( ! $context->quizRequired || $context->hasPassedQuiz );
				$show_next_primary = $context->isCurrentLessonComplete && '' !== $next_lesson_url;
				$show_complete_ok  = $context->isCurrentLessonComplete && '' === $next_lesson_url;
				// Hide lesson CTAs while quiz panel is open (attempt or already-passed).
				$action_hidden = $start_quiz_phase || ! empty( $context->hasPassedQuiz ) || $has_quiz_result;
				?>

				<div class="lv-action"<?php echo $action_hidden ? ' hidden' : ''; ?> x-bind:hidden="quizPhase || (quizRequired && (hasPassedQuiz || hasQuizResult))">
					<p class="mint-m-0 mint-text-sm" style="color:#c0392b;width:100%" hidden x-bind:hidden="!error" x-text="error"></p>

					<?php if ( $can_open_quiz || $show_next_primary || $show_complete_ok ) : ?>
						<?php if ( $context->quizRequired ) : ?>
							<div class="lv-act-row"<?php echo $show_start_quiz ? '' : ' hidden'; ?> x-bind:hidden="!showStartQuizCta()">
								<div class="lv-hint"><?php esc_html_e( 'Read the lesson, then start the quiz.', 'mint-lms' ); ?></div>
								<button type="button" class="lv-cta" @click="startQuiz()">
									<?php esc_html_e( 'Start Quiz', 'mint-lms' ); ?>
								</button>
							</div>
						<?php endif; ?>

						<?php if ( $can_act ) : ?>
							<div class="lv-act-row"<?php echo $show_mark ? '' : ' hidden'; ?> x-bind:hidden="!showMarkCompleteCta()">
								<div class="lv-hint"><?php echo $context->quizRequired ? esc_html__( 'Mark this lesson complete to continue.', 'mint-lms' ) : esc_html__( 'Read the lesson, then mark it complete to continue.', 'mint-lms' ); ?></div>
								<button type="button" class="lv-cta" :disabled="marking || (videoProgression && !videoWatched)" @click="markComplete()">
									<span x-text="marking ? mintLmsStudent.i18n.marking : (<?php echo null !== $context->nextLessonId ? 'true' : 'false'; ?> ? '<?php echo esc_js( __( 'Mark Complete & Continue', 'mint-lms' ) ); ?>' : mintLmsStudent.i18n.markComplete)"><?php echo null !== $context->nextLessonId ? esc_html__( 'Mark Complete & Continue', 'mint-lms' ) : esc_html__( 'Mark complete', 'mint-lms' ); ?></span>
								</button>
							</div>
						<?php elseif ( $auto_path ) : ?>
							<div class="lv-hint"<?php echo ( ! $context->isCurrentLessonComplete && ! $show_start_quiz ) ? '' : ' hidden'; ?> x-bind:hidden="isComplete || showStartQuizCta()"><?php esc_html_e( 'This lesson completes automatically when the required video and quiz steps are done.', 'mint-lms' ); ?></div>
						<?php endif; ?>

						<div class="lv-act-row"<?php echo $show_next_primary ? '' : ' hidden'; ?> x-bind:hidden="!showNextLessonCta()">
							<div class="lv-hint"><?php esc_html_e( 'Lesson complete. Continue to the next lesson.', 'mint-lms' ); ?></div>
							<?php if ( '' !== $next_lesson_url ) : ?>
								<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $next_lesson_url ); ?>"><?php esc_html_e( 'Next lesson', 'mint-lms' ); ?></a>
							<?php endif; ?>
						</div>

						<div class="lv-act-row"<?php echo $show_complete_ok ? '' : ' hidden'; ?> x-bind:hidden="!showFinishCourseCta()">
							<div class="lv-hint"><?php esc_html_e( 'This was the last lesson. Open your course complete page.', 'mint-lms' ); ?></div>
							<button type="button" class="lv-cta" @click="goToCourseComplete()">
								<?php esc_html_e( 'Finish course', 'mint-lms' ); ?>
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
							</button>
						</div>
					<?php endif; ?>
				</div>
			</article>

			<div class="lv-nav">
				<?php if ( null !== $context->previousLessonId ) : ?>
					<a class="lv-prev mint-no-underline" href="<?php echo esc_url( $lessonUrl( $context->previousLessonId ) ); ?>">
						<span class="pv-ico" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m11 6-6 6 6 6"/></svg>
						</span>
						<span class="pv-txt">
							<span class="pv-k"><?php esc_html_e( 'Previous lesson', 'mint-lms' ); ?></span>
							<span class="pv-t"><?php echo esc_html( $prev_title ); ?></span>
						</span>
					</a>
				<?php else : ?>
					<span></span>
				<?php endif; ?>
				<?php
				/*
				 * Next lesson lives only on the lv-action banner (showNextLessonCta)
				 * so it cannot duplicate under an open quiz.
				 */
				?>
				<span></span>
			</div>
		</main>
	</div>
</div>
