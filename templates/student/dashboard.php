<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Student\Dto\StudentDashboardDto;

/** @var StudentDashboardDto $dashboard */
$dashboard = $dashboard ?? null;
if ( ! $dashboard instanceof StudentDashboardDto ) {
	return;
}

$continue = $dashboard->continue;
$ringCirc = 616.0;
$ringPct  = null !== $continue ? max( 0, min( 100, $continue->progressPct ) ) : 0;
$ringOff  = $ringCirc * ( 1 - ( $ringPct / 100 ) );

$weekPayload     = array(
	'thisWeek' => array(
		'days'  => array_map(
			static fn( $d ) => array(
				'label'   => $d->label,
				'count'   => $d->count,
				'isToday' => $d->isToday,
			),
			$dashboard->thisWeekDays
		),
		'total' => $dashboard->thisWeekTotal,
		'best'  => $dashboard->thisWeekBestDayLabel,
	),
	'lastWeek' => array(
		'days'  => array_map(
			static fn( $d ) => array(
				'label'   => $d->label,
				'count'   => $d->count,
				'isToday' => false,
			),
			$dashboard->lastWeekDays
		),
		'total' => $dashboard->lastWeekTotal,
		'best'  => $dashboard->lastWeekBestDayLabel,
	),
);
$weekPayloadJson = wp_json_encode( $weekPayload );
if ( ! is_string( $weekPayloadJson ) ) {
	$weekPayloadJson = '{}';
}

/**
 * Server-render week bars (SVG template x-for is unreliable inside <svg>).
 *
 * @param list<\MintLMS\Application\Student\Dto\StudentDashboardWeekDayDto> $days
 */
$mint_sd_render_week_chart = static function ( array $days ): void {
	$counts = array_map( static fn( $d ): int => (int) $d->count, $days );
	$peak   = array() === $counts ? 0 : max( $counts );
	$max    = max( 4, $peak );
	$unit   = 180 / $max;
	$xs     = array( 54, 142, 230, 318, 406, 494, 582 );
	for ( $v = $max; $v >= 0; $v-- ) {
		if ( $max !== $v && 0 !== $v && (int) floor( $max / 2 ) !== $v ) {
			continue;
		}
		$y = 20 + ( $max - $v ) * $unit + 5;
		echo '<text class="mint-sd__lbl" x="0" y="' . esc_attr( (string) round( $y, 1 ) ) . '">' . esc_html( (string) $v ) . '</text>';
	}
	foreach ( $days as $idx => $day ) {
		$count = (int) $day->count;
		$h     = $count > 0 ? $count * $unit : 0;
		$y     = $count > 0 ? 200 - $h : 200;
		$x     = $xs[ $idx ] ?? ( 54 + $idx * 88 );
		$cx    = $x + 25;
		$vy    = $count > 0 ? max( 12, $y - 8 ) : 192;
		$fill  = $day->isToday ? '#5FE6AE' : '#C9FCE4';
		echo '<rect x="' . esc_attr( (string) $x ) . '" y="' . esc_attr( (string) round( $y, 1 ) ) . '" width="50" height="' . esc_attr( (string) round( $h, 1 ) ) . '" rx="14" fill="' . esc_attr( $fill ) . '"></rect>';
		echo '<text class="mint-sd__val" x="' . esc_attr( (string) $cx ) . '" y="' . esc_attr( (string) round( $vy, 1 ) ) . '" text-anchor="middle">' . esc_html( (string) $count ) . '</text>';
		echo '<text class="mint-sd__day" x="' . esc_attr( (string) $cx ) . '" y="232" text-anchor="middle">' . esc_html( $day->label ) . '</text>';
	}
};

$avgLabel = null !== $dashboard->averageQuizScore
	? (string) (int) round( $dashboard->averageQuizScore ) . '%'
	: '—';

