<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

/** @var array<string, mixed> $overview */
/** @var string $eyebrow */
/** @var bool $scopeAll */

$overview = is_array( $overview ?? null ) ? $overview : array();
$eyebrow  = is_string( $eyebrow ?? null ) ? $eyebrow : __( 'Admin dashboard', 'mint-lms' );
$scopeAll = ! empty( $scopeAll );

$totals = is_array( $overview['totals'] ?? null ) ? $overview['totals'] : array();
$status = is_array( $overview['status'] ?? null ) ? $overview['status'] : array();
$ranges = is_array( $overview['ranges'] ?? null ) ? $overview['ranges'] : array();
$links  = is_array( $overview['links'] ?? null ) ? $overview['links'] : array();
$sales  = is_array( $overview['sales'] ?? null ) ? $overview['sales'] : array();

$boot = array(
	'defaultRange' => '30d',
	'eyebrow'      => $eyebrow,
	'scopeAll'     => $scopeAll,
	'totals'       => array(
		'students'    => (int) ( $totals['students'] ?? 0 ),
		'courses'     => (int) ( $totals['courses'] ?? 0 ),
		'enrollments' => (int) ( $totals['enrollments'] ?? 0 ),
	),
	'status'       => array(
		'published' => (int) ( $status['published'] ?? 0 ),
		'draft'     => (int) ( $status['draft'] ?? 0 ),
		'archived'  => (int) ( $status['archived'] ?? 0 ),
	),
	'ranges'       => $ranges,
	'courses'      => is_array( $overview['courses'] ?? null ) ? $overview['courses'] : array(),
	'students'     => is_array( $overview['students'] ?? null ) ? $overview['students'] : array(),
	'enrolments'   => is_array( $overview['enrolments'] ?? null ) ? $overview['enrolments'] : array(),
	'sales'        => $sales,
	'links'        => array(
		'newCourse' => (string) ( $links['newCourse'] ?? '' ),
		'reports'   => (string) ( $links['reports'] ?? '' ),
		'students'  => (string) ( $links['students'] ?? '' ),
		'courses'   => (string) ( $links['courses'] ?? '' ),
		'orders'    => (string) ( $links['orders'] ?? '' ),
	),
	'i18n'         => array(
		'overview'         => __( 'Overview', 'mint-lms' ),
		'tabDashboard'     => __( 'Dashboard', 'mint-lms' ),
		'courses'          => __( 'Courses', 'mint-lms' ),
		'students'         => __( 'Students', 'mint-lms' ),
		'enrolments'       => __( 'Enrollments', 'mint-lms' ),
		'sales'            => __( 'Sales', 'mint-lms' ),
		'reports'          => __( 'Reports', 'mint-lms' ),
		'totalStudents'    => __( 'Total students', 'mint-lms' ),
		'totalCourses'     => __( 'Total courses', 'mint-lms' ),
		'totalEnrolments'  => __( 'Total enrollments', 'mint-lms' ),
		'vsPrevious'       => __( 'vs previous period', 'mint-lms' ),
		'inRange'          => __( 'in this period', 'mint-lms' ),
		'published'        => __( 'published', 'mint-lms' ),
		'drafts'           => __( 'drafts', 'mint-lms' ),
		'enrolOverTime'    => __( 'Enrollments over time', 'mint-lms' ),
		'bestCourses'      => __( 'Best-selling courses', 'mint-lms' ),
		'bestSub'          => __( 'Ranked by enrollments this period', 'mint-lms' ),
		'courseStatus'     => __( 'Course status', 'mint-lms' ),
		'courseStatusSub'  => __( 'Published vs draft vs archived', 'mint-lms' ),
		'exportCsv'        => __( 'Export CSV', 'mint-lms' ),
		'csvReady'         => __( 'CSV downloaded', 'mint-lms' ),
		'exportEmpty'      => __( 'Nothing to export yet.', 'mint-lms' ),
		'liveData'         => __( 'Live enrollment data', 'mint-lms' ),
		'selectWeek'       => __( 'Select week', 'mint-lms' ),
		'enrolNote'        => __( 'One bar per day for the selected week.', 'mint-lms' ),
		'allCourses'       => __( 'All courses', 'mint-lms' ),
		'newCourse'        => __( 'New course', 'mint-lms' ),
		'studentsSub'      => __( 'Latest students and their progress', 'mint-lms' ),
		'viewFullProgress' => __( 'View full student progress', 'mint-lms' ),
		'recentEnrol'      => __( 'Recent enrollments', 'mint-lms' ),
		'recentEnrolSub'   => __( 'Every new enrollment, newest first', 'mint-lms' ),
		'viewAllEnrol'     => __( 'Manage students', 'mint-lms' ),
		'salesOverTime'    => __( 'Sales over time', 'mint-lms' ),
		'salesSub'         => __( 'Daily revenue from Mint course orders', 'mint-lms' ),
		'recentSales'      => __( 'Recent sales', 'mint-lms' ),
		'recentSalesSub'   => __( 'Latest orders across your courses', 'mint-lms' ),
		'viewOrders'       => __( 'Open WooCommerce orders', 'mint-lms' ),
		'noSales'          => __( 'No paid course sales yet. Connect WooCommerce and sell a course to see revenue here.', 'mint-lms' ),
		'noWc'             => __( 'WooCommerce is not active. Sales appear here when course orders are processed.', 'mint-lms' ),
		'studentsCount'    => __( 'students', 'mint-lms' ),
		'enrolmentsCount'  => __( 'enrollments', 'mint-lms' ),
		'ordersCount'      => __( 'orders', 'mint-lms' ),
		'noCourses'        => __( 'No courses yet.', 'mint-lms' ),
		'noStudents'       => __( 'No students enrolled yet.', 'mint-lms' ),
		'noEnrolments'     => __( 'No enrollments yet.', 'mint-lms' ),
		'enrolmentsWord'   => __( 'enrollments', 'mint-lms' ),
		'revenue'          => __( 'revenue', 'mint-lms' ),
		'statusPublished'  => __( 'Published', 'mint-lms' ),
		'statusDraft'      => __( 'Draft', 'mint-lms' ),
		'statusArchived'   => __( 'Archived', 'mint-lms' ),
		'statusPubHint'    => __( 'Live in the catalog. Students can find and enroll.', 'mint-lms' ),
		'statusDraftHint'  => __( 'Being prepared. Students cannot see these yet.', 'mint-lms' ),
		'statusArchHint'   => __( 'Hidden from the catalog. Kept for your records.', 'mint-lms' ),
		'ofCourses'        => __( '% of courses', 'mint-lms' ),
		'draftNoteOne'     => __( '1 draft is not visible to students yet. Publish it to grow your catalog.', 'mint-lms' ),
		/* translators: %d: number of draft courses */
		'draftNoteMany'    => __( '%d drafts are not visible to students yet. Publish them to grow your catalog.', 'mint-lms' ),
		'draftNoteNone'    => __( 'All courses are published or archived. Nothing is waiting to go live.', 'mint-lms' ),
		/* translators: 1: number of courses shown, 2: total courses */
		'showingOf'        => __( 'Showing %1$d of %2$d courses', 'mint-lms' ),
		'colCourse'        => __( 'Course', 'mint-lms' ),
		'colStatus'        => __( 'Status', 'mint-lms' ),
		'colEnrolments'    => __( 'Enrollments', 'mint-lms' ),
		'colRevenue'       => __( 'Revenue', 'mint-lms' ),
		'colStudent'       => __( 'Student', 'mint-lms' ),
		'colCourses'       => __( 'Courses', 'mint-lms' ),
		'colJoined'        => __( 'Joined', 'mint-lms' ),
		'colProgress'      => __( 'Progress', 'mint-lms' ),
		'colDate'          => __( 'Date', 'mint-lms' ),
		'colBuyer'         => __( 'Buyer', 'mint-lms' ),
		'colAmount'        => __( 'Amount', 'mint-lms' ),
		'colStatusSale'    => __( 'Status', 'mint-lms' ),
	),
);

