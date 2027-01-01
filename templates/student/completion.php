<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Student\Dto\StudentCourseCompletionStatsDto;
use MintLMS\Application\Student\Dto\StudentPlayerContextDto;

/** @var StudentPlayerContextDto $context */
/** @var StudentCourseCompletionStatsDto $stats */
$context        = $context;
$stats          = $stats ?? new StudentCourseCompletionStatsDto( 0, 0, 0, 0, 0, null, null, 0, 0, 0 );
$studentName    = is_string( $studentName ?? null ) && '' !== $studentName ? $studentName : __( 'Learner', 'mint-lms' );
$dashboardUrl   = $dashboardUrl ?? home_url( '/' );
$overviewUrl    = $overviewUrl ?? home_url( '/' );
$reviewUrl      = is_string( $reviewUrl ?? null ) && '' !== $reviewUrl ? $reviewUrl : $overviewUrl;
$catalogUrl     = $catalogUrl ?? home_url( '/' );
$certificateUrl = $certificateUrl ?? null;

if ( $stats->lessonsTotal <= 0 ) {
	$lessonsSub = __( 'No lessons in this course', 'mint-lms' );
} elseif ( $stats->lessonsCompleted < $stats->lessonsTotal ) {
	$lessonsSub = sprintf(
		/* translators: 1: completed, 2: total */
		__( '%1$d of %2$d lessons finished', 'mint-lms' ),
		$stats->lessonsCompleted,
		$stats->lessonsTotal
	);
} elseif ( $stats->sectionCount > 0 ) {
	$lessonsSub = sprintf(
		/* translators: %d: lesson group count */
		_n( 'All lessons in %d group', 'All lessons in %d groups', $stats->sectionCount, 'mint-lms' ),
		$stats->sectionCount
	);
} else {
	$lessonsSub = __( 'All lessons finished', 'mint-lms' );
}

if ( null !== $stats->passMarkPercent ) {
	$quizSub = sprintf(
		/* translators: %d: pass percent */
		__( 'Pass mark is %d%%', 'mint-lms' ),
		$stats->passMarkPercent
	);
} elseif ( $stats->quizzesTotal > 0 ) {
	$quizSub = __( 'Pass marks vary by quiz', 'mint-lms' );
} else {
	$quizSub = __( 'No quizzes in this course', 'mint-lms' );
}

$gradeLabel = null !== $stats->averageGradePercent
	? (string) (int) round( (float) $stats->averageGradePercent ) . '%'
	: '—';

$quizBoot = wp_json_encode(
	array(
		'courseId' => (int) $context->courseId,
	)
);
if ( ! is_string( $quizBoot ) ) {
	$quizBoot = '{}';
}
?>
<div
	class="mint-cc cv-frame"
	x-data="mintCourseComplete(<?php echo esc_attr( $quizBoot ); ?>)"