if ( null !== $dashboard->averageQuizScore && null !== $dashboard->passMarkPercent ) {
	$avgSub = $dashboard->isPassingAverage
		? sprintf(
			/* translators: %d: pass percent */
			__( 'Pass mark is %d%%. You are passing.', 'mint-lms' ),
			$dashboard->passMarkPercent
		)
		: sprintf(
			/* translators: %d: pass percent */
			__( 'Pass mark is %d%%. Keep practicing.', 'mint-lms' ),
			$dashboard->passMarkPercent
		);
} elseif ( null !== $dashboard->averageQuizScore ) {
	$avgSub = __( 'Average across quizzes you have passed.', 'mint-lms' );
} else {
	$avgSub = __( 'Pass a quiz to see your average score.', 'mint-lms' );
}

$coursesTaking = count( $dashboard->courses );
$coursesSub    = 0 === $coursesTaking
	? __( 'Enroll to start a course.', 'mint-lms' )
	: (
		$dashboard->coursesInProgress > 0
			? __( 'Started and not finished yet.', 'mint-lms' )
			: __( 'Including courses you have finished.', 'mint-lms' )
	);

$lessonsSub = $dashboard->coursesInProgress > 1
	? __( 'Across your courses so far.', 'mint-lms' )
	: __( 'Lessons marked complete from your attempts.', 'mint-lms' );
?>

<div
	class="mint-sd cv-frame"
	x-data="mintStudentDashboard(<?php echo esc_attr( $weekPayloadJson ); ?>)"