$boot_json = wp_json_encode( $boot );
if ( ! is_string( $boot_json ) ) {
	$boot_json = '{}';
}
?>
<div
	class="mint-adash"
	x-data="mintAdminDashboard(<?php echo esc_attr( $boot_json ); ?>)"
	x-init="init()"
>
	<div class="mint-adash__top">
		<div>
			<div class="mint-adash__eyebrow" x-text="pageEyebrow"></div>
			<h1 class="mint-adash__title" x-text="pageTitle"></h1>
		</div>
		<div class="mint-adash__tools" x-show="view === 'dashboard'" x-cloak>
			<div class="mint-adash__range" role="tablist" aria-label="<?php echo esc_attr__( 'Date range', 'mint-lms' ); ?>">
				<template x-for="key in rangeKeys" :key="key">
					<button
						type="button"
						class="mint-adash__range-btn"
						role="tab"
						:aria-selected="range === key ? 'true' : 'false'"
						:class="range === key ? 'is-on' : ''"
						@click="setRange(key)"
						x-text="ranges[key]?.label || key"
					></button>
				</template>
			</div>
			<button type="button" class="mint-adash__btn mint-adash__btn--primary" @click="exportCsv()">
				<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M10 3.5v9"/><path d="m6.5 9.5 3.5 3.5 3.5-3.5"/><path d="M4 15.5h12"/></svg>
				<span x-text="i18n.exportCsv"></span>
			</button>
		</div>
	</div>

	<nav class="mint-adash__tabs" aria-label="<?php echo esc_attr__( 'Dashboard sections', 'mint-lms' ); ?>">
		<template x-for="tab in tabs" :key="tab.id">
			<a
				class="mint-adash__tab"
				:href="tab.href || '#'"
				:class="!tab.href && view === tab.id ? 'is-on' : ''"
				@click="if (!tab.href) { $event.preventDefault(); showView(tab.id); }"
				x-text="tab.label"
			></a>
		</template>
		<span class="mint-adash__tabs-sep" aria-hidden="true"></span>
		<a
			class="mint-adash__tab"
			:href="links.reports"
			x-text="i18n.reports"
		></a>
	</nav>

	<!-- Dashboard (no x-cloak: Chart.js needs a laid-out canvas on first paint) -->
	<div class="mint-adash__view" x-show="view === 'dashboard'">
		<section class="mint-adash__kpis">
			<div class="mint-adash__kpi">
				<div class="mint-adash__kpi-ic" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round"><circle cx="8" cy="7" r="3"/><path d="M2.5 16.5c.6-2.9 2.8-4.5 5.5-4.5s4.9 1.6 5.5 4.5"/><circle cx="14.5" cy="6.5" r="2.2"/><path d="M14.5 11.2c2.1.2 3.4 1.7 3.8 4"/></svg>
				</div>
				<div class="mint-adash__kpi-l" x-text="i18n.totalStudents"></div>
				<div class="mint-adash__kpi-v" x-text="formatNumber(totals.students)"></div>
				<div class="mint-adash__kpi-d">
					<span class="mint-adash__up" x-text="formatDelta(activeRange.studentsDeltaPct, activeRange.studentsDelta)"></span>
					<span x-text="activeRange.studentsDeltaPct == null ? i18n.inRange : i18n.vsPrevious"></span>
				</div>
			</div>
			<div class="mint-adash__kpi">
				<div class="mint-adash__kpi-ic" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 5.5a1.5 1.5 0 0 1 1.5-1.5h3l1.5 1.8h6.5A1.5 1.5 0 0 1 17.5 7.3V14.5A1.5 1.5 0 0 1 16 16H4.5A1.5 1.5 0 0 1 3 14.5z"/></svg>
				</div>
				<div class="mint-adash__kpi-l" x-text="i18n.totalCourses"></div>
				<div class="mint-adash__kpi-v" x-text="formatNumber(totals.courses)"></div>
				<div class="mint-adash__kpi-d">
					<span class="mint-adash__up" x-text="status.published + ' ' + i18n.published"></span>
					<span x-text="status.draft + ' ' + i18n.drafts"></span>
				</div>
			</div>
			<div class="mint-adash__kpi">
				<div class="mint-adash__kpi-ic" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l3.5 3.5L16 6"/></svg>
				</div>
				<div class="mint-adash__kpi-l" x-text="i18n.totalEnrolments"></div>
				<div class="mint-adash__kpi-v" x-text="formatNumber(totals.enrollments)"></div>
				<div class="mint-adash__kpi-d">
					<span class="mint-adash__up" x-text="formatDelta(activeRange.enrolDeltaPct, activeRange.enrolDelta)"></span>
					<span x-text="activeRange.enrolDeltaPct == null ? i18n.inRange : i18n.vsPrevious"></span>
				</div>
			</div>
		</section>

		<section class="mint-adash__grid">
			<div class="mint-adash__card">
				<div class="mint-adash__card-h">
					<div>
						<h2 x-text="i18n.enrolOverTime"></h2>
						<p x-text="chartRangeText"></p>
					</div>
					<div class="mint-adash__card-tools">
						<div
							class="mint-adash__week"
							x-show="enrolWeeks.length"
							x-cloak
							@keydown.escape.window="enrolWeekOpen = false"
							@click.outside="enrolWeekOpen = false"
						>
							<button
								type="button"
								class="mint-adash__week-btn"
								:aria-expanded="enrolWeekOpen ? 'true' : 'false'"
								aria-haspopup="listbox"
								:aria-label="i18n.selectWeek"
								@click="enrolWeekOpen = !enrolWeekOpen"
							>
								<span class="mint-adash__week-btn-label" x-text="activeEnrolWeek.label || i18n.selectWeek"></span>
								<svg class="mint-adash__week-btn-chev" width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7.5 10 12.5 15 7.5"/></svg>
							</button>
							<div
								class="mint-adash__week-menu"
								x-show="enrolWeekOpen"
								x-cloak
								role="listbox"
								:aria-label="i18n.selectWeek"
							>
								<template x-for="week in enrolWeeks" :key="week.id">
									<button
										type="button"
										class="mint-adash__week-option"
										role="option"
										:aria-selected="week.id === enrolWeekKey ? 'true' : 'false'"
										:class="{ 'is-on': week.id === enrolWeekKey }"
										@click="setEnrolWeek(week.id)"
										x-text="week.label"
									></button>
								</template>
							</div>
						</div>
						<span class="mint-adash__pill mint-adash__pill--live" x-text="i18n.liveData"></span>
					</div>
				</div>
				<div class="mint-adash__chart-wrap">
					<canvas class="mint-adash__chart" x-ref="enrolChart" role="img" aria-label="<?php echo esc_attr__( 'Enrollments column chart', 'mint-lms' ); ?>"></canvas>
				</div>
				<div class="mint-adash__note" x-text="i18n.enrolNote"></div>
			</div>
			<div class="mint-adash__card">
				<div class="mint-adash__card-h">
					<div>
						<h2 x-text="i18n.bestCourses"></h2>
						<p x-text="i18n.bestSub"></p>
					</div>
				</div>
				<div class="mint-adash__best">
					<template x-if="!bestCourses.length">
						<p class="mint-adash__empty" x-text="i18n.noEnrolments"></p>
					</template>
					<template x-for="(course, index) in bestCourses" :key="course.id">
						<div class="mint-adash__bs">
							<span class="mint-adash__rk" x-text="index + 1"></span>
							<div class="mint-adash__bs-main">
								<b x-text="course.title"></b>
								<small x-text="course.subtitle"></small>
								<div class="mint-adash__bs-bar"><i :style="'width:' + course.barPct + '%'"></i></div>
							</div>
							<div class="mint-adash__amt">
								<span x-text="formatNumber(course.enrolments)"></span>
								<small x-text="i18n.enrolmentsWord"></small>
							</div>
						</div>
					</template>
				</div>
			</div>
		</section>

		<section class="mint-adash__grid2 mint-adash__grid2--solo">
			<div class="mint-adash__card">
				<div class="mint-adash__card-h">
					<div>
						<h2 x-text="i18n.courseStatus"></h2>
						<p x-text="i18n.courseStatusSub"></p>
					</div>
				</div>
				<div class="mint-adash__status-tiles">
					<template x-for="tile in statusTiles" :key="tile.key">
						<div class="mint-adash__stile">
							<div class="mint-adash__sn" x-text="tile.value"></div>
							<div class="mint-adash__st">
								<span x-text="tile.label"></span>
								<span x-text="tile.pct + i18n.ofCourses"></span>
							</div>
							<p x-text="tile.hint"></p>
						</div>
					</template>
				</div>
				<div class="mint-adash__chart-wrap mint-adash__chart-wrap--status">
					<canvas class="mint-adash__chart mint-adash__chart--rows" x-ref="statusChart" role="img" aria-label="<?php echo esc_attr__( 'Course status bar chart', 'mint-lms' ); ?>"></canvas>
				</div>
				<div class="mint-adash__note" x-text="statusNote"></div>
			</div>
		</section>
	</div>

	<!-- Students -->
	<div class="mint-adash__view mint-adash__view--sub" x-show="view === 'students'" x-cloak>
		<section class="mint-adash__panel">
			<div class="mint-adash__panel-head">
				<div class="mint-adash__panel-copy">
					<div class="mint-adash__panel-kicker" x-text="i18n.students"></div>
					<h2 x-text="i18n.students"></h2>
					<p x-text="i18n.studentsSub"></p>
				</div>
				<div class="mint-adash__panel-actions">
					<span class="mint-adash__count-pill">
						<strong x-text="formatNumber(students.length)"></strong>
						<span x-text="i18n.studentsCount"></span>
					</span>
					<a class="mint-adash__btn mint-adash__btn--primary" :href="links.students" x-text="i18n.viewFullProgress"></a>
				</div>
			</div>
			<div class="mint-adash__panel-body">
				<div class="mint-adash__tbl-shell">
					<div class="mint-adash__tbl mint-adash__tbl--students">
						<div class="mint-adash__tr mint-adash__tr--th">
							<span x-text="i18n.colStudent"></span>
							<span x-text="i18n.colCourses"></span>
							<span x-text="i18n.colJoined"></span>
							<span x-text="i18n.colProgress"></span>
						</div>
						<template x-if="!students.length">
							<p class="mint-adash__empty" x-text="i18n.noStudents"></p>
						</template>
						<template x-for="student in students" :key="student.user_id">
							<div class="mint-adash__tr">
								<span class="mint-adash__who">
									<span class="mint-adash__av" x-text="student.initials"></span>
									<span class="mint-adash__who-name" x-text="student.name"></span>
								</span>
								<span class="mint-adash__cell-num" x-text="student.courses"></span>
								<span class="mint-adash__cell-muted" x-text="student.joined"></span>
								<span class="mint-adash__prog">
									<span class="mint-adash__prog-track"><i :style="'width:' + student.progress + '%'"></i></span>
									<b x-text="student.progress + '%'"></b>
								</span>
							</div>
						</template>
					</div>
				</div>
			</div>
		</section>
	</div>

	<!-- Enrolments -->
	<div class="mint-adash__view mint-adash__view--sub" x-show="view === 'enrolments'" x-cloak>
		<section class="mint-adash__panel">
			<div class="mint-adash__panel-head">
				<div class="mint-adash__panel-copy">
					<div class="mint-adash__panel-kicker" x-text="i18n.enrolments"></div>
					<h2 x-text="i18n.recentEnrol"></h2>
					<p x-text="i18n.recentEnrolSub"></p>
				</div>
				<div class="mint-adash__panel-actions">
					<span class="mint-adash__count-pill">
						<strong x-text="formatNumber(enrolments.length)"></strong>
						<span x-text="i18n.enrolmentsCount"></span>
					</span>
					<a class="mint-adash__btn mint-adash__btn--primary" :href="links.students" x-text="i18n.viewAllEnrol"></a>
				</div>
			</div>
			<div class="mint-adash__panel-body">
				<div class="mint-adash__tbl-shell">
					<div class="mint-adash__tbl mint-adash__tbl--enrol">
						<div class="mint-adash__tr mint-adash__tr--th">
							<span x-text="i18n.colStudent"></span>
							<span x-text="i18n.colCourse"></span>
							<span x-text="i18n.colDate"></span>
						</div>
						<template x-if="!enrolments.length">
							<p class="mint-adash__empty" x-text="i18n.noEnrolments"></p>
						</template>
						<template x-for="(row, idx) in enrolments" :key="idx">
							<div class="mint-adash__tr">
								<span class="mint-adash__who">
									<span class="mint-adash__av" x-text="row.initials"></span>
									<span class="mint-adash__who-name" x-text="row.name"></span>
								</span>
								<span x-text="row.course"></span>
								<span class="mint-adash__cell-muted" x-text="row.date"></span>
							</div>
						</template>
					</div>
				</div>
			</div>
		</section>
	</div>

	<!-- Sales -->
	<div class="mint-adash__view mint-adash__view--sub" x-show="view === 'sales'" x-cloak>
		<section class="mint-adash__panel">
			<div class="mint-adash__panel-head">
				<div class="mint-adash__panel-copy">
					<div class="mint-adash__panel-kicker" x-text="i18n.sales"></div>
					<h2 x-text="i18n.salesOverTime"></h2>
					<p x-text="i18n.salesSub"></p>
				</div>
				<div class="mint-adash__panel-actions">
					<span class="mint-adash__count-pill" x-show="sales.available">
						<strong x-text="formatNumber((sales.orders || []).length)"></strong>
						<span x-text="i18n.ordersCount"></span>
					</span>
					<a
						class="mint-adash__btn mint-adash__btn--primary"
						x-show="sales.available && links.orders"
						:href="links.orders"
						x-text="i18n.viewOrders"
					></a>
				</div>
			</div>
			<div class="mint-adash__panel-body">
				<div class="mint-adash__empty mint-adash__empty--panel" x-show="!sales.available" x-text="i18n.noWc"></div>
				<div class="mint-adash__empty mint-adash__empty--panel" x-show="sales.available && !hasSalesActivity" x-text="i18n.noSales"></div>
				<div class="mint-adash__chart-wrap mint-adash__chart-wrap--panel" x-show="sales.available && hasSalesActivity">
					<canvas class="mint-adash__chart" x-ref="salesChart" role="img" aria-label="<?php echo esc_attr__( 'Sales area chart', 'mint-lms' ); ?>"></canvas>
				</div>
			</div>
		</section>

		<section class="mint-adash__panel" style="margin-top:16px" x-show="sales.available">
			<div class="mint-adash__panel-head mint-adash__panel-head--compact">
				<div class="mint-adash__panel-copy">
					<h2 x-text="i18n.recentSales"></h2>
					<p x-text="i18n.recentSalesSub"></p>
				</div>
			</div>
			<div class="mint-adash__panel-body">
				<div class="mint-adash__tbl-shell">
					<div class="mint-adash__tbl mint-adash__tbl--sales">
						<div class="mint-adash__tr mint-adash__tr--th">
							<span x-text="i18n.colBuyer"></span>
							<span x-text="i18n.colCourse"></span>
							<span x-text="i18n.colAmount"></span>
							<span x-text="i18n.colDate"></span>
							<span x-text="i18n.colStatusSale"></span>
						</div>
						<template x-if="!(sales.orders || []).length">
							<p class="mint-adash__empty" x-text="i18n.noSales"></p>
						</template>
						<template x-for="(order, idx) in (sales.orders || [])" :key="idx">
							<div class="mint-adash__tr">
								<span class="mint-adash__who">
									<span class="mint-adash__av" x-text="order.initials"></span>
									<span class="mint-adash__who-name" x-text="order.who"></span>
								</span>
								<span x-text="order.course"></span>
								<span class="mint-adash__cell-num" x-text="order.amount"></span>
								<span class="mint-adash__cell-muted" x-text="order.date"></span>
								<span><em class="mint-adash__tag" :class="saleTagClass(order.status)" x-text="order.statusLabel"></em></span>
							</div>
						</template>
					</div>
				</div>
			</div>
		</section>
	</div>

</div>