>
	<div class="mint-cc__page">

		<section class="mint-cc__hero">
			<div class="mint-cc__badge" aria-hidden="true">
				<svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 9.5 17 19 7.5"/></svg>
			</div>
			<div class="mint-cc__eyebrow"><i></i><?php esc_html_e( 'Course completed', 'mint-lms' ); ?></div>
			<h1 class="mint-cc__title">
				<?php
				printf(
					/* translators: %s: student first name */
					esc_html__( 'Well done, %s', 'mint-lms' ),
					esc_html( $studentName )
				);
				?>
			</h1>
			<p class="mint-cc__lead">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: course title (bold) */
						__( 'You have finished <b>%s</b>. Every lesson is complete and your quiz results are saved to your profile.', 'mint-lms' ),
						esc_html( $context->courseTitle )
					),
					array( 'b' => array() )
				);
				?>
			</p>
			<div class="mint-cc__actions">
				<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $dashboardUrl ); ?>">
					<?php esc_html_e( 'Back to my courses', 'mint-lms' ); ?>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
				</a>
				<a class="lv-cta ghost mint-no-underline" href="<?php echo esc_url( $reviewUrl ); ?>">
					<?php esc_html_e( 'Review lessons', 'mint-lms' ); ?>
				</a>
				<?php if ( is_string( $certificateUrl ) && '' !== $certificateUrl ) : ?>
					<a class="lv-cta ghost mint-no-underline" href="<?php echo esc_url( $certificateUrl ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Download certificate', 'mint-lms' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</section>

		<section class="mint-cc__results">
			<div class="mint-cc__stat">
				<div class="mint-cc__stat-ic" aria-hidden="true">
					<svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
				</div>
				<div class="mint-cc__stat-lbl"><?php esc_html_e( 'Lessons completed', 'mint-lms' ); ?></div>
				<div class="mint-cc__stat-val"><?php echo esc_html( (string) $stats->lessonsCompleted . ' / ' . (string) $stats->lessonsTotal ); ?></div>
				<div class="mint-cc__stat-sub"><?php echo esc_html( $lessonsSub ); ?></div>
			</div>
			<div class="mint-cc__stat">
				<div class="mint-cc__stat-ic" aria-hidden="true">
					<svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3 8-8"/><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/></svg>
				</div>
				<div class="mint-cc__stat-lbl"><?php esc_html_e( 'Quizzes passed', 'mint-lms' ); ?></div>
				<div class="mint-cc__stat-val"><?php echo esc_html( (string) $stats->quizzesPassed . ' / ' . (string) $stats->quizzesTotal ); ?></div>
				<div class="mint-cc__stat-sub"><?php echo esc_html( $quizSub ); ?></div>
			</div>
			<div class="mint-cc__stat">
				<div class="mint-cc__stat-ic" aria-hidden="true">
					<svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 2"/></svg>
				</div>
				<div class="mint-cc__stat-lbl"><?php esc_html_e( 'Your total grade', 'mint-lms' ); ?></div>
				<div class="mint-cc__stat-val"><?php echo esc_html( $gradeLabel ); ?></div>
				<div class="mint-cc__stat-sub"><?php esc_html_e( 'Average across all quizzes', 'mint-lms' ); ?></div>
			</div>
		</section>

		<section class="mint-cc__panel">
			<div class="mint-cc__panel-h">
				<div>
					<h2><?php esc_html_e( 'Your progress', 'mint-lms' ); ?></h2>
					<p><?php esc_html_e( 'How you did in each part of the course', 'mint-lms' ); ?></p>
				</div>
			</div>
			<div class="mint-cc__row">
				<div class="mint-cc__k">
					<?php esc_html_e( 'Lessons', 'mint-lms' ); ?>
					<small>
						<?php
						printf(
							/* translators: 1: done, 2: total */
							esc_html__( '%1$d of %2$d finished', 'mint-lms' ),
							(int) $stats->lessonsCompleted,
							(int) $stats->lessonsTotal
						);
						?>
					</small>
				</div>
				<div class="mint-cc__track"><i style="width:<?php echo esc_attr( (string) $stats->lessonsProgressPct ); ?>%"></i></div>
				<div class="mint-cc__v"><?php echo esc_html( (string) $stats->lessonsProgressPct ); ?>%</div>
			</div>
			<div class="mint-cc__row">
				<div class="mint-cc__k">
					<?php esc_html_e( 'Quizzes', 'mint-lms' ); ?>
					<small>
						<?php
						printf(
							/* translators: 1: passed, 2: total */
							esc_html__( '%1$d of %2$d passed', 'mint-lms' ),
							(int) $stats->quizzesPassed,
							(int) $stats->quizzesTotal
						);
						?>
					</small>
				</div>
				<div class="mint-cc__track"><i style="width:<?php echo esc_attr( (string) $stats->quizzesProgressPct ); ?>%"></i></div>
				<div class="mint-cc__v"><?php echo esc_html( (string) $stats->quizzesProgressPct ); ?>%</div>
			</div>
			<div class="mint-cc__row">
				<div class="mint-cc__k">
					<?php esc_html_e( 'Total grade', 'mint-lms' ); ?>
					<small><?php esc_html_e( 'Average score across quizzes', 'mint-lms' ); ?></small>
				</div>
				<div class="mint-cc__track"><i style="width:<?php echo esc_attr( (string) $stats->gradeProgressPct ); ?>%"></i></div>
				<div class="mint-cc__v"><?php echo esc_html( $gradeLabel ); ?></div>
			</div>
		</section>

		<section class="mint-cc__next">
			<a class="mint-cc__card-link mint-no-underline" href="<?php echo esc_url( $catalogUrl ); ?>">
				<div class="mint-cc__card-ic" aria-hidden="true">
					<svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6"/><path d="M20 20l-4.2-4.2"/></svg>
				</div>
				<div>
					<b><?php esc_html_e( 'Find more courses', 'mint-lms' ); ?></b>
					<span><?php esc_html_e( 'Browse the catalog for your next course.', 'mint-lms' ); ?></span>
				</div>
				<svg class="mint-cc__go" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10h11m-4-4 4 4-4 4"/></svg>
			</a>
			<button type="button" class="mint-cc__card-link" @click="openReview = !openReview" :aria-expanded="openReview">
				<div class="mint-cc__card-ic" aria-hidden="true">
					<svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v11H8l-4 4z"/></svg>
				</div>
				<div>
					<b x-text="saved ? '<?php echo esc_js( __( 'View your review', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Leave a review', 'mint-lms' ) ); ?>'"></b>
					<span x-text="saved ? '<?php echo esc_js( __( 'Open a read-only copy of your submitted review.', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Tell other learners what you thought of this course.', 'mint-lms' ) ); ?>'"></span>
				</div>
				<svg class="mint-cc__go" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10h11m-4-4 4 4-4 4"/></svg>
			</button>
		</section>

		<section class="mint-cc__review" id="mint-cc-review" x-show="openReview" x-cloak>
			<template x-if="saved">
				<div class="mint-cc__review-done">
					<div class="mint-cc__review-done-head">
						<div class="mint-cc__review-badge"><?php esc_html_e( 'Review submitted', 'mint-lms' ); ?></div>
						<p class="mint-cc__review-hint"><?php esc_html_e( 'Thanks. Your review was saved. This is a read-only copy of what you submitted.', 'mint-lms' ); ?></p>
					</div>
					<div class="mint-cc__review-done-card">
						<div class="mint-cc__review-done-label"><?php esc_html_e( 'Your rating', 'mint-lms' ); ?></div>
						<div class="mint-cc__rating-display" role="img" :aria-label="rating + ' / 5'">
							<template x-for="n in [1,2,3,4,5]" :key="'done-star-' + n">
								<span class="mint-cc__rating-dot" :class="{ 'is-on': rating >= n }" aria-hidden="true">★</span>
							</template>
							<span class="mint-cc__rating-num" x-text="rating + ' / 5'"></span>
						</div>
						<div class="mint-cc__review-done-label" style="margin-top:16px"><?php esc_html_e( 'Your comment', 'mint-lms' ); ?></div>
						<div class="mint-cc__review-quote" x-show="text" x-text="text"></div>
						<div class="mint-cc__review-quote mint-cc__review-quote--empty" x-show="!text"><?php esc_html_e( 'No written comment.', 'mint-lms' ); ?></div>
					</div>
				</div>
			</template>

			<template x-if="!saved">
				<div>
					<h2><?php esc_html_e( 'Your review', 'mint-lms' ); ?></h2>
					<p class="mint-cc__review-req"><?php esc_html_e( 'Star rating is required. Written comment is optional.', 'mint-lms' ); ?></p>
					<div class="mint-cc__stars" role="group" aria-label="<?php echo esc_attr__( 'Rating', 'mint-lms' ); ?>">
						<template x-for="n in [1,2,3,4,5]" :key="'star-' + n">
							<button
								type="button"
								class="mint-cc__star"
								:class="{ 'is-on': rating >= n }"
								@click="rating = n; error = ''; tipMsg = ''"
								:aria-label="n + ' / 5'"
							>★</button>
						</template>
					</div>
					<textarea
						class="mint-cc__review-text"
						rows="4"
						maxlength="2000"
						x-model="text"
						placeholder="<?php echo esc_attr__( 'What did you think of this course? (optional)', 'mint-lms' ); ?>"
					></textarea>
					<p class="mint-cc__review-error" hidden x-bind:hidden="!error" x-text="error"></p>
					<button
						type="button"
						class="lv-cta"
						:disabled="saving"
						:data-tip="rating < 1 ? (mintLmsStudent.i18n.reviewStarsRequired || '') : ''"
						@click="submitReview($event)"
					>
						<span x-text="saving ? '<?php echo esc_js( __( 'Saving…', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Submit review', 'mint-lms' ) ); ?>'"></span>
					</button>
				</div>
			</template>
		</section>

	</div>
</div>