>
	<div class="mint-sd__shell">

		<div class="mint-sd__top">
			<div class="mint-sd__hello">
				<div class="mint-sd__k"><?php echo esc_html( $dashboard->dateLabel ); ?></div>
				<h1><?php echo esc_html( $dashboard->greeting . ', ' . $dashboard->firstName ); ?></h1>
			</div>
			<div class="mint-sd__who">
				<div class="mint-sd__av"><?php echo esc_html( $dashboard->initials ); ?></div>
				<div>
					<b><?php echo esc_html( $dashboard->displayName ); ?></b>
					<small><?php esc_html_e( 'Student', 'mint-lms' ); ?></small>
				</div>
			</div>
		</div>

		<?php if ( null !== $continue ) : ?>
			<section class="mint-sd__hero">
				<div>
					<span class="mint-sd__pill"><i></i><?php esc_html_e( 'Continue where you stopped', 'mint-lms' ); ?></span>
					<h2><?php echo esc_html( $continue->courseTitle ); ?></h2>
					<p class="mint-sd__nx">
						<?php
						if ( '' === $continue->lessonTitleForNextUp ) {
							esc_html_e( 'Open the course to pick up where you left off.', 'mint-lms' );
						} else {
							echo wp_kses(
								sprintf(
									/* translators: %s: lesson title (may include markup) */
									__( 'Next up is %s.', 'mint-lms' ),
									'<b>' . esc_html( $continue->lessonTitleForNextUp ) . '</b>'
								),
								array( 'b' => array() )
							);
							echo ' ';
							if ( $continue->lessonsLeftForNextUp <= 1 ) {
								esc_html_e( 'Finish this lesson to complete the course.', 'mint-lms' );
							} else {
								printf(
									/* translators: %d: remaining lessons */
									esc_html( _n( '%d more lesson and you finish this course.', '%d more lessons and you finish this course.', $continue->lessonsLeftForNextUp, 'mint-lms' ) ),
									(int) $continue->lessonsLeftForNextUp
								);
							}
						}
						?>
					</p>
					<div class="mint-sd__facts">
						<span class="mint-sd__fact"><b><?php echo esc_html( (string) $continue->lessonsDone ); ?></b><?php esc_html_e( 'lessons done', 'mint-lms' ); ?></span>
						<span class="mint-sd__fact"><b><?php echo esc_html( (string) $continue->lessonsLeft ); ?></b><?php esc_html_e( 'left in this course', 'mint-lms' ); ?></span>
						<?php if ( $continue->quizAfterLesson ) : ?>
							<span class="mint-sd__fact"><?php esc_html_e( 'Quiz after this lesson', 'mint-lms' ); ?></span>
						<?php endif; ?>
					</div>
					<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $continue->continueUrl ); ?>">
						<?php esc_html_e( 'Continue lesson', 'mint-lms' ); ?>
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
					</a>
				</div>
				<div class="mint-sd__ring" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: percent */ __( '%d percent of this course is done', 'mint-lms' ), $ringPct ) ); ?>">
					<svg viewBox="0 0 230 230" aria-hidden="true">
						<circle cx="115" cy="115" r="98" fill="none" stroke="#FFFFFF" stroke-width="20"/>
						<circle
							cx="115" cy="115" r="98" fill="none" stroke="#3CC998" stroke-width="20" stroke-linecap="round"
							stroke-dasharray="<?php echo esc_attr( (string) $ringCirc ); ?>"
							stroke-dashoffset="<?php echo esc_attr( (string) round( $ringOff, 2 ) ); ?>"
						/>
					</svg>
					<div class="mint-sd__ring-c">
						<div>
							<b><?php echo esc_html( (string) $ringPct ); ?>%</b>
							<small><?php esc_html_e( 'Complete', 'mint-lms' ); ?></small>
							<em>
								<?php
								printf(
									/* translators: 1: done, 2: total */
									esc_html__( '%1$d of %2$d lessons', 'mint-lms' ),
									(int) $continue->lessonsDone,
									(int) $continue->lessonsTotal
								);
								?>
							</em>
						</div>
					</div>
				</div>
			</section>
		<?php elseif ( array() !== $dashboard->courses ) : ?>
			<?php
			$allCoursesComplete = true;
			foreach ( $dashboard->courses as $dashboardCourse ) {
				if ( empty( $dashboardCourse->isComplete ) ) {
					$allCoursesComplete = false;
					break;
				}
			}
			?>
			<section class="mint-sd__hero mint-sd__hero--empty">
				<div>
					<?php if ( $allCoursesComplete ) : ?>
						<span class="mint-sd__pill"><i></i><?php esc_html_e( 'Courses complete', 'mint-lms' ); ?></span>
						<h2><?php esc_html_e( 'All your courses are complete', 'mint-lms' ); ?></h2>
						<p class="mint-sd__nx"><?php esc_html_e( 'Find more courses in the catalog when you are ready.', 'mint-lms' ); ?></p>
					<?php else : ?>
						<span class="mint-sd__pill"><i></i><?php esc_html_e( 'No open courses', 'mint-lms' ); ?></span>
						<h2><?php esc_html_e( 'No open courses right now', 'mint-lms' ); ?></h2>
						<p class="mint-sd__nx"><?php esc_html_e( 'Find more courses in the catalog when you are ready.', 'mint-lms' ); ?></p>
					<?php endif; ?>
					<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $dashboard->catalogUrl ); ?>">
						<?php esc_html_e( 'Find more courses', 'mint-lms' ); ?>
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
					</a>
				</div>
			</section>
		<?php else : ?>
			<section class="mint-sd__hero mint-sd__hero--empty">
				<div>
					<span class="mint-sd__pill"><i></i><?php esc_html_e( 'Start learning', 'mint-lms' ); ?></span>
					<h2><?php esc_html_e( 'No course in progress yet', 'mint-lms' ); ?></h2>
					<p class="mint-sd__nx"><?php esc_html_e( 'Browse the catalog and enroll to see your progress here.', 'mint-lms' ); ?></p>
					<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $dashboard->catalogUrl ); ?>">
						<?php esc_html_e( 'Browse courses', 'mint-lms' ); ?>
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
					</a>
				</div>
			</section>
		<?php endif; ?>

		<section class="mint-sd__stats">
			<div class="mint-sd__stat">
				<div class="mint-sd__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h5"/></svg></div>
				<div class="mint-sd__t"><?php esc_html_e( 'Courses I am taking', 'mint-lms' ); ?></div>
				<div class="mint-sd__n"><?php echo esc_html( (string) $coursesTaking ); ?></div>
				<div class="mint-sd__d"><?php echo esc_html( $coursesSub ); ?></div>
			</div>
			<div class="mint-sd__stat">
				<div class="mint-sd__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 9.5 17 19 7.5"/></svg></div>
				<div class="mint-sd__t"><?php esc_html_e( 'Lessons finished', 'mint-lms' ); ?></div>
				<div class="mint-sd__n"><?php echo esc_html( (string) $dashboard->lessonsFinished ); ?></div>
				<div class="mint-sd__d"><?php echo esc_html( $lessonsSub ); ?></div>
			</div>
			<div class="mint-sd__stat">
				<div class="mint-sd__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3 8-8"/><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/></svg></div>
				<div class="mint-sd__t"><?php esc_html_e( 'Average quiz score', 'mint-lms' ); ?></div>
				<div class="mint-sd__n"><?php echo esc_html( $avgLabel ); ?></div>
				<div class="mint-sd__d"><?php echo esc_html( $avgSub ); ?></div>
			</div>
			<div class="mint-sd__stat">
				<div class="mint-sd__ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 2"/></svg></div>
				<div class="mint-sd__t"><?php esc_html_e( 'Days I studied', 'mint-lms' ); ?></div>
				<div class="mint-sd__n"><?php echo esc_html( (string) $dashboard->daysStudiedThisWeek ); ?></div>
				<div class="mint-sd__d"><?php esc_html_e( 'Days this week with at least one lesson.', 'mint-lms' ); ?></div>
			</div>
		</section>

		<section class="mint-sd__grid">
			<div>
				<div class="mint-sd__card">
					<div class="mint-sd__card-h">
						<div>
							<h2><?php esc_html_e( 'Lessons this week', 'mint-lms' ); ?></h2>
							<p><?php esc_html_e( 'Each bar is one day. Today is highlighted.', 'mint-lms' ); ?></p>
						</div>
						<div class="mint-sd__seg" role="group" aria-label="<?php esc_attr_e( 'Week range', 'mint-lms' ); ?>">
							<button type="button" :class="week==='thisWeek' && 'on'" @click="week='thisWeek'"><?php esc_html_e( 'This week', 'mint-lms' ); ?></button>
							<button type="button" :class="week==='lastWeek' && 'on'" @click="week='lastWeek'"><?php esc_html_e( 'Last week', 'mint-lms' ); ?></button>
						</div>
					</div>
					<svg class="mint-sd__chart" viewBox="0 0 640 250" role="img" aria-label="<?php esc_attr_e( 'Lessons finished per day this week', 'mint-lms' ); ?>" x-show="week==='thisWeek'">
						<line x1="30" x2="630" y1="20" y2="20" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="65" y2="65" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="110" y2="110" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="155" y2="155" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="200" y2="200" stroke="#CFEFE6"/>
						<?php $mint_sd_render_week_chart( $dashboard->thisWeekDays ); ?>
					</svg>
					<svg class="mint-sd__chart" viewBox="0 0 640 250" role="img" aria-label="<?php esc_attr_e( 'Lessons finished per day last week', 'mint-lms' ); ?>" x-show="week==='lastWeek'" x-cloak>
						<line x1="30" x2="630" y1="20" y2="20" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="65" y2="65" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="110" y2="110" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="155" y2="155" stroke="#E6F5EE"/>
						<line x1="30" x2="630" y1="200" y2="200" stroke="#CFEFE6"/>
						<?php $mint_sd_render_week_chart( $dashboard->lastWeekDays ); ?>
					</svg>
					<div class="mint-sd__foot-row">
						<span><?php esc_html_e( 'Total', 'mint-lms' ); ?>: <b x-text="totalLabel"><?php echo esc_html( sprintf( /* translators: %d: lessons completed this week */ _n( '%d lesson', '%d lessons', $dashboard->thisWeekTotal, 'mint-lms' ), $dashboard->thisWeekTotal ) ); ?></b></span>
						<span x-show="bestLabel"<?php echo $dashboard->thisWeekBestDayLabel ? '' : ' style="display:none"'; ?>><?php esc_html_e( 'Best day', 'mint-lms' ); ?>: <b x-text="bestLabel"><?php echo esc_html( (string) ( $dashboard->thisWeekBestDayLabel ?? '' ) ); ?></b></span>
					</div>
				</div>
			</div>

			<aside class="mint-sd__side">
				<div class="mint-sd__card mint-sd__next">
					<span class="mint-sd__pill" style="background:#FFFFFF"><i></i><?php esc_html_e( 'Your next steps', 'mint-lms' ); ?></span>
					<div class="mint-sd__big"><?php echo esc_html( $dashboard->nextStepsHeadline ); ?></div>
					<div class="mint-sd__s"><?php echo esc_html( $dashboard->nextStepsSub ); ?></div>
					<?php if ( array() !== $dashboard->nextSteps ) : ?>
						<div class="mint-sd__steps">
							<?php foreach ( $dashboard->nextSteps as $step ) : ?>
								<div class="mint-sd__step<?php echo 'done' === $step->state ? ' mint-sd__step--done' : ( 'now' === $step->state ? ' mint-sd__step--now' : '' ); ?>">
									<span class="mint-sd__step-n"><?php echo esc_html( (string) $step->number ); ?></span>
									<?php echo esc_html( $step->label ); ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<div class="mint-sd__card">
					<div class="mint-sd__card-h">
						<div>
							<h2><?php esc_html_e( 'Coming up', 'mint-lms' ); ?></h2>
							<p><?php esc_html_e( 'Quizzes and unlocks in your courses.', 'mint-lms' ); ?></p>
						</div>
					</div>
					<?php if ( array() === $dashboard->comingUp ) : ?>
						<p class="mint-sd__empty"><?php esc_html_e( 'Nothing scheduled yet. Your next quizzes will show here.', 'mint-lms' ); ?></p>
					<?php else : ?>
						<?php foreach ( $dashboard->comingUp as $ev ) : ?>
							<div class="mint-sd__ev">
								<div class="mint-sd__date"><b><?php echo esc_html( $ev->dayNumber ); ?></b><small><?php echo esc_html( $ev->weekday ); ?></small></div>
								<div>
									<b><?php echo esc_html( $ev->title ); ?></b>
									<span><?php echo esc_html( $ev->detail ); ?></span>
								</div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</aside>
		</section>

		<div class="mint-sd__card mint-sd__courses-card">
			<div class="mint-sd__card-h">
				<div>
					<h2><?php esc_html_e( 'My courses', 'mint-lms' ); ?></h2>
					<p><?php esc_html_e( 'Open a course to see its lessons and quizzes.', 'mint-lms' ); ?></p>
				</div>
			</div>
			<?php if ( array() === $dashboard->courses ) : ?>
				<p class="mint-sd__empty"><?php esc_html_e( 'No courses yet. Enroll to see them here.', 'mint-lms' ); ?></p>
				<?php if ( '' !== $dashboard->catalogUrl ) : ?>
					<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $dashboard->catalogUrl ); ?>">
						<?php esc_html_e( 'Browse courses', 'mint-lms' ); ?>
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
					</a>
				<?php endif; ?>
			<?php else : ?>
				<div class="mint-sd__courses">
					<?php foreach ( $dashboard->courses as $course ) : ?>
						<article class="mint-sd__course">
							<div class="mint-sd__th">
								<div class="mint-sd__ltr"><?php echo esc_html( $course->initial ); ?></div>
								<span><?php echo esc_html( $course->statusLabel ); ?></span>
							</div>
							<div class="mint-sd__bd">
								<h3><?php echo esc_html( $course->title ); ?></h3>
								<div class="mint-sd__by">
									<?php
									if ( $course->sectionCount > 0 && '' !== $course->authorName ) {
										printf(
											/* translators: 1: author name, 2: group count */
											esc_html( _n( 'by %1$s · %2$d group', 'by %1$s · %2$d groups', $course->sectionCount, 'mint-lms' ) ),
											esc_html( $course->authorName ),
											(int) $course->sectionCount
										);
									} elseif ( $course->sectionCount > 0 ) {
										printf(
											/* translators: %d: group count */
											esc_html( _n( '%d group', '%d groups', $course->sectionCount, 'mint-lms' ) ),
											(int) $course->sectionCount
										);
									} elseif ( '' !== $course->authorName ) {
										printf(
											/* translators: %s: author name */
											esc_html__( 'by %s', 'mint-lms' ),
											esc_html( $course->authorName )
										);
									}
									?>
								</div>
								<div class="mint-sd__pr">
									<span>
										<b><?php echo esc_html( (string) $course->lessonsDone ); ?></b>
										<?php
										printf(
											/* translators: %d: total lessons */
											esc_html__( 'of %d lessons', 'mint-lms' ),
											(int) $course->lessonsTotal
										);
										?>
									</span>
									<span><?php echo esc_html( (string) $course->progressPct ); ?>%</span>
								</div>
								<div class="mint-sd__bar"><i style="width:<?php echo esc_attr( (string) max( 0, min( 100, $course->progressPct ) ) ); ?>%"></i></div>
								<div class="mint-sd__go">
									<?php if ( ! empty( $course->isClosed ) && ! empty( $course->isComplete ) ) : ?>
										<a
											class="lv-cta ghost mint-no-underline"
											href="<?php echo esc_url( add_query_arg( 'mint_complete', '1', $course->continueUrl ) ); ?>"
										>
											<?php esc_html_e( 'View results', 'mint-lms' ); ?>
										</a>
									<?php elseif ( empty( $course->isClosed ) ) : ?>
										<a
											class="<?php echo $course->isPrimaryContinue && ! $course->isComplete ? 'lv-cta' : 'lv-cta ghost'; ?> mint-no-underline"
											href="<?php echo esc_url( $course->continueUrl ); ?>"
										>
											<?php echo esc_html( $course->isComplete ? __( 'Review', 'mint-lms' ) : __( 'Continue', 'mint-lms' ) ); ?>
										</a>
									<?php endif; ?>
									<?php if ( ! empty( $course->certificateUrl ) ) : ?>
										<a class="lv-cta ghost mint-no-underline" href="<?php echo esc_url( $course->certificateUrl ); ?>">
											<?php esc_html_e( 'Download certificate (PDF)', 'mint-lms' ); ?>
										</a>
									<?php endif; ?>
								</div>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
				<?php if ( null !== $dashboard->myCoursesUrl && '' !== $dashboard->myCoursesUrl ) : ?>
					<div class="mint-sd__all">
						<a class="lv-cta ghost mint-no-underline" href="<?php echo esc_url( $dashboard->myCoursesUrl ); ?>"><?php esc_html_e( 'View all my courses', 'mint-lms' ); ?></a>
					</div>
				<?php elseif ( '' !== $dashboard->catalogUrl ) : ?>
					<div class="mint-sd__all">
						<a class="lv-cta ghost mint-no-underline" href="<?php echo esc_url( $dashboard->catalogUrl ); ?>"><?php esc_html_e( 'Find more courses', 'mint-lms' ); ?></a>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<p class="mint-sd__foot-note"><?php esc_html_e( 'Numbers update from your lesson completions and quiz attempts.', 'mint-lms' ); ?></p>
	</div>
</div>
