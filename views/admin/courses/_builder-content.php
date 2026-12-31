<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Infrastructure\Admin\SettingsSurface;

/** @var MintLMS\Infrastructure\Admin\ViewRenderer $renderer */
/** @var int $courseId */
/** @var int $lessonId */

$courseId = isset( $courseId ) ? (int) $courseId : 0;
$lessonId = isset( $lessonId ) ? (int) $lessonId : 0;

$coursesUrl   = \MintLMS\Infrastructure\PostType\PostTypes::listUrl( \MintLMS\Infrastructure\PostType\PostTypes::COURSE );
$lessonsUrl   = \MintLMS\Infrastructure\PostType\PostTypes::listUrl( \MintLMS\Infrastructure\PostType\PostTypes::LESSON );
$quizzesUrl   = \MintLMS\Infrastructure\PostType\PostTypes::listUrl( \MintLMS\Infrastructure\PostType\PostTypes::QUIZ );
$questionsUrl = \MintLMS\Infrastructure\PostType\PostTypes::listUrl( \MintLMS\Infrastructure\PostType\PostTypes::QUESTION );

$builderUrl  = $courseId > 0
	? admin_url( 'admin.php?page=mint-lms-builder&course_id=' . $courseId )
	: '';
$settingsUrl = $courseId > 0
	? admin_url( 'admin.php?page=mint-lms-builder&course_id=' . $courseId . '&view=settings' )
	: '';
$treeUrl     = $courseId > 0
	? admin_url( 'admin.php?page=mint-lms-builder&course_id=' . $courseId . '&view=tree' )
	: '';

$inputClass    = 'mint-settings-input mint-block mint-w-full mint-rounded-md mint-border-[1.5px] mint-border-[#B9B6CE] mint-bg-white mint-px-[14px] mint-text-[17px] mint-leading-7 mint-text-ink focus:mint-outline-none';
$textareaClass = $inputClass . ' mint-min-h-[110px] mint-resize-y mint-py-[13px]';
$labelClass    = 'mint-mb-1.5 mint-block mint-text-[13px] mint-font-bold mint-uppercase mint-tracking-[0.08em] mint-text-ink-2';
?>
<div
	id="mint-course-builder"
	class="mint-builder-shell"
	:class="showDesignShell() ? 'mint-builder-shell--page-scroll' : ''"
	x-data="courseBuilder(<?php echo (int) $courseId; ?>, { lessonId: <?php echo (int) $lessonId; ?> })"
	x-init="init()"
>
	<div class="mint-cshell" x-show="showDesignShell()" x-cloak>
		<header class="mint-cshell-topbar">
			<div class="mint-cshell-topbar__in">
				<a
					class="mint-cshell-brand"
					:href="showQuizShellSwitcher() ? listDashboardUrl('quizzes') : (showLessonShellSwitcher() ? listDashboardUrl('lessons') : listDashboardUrl('courses'))"
					@click="rememberOriginTab()"
				>
					<span class="mint-cshell-brand__mark" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 20 20" fill="none"><rect x="2.5" y="4" width="15" height="2.6" rx="1.3" fill="#0F0E1A"/><rect x="2.5" y="8.7" width="10.5" height="2.6" rx="1.3" fill="#0F0E1A"/><rect x="2.5" y="13.4" width="6.5" height="2.6" rx="1.3" fill="#0F0E1A"/></svg>
					</span>
					<span class="mint-cshell-brand__name"><?php esc_html_e( 'Mint LMS', 'mint-lms' ); ?></span>
				</a>
				<div class="mint-cshell-topbar__actions">
					<span
						class="mint-cshell-save-state"
						x-text="saveStateLabel()"
						x-show="saveStateLabel()"
						x-cloak
					></span>
					<button
						type="button"
						class="mint-cshell-btn mint-cshell-btn--mint"
						@click="headerSaveAction()"
						:disabled="headerSaveDisabled()"
					>
						<span x-show="saveStatus !== 'saving' && !quizSaving"><?php esc_html_e( 'Save changes', 'mint-lms' ); ?></span>
						<span x-show="saveStatus === 'saving' || quizSaving" x-cloak><?php esc_html_e( 'Saving…', 'mint-lms' ); ?></span>
					</button>
					<button
						type="button"
						class="mint-cshell-btn mint-cshell-btn--mint"
						x-show="headerShowsLive()"
						x-cloak
						@click="headerLiveAction()"
						:disabled="headerLiveDisabled()"
					>
						<span x-show="!publishing"><?php esc_html_e( 'Publish', 'mint-lms' ); ?></span>
						<span x-show="publishing" x-cloak><?php esc_html_e( 'Publishing…', 'mint-lms' ); ?></span>
					</button>
				</div>
			</div>
		</header>

		<div class="mint-cshell-wrap">
			<header class="mint-cshell-chead">
				<div class="mint-cshell-chead__top">
					<nav class="mint-cshell-crumbs" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'mint-lms' ); ?>" x-show="showCourseShellSwitcher()" x-cloak>
						<a
							:href="listDashboardUrl('courses')"
							@click="rememberOriginTab()"
						><?php esc_html_e( 'Courses', 'mint-lms' ); ?></a>
						<span class="mint-cshell-crumbs__sl" aria-hidden="true">/</span>
						<strong x-text="course.title || t('loadingCourse')"></strong>
					</nav>
					<nav class="mint-cshell-crumbs" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'mint-lms' ); ?>" x-show="showLessonShellSwitcher()" x-cloak>
						<a
							:href="listDashboardUrl('lessons')"
							@click="rememberOriginTab()"
						><?php esc_html_e( 'Lessons', 'mint-lms' ); ?></a>
						<span class="mint-cshell-crumbs__sl" aria-hidden="true">/</span>
						<strong x-text="lessonIdentityName()"></strong>
					</nav>
					<nav class="mint-cshell-crumbs" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'mint-lms' ); ?>" x-show="showQuizShellSwitcher()" x-cloak>
						<a
							:href="listDashboardUrl('quizzes')"
							@click="rememberOriginTab()"
						><?php esc_html_e( 'Quizzes', 'mint-lms' ); ?></a>
						<span class="mint-cshell-crumbs__sl" aria-hidden="true">/</span>
						<strong x-text="quizIdentityName()"></strong>
					</nav>
					<span
						class="mint-cshell-live"
						x-show="showCourseShellSwitcher() && course.status"
						x-cloak
						x-text="statusLabel(course.status)"
					></span>
					<span
						class="mint-cshell-live"
						x-show="showLessonShellSwitcher() && lessonIdentityStatus()"
						x-cloak
						x-text="statusLabel(lessonIdentityStatus())"
					></span>
					<span
						class="mint-cshell-live"
						x-show="showQuizShellSwitcher() && quizIdentityStatus()"
						x-cloak
						x-text="statusLabel(quizIdentityStatus())"
					></span>
				</div>
				<div class="mint-cshell-chead__row">
					<div class="mint-cshell-chead__txt">
						<h1 class="mint-cshell-chead__title" x-text="designShellTitle()"></h1>
						<p class="mint-cshell-chead__sub" x-text="designShellSubtitle()"></p>
					</div>
					<div class="mint-cshell-vtabs" role="tablist" aria-label="<?php echo esc_attr__( 'Course views', 'mint-lms' ); ?>" x-show="showCourseShellSwitcher()" x-cloak>
						<a
							class="mint-cshell-vtab"
							role="tab"
							href="<?php echo esc_url( $settingsUrl ); ?>"
							:class="courseShellTab() === 'settings' ? 'is-on' : ''"
							:aria-selected="courseShellTab() === 'settings' ? 'true' : 'false'"
							@click="goCourseShellSettings($event)"
						>
							<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="2.6"/><path d="M10 2.5v2.2M10 15.3v2.2M2.5 10h2.2M15.3 10h2.2M4.7 4.7l1.6 1.6M13.7 13.7l1.6 1.6M4.7 15.3l1.6-1.6M13.7 6.3l1.6-1.6"/></svg>
							<?php esc_html_e( 'Course settings', 'mint-lms' ); ?>
						</a>
						<a
							class="mint-cshell-vtab"
							role="tab"
							href="<?php echo esc_url( $builderUrl ); ?>"
							:class="courseShellTab() === 'builder' ? 'is-on' : ''"
							:aria-selected="courseShellTab() === 'builder' ? 'true' : 'false'"
							@click="goCourseShellBuilder($event)"
						>
							<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 5.5h12M4 10h12M4 14.5h7"/></svg>
							<?php esc_html_e( 'Course builder', 'mint-lms' ); ?>
						</a>
						<a
							class="mint-cshell-vtab"
							role="tab"
							href="<?php echo esc_url( $treeUrl ); ?>"
							:class="courseShellTab() === 'hierarchy' ? 'is-on' : ''"
							:aria-selected="courseShellTab() === 'hierarchy' ? 'true' : 'false'"
							@click="goCourseShellHierarchy($event)"
						>
							<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="7.5" y="2.5" width="5" height="4" rx="1"/><rect x="2.5" y="13.5" width="5" height="4" rx="1"/><rect x="12.5" y="13.5" width="5" height="4" rx="1"/><path d="M10 6.5v3.5M5 13.5v-3.5h10v3.5"/></svg>
							<?php esc_html_e( 'Course hierarchy', 'mint-lms' ); ?>
						</a>
					</div>
					<div class="mint-cshell-vtabs" role="tablist" aria-label="<?php echo esc_attr__( 'Lesson views', 'mint-lms' ); ?>" x-show="showLessonShellSwitcher()" x-cloak>
						<a
							class="mint-cshell-vtab"
							role="tab"
							href="#"
							:class="lessonShellTab() === 'settings' ? 'is-on' : ''"
							:aria-selected="lessonShellTab() === 'settings' ? 'true' : 'false'"
							@click="goLessonShellSettings($event)"
						>
							<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="2.6"/><path d="M10 2.5v2.2M10 15.3v2.2M2.5 10h2.2M15.3 10h2.2M4.7 4.7l1.6 1.6M13.7 13.7l1.6 1.6M4.7 15.3l1.6-1.6M13.7 6.3l1.6-1.6"/></svg>
							<?php esc_html_e( 'Lesson settings', 'mint-lms' ); ?>
						</a>
						<a
							class="mint-cshell-vtab"
							role="tab"
							href="#"
							:class="lessonShellTab() === 'builder' ? 'is-on' : ''"
							:aria-selected="lessonShellTab() === 'builder' ? 'true' : 'false'"
							@click="goLessonShellBuilder($event)"
						>
							<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 5.5h12M4 10h12M4 14.5h7"/></svg>
							<?php esc_html_e( 'Lesson builder', 'mint-lms' ); ?>
						</a>
					</div>
					<div class="mint-cshell-vtabs" role="tablist" aria-label="<?php echo esc_attr__( 'Quiz views', 'mint-lms' ); ?>" x-show="showQuizShellSwitcher()" x-cloak>
						<a
							class="mint-cshell-vtab"
							role="tab"
							href="#"
							:class="quizShellTab() === 'settings' ? 'is-on' : ''"
							:aria-selected="quizShellTab() === 'settings' ? 'true' : 'false'"
							@click="goQuizShellSettings($event)"
						>
							<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="2.6"/><path d="M10 2.5v2.2M10 15.3v2.2M2.5 10h2.2M15.3 10h2.2M4.7 4.7l1.6 1.6M13.7 13.7l1.6 1.6M4.7 15.3l1.6-1.6M13.7 6.3l1.6-1.6"/></svg>
							<?php esc_html_e( 'Quiz settings', 'mint-lms' ); ?>
						</a>
						<a
							class="mint-cshell-vtab"
							role="tab"
							href="#"
							:class="quizShellTab() === 'builder' ? 'is-on' : ''"
							:aria-selected="quizShellTab() === 'builder' ? 'true' : 'false'"
							@click="goQuizShellBuilder($event)"
						>
							<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 5.5h12M4 10h12M4 14.5h7"/></svg>
							<?php esc_html_e( 'Quiz builder', 'mint-lms' ); ?>
						</a>
					</div>
				</div>
			</header>
		</div>
	</div>

	<nav
		class="mint-builder-nav"
		aria-label="<?php echo esc_attr__( 'Builder contents', 'mint-lms' ); ?>"
		x-show="showBuilderNavBar()"
		x-cloak
	>
		<div
			class="mint-builder-nav__item"
			x-show="showBuilderNavTab('section')"
			x-cloak
			:class="navTabActive('section') ? 'is-active' : ''"
			tabindex="0"
			@click="toggleNavMenu('section')"
			@mouseenter="openNavMenu('section')"
			@mouseleave="closeNavMenu('section')"
			:style="{ color: navTabInk('section') }"
		>
			<span><?php esc_html_e( 'Lesson Group', 'mint-lms' ); ?></span>
			<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :style="{ transform: 'rotate(' + navChevronDeg('section') + 'deg)' }"><path d="m5 8 5 5 5-5" /></svg>
			<div class="mint-builder-nav__menu" x-show="navMenuOpen('section')" x-cloak @click.stop>
				<button type="button" class="mint-builder-nav__option mint-builder-nav__option--overview" @click="navOpenOverview('section')">
					<span class="mint-builder-nav__icon mint-builder-nav__icon--overview" aria-hidden="true">
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="6" height="6" rx="1.2"/><rect x="11" y="3" width="6" height="6" rx="1.2"/><rect x="3" y="11" width="6" height="6" rx="1.2"/><rect x="11" y="11" width="6" height="6" rx="1.2"/></svg>
					</span>
					<span class="mint-truncate"><?php esc_html_e( 'Overview', 'mint-lms' ); ?></span>
					<span class="mint-builder-nav__count" x-text="navTypeTotal('section')" aria-hidden="true"></span>
				</button>
				<div class="mint-builder-nav__divider" aria-hidden="true"></div>
				<button type="button" class="mint-builder-nav__add" :disabled="addingSection || isStandalone || !courseId" @click="navAddSection()">
					<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10" /></svg>
					<?php esc_html_e( 'Add Lesson Group', 'mint-lms' ); ?>
				</button>
			</div>
		</div>

		<div
			class="mint-builder-nav__item"
			x-show="showBuilderNavTab('lesson')"
			x-cloak
			:class="navTabActive('lesson') ? 'is-active' : ''"
			tabindex="0"
			@click="toggleNavMenu('lesson')"
			@mouseenter="openNavMenu('lesson')"
			@mouseleave="closeNavMenu('lesson')"
			:style="{ color: navTabInk('lesson') }"
		>
			<span><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></span>
			<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :style="{ transform: 'rotate(' + navChevronDeg('lesson') + 'deg)' }"><path d="m5 8 5 5 5-5" /></svg>
			<div class="mint-builder-nav__menu" x-show="navMenuOpen('lesson')" x-cloak @click.stop>
				<button type="button" class="mint-builder-nav__option mint-builder-nav__option--overview" @click="navOpenOverview('lesson')">
					<span class="mint-builder-nav__icon mint-builder-nav__icon--overview" aria-hidden="true">
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="6" height="6" rx="1.2"/><rect x="11" y="3" width="6" height="6" rx="1.2"/><rect x="3" y="11" width="6" height="6" rx="1.2"/><rect x="11" y="11" width="6" height="6" rx="1.2"/></svg>
					</span>
					<span class="mint-truncate"><?php esc_html_e( 'Overview', 'mint-lms' ); ?></span>
					<span class="mint-builder-nav__count" x-text="navTypeTotal('lesson')" aria-hidden="true"></span>
				</button>
				<div class="mint-builder-nav__divider" aria-hidden="true"></div>
				<button type="button" class="mint-builder-nav__add" :disabled="addingLesson || isStandalone || !courseId" @click="navAddLesson()">
					<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10" /></svg>
					<?php esc_html_e( 'Add Lesson', 'mint-lms' ); ?>
				</button>
			</div>
		</div>

		<div
			class="mint-builder-nav__item"
			x-show="showBuilderNavTab('quiz')"
			x-cloak
			:class="navTabActive('quiz') ? 'is-active' : ''"
			tabindex="0"
			@click="toggleNavMenu('quiz')"
			@mouseenter="openNavMenu('quiz')"
			@mouseleave="closeNavMenu('quiz')"
			:style="{ color: navTabInk('quiz') }"
		>
			<span><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
			<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :style="{ transform: 'rotate(' + navChevronDeg('quiz') + 'deg)' }"><path d="m5 8 5 5 5-5" /></svg>
			<div class="mint-builder-nav__menu" x-show="navMenuOpen('quiz')" x-cloak @click.stop>
				<button type="button" class="mint-builder-nav__option mint-builder-nav__option--overview" @click="navOpenOverview('quiz')">
					<span class="mint-builder-nav__icon mint-builder-nav__icon--overview" aria-hidden="true">
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="6" height="6" rx="1.2"/><rect x="11" y="3" width="6" height="6" rx="1.2"/><rect x="3" y="11" width="6" height="6" rx="1.2"/><rect x="11" y="11" width="6" height="6" rx="1.2"/></svg>
					</span>
					<span class="mint-truncate"><?php esc_html_e( 'Overview', 'mint-lms' ); ?></span>
					<span class="mint-builder-nav__count" x-text="navTypeTotal('quiz')" aria-hidden="true"></span>
				</button>
				<div class="mint-builder-nav__divider" aria-hidden="true"></div>
				<button
					type="button"
					class="mint-builder-nav__add"
					:disabled="quizNavAddDisabled() || addingCourseQuiz || quizSaving"
					:title="quizNavAddDisabled() ? '<?php echo esc_js( __( 'This quiz cannot contain another quiz. Add questions here, or create a new quiz from Quizzes.', 'mint-lms' ) ); ?>' : ''"
					@click="navAddQuiz()"
				>
					<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10" /></svg>
					<?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?>
				</button>
			</div>
		</div>

		<div
			class="mint-builder-nav__item"
			x-show="showBuilderNavTab('question')"
			x-cloak
			:class="navTabActive('question') ? 'is-active' : ''"
			tabindex="0"
			@click="toggleNavMenu('question')"
			@mouseenter="openNavMenu('question')"
			@mouseleave="closeNavMenu('question')"
			:style="{ color: navTabInk('question') }"
		>
			<span><?php esc_html_e( 'Question', 'mint-lms' ); ?></span>
			<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :style="{ transform: 'rotate(' + navChevronDeg('question') + 'deg)' }"><path d="m5 8 5 5 5-5" /></svg>
			<div class="mint-builder-nav__menu" x-show="navMenuOpen('question')" x-cloak @click.stop>
				<button type="button" class="mint-builder-nav__option mint-builder-nav__option--overview" @click="navOpenOverview('question')">
					<span class="mint-builder-nav__icon mint-builder-nav__icon--overview" aria-hidden="true">
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="6" height="6" rx="1.2"/><rect x="11" y="3" width="6" height="6" rx="1.2"/><rect x="3" y="11" width="6" height="6" rx="1.2"/><rect x="11" y="11" width="6" height="6" rx="1.2"/></svg>
					</span>
					<span class="mint-truncate"><?php esc_html_e( 'Overview', 'mint-lms' ); ?></span>
					<span class="mint-builder-nav__count" x-text="navTypeTotal('question')" aria-hidden="true"></span>
				</button>
				<div class="mint-builder-nav__divider" aria-hidden="true"></div>
				<button type="button" class="mint-builder-nav__add" @click="navAddQuestion()">
					<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10" /></svg>
					<?php esc_html_e( 'Add Question', 'mint-lms' ); ?>
				</button>
			</div>
		</div>

		<div
			class="mint-builder-nav__item"
			x-show="showBuilderNavTab('tree')"
			x-cloak
			:class="navTabActive('tree') ? 'is-active' : ''"
			tabindex="0"
			@click="toggleNavMenu('tree')"
			@mouseenter="openNavMenu('tree')"
			@mouseleave="closeNavMenu('tree')"
			:style="{ color: navTabInk('tree') }"
		>
			<span><?php esc_html_e( 'Course Hierarchy', 'mint-lms' ); ?></span>
			<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :style="{ transform: 'rotate(' + navChevronDeg('tree') + 'deg)' }"><path d="m5 8 5 5 5-5" /></svg>
			<div class="mint-builder-nav__menu mint-builder-nav__menu--tree" x-show="navMenuOpen('tree')" x-cloak @click.stop>
				<div class="mint-builder-nav__tree-course">
					<span class="mint-builder-nav__icon mint-builder-nav__icon--course" aria-hidden="true">
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
							<path d="M4 5.5c0-.8.7-1.5 1.5-1.5H10v12H5.5A1.5 1.5 0 0 1 4 14.5v-9Z"/>
							<path d="M16 5.5c0-.8-.7-1.5-1.5-1.5H10v12h4.5a1.5 1.5 0 0 0 1.5-1.5v-9Z"/>
						</svg>
					</span>
					<span class="mint-truncate" x-text="course.title || t('loadingCourse')"></span>
				</div>
				<div class="mint-builder-nav__divider" aria-hidden="true"></div>
				<button type="button" class="mint-builder-nav__open-full" @click="navOpenTreePage()">
					<?php esc_html_e( 'Open full page', 'mint-lms' ); ?>
					<span aria-hidden="true">→</span>
				</button>
			</div>
		</div>
	</nav>

	<header class="mint-builder-toolbar" x-show="showBuilderToolbar()" x-cloak>
		<div class="mint-flex mint-min-w-0 mint-items-center mint-gap-[14px]">
			<template x-if="!showCourseSettingsButton() && fromQuestions && !fromBuilderOrigin && !showQuestionIdentityHeader()">
				<a
					:href="listDashboardUrl('questions')"
					class="mint-builder-back-lessons mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2 mint-rounded-lg mint-px-2 mint-py-1.5 mint-no-underline mint-text-ink hover:mint-bg-[#F4F3F8]"
					aria-label="<?php echo esc_attr__( 'Back to questions', 'mint-lms' ); ?>"
					@click="rememberOriginTab()"
				>
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="mint-shrink-0"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
					<span class="mint-truncate mint-text-base mint-font-semibold mint-tracking-[-0.015em]"><?php esc_html_e( 'Back to questions', 'mint-lms' ); ?></span>
				</a>
			</template>
			<template x-if="showQuestionIdentityHeader()">
				<div class="mint-builder-identity">
					<a
						:href="questionIdentityBackUrl()"
						class="mint-builder-back"
						:aria-label="isCourseBuilderSurface() ? '<?php echo esc_js( __( 'Back to courses', 'mint-lms' ) ); ?>' : (fromQuizOrigin || (fromQuizzes && !isQuestionsLibraryFlow()) ? '<?php echo esc_js( __( 'Back to quizzes', 'mint-lms' ) ); ?>' : (fromLessonOrigin || (fromLessons && !isQuestionsLibraryFlow()) ? '<?php echo esc_js( __( 'Back to lessons', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Back to questions', 'mint-lms' ) ); ?>'))"
						@click="rememberOriginTab()"
					>
						<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
					</a>
					<div class="mint-builder-identity__body">
						<div class="mint-builder-identity__meta">
							<span class="mint-builder-identity__kicker"><?php esc_html_e( 'Question', 'mint-lms' ); ?></span>
							<span
								class="mint-status-chip"
								x-show="questionIdentityStatus()"
								:class="questionStatusChipClass()"
								x-text="statusLabel(questionIdentityStatus())"
							></span>
						</div>
						<a
							class="mint-builder-identity__title"
							:href="nativePostEditUrl(standaloneQuestionEditId())"
							@click.prevent="goToStandaloneQuestionHome($event)"
							:title="questionIdentityTitle() + ' — <?php echo esc_js( __( 'Edit content in WordPress', 'mint-lms' ) ); ?>'"
							x-text="questionIdentityName()"
						></a>
					</div>
				</div>
			</template>
			<template x-if="showQuizIdentityHeader()">
				<div class="mint-builder-identity">
					<a
						:href="quizIdentityBackUrl()"
						class="mint-builder-back"
						:aria-label="isCourseBuilderSurface() ? '<?php echo esc_js( __( 'Back to courses', 'mint-lms' ) ); ?>' : (fromLessonOrigin || (fromLessons && !isQuizzesLibraryFlow()) ? '<?php echo esc_js( __( 'Back to lessons', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Back to quizzes', 'mint-lms' ) ); ?>')"
						@click="rememberOriginTab()"
					>
						<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
					</a>
					<div class="mint-builder-identity__body">
						<div class="mint-builder-identity__meta">
							<span class="mint-builder-identity__kicker"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
							<span
								class="mint-status-chip"
								x-show="quizIdentityStatus()"
								:class="quizStatusChipClass()"
								x-text="statusLabel(quizIdentityStatus())"
							></span>
						</div>
						<a
							class="mint-builder-identity__title"
							:href="nativePostEditUrl(standaloneQuizEditId())"
							@click.prevent="goToStandaloneQuizHome($event)"
							:title="quizIdentityTitle() + ' — <?php echo esc_js( __( 'Edit content in WordPress', 'mint-lms' ) ); ?>'"
							x-text="quizIdentityName()"
						></a>
					</div>
				</div>
			</template>
			<template x-if="showLessonIdentityHeader()">
				<div class="mint-builder-identity">
					<a
						:href="lessonIdentityBackUrl()"
						class="mint-builder-back"
						:aria-label="isCourseBuilderSurface() ? '<?php echo esc_js( __( 'Back to courses', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Back to lessons', 'mint-lms' ) ); ?>'"
						@click="rememberOriginTab()"
					>
						<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
					</a>
					<div class="mint-builder-identity__body">
						<div class="mint-builder-identity__meta">
							<span class="mint-builder-identity__kicker"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></span>
							<span
								class="mint-status-chip"
								x-show="lessonIdentityStatus()"
								:class="lessonStatusChipClass()"
								x-text="statusLabel(lessonIdentityStatus())"
							></span>
						</div>
						<a
							class="mint-builder-identity__title"
							:href="nativePostEditUrl(standaloneLessonEditId())"
							@click.prevent="goToStandaloneLessonHome($event)"
							:title="lessonIdentityTitle() + ' — <?php echo esc_js( __( 'Edit content in WordPress', 'mint-lms' ) ); ?>'"
							x-text="lessonIdentityName()"
						></a>
					</div>
				</div>
			</template>
			<template x-if="showCourseIdentityHeader()">
				<div class="mint-builder-identity">
					<a
						:href="listDashboardUrl('courses')"
						class="mint-builder-back"
						aria-label="<?php echo esc_attr__( 'Back to courses', 'mint-lms' ); ?>"
						@click="rememberOriginTab()"
					>
						<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
					</a>
					<div class="mint-builder-identity__body">
						<div class="mint-builder-identity__meta">
							<span class="mint-builder-identity__kicker"><?php esc_html_e( 'Course', 'mint-lms' ); ?></span>
							<span
								class="mint-status-chip"
								:class="courseStatusChipClass()"
								x-show="course.status"
								x-cloak
								x-text="statusLabel(course.status)"
							></span>
						</div>
						<a
							class="mint-builder-identity__title"
							:href="courseHomeUrl()"
							@click.prevent="goToCourseHome($event)"
							:title="courseIdentityTitle()"
							x-text="course.title || t('loadingCourse')"
						></a>
					</div>
				</div>
			</template>
		</div>

		<div class="mint-flex mint-shrink-0 mint-items-center mint-gap-2.5">
			<div class="mint-mr-1 mint-text-[15px] mint-text-ink-2" x-text="saveStateLabel()" x-show="saveStateLabel() && !showEditorRailActions() && !showCourseShellSwitcher()" x-cloak></div>
			<a
				href="#"
				class="mint-quiz-settings-btn"
				x-show="showCourseSettingsButton() && !showCourseShellSwitcher()"
				x-cloak
				@click.prevent="goCourseShellSettings($event)"
			>
				<img
					class="mint-quiz-settings-btn__icon"
					src="<?php echo esc_url( MINTLMS_URL . 'assets/img/quiz-settings-icon.png' ); ?>"
					width="18"
					height="18"
					alt=""
				/>
				<?php esc_html_e( 'Course Settings', 'mint-lms' ); ?>
			</a>
			<a
				href="#"
				class="mint-builder-btn-preview"
				x-show="showHeaderPreviewButton()"
				x-cloak
				:href="previewUrl && previewUrl !== '#' ? previewUrl : '#'"
				@click.prevent="openBuilderPreview($event)"
			><?php esc_html_e( 'Preview', 'mint-lms' ); ?></a>
			<button
				type="button"
				class="mint-builder-btn-save"
				x-show="!showEditorRailActions() && !showCourseShellSwitcher()"
				x-cloak
				@click="headerSaveAction()"
				:disabled="headerSaveDisabled()"
			>
				<span x-show="saveStatus !== 'saving' && !quizSaving"><?php esc_html_e( 'Save changes', 'mint-lms' ); ?></span>
				<span x-show="saveStatus === 'saving' || quizSaving" x-cloak><?php esc_html_e( 'Saving…', 'mint-lms' ); ?></span>
			</button>
			<button
				type="button"
				class="mint-builder-btn-publish"
				x-show="headerShowsLive() && !showEditorRailActions() && !showCourseShellSwitcher()"
				x-cloak
				@click="headerLiveAction()"
				:disabled="headerLiveDisabled()"
			>
				<span x-show="!publishing"><?php esc_html_e( 'Publish', 'mint-lms' ); ?></span>
				<span x-show="publishing" x-cloak><?php esc_html_e( 'Publishing…', 'mint-lms' ); ?></span>
			</button>
		</div>
	</header>

	<div x-show="loading" x-cloak class="mint-flex mint-flex-1 mint-items-center mint-justify-center">
		<?php
		echo $renderer->component( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'skeleton',
			array(
				'lines' => 6,
				'attrs' => 'class="mint-w-full mint-max-w-md mint-px-6"',
			)
		);
		?>
	</div>

	<div x-show="error && !loading" x-cloak class="mint-flex mint-flex-1 mint-items-center mint-justify-center mint-p-8">
		<div class="mint-text-center">
			<p class="mint-m-0 mint-mb-2 mint-text-h3 mint-font-semibold mint-text-ink"><?php esc_html_e( 'Could not load course', 'mint-lms' ); ?></p>
			<p class="mint-m-0 mint-mb-4 mint-text-sm mint-text-ink-2" x-text="error"></p>
			<button type="button" class="mint-builder-btn-secondary" @click="loadStructure()"><?php esc_html_e( 'Try again', 'mint-lms' ); ?></button>
		</div>
	</div>

	<?php
	/*
	 * Settings panel: keep x-show on the parent (courseBuilder scope).
	 * Nested courseEdit x-data must be an inner element — never on the same node as
	 * parent expressions. Do not wrap in <template x-if>: the form uses <template> tags
	 * and would close an outer template early during HTML parsing.
	 */
	?>
	<div
		class="mint-builder-settings-host"
		x-show="!loading && !error && isCourseSettingsShell()"
		x-cloak
	>
		<div
			class="mint-cs-page"
			x-data="courseEdit(<?php echo (int) $courseId; ?>)"
			x-init="init()"
		>
			<?php
			$inputClass = 'mint-cs-input';
			require MINTLMS_PATH . 'views/admin/courses/_edit-settings-body.php';
			require MINTLMS_PATH . 'views/admin/courses/_edit-confirm-dialogs.php';
			$mintlms_link_popover_id = 'mint-builder-course-link-popover';
			require MINTLMS_PATH . 'views/admin/courses/_link-popover.php';
			?>
		</div>
	</div>

	<div
		class="mint-builder-settings-host"
		x-show="!loading && !error && isLessonSettingsShell()"
		x-cloak
	>
		<div x-show="!selectedLesson || !selectedLesson.settings" class="mint-text-[15px] mint-text-ink-3 mint-p-8"><?php esc_html_e( 'Loading lesson…', 'mint-lms' ); ?></div>
		<?php require MINTLMS_PATH . 'views/admin/courses/_builder-lesson-settings.php'; ?>
	</div>

	<div
		class="mint-builder-settings-host"
		x-show="!loading && !error && isQuizSettingsShell()"
		x-cloak
	>
		<div x-show="quizLoading || !lessonQuiz" class="mint-text-[15px] mint-text-ink-3 mint-p-8"><?php esc_html_e( 'Loading quiz…', 'mint-lms' ); ?></div>
		<?php require MINTLMS_PATH . 'views/admin/courses/_builder-quiz-settings.php'; ?>
	</div>

	<div x-show="!loading && !error && !isCourseSettingsShell() && !isLessonSettingsShell() && !isQuizSettingsShell()" x-cloak class="mint-builder-body">
		<aside class="mint-builder-tree">
			<template x-if="fromQuestions && !showCourseContentsTree()">
				<div class="mint-flex mint-h-full mint-min-h-0 mint-flex-col">
					<div class="mint-builder-tree__head">
						<span x-text="isStandalone && !showSidebarQuizParent() ? t('question') : t('contents')"></span>
					</div>

					<div class="mint-builder-tree__scroll mint-flex-1">
						<template x-if="sidebarHierarchyQuizzes().length === 0">
							<div class="mint-builder-tree__empty">
								<p><?php esc_html_e( 'No questions yet', 'mint-lms' ); ?></p>
								<button type="button" class="mint-builder-empty__cta" :disabled="addingCourseQuiz" @click="openLessonQuestionEditor()"><?php esc_html_e( 'Add first question', 'mint-lms' ); ?></button>
							</div>
						</template>

						<div class="mint-course-tree mint-tree--mint-blue">
							<template x-for="quiz in sidebarHierarchyQuizzes()" :key="'hq-' + quiz.id">
								<div class="mint-tree-branch">
									<a
										class="mint-tree-item mint-tree-item--course"
										x-show="breadcrumbCourseTitle()"
										:href="courseSettingsUrl()"
										@click="goToCourseSettings($event)"
									>
										<span class="mint-tree-item__icon mint-tree-item__icon--course" aria-hidden="true">
											<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
												<path d="M4 5.5c0-.8.7-1.5 1.5-1.5H10v12H5.5A1.5 1.5 0 0 1 4 14.5v-9Z"/>
												<path d="M16 5.5c0-.8-.7-1.5-1.5-1.5H10v12h4.5a1.5 1.5 0 0 0 1.5-1.5v-9Z"/>
											</svg>
										</span>
										<span class="mint-tree-item__body">
											<span class="mint-tree-item__kind"><?php esc_html_e( 'Course', 'mint-lms' ); ?></span>
											<span class="mint-tree-item__title mint-truncate" x-text="breadcrumbCourseTitle()"></span>
										</span>
									</a>

									<div class="mint-tree-branch__children" :class="(breadcrumbCourseTitle() || (showSidebarLessonParent() && isLinkedCourseQuiz(quiz))) ? '' : 'mint-tree-branch__children--root'">
										<a
											class="mint-tree-item mint-tree-item--lesson"
											x-show="showSidebarLessonParent() && isLinkedCourseQuiz(quiz)"
											:href="parentLessonEditorUrlFor(quiz.lessonId)"
											@click="goToQuizParentLesson(quiz, $event)"
										>
											<span class="mint-tree-item__icon mint-tree-item__icon--lesson" aria-hidden="true">
												<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
													<rect x="3.5" y="3.5" width="13" height="13" rx="2.5"/>
													<path d="M6.5 8h7M6.5 11.5h4.5"/>
												</svg>
											</span>
											<span class="mint-tree-item__body">
												<span class="mint-tree-item__kind"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></span>
												<span class="mint-tree-item__title mint-truncate" x-text="quizParentLessonTitle(quiz) || t('lesson')"></span>
											</span>
										</a>

										<div class="mint-tree-branch__children" :class="((showSidebarLessonParent() && isLinkedCourseQuiz(quiz)) || (showSidebarQuizParent() && isLinkedCourseQuiz(quiz))) ? '' : 'mint-tree-branch__children--root'">
											<a
												class="mint-tree-item mint-tree-item--quiz"
												x-show="showSidebarQuizParent() && isLinkedCourseQuiz(quiz)"
												:href="parentQuizEditorUrlFor(quiz.lessonId, quiz.id)"
												@click="goToQuestionParentQuiz({ lessonId: quiz.lessonId, quizId: quiz.id, sectionId: quiz.sectionId }, $event)"
											>
												<span class="mint-tree-item__icon mint-tree-item__icon--quiz" aria-hidden="true">
													<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
														<circle cx="10" cy="10" r="7"/>
														<path d="M7.5 10.2 8.9 11.6 12.6 8"/>
													</svg>
												</span>
												<span class="mint-tree-item__body">
													<span class="mint-tree-item__kind"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
													<span class="mint-tree-item__title mint-truncate" x-text="quiz.title || t('newQuiz')"></span>
												</span>
											</a>

											<div class="mint-tree-branch__children" :class="showSidebarQuizParent() ? '' : 'mint-tree-branch__children--root'" x-show="sidebarQuestionsForQuizFiltered(quiz).length">
												<template x-for="question in sidebarQuestionsForQuizFiltered(quiz)" :key="'hq-q-' + question.id">
													<button
														type="button"
														class="mint-tree-item mint-tree-item--question"
														:class="isCourseQuestionSelected(question) ? 'is-active' : ''"
														@click="openSidebarQuestion(question, quiz)"
													>
														<span class="mint-tree-item__icon mint-tree-item__icon--question" aria-hidden="true">
															<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
																<circle cx="10" cy="10" r="7"/>
																<path d="M8 7.8c.3-1.1 1.2-1.8 2.2-1.8 1.2 0 2.1.8 2.1 1.9 0 .9-.5 1.4-1.3 1.9-.6.3-.9.7-.9 1.4"/>
																<circle cx="10" cy="14.1" r="0.85" fill="currentColor" stroke="none"/>
															</svg>
														</span>
														<span class="mint-tree-item__body">
															<span class="mint-tree-item__kind"><?php esc_html_e( 'Question', 'mint-lms' ); ?></span>
															<span class="mint-tree-item__title mint-truncate" x-text="question.title || t('newQuestion')"></span>
														</span>
													</button>
												</template>
											</div>
										</div>
									</div>
								</div>
							</template>
						</div>
					</div>

					<div class="mint-builder-tree__footer">
						<button
							type="button"
							class="mint-tree-add-section mint-w-full"
							:disabled="addingCourseQuiz"
							@click="openLessonQuestionEditor()"
						>
							<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
							<?php esc_html_e( 'Add Question', 'mint-lms' ); ?>
						</button>
						<div
							class="mint-mt-3 mint-assoc-card"
							x-show="isStandalone && !showSidebarQuizParent() && (activeQuestion?.id || selected?.questionId)"
							x-cloak
						>
							<h2 class="mint-assoc-card__title"><?php esc_html_e( 'Add to a quiz', 'mint-lms' ); ?></h2>
							<p class="mint-assoc-card__copy"><?php esc_html_e( 'Attach this question to an existing quiz.', 'mint-lms' ); ?></p>
							<label class="mint-assoc-card__label"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></label>
														<div
								class="mint-assoc-select"
								:class="open ? 'is-open' : ''"
								x-data="{ open: false }"
								@click.outside="open = false"
							>
								<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
									<span
										class="mint-assoc-select__value"
										:class="!attach.quizId ? 'is-placeholder' : ''"
										x-text="attachQuizLabel() || t('selectAQuiz')"
									></span>
									<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
								</button>
								<div class="mint-assoc-select__menu" x-show="open" x-cloak>
									<button
										type="button"
										class="mint-assoc-select__option"
										:class="!attach.quizId ? 'is-active' : ''"
										@click="pickAttachQuiz(0); open = false"
									><?php esc_html_e( 'Select a quiz…', 'mint-lms' ); ?></button>
									<template x-for="q in attachQuizzes" :key="q.id">
										<button
											type="button"
											class="mint-assoc-select__option"
											:class="Number(attach.quizId) === Number(q.id) ? 'is-active' : ''"
											@click="pickAttachQuiz(q.id); open = false"
											x-text="q.title"
										></button>
									</template>
								</div>
							</div>
							<button
								type="button"
								class="mint-builder-btn-publish"
								@click="attachStandaloneQuestionToQuiz()"
								:disabled="!attach.quizId || attaching"
							>
								<span x-text="attaching ? t('adding') : t('addToQuiz')"></span>
							</button>
						</div>
						<div
							class="mint-mt-3 mint-assoc-card"
							x-show="showSidebarQuizParent() && (activeQuestion?.id || selected?.questionId)"
							x-cloak
						>
							<div class="mint-assoc-card__badge"><?php esc_html_e( 'Linked quiz', 'mint-lms' ); ?></div>
							<div class="mint-assoc-card__current-row">
								<div class="mint-assoc-card__current mint-truncate" x-text="breadcrumbQuizLabel() || t('quiz')"></div>
								<span class="mint-count-chip" x-show="attachRailCountLabel()" x-cloak x-text="attachRailCountLabel()"></span>
							</div>
							<template x-if="!attach.changing">
								<div class="mint-assoc-card__actions">
									<button type="button" class="mint-lesson-choose-file" :disabled="attaching" @click="startChangeQuiz()"><?php esc_html_e( 'Change', 'mint-lms' ); ?></button>
									<button type="button" class="mint-assoc-card__remove" :disabled="attaching" @click="detachQuestionFromQuiz()"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
								</div>
							</template>
							<template x-if="attach.changing">
								<div class="mint-mt-3">
									<label class="mint-assoc-card__label"><?php esc_html_e( 'New quiz', 'mint-lms' ); ?></label>
																		<div
										class="mint-assoc-select"
										:class="open ? 'is-open' : ''"
										x-data="{ open: false }"
										@click.outside="open = false"
									>
										<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
											<span
												class="mint-assoc-select__value"
												:class="!attach.quizId ? 'is-placeholder' : ''"
												x-text="attachQuizLabel() || t('selectAQuiz')"
											></span>
											<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
										</button>
										<div class="mint-assoc-select__menu" x-show="open" x-cloak>
											<button
												type="button"
												class="mint-assoc-select__option"
												:class="!attach.quizId ? 'is-active' : ''"
												@click="pickAttachQuiz(0); open = false"
											><?php esc_html_e( 'Select a quiz…', 'mint-lms' ); ?></button>
											<template x-for="q in attachQuizzes" :key="'chg-q-' + q.id">
												<button
													type="button"
													class="mint-assoc-select__option"
													:class="Number(attach.quizId) === Number(q.id) ? 'is-active' : ''"
													@click="pickAttachQuiz(q.id); open = false"
													x-text="q.title"
												></button>
											</template>
										</div>
									</div>
									<div class="mint-assoc-card__actions">
										<button type="button" class="mint-builder-btn-publish" :disabled="!attach.quizId || attaching" @click="attachStandaloneQuestionToQuiz()">
											<span x-text="attaching ? t('saving') : t('save')"></span>
										</button>
										<button type="button" class="mint-assoc-card__cancel" :disabled="attaching" @click="cancelChangeAssociation()"><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
									</div>
								</div>
							</template>
						</div>
					</div>
				</div>
			</template>

			<template x-if="fromQuizzes && !fromQuestions && !showCourseContentsTree()">
				<div class="mint-flex mint-h-full mint-min-h-0 mint-flex-col">
					<div class="mint-builder-tree__head">
						<span x-text="isStandalone && !showSidebarLessonParent() ? t('quiz') : t('contents')"></span>
					</div>

					<div class="mint-builder-tree__scroll mint-flex-1">
						<template x-if="filteredCourseQuizzes.length === 0">
							<div class="mint-builder-tree__empty">
								<p><?php esc_html_e( 'No quizzes yet', 'mint-lms' ); ?></p>
								<button
									type="button"
									class="mint-builder-empty__cta"
									x-show="!isStandalone"
									:disabled="addingCourseQuiz"
									@click="addCourseQuiz()"
								><?php esc_html_e( 'Add first quiz', 'mint-lms' ); ?></button>
							</div>
						</template>

						<div class="mint-course-tree mint-tree--mint-blue">
							<template x-for="quiz in filteredCourseQuizzes" :key="quiz.id">
								<div class="mint-tree-branch">
									<a
										class="mint-tree-item mint-tree-item--course"
										x-show="breadcrumbCourseTitle()"
										:href="courseSettingsUrl()"
										@click="goToCourseSettings($event)"
									>
										<span class="mint-tree-item__icon mint-tree-item__icon--course" aria-hidden="true">
											<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
												<path d="M4 5.5c0-.8.7-1.5 1.5-1.5H10v12H5.5A1.5 1.5 0 0 1 4 14.5v-9Z"/>
												<path d="M16 5.5c0-.8-.7-1.5-1.5-1.5H10v12h4.5a1.5 1.5 0 0 0 1.5-1.5v-9Z"/>
											</svg>
										</span>
										<span class="mint-tree-item__body">
											<span class="mint-tree-item__kind"><?php esc_html_e( 'Course', 'mint-lms' ); ?></span>
											<span class="mint-tree-item__title mint-truncate" x-text="breadcrumbCourseTitle()"></span>
										</span>
									</a>

									<div class="mint-tree-branch__children" :class="(breadcrumbCourseTitle() || (showSidebarLessonParent() && isLinkedCourseQuiz(quiz))) ? '' : 'mint-tree-branch__children--root'">
										<a
											class="mint-tree-item mint-tree-item--lesson"
											x-show="showSidebarLessonParent() && isLinkedCourseQuiz(quiz)"
											:href="parentLessonEditorUrlFor(quiz.lessonId)"
											@click="goToQuizParentLesson(quiz, $event)"
										>
											<span class="mint-tree-item__icon mint-tree-item__icon--lesson" aria-hidden="true">
												<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
													<rect x="3.5" y="3.5" width="13" height="13" rx="2.5"/>
													<path d="M6.5 8h7M6.5 11.5h4.5"/>
												</svg>
											</span>
											<span class="mint-tree-item__body">
												<span class="mint-tree-item__kind"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></span>
												<span class="mint-tree-item__title mint-truncate" x-text="quizParentLessonTitle(quiz) || t('lesson')"></span>
											</span>
										</a>

										<div class="mint-tree-branch__children" :class="(showSidebarLessonParent() && isLinkedCourseQuiz(quiz)) ? '' : 'mint-tree-branch__children--root'">
											<button
												type="button"
												class="mint-tree-item mint-tree-item--quiz"
												:class="isCourseQuizSelected(quiz) ? 'is-active' : ''"
												@click="selectQuiz(quiz.lessonId, quiz.sectionId || null, quiz.id)"
											>
												<span class="mint-tree-item__icon mint-tree-item__icon--quiz" aria-hidden="true">
													<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
														<circle cx="10" cy="10" r="7"/>
														<path d="M7.5 10.2 8.9 11.6 12.6 8"/>
													</svg>
												</span>
												<span class="mint-tree-item__body">
													<span class="mint-tree-item__kind"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
													<span class="mint-tree-item__title mint-truncate" x-text="quiz.title || t('newQuiz')"></span>
												</span>
											</button>

											<div class="mint-tree-branch__children" x-show="(fromBuilderOrigin || isCourseQuizSelected(quiz)) && sidebarQuestionsForQuiz(quiz).length">
												<template x-for="question in sidebarQuestionsForQuiz(quiz)" :key="'qq-' + question.id">
													<button
														type="button"
														class="mint-tree-item mint-tree-item--question"
														:class="isCourseQuestionSelected(question) ? 'is-active' : ''"
														@click.stop="openSidebarQuestion(question, quiz)"
													>
														<span class="mint-tree-item__icon mint-tree-item__icon--question" aria-hidden="true">
															<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
																<circle cx="10" cy="10" r="7"/>
																<path d="M8 7.8c.3-1.1 1.2-1.8 2.2-1.8 1.2 0 2.1.8 2.1 1.9 0 .9-.5 1.4-1.3 1.9-.6.3-.9.7-.9 1.4"/>
																<circle cx="10" cy="14.1" r="0.85" fill="currentColor" stroke="none"/>
															</svg>
														</span>
														<span class="mint-tree-item__body">
															<span class="mint-tree-item__kind"><?php esc_html_e( 'Question', 'mint-lms' ); ?></span>
															<span class="mint-tree-item__title mint-truncate" x-text="question.title || t('newQuestion')"></span>
														</span>
													</button>
												</template>
											</div>
										</div>
									</div>
								</div>
							</template>
						</div>
					</div>

					<div class="mint-builder-tree__footer">
						<button
							type="button"
							class="mint-tree-add-section mint-w-full"
							x-show="isStandalone && selected?.type === 'quiz' && lessonQuiz?.id"
							x-cloak
							@click="openLessonQuestionEditor()"
						>
							<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
							<?php esc_html_e( 'Add Question', 'mint-lms' ); ?>
						</button>
						<button
							type="button"
							class="mint-tree-add-section mint-w-full mint-mt-2"
							x-show="!isStandalone && !fromBuilderOrigin"
							:disabled="addingCourseQuiz"
							@click="addCourseQuiz()"
						>
							<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
							<?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?>
						</button>
						<div
							class="mint-mt-3 mint-assoc-card"
							x-show="showQuizLessonAttachCard()"
							x-cloak
						>
							<h2 class="mint-assoc-card__title"><?php esc_html_e( 'Add to a lesson', 'mint-lms' ); ?></h2>
							<p class="mint-assoc-card__copy"><?php esc_html_e( 'Attach this quiz to an existing lesson.', 'mint-lms' ); ?></p>
							<label class="mint-assoc-card__label"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></label>
														<div
								class="mint-assoc-select"
								:class="open ? 'is-open' : ''"
								x-data="{ open: false }"
								@click.outside="open = false"
							>
								<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
									<span
										class="mint-assoc-select__value"
										:class="!attach.lessonId ? 'is-placeholder' : ''"
										x-text="attachLessonLabel() || t('selectALesson')"
									></span>
									<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
								</button>
								<div class="mint-assoc-select__menu" x-show="open" x-cloak>
									<button
										type="button"
										class="mint-assoc-select__option"
										:class="!attach.lessonId ? 'is-active' : ''"
										@click="pickAttachLesson(0); open = false"
									><?php esc_html_e( 'Select a lesson…', 'mint-lms' ); ?></button>
									<template x-for="l in attachLessons" :key="l.id">
										<button
											type="button"
											class="mint-assoc-select__option"
											:class="Number(attach.lessonId) === Number(l.id) ? 'is-active' : ''"
											@click="pickAttachLesson(l.id); open = false"
											x-text="l.title"
										></button>
									</template>
								</div>
							</div>
							<button
								type="button"
								class="mint-builder-btn-publish"
								@click="attachStandaloneQuizToLesson()"
								:disabled="!attach.lessonId || attaching"
							>
								<span x-text="attaching ? t('adding') : t('addToLesson')"></span>
							</button>
						</div>
						<div
							class="mint-mt-3 mint-assoc-card"
							x-show="showSidebarLessonParent() && lessonQuiz?.id"
							x-cloak
						>
							<div class="mint-assoc-card__badge"><?php esc_html_e( 'Linked lesson', 'mint-lms' ); ?></div>
							<div class="mint-assoc-card__current-row">
								<div class="mint-assoc-card__current mint-truncate" x-text="breadcrumbParentLessonTitle() || breadcrumbQuizContextTitle() || t('lesson')"></div>
								<span class="mint-count-chip" x-show="attachRailCountLabel()" x-cloak x-text="attachRailCountLabel()"></span>
							</div>
							<template x-if="!attach.changing">
								<div class="mint-assoc-card__actions">
									<button type="button" class="mint-lesson-choose-file" :disabled="attaching" @click="startChangeLesson()"><?php esc_html_e( 'Change', 'mint-lms' ); ?></button>
									<button type="button" class="mint-assoc-card__remove" :disabled="attaching" @click="detachQuizFromLesson()"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
								</div>
							</template>
							<template x-if="attach.changing">
								<div class="mint-mt-3">
									<label class="mint-assoc-card__label"><?php esc_html_e( 'New lesson', 'mint-lms' ); ?></label>
																		<div
										class="mint-assoc-select"
										:class="open ? 'is-open' : ''"
										x-data="{ open: false }"
										@click.outside="open = false"
									>
										<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
											<span
												class="mint-assoc-select__value"
												:class="!attach.lessonId ? 'is-placeholder' : ''"
												x-text="attachLessonLabel() || t('selectALesson')"
											></span>
											<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
										</button>
										<div class="mint-assoc-select__menu" x-show="open" x-cloak>
											<button
												type="button"
												class="mint-assoc-select__option"
												:class="!attach.lessonId ? 'is-active' : ''"
												@click="pickAttachLesson(0); open = false"
											><?php esc_html_e( 'Select a lesson…', 'mint-lms' ); ?></button>
											<template x-for="l in attachLessons" :key="'chg-l-' + l.id">
												<button
													type="button"
													class="mint-assoc-select__option"
													:class="Number(attach.lessonId) === Number(l.id) ? 'is-active' : ''"
													@click="pickAttachLesson(l.id); open = false"
													x-text="l.title"
												></button>
											</template>
										</div>
									</div>
									<div class="mint-assoc-card__actions">
										<button type="button" class="mint-builder-btn-publish" :disabled="!attach.lessonId || attaching" @click="attachStandaloneQuizToLesson()">
											<span x-text="attaching ? t('saving') : t('save')"></span>
										</button>
										<button type="button" class="mint-assoc-card__cancel" :disabled="attaching" @click="cancelChangeAssociation()"><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
									</div>
								</div>
							</template>
						</div>
					</div>
				</div>
			</template>

			<template x-if="showCourseContentsTree() || showLessonScopedContentsTree()">
				<div class="mint-flex mint-h-full mint-min-h-0 mint-flex-col">
			<div class="mint-builder-tree__head">
				<span x-text="showLessonScopedContentsTree() ? t('lesson') : t('contents')"></span>
				<span class="mint-builder-tree__head-count" x-show="showCourseContentsTree()" x-text="contentsSummaryLabel()"></span>
			</div>

			<div class="mint-builder-tree__search" x-show="showCourseContentsTree()" x-cloak>
				<label class="mint-builder-tree__search-field">
					<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="9" cy="9" r="5.5"/>
						<path d="m13.5 13.5 3 3"/>
					</svg>
					<input
						type="search"
						class="mint-builder-tree__search-input"
						x-model="contentsSearch"
						:placeholder="contentsSearchPlaceholder()"
						:aria-label="contentsSearchPlaceholder()"
						autocomplete="off"
					/>
				</label>
			</div>

			<div class="mint-builder-tree__scroll">
				<div class="mint-course-tree mint-tree--mint-blue" x-show="showCourseContentsTree()" x-cloak>
					<a
						class="mint-tree-item mint-tree-item--course"
						:href="courseSettingsUrl()"
						@click="goToCourseSettings($event)"
					>
						<span class="mint-tree-item__icon mint-tree-item__icon--course" aria-hidden="true">
							<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
								<path d="M4 5.5c0-.8.7-1.5 1.5-1.5H10v12H5.5A1.5 1.5 0 0 1 4 14.5v-9Z"/>
								<path d="M16 5.5c0-.8-.7-1.5-1.5-1.5H10v12h4.5a1.5 1.5 0 0 0 1.5-1.5v-9Z"/>
							</svg>
						</span>
						<span class="mint-tree-item__body">
							<span class="mint-tree-item__kind"><?php esc_html_e( 'Course', 'mint-lms' ); ?></span>
							<span class="mint-tree-item__title mint-truncate" x-text="breadcrumbCourseTitle() || t('untitledCourse')"></span>
						</span>
					</a>

					<div class="mint-course-tree__sections" id="mint-sections-sortable">
						<template x-if="filteredContentsSections().length === 0">
							<div class="mint-builder-tree__empty">
								<p x-text="contentsSearchQuery() ? contentsSearchEmptyLabel() : t('noContentYet')"></p>
								<button type="button" class="mint-builder-empty__cta" x-show="!contentsSearchQuery()" :disabled="addingLesson" @click="addLessonToFirstSection()"><?php esc_html_e( 'Add a lesson', 'mint-lms' ); ?></button>								<button type="button" class="mint-tree-add-section mint-mt-3 mint-w-full" x-show="!contentsSearchQuery()" :disabled="addingSection" @click="addSection()"><?php esc_html_e( 'Add lesson group', 'mint-lms' ); ?></button>
							</div>
						</template>

						<template x-for="(section, sIndex) in filteredContentsSections()" :key="'course-sec-' + section.id">
							<div
								:data-section-id="Number(section.id) > 0 ? section.id : false"
								:data-ungrouped="Number(section.id) === 0 ? '1' : false"
								class="mint-tree-branch"
								:class="Number(section.id) === 0 ? 'mint-tree-branch--ungrouped' : ''"
							>
								<div
									x-show="Number(section.id) > 0"
									class="mint-tree-item mint-tree-item--section"
									:class="isSelected('section', section.id) ? 'is-active' : ''"
									@click="selectItem('section', section.id)"
								>
									<span class="mint-handle-section" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>">
										<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
									</span>
									<button
										type="button"
										class="mint-builder-tree__toggle"
										@click.stop="toggleSection(section.id)"
										:aria-expanded="isSectionVisibleInTree(section.id)"
									>
										<svg
											width="16"
											height="16"
											viewBox="0 0 20 20"
											fill="none"
											stroke="currentColor"
											stroke-width="2.1"
											stroke-linecap="round"
											stroke-linejoin="round"
											class="mint-transition-transform"
											:class="isSectionVisibleInTree(section.id) ? '' : 'mint--rotate-90'"
											aria-hidden="true"
										><path d="M5.5 8 10 12.5 14.5 8"/></svg>
									</button>
									<span class="mint-tree-item__icon mint-tree-item__icon--section" aria-hidden="true">
										<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
											<path d="M4 6.5h12M4 10h12M4 13.5h8"/>
										</svg>
									</span>
									<span class="mint-tree-item__body mint-min-w-0 mint-flex-1" @click.stop>
										<template x-if="editingKey !== 'section-' + section.id">
											<span
												class="mint-tree-item__title mint-truncate"
												@dblclick="startEdit('section', section.id, section.title)"
												x-text="section.title"
											></span>
										</template>
										<template x-if="editingKey === 'section-' + section.id">
											<input
												type="text"
												class="mint-builder-tree__edit-input"
												x-model="editingValue"
												@keydown.enter="commitEdit('section', section.id)"
												@keydown.escape="cancelEdit()"
												@blur="commitEdit('section', section.id)"
												x-ref="editInput"
											/>
										</template>
									</span>
									<span class="mint-tree-item__meta mint-count-chip" x-text="sectionChildCountLabel(section)"></span>
								</div>

								<div
									x-show="isSectionVisibleInTree(section.id)"
									class="mint-lessons-sortable mint-tree-branch__children"
									:data-section-id="section.id"
								>
									<template x-for="(lesson, lIndex) in filteredLessonsForSection(section)" :key="lesson.id">
										<div :data-lesson-id="lesson.id" class="mint-tree-branch mint-tree-branch--lesson">
											<div
												class="mint-tree-item mint-tree-item--lesson"
												:class="isSelected('lesson', lesson.id) ? 'is-active' : ''"
												@click="selectItem('lesson', lesson.id, section.id)"
											>
												<span class="mint-handle-lesson" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>">
													<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
												</span>
												<button
													type="button"
													class="mint-builder-tree__toggle"
													@click.stop="toggleLesson(lesson.id)"
													:aria-expanded="isLessonVisibleInTree(lesson.id)"
												>
													<svg
														width="16"
														height="16"
														viewBox="0 0 20 20"
														fill="none"
														stroke="currentColor"
														stroke-width="2.1"
														stroke-linecap="round"
														stroke-linejoin="round"
														class="mint-transition-transform"
														:class="isLessonVisibleInTree(lesson.id) ? '' : 'mint--rotate-90'"
														aria-hidden="true"
													><path d="M5.5 8 10 12.5 14.5 8"/></svg>
												</button>
												<span
													class="mint-tree-item__icon mint-tree-item__icon--lesson"
													:class="lesson.videoUrl ? 'is-video' : ''"
													aria-hidden="true"
												>
													<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
														<rect x="3.5" y="3.5" width="13" height="13" rx="2.5"/>
														<path x-show="!lesson.videoUrl" d="M6.5 8h7M6.5 11.5h4.5"/>
														<path x-show="lesson.videoUrl" d="m8.5 7.5 4 2.5-4 2.5z"/>
													</svg>
												</span>
												<span class="mint-tree-item__body mint-min-w-0 mint-flex-1" @click.stop>
													<template x-if="editingKey !== 'lesson-' + lesson.id">
														<span
															class="mint-tree-item__title mint-truncate"
															@dblclick="startEdit('lesson', lesson.id, lesson.title)"
															x-text="lesson.title"
														></span>
													</template>
													<template x-if="editingKey === 'lesson-' + lesson.id">
														<input
															type="text"
															class="mint-builder-tree__edit-input"
															x-model="editingValue"
															@keydown.enter="commitEdit('lesson', lesson.id)"
															@keydown.escape="cancelEdit()"
															@blur="commitEdit('lesson', lesson.id)"
														/>
													</template>
												</span>
												<span class="mint-tree-item__meta mint-count-chip" x-text="lessonChildCountLabel(lesson)"></span>
											</div>

											<template x-if="isLessonVisibleInTree(lesson.id) && filteredQuizzesForLesson(lesson).length">
												<div class="mint-tree-branch__children">
													<template x-for="quiz in filteredQuizzesForLesson(lesson)" :key="'lq-' + quiz.id">
														<div class="mint-tree-branch">
															<div
																class="mint-tree-item mint-tree-item--quiz"
																:class="isCourseQuizSelected(quiz) ? 'is-active' : ''"
																@click="openSidebarQuiz(quiz, lesson, section.id)"
															>
																<button
																	type="button"
																	class="mint-builder-tree__toggle"
																	@click.stop="toggleQuiz(quiz.id)"
																	:aria-expanded="isQuizVisibleInTree(quiz.id)"
																>
																	<svg
																		width="16"
																		height="16"
																		viewBox="0 0 20 20"
																		fill="none"
																		stroke="currentColor"
																		stroke-width="2.1"
																		stroke-linecap="round"
																		stroke-linejoin="round"
																		class="mint-transition-transform"
																		:class="isQuizVisibleInTree(quiz.id) ? '' : 'mint--rotate-90'"
																		aria-hidden="true"
																	><path d="M5.5 8 10 12.5 14.5 8"/></svg>
																</button>
																<span class="mint-tree-item__icon mint-tree-item__icon--quiz" aria-hidden="true">
																	<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
																		<path d="M5 10.5 8.5 14 15 6.5"/>
																	</svg>
																</span>
																<span class="mint-tree-item__body mint-min-w-0 mint-flex-1">
																	<span class="mint-tree-item__title mint-truncate" x-text="quiz.title || t('newQuiz')"></span>
																</span>
																<span class="mint-tree-item__meta mint-count-chip" x-text="quizChildCountLabel(quiz)"></span>
															</div>
															<div class="mint-tree-branch__children" x-show="isQuizVisibleInTree(quiz.id) && filteredQuestionsForQuiz(quiz).length">
																<template x-for="question in filteredQuestionsForQuiz(quiz)" :key="'lq-q-' + question.id">
																	<button
																		type="button"
																		class="mint-tree-item mint-tree-item--question"
																		:class="isCourseQuestionSelected(question) ? 'is-active' : ''"
																		@click.stop="openSidebarQuestion(question, quiz)"
																	>
																		<span class="mint-tree-item__icon mint-tree-item__icon--question" aria-hidden="true">
																			<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
																				<path d="M7.6 7.4c.35-1.15 1.25-1.9 2.4-1.9 1.35 0 2.35.9 2.35 2.15 0 1.05-.55 1.6-1.45 2.15-.7.4-1 .8-1 1.55"/>
																				<circle cx="10" cy="14.4" r="0.9" fill="currentColor" stroke="none"/>
																			</svg>
																		</span>
																		<span class="mint-tree-item__body mint-min-w-0 mint-flex-1">
																			<span class="mint-tree-item__title mint-truncate" x-text="question.title || t('newQuestion')"></span>
																		</span>
																	</button>
																</template>
															</div>
														</div>
													</template>
												</div>
											</template>
										</div>
									</template>

									<button
										type="button"
										class="mint-tree-add-lesson"
										:disabled="addingLesson && !quizEditorActive"
										@click="onTreeAddLesson(section.id)"
									>
										<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
										<span x-text="treeAddLessonLabel()"></span>
									</button>
								</div>
							</div>
						</template>
					</div>
				</div>

				<template x-if="showLessonScopedContentsTree()">
					<div class="mint-course-tree mint-tree--mint-blue">
						<template x-if="lessonScopedSidebarSections().length === 0">
							<div class="mint-builder-tree__empty">
								<p><?php esc_html_e( 'No lessons yet', 'mint-lms' ); ?></p>
							</div>
						</template>
						<template x-for="(section, sIndex) in lessonScopedSidebarSections()" :key="'standalone-sec-' + section.id + '-' + sIndex">
							<div :data-section-id="section.id">
								<template x-for="(lesson, lIndex) in section.lessons" :key="lesson.id">
									<div :data-lesson-id="lesson.id" class="mint-tree-branch">
										<div
											class="mint-tree-item mint-tree-item--lesson"
											:class="isSelected('lesson', lesson.id) ? 'is-active' : ''"
											@click="selectItem('lesson', lesson.id, section.id)"
										>
											<button
												type="button"
												class="mint-builder-tree__toggle"
												@click.stop="toggleLesson(lesson.id)"
												:aria-expanded="isLessonExpanded(lesson.id)"
											>
												<svg
													width="16"
													height="16"
													viewBox="0 0 20 20"
													fill="none"
													stroke="currentColor"
													stroke-width="2.1"
													stroke-linecap="round"
													stroke-linejoin="round"
													class="mint-transition-transform"
													:class="isLessonExpanded(lesson.id) ? '' : 'mint--rotate-90'"
													aria-hidden="true"
												><path d="M5.5 8 10 12.5 14.5 8"/></svg>
											</button>
											<span
												class="mint-tree-item__icon mint-tree-item__icon--lesson"
												:class="lesson.videoUrl ? 'is-video' : ''"
												aria-hidden="true"
											>
												<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
													<rect x="3.5" y="3.5" width="13" height="13" rx="2.5"/>
													<path x-show="!lesson.videoUrl" d="M6.5 8h7M6.5 11.5h4.5"/>
													<path x-show="lesson.videoUrl" d="m8.5 7.5 4 2.5-4 2.5z"/>
												</svg>
											</span>
											<span class="mint-tree-item__body mint-min-w-0 mint-flex-1" @click.stop>
												<template x-if="editingKey !== 'lesson-' + lesson.id">
													<span
														class="mint-tree-item__title mint-truncate"
														@dblclick="startEdit('lesson', lesson.id, lesson.title)"
														x-text="lesson.title"
													></span>
												</template>
												<template x-if="editingKey === 'lesson-' + lesson.id">
													<input
														type="text"
														class="mint-builder-tree__edit-input"
														x-model="editingValue"
														@keydown.enter="commitEdit('lesson', lesson.id)"
														@keydown.escape="cancelEdit()"
														@blur="commitEdit('lesson', lesson.id)"
													/>
												</template>
											</span>
											<span class="mint-tree-item__meta mint-count-chip" x-text="lessonChildCountLabel(lesson)"></span>
										</div>

										<div
											class="mint-tree-branch__children"
											x-show="isLessonExpanded(lesson.id) && sidebarQuizzesForLesson(lesson).length"
										>
											<template x-for="quiz in sidebarQuizzesForLesson(lesson)" :key="'slq-' + quiz.id">
												<div class="mint-tree-branch">
													<div
														class="mint-tree-item mint-tree-item--quiz"
														:class="isCourseQuizSelected(quiz) ? 'is-active' : ''"
														@click="openSidebarQuiz(quiz, lesson, section.id)"
													>
														<button
															type="button"
															class="mint-builder-tree__toggle"
															@click.stop="toggleQuiz(quiz.id)"
															:aria-expanded="isQuizExpanded(quiz.id)"
														>
															<svg
																width="16"
																height="16"
																viewBox="0 0 20 20"
																fill="none"
																stroke="currentColor"
																stroke-width="2.1"
																stroke-linecap="round"
																stroke-linejoin="round"
																class="mint-transition-transform"
																:class="isQuizExpanded(quiz.id) ? '' : 'mint--rotate-90'"
																aria-hidden="true"
															><path d="M5.5 8 10 12.5 14.5 8"/></svg>
														</button>
														<span class="mint-tree-item__icon mint-tree-item__icon--quiz" aria-hidden="true">
															<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
																<path d="M5 10.5 8.5 14 15 6.5"/>
															</svg>
														</span>
														<span class="mint-tree-item__body mint-min-w-0 mint-flex-1">
															<span class="mint-tree-item__title mint-truncate" x-text="quiz.title || t('newQuiz')"></span>
														</span>
														<span class="mint-tree-item__meta mint-count-chip" x-text="quizChildCountLabel(quiz)"></span>
													</div>

													<div class="mint-tree-branch__children" x-show="isQuizExpanded(quiz.id) && sidebarQuestionsForQuiz(quiz).length">
														<template x-for="question in sidebarQuestionsForQuiz(quiz)" :key="'slq-q-' + question.id">
															<button
																type="button"
																class="mint-tree-item mint-tree-item--question"
																:class="isCourseQuestionSelected(question) ? 'is-active' : ''"
																@click.stop="openSidebarQuestion(question, quiz)"
															>
																<span class="mint-tree-item__icon mint-tree-item__icon--question" aria-hidden="true">
																	<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
																		<path d="M7.6 7.4c.35-1.15 1.25-1.9 2.4-1.9 1.35 0 2.35.9 2.35 2.15 0 1.05-.55 1.6-1.45 2.15-.7.4-1 .8-1 1.55"/>
																		<circle cx="10" cy="14.4" r="0.9" fill="currentColor" stroke="none"/>
																	</svg>
																</span>
																<span class="mint-tree-item__body mint-min-w-0 mint-flex-1">
																	<span class="mint-tree-item__title mint-truncate" x-text="question.title || t('newQuestion')"></span>
																</span>
															</button>
														</template>
													</div>
												</div>
											</template>
										</div>
									</div>
								</template>
							</div>
						</template>
					</div>
				</template>
			</div>

			<div class="mint-builder-tree__footer mint-px-3 mint-pb-3" x-show="showCourseContentsTree()" x-cloak>
				<div
					class="mint-assoc-card mint-mb-3"
					x-show="selected?.type === 'quiz' && showQuizLessonAttachCard()"
					x-cloak
				>
					<h2 class="mint-assoc-card__title"><?php esc_html_e( 'Add to a lesson', 'mint-lms' ); ?></h2>
					<p class="mint-assoc-card__copy"><?php esc_html_e( 'Attach this quiz to an existing lesson.', 'mint-lms' ); ?></p>
					<label class="mint-assoc-card__label"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></label>
					<div
						class="mint-assoc-select"
						:class="open ? 'is-open' : ''"
						x-data="{ open: false }"
						@click.outside="open = false"
					>
						<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
							<span
								class="mint-assoc-select__value"
								:class="!attach.lessonId ? 'is-placeholder' : ''"
								x-text="attachLessonLabel() || t('selectALesson')"
							></span>
							<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
						</button>
						<div class="mint-assoc-select__menu" x-show="open" x-cloak>
							<button
								type="button"
								class="mint-assoc-select__option"
								:class="!attach.lessonId ? 'is-active' : ''"
								@click="pickAttachLesson(0); open = false"
							><?php esc_html_e( 'Select a lesson…', 'mint-lms' ); ?></button>
							<template x-for="l in attachLessons" :key="'tree-att-l-' + l.id">
								<button
									type="button"
									class="mint-assoc-select__option"
									:class="Number(attach.lessonId) === Number(l.id) ? 'is-active' : ''"
									@click="pickAttachLesson(l.id); open = false"
									x-text="l.title"
								></button>
							</template>
						</div>
					</div>
					<button
						type="button"
						class="mint-builder-btn-publish"
						@click="attachStandaloneQuizToLesson()"
						:disabled="!attach.lessonId || attaching"
					>
						<span x-text="attaching ? t('adding') : t('addToLesson')"></span>
					</button>
				</div>
				<div
					class="mint-assoc-card mint-mb-3"
					x-show="fromQuizzes && !fromQuestions && showSidebarLessonParent() && lessonQuiz?.id"
					x-cloak
				>
					<div class="mint-assoc-card__badge"><?php esc_html_e( 'Linked lesson', 'mint-lms' ); ?></div>
					<div class="mint-assoc-card__current-row">
						<div class="mint-assoc-card__current mint-truncate" x-text="breadcrumbParentLessonTitle() || breadcrumbQuizContextTitle() || t('lesson')"></div>
						<span class="mint-count-chip" x-show="attachRailCountLabel()" x-cloak x-text="attachRailCountLabel()"></span>
					</div>
					<div class="mint-assoc-card__actions" x-show="!attach.changing" x-cloak>
						<button type="button" class="mint-lesson-choose-file" :disabled="attaching" @click="startChangeLesson()"><?php esc_html_e( 'Change', 'mint-lms' ); ?></button>
						<button type="button" class="mint-assoc-card__remove" :disabled="attaching" @click="detachQuizFromLesson()"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
					</div>
					<div class="mint-mt-3" x-show="attach.changing" x-cloak>
						<label class="mint-assoc-card__label"><?php esc_html_e( 'New lesson', 'mint-lms' ); ?></label>
						<div
							class="mint-assoc-select"
							:class="open ? 'is-open' : ''"
							x-data="{ open: false }"
							@click.outside="open = false"
						>
							<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
								<span
									class="mint-assoc-select__value"
									:class="!attach.lessonId ? 'is-placeholder' : ''"
									x-text="attachLessonLabel() || t('selectALesson')"
								></span>
								<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
							</button>
							<div class="mint-assoc-select__menu" x-show="open" x-cloak>
								<button
									type="button"
									class="mint-assoc-select__option"
									:class="!attach.lessonId ? 'is-active' : ''"
									@click="pickAttachLesson(0); open = false"
								><?php esc_html_e( 'Select a lesson…', 'mint-lms' ); ?></button>
								<template x-for="l in attachLessons" :key="'tree-chg-l-' + l.id">
									<button
										type="button"
										class="mint-assoc-select__option"
										:class="Number(attach.lessonId) === Number(l.id) ? 'is-active' : ''"
										@click="pickAttachLesson(l.id); open = false"
										x-text="l.title"
									></button>
								</template>
							</div>
						</div>
						<div class="mint-assoc-card__actions">
							<button type="button" class="mint-builder-btn-publish" :disabled="!attach.lessonId || attaching" @click="attachStandaloneQuizToLesson()">
								<span x-text="attaching ? t('saving') : t('save')"></span>
							</button>
							<button type="button" class="mint-assoc-card__cancel" :disabled="attaching" @click="cancelChangeAssociation()"><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
						</div>
					</div>
				</div>
				<div
					class="mint-assoc-card mint-mb-3"
					x-show="fromQuestions && showSidebarQuizParent() && (activeQuestion?.id || selected?.questionId)"
					x-cloak
				>
					<div class="mint-assoc-card__badge"><?php esc_html_e( 'Linked quiz', 'mint-lms' ); ?></div>
					<div class="mint-assoc-card__current-row">
						<div class="mint-assoc-card__current mint-truncate" x-text="breadcrumbQuizLabel() || t('quiz')"></div>
						<span class="mint-count-chip" x-show="attachRailCountLabel()" x-cloak x-text="attachRailCountLabel()"></span>
					</div>
					<div class="mint-assoc-card__actions" x-show="!attach.changing" x-cloak>
						<button type="button" class="mint-lesson-choose-file" :disabled="attaching" @click="startChangeQuiz()"><?php esc_html_e( 'Change', 'mint-lms' ); ?></button>
						<button type="button" class="mint-assoc-card__remove" :disabled="attaching" @click="detachQuestionFromQuiz()"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
					</div>
					<div class="mint-mt-3" x-show="attach.changing" x-cloak>
						<label class="mint-assoc-card__label"><?php esc_html_e( 'New quiz', 'mint-lms' ); ?></label>
						<div
							class="mint-assoc-select"
							:class="open ? 'is-open' : ''"
							x-data="{ open: false }"
							@click.outside="open = false"
						>
							<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
								<span
									class="mint-assoc-select__value"
									:class="!attach.quizId ? 'is-placeholder' : ''"
									x-text="attachQuizLabel() || t('selectAQuiz')"
								></span>
								<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
							</button>
							<div class="mint-assoc-select__menu" x-show="open" x-cloak>
								<button
									type="button"
									class="mint-assoc-select__option"
									:class="!attach.quizId ? 'is-active' : ''"
									@click="pickAttachQuiz(0); open = false"
								><?php esc_html_e( 'Select a quiz…', 'mint-lms' ); ?></button>
								<template x-for="q in attachQuizzes" :key="'tree-chg-q-' + q.id">
									<button
										type="button"
										class="mint-assoc-select__option"
										:class="Number(attach.quizId) === Number(q.id) ? 'is-active' : ''"
										@click="pickAttachQuiz(q.id); open = false"
										x-text="q.title"
									></button>
								</template>
							</div>
						</div>
						<div class="mint-assoc-card__actions">
							<button type="button" class="mint-builder-btn-publish" :disabled="!attach.quizId || attaching" @click="attachStandaloneQuestionToQuiz()">
								<span x-text="attaching ? t('saving') : t('save')"></span>
							</button>
							<button type="button" class="mint-assoc-card__cancel" :disabled="attaching" @click="cancelChangeAssociation()"><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
						</div>
					</div>
				</div>
				<div
					class="mint-assoc-card mint-mb-3"
					x-show="selected?.type === 'lesson' && selectedLesson?.id && !fromQuizzes"
				>
					<div class="mint-assoc-card__badge"><?php esc_html_e( 'Linked course', 'mint-lms' ); ?></div>
					<div class="mint-assoc-card__current-row">
						<div class="mint-assoc-card__current mint-truncate" x-text="breadcrumbCourseTitle() || t('course')"></div>
						<span class="mint-count-chip" x-show="attachRailCountLabel()" x-cloak x-text="attachRailCountLabel()"></span>
					</div>
					<template x-if="!attach.changing">
						<div class="mint-assoc-card__actions">
							<button type="button" class="mint-lesson-choose-file" :disabled="attaching" @click="startChangeCourse()"><?php esc_html_e( 'Change', 'mint-lms' ); ?></button>
							<button type="button" class="mint-assoc-card__remove" :disabled="attaching" @click="detachLessonFromCourse()"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
						</div>
					</template>
					<template x-if="attach.changing">
						<div class="mint-mt-3">
							<label class="mint-assoc-card__label"><?php esc_html_e( 'New course', 'mint-lms' ); ?></label>
														<div
								class="mint-assoc-select"
								:class="open ? 'is-open' : ''"
								x-data="{ open: false }"
								@click.outside="open = false"
							>
								<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
									<span
										class="mint-assoc-select__value"
										:class="!attach.courseId ? 'is-placeholder' : ''"
										x-text="attachCourseLabel() || t('selectACourse')"
									></span>
									<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
								</button>
								<div class="mint-assoc-select__menu" x-show="open" x-cloak>
									<button
										type="button"
										class="mint-assoc-select__option"
										:class="!attach.courseId ? 'is-active' : ''"
										@click="pickAttachCourse(0); open = false"
									><?php esc_html_e( 'Select a course…', 'mint-lms' ); ?></button>
									<template x-for="c in attachCourses" :key="'chg-c-' + c.id">
										<button
											type="button"
											class="mint-assoc-select__option"
											:class="Number(attach.courseId) === Number(c.id) ? 'is-active' : ''"
											@click="pickAttachCourse(c.id); open = false"
											x-text="c.title"
										></button>
									</template>
								</div>
							</div>
							<template x-if="attach.courseId">
								<div class="mint-mt-3">
									<label class="mint-assoc-card__label"><?php esc_html_e( 'Lesson Group', 'mint-lms' ); ?></label>
																		<div
										class="mint-assoc-select"
										:class="open ? 'is-open' : ''"
										x-data="{ open: false }"
										@click.outside="open = false"
									>
										<button type="button" class="mint-assoc-select__trigger" @click="open = !open">
											<span
												class="mint-assoc-select__value"
												:class="false ? 'is-placeholder' : ''"
												x-text="attachSectionLabel() || t('noLessonGroup')"
											></span>
											<svg class="mint-assoc-select__chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
										</button>
										<div class="mint-assoc-select__menu" x-show="open" x-cloak>
											<button
												type="button"
												class="mint-assoc-select__option"
												:class="!attach.sectionId ? 'is-active' : ''"
												@click="pickAttachSection(0); open = false"
											><?php esc_html_e( 'No lesson group', 'mint-lms' ); ?></button>											<template x-for="s in attachSections" :key="'chg-s-' + s.id">
												<button
													type="button"
													class="mint-assoc-select__option"
													:class="Number(attach.sectionId) === Number(s.id) ? 'is-active' : ''"
													@click="pickAttachSection(s.id); open = false"
													x-text="s.title"
												></button>
											</template>
										</div>
									</div>
								</div>
							</template>
							<div class="mint-assoc-card__actions">
								<button type="button" class="mint-builder-btn-publish" :disabled="!attach.courseId || attaching" @click="attachStandaloneToCourse()">
									<span x-text="attaching ? t('saving') : t('save')"></span>
								</button>
								<button type="button" class="mint-assoc-card__cancel" :disabled="attaching" @click="cancelChangeAssociation()"><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
							</div>
						</div>
					</template>
				</div>
				<button
					type="button"
					class="mint-tree-add-section mint-w-full"
					x-show="!fromQuizzes && !quizEditorActive && !questionEditorActive"
					:disabled="addingLesson"
					@click="createCourseLesson(resolveTargetLessonGroupId())"
				>
					<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
					<span><?php esc_html_e( 'Add lesson', 'mint-lms' ); ?></span>
				</button>
				<button
					type="button"
					class="mint-tree-add-section mint-w-full"
					x-show="!fromQuizzes"
					:disabled="addingSection && !quizEditorActive"
					@click="onTreeAddSection()"
				>
					<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
					<span x-text="treeAddSectionLabel()"></span>
				</button>
			</div>

			<div class="mint-builder-tree__footer mint-px-3 mint-pb-3" x-show="showLessonScopedContentsTree()" x-cloak>
				<div
					class="mint-assoc-card mint-mb-3"
					x-show="selected?.type === 'lesson' && selectedLesson?.id && Number(selectedLesson?.courseId || courseId || linkedCourseId) > 0"
					x-cloak
				>
					<div class="mint-assoc-card__badge"><?php esc_html_e( 'Linked course', 'mint-lms' ); ?></div>
					<div class="mint-assoc-card__current-row">
						<div class="mint-assoc-card__current mint-truncate" x-text="breadcrumbCourseTitle() || t('course')"></div>
						<span class="mint-count-chip" x-show="attachRailCountLabel()" x-cloak x-text="attachRailCountLabel()"></span>
					</div>
					<div class="mint-assoc-card__actions">
						<button type="button" class="mint-assoc-card__remove" :disabled="attaching" @click="detachLessonFromCourse()"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
					</div>
				</div>
				<button
					type="button"
					class="mint-tree-add-section mint-w-full"
					x-show="selected?.type === 'lesson' && selectedLesson?.id"
					:disabled="quizSaving || addingCourseQuiz"
					@click="openLessonQuizEditor(selectedLesson.id, selected.sectionId)"
				>
					<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
					<?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?>
				</button>
			</div>
				</div>
			</template>
		</aside>

		<section class="mint-builder-editor mint-flex mint-flex-col">
			<template x-if="!selected">
				<div class="mint-builder-empty" :class="overviewKind ? (overviewKind === 'tree' ? 'mint-builder-empty--tree' : 'mint-builder-empty--overview') : ''">
					<template x-if="overviewKind === 'tree'">
						<div class="mint-builder-tree-page">
							<div class="mint-builder-tree-page__title"><?php esc_html_e( 'Course hierarchy', 'mint-lms' ); ?></div>
							<div class="mint-builder-tree-page__head">
								<div class="mint-builder-tree-page__copy" x-text="treeStepsLabel()"></div>
								<button type="button" class="mint-builder-tree-page__collapse" @click="toggleTreeExpandCollapse()" x-text="treeExpandCollapseLabel()"></button>
							</div>

							<div class="mint-builder-tree-page__list" id="mint-tree-page-sections">
								<template x-if="navUngroupedSection() && (navUngroupedSection().lessons || []).length">
									<div data-ungrouped="1">
										<div class="mint-tree-page-lessons" data-section-id="0">
										<template x-for="lesson in (navUngroupedSection().lessons || [])" :key="'tree-page-ules-' + lesson.id">
											<div class="mint-builder-tree-page__branch" :data-lesson-id="lesson.id">
												<div class="mint-builder-tree-page__row mint-builder-tree-page__row--lesson" :class="{ 'is-adding': treePageInlineQuizOpen(lesson.id) }">
													<span class="mint-builder-tree-page__grip mint-handle-lesson" title="Drag to reorder">
														<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
													</span>
													<button type="button" class="mint-builder-tree-page__toggle" @click.stop="toggleLesson(lesson.id)" :aria-expanded="isLessonExpanded(lesson.id)">
														<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" :style="{ transform: 'rotate(' + (isLessonExpanded(lesson.id) ? 90 : 0) + 'deg)' }"><path d="m7 5 6 5-6 5"/></svg>
													</button>
													<span class="mint-builder-nav__icon mint-builder-nav__icon--lesson" aria-hidden="true">
														<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="12" rx="2.5"/></svg>
													</span>
													<div class="mint-builder-tree-page__identity">
														<span class="mint-builder-tree-page__kind"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></span>
														<span class="mint-builder-tree-page__name mint-truncate" x-text="lesson.title || t('untitledLesson')"></span>
														<span class="mint-builder-tree-page__meta mint-count-chip" x-text="lessonChildCountLabel(lesson)"></span>
													</div>
													<button type="button" class="mint-builder-tree-page__new" :disabled="addingCourseQuiz" @click.stop="treePageStartAddQuiz(lesson, 0)">
														<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
														<?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?>
													</button>
													<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-tree-page__edit" @click.stop="editTreeLesson(lesson)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
													<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-tree-page__remove" @click.stop="deleteLesson(lesson.id, 0)"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
												</div>
												<div class="mint-builder-tree-page__children" x-show="isLessonExpanded(lesson.id) || treePageInlineQuizOpen(lesson.id)">
													<div class="mint-tree-page-quizzes" :data-lesson-id="lesson.id">
													<template x-for="quiz in sidebarQuizzesForLesson(lesson)" :key="'tree-page-uqz-' + quiz.id">
														<div class="mint-builder-tree-page__branch" :data-quiz-id="quiz.id">
															<div class="mint-builder-tree-page__row mint-builder-tree-page__row--quiz" :class="{ 'is-adding': treePageInlineQuestionOpen(quiz.id) }">
																<span class="mint-builder-tree-page__grip mint-handle-quiz" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>">
																	<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
																</span>
																<button type="button" class="mint-builder-tree-page__toggle" @click.stop="toggleQuiz(quiz.id)" :aria-expanded="isQuizExpanded(quiz.id)">
																	<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" :style="{ transform: 'rotate(' + (isQuizExpanded(quiz.id) ? 90 : 0) + 'deg)' }"><path d="m7 5 6 5-6 5"/></svg>
																</button>
																<span class="mint-builder-nav__icon mint-builder-nav__icon--quiz" aria-hidden="true">
																	<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
																</span>
																<div class="mint-builder-tree-page__identity">
																	<span class="mint-builder-tree-page__kind"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
																	<span class="mint-builder-tree-page__name mint-truncate" x-text="quiz.title || t('untitledQuiz')"></span>
																	<span class="mint-builder-tree-page__meta mint-count-chip" x-text="quizChildCountLabel(quiz)"></span>
																</div>
																<button type="button" class="mint-builder-tree-page__new" :disabled="quizSaving" @click.stop="treePageStartAddQuestion(quiz)">
																	<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
																	<?php esc_html_e( 'Add Question', 'mint-lms' ); ?>
																</button>
																<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-tree-page__edit" @click.stop="selectNavQuiz(quiz)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
																<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-tree-page__remove" @click.stop="deleteOverviewQuiz(quiz)"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
															</div>
															<div class="mint-builder-tree-page__children" x-show="isQuizExpanded(quiz.id) || treePageInlineQuestionOpen(quiz.id)">
																<div class="mint-tree-page-questions" :data-quiz-id="quiz.id">
																<template x-for="question in sidebarQuestionsForQuiz(quiz)" :key="'tree-page-uqt-' + question.id">
																	<div class="mint-builder-tree-page__row mint-builder-tree-page__row--question" :data-question-id="question.id">
																		<span class="mint-builder-tree-page__grip mint-handle-question" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>">
																			<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
																		</span>
																		<span class="mint-builder-tree-page__toggle mint-builder-tree-page__toggle--spacer" aria-hidden="true"></span>
																		<span class="mint-builder-nav__icon mint-builder-nav__icon--question" aria-hidden="true">?</span>
																		<div class="mint-builder-tree-page__identity">
																			<span class="mint-builder-tree-page__kind"><?php esc_html_e( 'Question', 'mint-lms' ); ?></span>
																			<span class="mint-builder-tree-page__name mint-truncate" x-text="question.title || t('untitledQuestion')"></span>
																		</div>
																		<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-tree-page__edit" @click.stop="selectNavQuestion({ ...question, quizId: quiz.id, lessonId: quiz.lessonId, sectionId: 0 })"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
																		<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-tree-page__remove" @click.stop="deleteOverviewQuestion({ id: question.id, quizId: quiz.id })"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
																	</div>
																</template>
																</div>

																<div
																	class="mint-builder-tree-page__inline mint-builder-tree-page__inline--question"
																	x-show="treePageInlineQuestionOpen(quiz.id)"
																	x-cloak
																>
																	<input
																		type="text"
																		class="mint-builder-tree-page__inline-input"
																		:id="'mint-tree-page-inline-title-question-' + quiz.id"
																		x-model="treePageInlineTitle"
																		@keydown.enter.prevent="treePageConfirmAddQuestion()"
																		@keydown.escape.prevent="treePageCancelInlineAdd()"
																		:placeholder="t('enterATitle')"
																		autocomplete="off"
																	/>
																	<button
																		type="button"
																		class="mint-builder-tree-page__inline-confirm"
																		:disabled="quizSaving"
																		@click="treePageConfirmAddQuestion()"
																	><?php esc_html_e( 'Add Question', 'mint-lms' ); ?></button>
																	<button
																		type="button"
																		class="mint-builder-tree-page__inline-cancel"
																		:disabled="quizSaving"
																		@click="treePageCancelInlineAdd()"
																	><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
																</div>
															</div>
														</div>
													</template>
													</div>

													<div
														class="mint-builder-tree-page__inline mint-builder-tree-page__inline--quiz"
														x-show="treePageInlineQuizOpen(lesson.id)"
														x-cloak
													>
														<input
															type="text"
															class="mint-builder-tree-page__inline-input"
															:id="'mint-tree-page-inline-title-quiz-' + lesson.id"
															x-model="treePageInlineTitle"
															@keydown.enter.prevent="treePageConfirmAddQuiz()"
															@keydown.escape.prevent="treePageCancelInlineAdd()"
															:placeholder="t('enterATitle')"
															autocomplete="off"
														/>
														<button
															type="button"
															class="mint-builder-tree-page__inline-confirm"
															:disabled="addingCourseQuiz"
															@click="treePageConfirmAddQuiz()"
														><?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?></button>
														<button
															type="button"
															class="mint-builder-tree-page__inline-cancel"
															:disabled="addingCourseQuiz"
															@click="treePageCancelInlineAdd()"
														><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
													</div>
												</div>
											</div>
										</template>
										</div>
									</div>
								</template>

								<template x-for="section in navSectionList()" :key="'tree-page-sec-' + section.id">
									<div class="mint-builder-tree-page__branch" :data-section-id="section.id">
										<div class="mint-builder-tree-page__row mint-builder-tree-page__row--section" :class="{ 'is-adding': treePageInlineLessonOpen(section.id) }">
											<span class="mint-builder-tree-page__grip mint-handle-section" title="Drag to reorder">
												<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
											</span>
											<button type="button" class="mint-builder-tree-page__toggle" @click="toggleSection(section.id)" :aria-expanded="isExpanded(section.id)">
												<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" :style="{ transform: 'rotate(' + (isExpanded(section.id) ? 90 : 0) + 'deg)' }"><path d="m7 5 6 5-6 5"/></svg>
											</button>
											<span class="mint-builder-nav__icon mint-builder-nav__icon--section" aria-hidden="true">
												<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#5B2BFF" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h12M4 14.5h8"/></svg>
											</span>
											<div class="mint-builder-tree-page__identity">
												<span class="mint-builder-tree-page__kind"><?php esc_html_e( 'Lesson Group', 'mint-lms' ); ?></span>
												<span class="mint-builder-tree-page__name mint-truncate" x-text="section.title || t('untitledLessonGroup')"></span>
												<span class="mint-builder-tree-page__meta mint-count-chip" x-text="sectionChildCountLabel(section)"></span>
											</div>
											<button type="button" class="mint-builder-tree-page__new" :disabled="addingLesson" @click.stop="treePageStartAddLesson(section.id)">
												<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
												<?php esc_html_e( 'Add Lesson', 'mint-lms' ); ?>
											</button>
											<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-tree-page__edit" @click="editTreeSection(section)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
											<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-tree-page__remove" @click="deleteSection(section.id)"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
										</div>

										<div class="mint-builder-tree-page__children mint-tree-page-lessons" :data-section-id="section.id" x-show="isExpanded(section.id) || treePageInlineLessonOpen(section.id)">
											<template x-for="lesson in (section.lessons || [])" :key="'tree-page-les-' + lesson.id">
												<div class="mint-builder-tree-page__branch" :data-lesson-id="lesson.id">
													<div class="mint-builder-tree-page__row mint-builder-tree-page__row--lesson" :class="{ 'is-adding': treePageInlineQuizOpen(lesson.id) }">
														<span class="mint-builder-tree-page__grip mint-handle-lesson" title="Drag to reorder">
															<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
														</span>
														<button type="button" class="mint-builder-tree-page__toggle" @click.stop="toggleLesson(lesson.id)" :aria-expanded="isLessonExpanded(lesson.id)">
															<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" :style="{ transform: 'rotate(' + (isLessonExpanded(lesson.id) ? 90 : 0) + 'deg)' }"><path d="m7 5 6 5-6 5"/></svg>
														</button>
														<span class="mint-builder-nav__icon mint-builder-nav__icon--lesson" aria-hidden="true">
															<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="12" rx="2.5"/></svg>
														</span>
														<div class="mint-builder-tree-page__identity">
															<span class="mint-builder-tree-page__kind"><?php esc_html_e( 'Lesson', 'mint-lms' ); ?></span>
															<span class="mint-builder-tree-page__name mint-truncate" x-text="lesson.title || t('untitledLesson')"></span>
															<span class="mint-builder-tree-page__meta mint-count-chip" x-text="lessonChildCountLabel(lesson)"></span>
														</div>
														<button type="button" class="mint-builder-tree-page__new" :disabled="addingCourseQuiz" @click.stop="treePageStartAddQuiz({ ...lesson, sectionId: section.id }, section.id)">
															<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
															<?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?>
														</button>
														<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-tree-page__edit" @click.stop="editTreeLesson({ ...lesson, sectionId: section.id })"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
														<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-tree-page__remove" @click.stop="deleteLesson(lesson.id, section.id)"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
													</div>

													<div class="mint-builder-tree-page__children" x-show="isLessonExpanded(lesson.id) || treePageInlineQuizOpen(lesson.id)">
														<div class="mint-tree-page-quizzes" :data-lesson-id="lesson.id">
														<template x-for="quiz in sidebarQuizzesForLesson(lesson)" :key="'tree-page-qz-' + quiz.id">
															<div class="mint-builder-tree-page__branch" :data-quiz-id="quiz.id">
																<div class="mint-builder-tree-page__row mint-builder-tree-page__row--quiz" :class="{ 'is-adding': treePageInlineQuestionOpen(quiz.id) }">
																	<span class="mint-builder-tree-page__grip mint-handle-quiz" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>">
																		<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
																	</span>
																	<button type="button" class="mint-builder-tree-page__toggle" @click.stop="toggleQuiz(quiz.id)" :aria-expanded="isQuizExpanded(quiz.id)">
																		<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" :style="{ transform: 'rotate(' + (isQuizExpanded(quiz.id) ? 90 : 0) + 'deg)' }"><path d="m7 5 6 5-6 5"/></svg>
																	</button>
																	<span class="mint-builder-nav__icon mint-builder-nav__icon--quiz" aria-hidden="true">
																		<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
																	</span>
																	<div class="mint-builder-tree-page__identity">
																		<span class="mint-builder-tree-page__kind"><?php esc_html_e( 'Quiz', 'mint-lms' ); ?></span>
																		<span class="mint-builder-tree-page__name mint-truncate" x-text="quiz.title || t('untitledQuiz')"></span>
																		<span class="mint-builder-tree-page__meta mint-count-chip" x-text="quizChildCountLabel(quiz)"></span>
																	</div>
																	<button type="button" class="mint-builder-tree-page__new" :disabled="quizSaving" @click.stop="treePageStartAddQuestion({ ...quiz, sectionId: section.id })">
																		<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
																		<?php esc_html_e( 'Add Question', 'mint-lms' ); ?>
																	</button>
																	<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-tree-page__edit" @click.stop="selectNavQuiz(quiz)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
																	<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-tree-page__remove" @click.stop="deleteOverviewQuiz(quiz)"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
																</div>
																<div class="mint-builder-tree-page__children" x-show="isQuizExpanded(quiz.id) || treePageInlineQuestionOpen(quiz.id)">
																	<div class="mint-tree-page-questions" :data-quiz-id="quiz.id">
																	<template x-for="question in sidebarQuestionsForQuiz(quiz)" :key="'tree-page-qt-' + question.id">
																		<div class="mint-builder-tree-page__row mint-builder-tree-page__row--question" :data-question-id="question.id">
																			<span class="mint-builder-tree-page__grip mint-handle-question" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>">
																				<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
																			</span>
																			<span class="mint-builder-tree-page__toggle mint-builder-tree-page__toggle--spacer" aria-hidden="true"></span>
																			<span class="mint-builder-nav__icon mint-builder-nav__icon--question" aria-hidden="true">?</span>
																			<div class="mint-builder-tree-page__identity">
																				<span class="mint-builder-tree-page__kind"><?php esc_html_e( 'Question', 'mint-lms' ); ?></span>
																				<span class="mint-builder-tree-page__name mint-truncate" x-text="question.title || t('untitledQuestion')"></span>
																			</div>
																			<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-tree-page__edit" @click.stop="selectNavQuestion({ ...question, quizId: quiz.id, lessonId: quiz.lessonId, sectionId: section.id })"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
																			<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-tree-page__remove" @click.stop="deleteOverviewQuestion({ id: question.id, quizId: quiz.id })"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
																		</div>
																	</template>
																	</div>

																	<div
																		class="mint-builder-tree-page__inline mint-builder-tree-page__inline--question"
																		x-show="treePageInlineQuestionOpen(quiz.id)"
																		x-cloak
																	>
																		<input
																			type="text"
																			class="mint-builder-tree-page__inline-input"
																			:id="'mint-tree-page-inline-title-question-' + quiz.id"
																			x-model="treePageInlineTitle"
																			@keydown.enter.prevent="treePageConfirmAddQuestion()"
																			@keydown.escape.prevent="treePageCancelInlineAdd()"
																			:placeholder="t('enterATitle')"
																			autocomplete="off"
																		/>
																		<button
																			type="button"
																			class="mint-builder-tree-page__inline-confirm"
																			:disabled="quizSaving"
																			@click="treePageConfirmAddQuestion()"
																		><?php esc_html_e( 'Add Question', 'mint-lms' ); ?></button>
																		<button
																			type="button"
																			class="mint-builder-tree-page__inline-cancel"
																			:disabled="quizSaving"
																			@click="treePageCancelInlineAdd()"
																		><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
																	</div>
																</div>
															</div>
														</template>
														</div>

														<div
															class="mint-builder-tree-page__inline mint-builder-tree-page__inline--quiz"
															x-show="treePageInlineQuizOpen(lesson.id)"
															x-cloak
														>
															<input
																type="text"
																class="mint-builder-tree-page__inline-input"
																:id="'mint-tree-page-inline-title-quiz-' + lesson.id"
																x-model="treePageInlineTitle"
																@keydown.enter.prevent="treePageConfirmAddQuiz()"
																@keydown.escape.prevent="treePageCancelInlineAdd()"
																:placeholder="t('enterATitle')"
																autocomplete="off"
															/>
															<button
																type="button"
																class="mint-builder-tree-page__inline-confirm"
																:disabled="addingCourseQuiz"
																@click="treePageConfirmAddQuiz()"
															><?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?></button>
															<button
																type="button"
																class="mint-builder-tree-page__inline-cancel"
																:disabled="addingCourseQuiz"
																@click="treePageCancelInlineAdd()"
															><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
														</div>
													</div>
												</div>
											</template>

											<div
												class="mint-builder-tree-page__inline"
												x-show="treePageInlineLessonOpen(section.id)"
												x-cloak
											>
												<input
													type="text"
													class="mint-builder-tree-page__inline-input"
													:id="'mint-tree-page-inline-title-lesson-' + section.id"
													x-model="treePageInlineTitle"
													@keydown.enter.prevent="treePageConfirmAddLesson()"
													@keydown.escape.prevent="treePageCancelInlineAdd()"
													:placeholder="t('enterATitle')"
													autocomplete="off"
												/>
												<button
													type="button"
													class="mint-builder-tree-page__inline-confirm"
													:disabled="addingLesson"
													@click="treePageConfirmAddLesson()"
												><?php esc_html_e( 'Add Lesson', 'mint-lms' ); ?></button>
												<button
													type="button"
													class="mint-builder-tree-page__inline-cancel"
													:disabled="addingLesson"
													@click="treePageCancelInlineAdd()"
												><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
											</div>
										</div>
									</div>
								</template>

								<template x-if="!navSectionList().length && !(navUngroupedSection() && (navUngroupedSection().lessons || []).length)">
									<div class="mint-builder-tree-page__empty"><?php esc_html_e( 'No content yet. Add a lesson group to start.', 'mint-lms' ); ?></div>
								</template>
							</div>
						</div>
					</template>

					<template x-if="overviewKind === 'sections'">
						<div class="mint-builder-overview mint-builder-overview--sections mint-builder-overview--with-rail">
							<div class="mint-builder-overview__head">
								<div class="mint-builder-overview__title-block">
									<span class="mint-builder-overview__hero-icon mint-builder-nav__icon mint-builder-nav__icon--section" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#5B2BFF" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h12M4 14.5h8"/></svg>
									</span>
									<div>
										<div class="mint-builder-overview__title"><?php esc_html_e( 'Lesson Groups', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__copy"><?php esc_html_e( 'Every lesson group in this course, independent of lessons.', 'mint-lms' ); ?></div>
									</div>
								</div>
								<button
									type="button"
									class="mint-builder-overview__add mint-builder-overview__add--header"
									x-show="overviewAddShown()"
									x-cloak
									:disabled="overviewAddDisabled()"
									@click="overviewAddNew()"
								>
									<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
									<?php esc_html_e( 'Add Lesson Group', 'mint-lms' ); ?>
								</button>
							</div>

							<div class="mint-builder-overview__top">
								<div class="mint-builder-overview__main-top">
									<div class="mint-builder-overview__tip" role="note">
										<svg width="17" height="17" viewBox="0 0 20 20" fill="none" aria-hidden="true">
											<circle cx="10" cy="10" r="8" stroke="#0F0E1A" stroke-width="2"/>
											<path d="M10 9v5" stroke="#0F0E1A" stroke-width="2.1" stroke-linecap="round"/>
											<circle cx="10" cy="6.2" r="1.15" fill="#0F0E1A"/>
										</svg>
										<span><strong class="mint-builder-overview__tip-label"><?php esc_html_e( 'Tip:', 'mint-lms' ); ?></strong> <?php esc_html_e( 'Lesson groups organize related lessons together, like chapters. Drag them to reorder in Course Hierarchy.', 'mint-lms' ); ?></span>
									</div>

									<div class="mint-builder-overview__toolbar">
										<label class="mint-builder-overview__search">
											<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<circle cx="9" cy="9" r="5.5"/>
												<path d="m13.5 13.5 3 3"/>
											</svg>
											<input
												type="search"
												class="mint-builder-overview__search-input"
												x-model="overviewSearch"
												@input="overviewResetPage()"
												:placeholder="t('searchLessonGroups')"
												aria-label="<?php echo esc_attr__( 'Search lesson groups…', 'mint-lms' ); ?>"
												autocomplete="off"
											/>
										</label>
									</div>

									<div class="mint-builder-overview__table" role="table" aria-label="<?php echo esc_attr__( 'Lesson groups', 'mint-lms' ); ?>">
										<div class="mint-builder-overview__table-head" role="row">
											<div class="mint-builder-overview__th mint-builder-overview__th--title" role="columnheader"><?php esc_html_e( 'Title', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--count" role="columnheader"><?php esc_html_e( 'Lessons', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--updated" role="columnheader"><?php esc_html_e( 'Updated', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--actions" role="columnheader"><span class="mint-sr-only"><?php esc_html_e( 'Actions', 'mint-lms' ); ?></span></div>
										</div>

										<template x-if="overviewItems().length === 0">
											<div class="mint-builder-overview__empty" x-text="overviewEmptyLabel()"></div>
										</template>

										<template x-for="item in overviewPagedItems()" :key="'ov-sec-' + item.id">
											<div
												class="mint-builder-overview__table-row"
												:class="{ 'mint-builder-overview__table-row--empty': item.isEmpty }"
												role="row"
												tabindex="0"
												@click="openOverviewItem(item)"
												@keydown.enter.prevent="openOverviewItem(item)"
												@keydown.space.prevent="openOverviewItem(item)"
											>
												<div class="mint-builder-overview__td mint-builder-overview__td--title" role="cell">
													<span class="mint-builder-nav__icon mint-builder-nav__icon--section" aria-hidden="true">
														<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#5B2BFF" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h12M4 14.5h8"/></svg>
													</span>
													<div class="mint-builder-overview__card-body">
														<div class="mint-builder-overview__card-title mint-truncate" x-text="item.title || t('untitledLessonGroup')"></div>
														<span class="mint-builder-overview__badge" x-show="item.isEmpty" x-cloak><?php esc_html_e( 'Empty', 'mint-lms' ); ?></span>
													</div>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--count" role="cell" data-col="<?php echo esc_attr__( 'Lessons', 'mint-lms' ); ?>">
													<span class="mint-count-chip" x-text="item.countLabel || ((item.lessonCount || 0) + ' lessons')"></span>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--updated" role="cell" x-text="item.updatedLabel"></div>
												<div class="mint-builder-overview__td mint-builder-overview__td--actions" role="cell">
													<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-overview__card-edit" @click.stop="openOverviewItem(item)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
													<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-overview__card-remove" @click.stop="deleteSection(item.id)"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
												</div>
											</div>
										</template>
									</div>

									<div
										class="mint-builder-overview__pager"
										x-show="overviewTotalCount() > 0"
										x-cloak
									>
										<div class="mint-builder-overview__pager-count" x-text="overviewItemsCountLabel()"></div>
										<div class="mint-builder-overview__pager-nav" role="navigation" aria-label="<?php echo esc_attr__( 'Lesson groups pagination', 'mint-lms' ); ?>">
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(1)"
												aria-label="<?php echo esc_attr__( 'First page', 'mint-lms' ); ?>"
											>«</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(overviewSafePage() - 1)"
												aria-label="<?php echo esc_attr__( 'Previous page', 'mint-lms' ); ?>"
											>‹</button>
											<span class="mint-builder-overview__pager-status" x-text="overviewPageStatusLabel()"></span>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewSafePage() + 1)"
												aria-label="<?php echo esc_attr__( 'Next page', 'mint-lms' ); ?>"
											>›</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewTotalPages())"
												aria-label="<?php echo esc_attr__( 'Last page', 'mint-lms' ); ?>"
											>»</button>
										</div>
									</div>

									<p
										class="mint-builder-overview__copy mint-builder-overview__ungrouped-note"
										x-show="ungroupedLessonCount() > 0"
										x-cloak
									>
										<span x-text="ungroupedLessonsNote()"></span>
										<button
											type="button"
											class="mint-builder-overview__ungrouped-link"
											@click="openUngroupedLessonsOverview()"
											x-text="t('viewTheseLessons', 'View these lessons')"
										></button>
									</p>
								</div>

								<aside class="mint-builder-overview__rail" aria-label="<?php echo esc_attr__( 'Lesson group summary', 'mint-lms' ); ?>">
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail">
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="navSectionList().length"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--section" aria-hidden="true">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#5B2BFF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h12M4 14.5h8"/></svg>
											</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('section', navSectionList().length)"><?php esc_html_e( 'Lesson Groups', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc"><?php esc_html_e( 'Chapters that organize your lessons', 'mint-lms' ); ?></div>
									</div>
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail">
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="totalLessonCount()"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--lesson" aria-hidden="true">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="12" rx="2.5"/></svg>
											</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('lessonTotal', totalLessonCount())"><?php esc_html_e( 'Lessons total', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc" x-text="overviewLessonsStatDesc()"></div>
									</div>
								</aside>
							</div>
						</div>
					</template>

					<template x-if="overviewKind === 'lessons'">
						<div class="mint-builder-overview mint-builder-overview--lessons mint-builder-overview--with-rail">
							<div class="mint-builder-overview__head">
								<div class="mint-builder-overview__title-block">
									<span class="mint-builder-overview__hero-icon mint-builder-nav__icon mint-builder-nav__icon--lesson" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="12" rx="2.5"/></svg>
									</span>
									<div>
										<div class="mint-builder-overview__title"><?php esc_html_e( 'Lessons', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__copy" x-text="overviewLessonsCopy()"></div>
									</div>
								</div>
								<button
									type="button"
									class="mint-builder-overview__add mint-builder-overview__add--header"
									x-show="overviewAddShown()"
									x-cloak
									:disabled="overviewAddDisabled()"
									@click="overviewAddNew()"
								>
									<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
									<?php esc_html_e( 'Add Lesson', 'mint-lms' ); ?>
								</button>
							</div>

							<div class="mint-builder-overview__top">
								<div class="mint-builder-overview__main-top">
									<div class="mint-builder-overview__tip" role="note">
										<svg width="17" height="17" viewBox="0 0 20 20" fill="none" aria-hidden="true">
											<circle cx="10" cy="10" r="8" stroke="#0F0E1A" stroke-width="2"/>
											<path d="M10 9v5" stroke="#0F0E1A" stroke-width="2.1" stroke-linecap="round"/>
											<circle cx="10" cy="6.2" r="1.15" fill="#0F0E1A"/>
										</svg>
										<span><strong class="mint-builder-overview__tip-label"><?php esc_html_e( 'Tip:', 'mint-lms' ); ?></strong> <span x-text="overviewLessonsTip()"></span></span>
									</div>

									<div class="mint-builder-overview__toolbar">
										<label class="mint-builder-overview__search">
											<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<circle cx="9" cy="9" r="5.5"/>
												<path d="m13.5 13.5 3 3"/>
											</svg>
											<input
												type="search"
												class="mint-builder-overview__search-input"
												x-model="overviewSearch"
												@input="overviewResetPage()"
												:placeholder="t('searchLessons')"
												aria-label="<?php echo esc_attr__( 'Search lessons…', 'mint-lms' ); ?>"
												autocomplete="off"
											/>
										</label>
									</div>

									<div
										class="mint-builder-overview__active-filter"
										x-show="overviewLessonFilter === 'ungrouped'"
										x-cloak
									>
										<span class="mint-count-chip mint-builder-overview__filter-chip">
											<span x-text="t('ungroupedLessons', 'Ungrouped lessons')"></span>
											<button
												type="button"
												class="mint-builder-overview__filter-chip-clear"
												@click="clearOverviewLessonFilter()"
												:aria-label="t('clearUngroupedFilter', 'Clear ungrouped lessons filter')"
											>
												<span aria-hidden="true">&times;</span>
											</button>
										</span>
									</div>

									<div class="mint-builder-overview__table" role="table" aria-label="<?php echo esc_attr__( 'Lessons', 'mint-lms' ); ?>">
										<div class="mint-builder-overview__table-head" role="row">
											<div class="mint-builder-overview__th mint-builder-overview__th--title" role="columnheader"><?php esc_html_e( 'Title', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--count" role="columnheader"><?php esc_html_e( 'Quizzes', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--updated" role="columnheader"><?php esc_html_e( 'Updated', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--actions" role="columnheader"><span class="mint-sr-only"><?php esc_html_e( 'Actions', 'mint-lms' ); ?></span></div>
										</div>

										<template x-if="overviewItems().length === 0">
											<div class="mint-builder-overview__empty" x-text="overviewEmptyLabel()"></div>
										</template>

										<template x-for="item in overviewPagedItems()" :key="'ov-les-' + item.id">
											<div
												class="mint-builder-overview__table-row"
												role="row"
												tabindex="0"
												@click="openOverviewItem(item)"
												@keydown.enter.prevent="openOverviewItem(item)"
												@keydown.space.prevent="openOverviewItem(item)"
											>
												<div class="mint-builder-overview__td mint-builder-overview__td--title" role="cell">
													<span class="mint-builder-nav__icon mint-builder-nav__icon--lesson" aria-hidden="true">
														<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="12" rx="2.5"/></svg>
													</span>
													<div class="mint-builder-overview__card-body">
														<div class="mint-builder-overview__card-title mint-truncate" x-text="item.title || t('untitledLesson')"></div>
														<span class="mint-count-chip mint-builder-overview__group-chip" x-text="item.groupLabel || (isStandaloneLessonOverview() ? t('notInCourse', 'Not in a course') : t('noLessonGroup'))"></span>
													</div>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--count" role="cell" data-col="<?php echo esc_attr__( 'Quizzes', 'mint-lms' ); ?>">
													<span class="mint-count-chip" x-text="item.countLabel || ((item.quizCount || 0) + ' quizzes')"></span>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--updated" role="cell" x-text="item.updatedLabel"></div>
												<div class="mint-builder-overview__td mint-builder-overview__td--actions" role="cell">
													<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-overview__card-edit" @click.stop="openOverviewItem(item)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
													<button
														type="button"
														class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-overview__card-remove"
														x-show="overviewLessonHasCourse(item)"
														x-cloak
														@click.stop="deleteLesson(item.id, item.sectionId)"
													><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
												</div>
											</div>
										</template>
									</div>

									<div
										class="mint-builder-overview__pager"
										x-show="overviewTotalCount() > 0"
										x-cloak
									>
										<div class="mint-builder-overview__pager-count" x-text="overviewItemsCountLabel()"></div>
										<div class="mint-builder-overview__pager-nav" role="navigation" aria-label="<?php echo esc_attr__( 'Lessons pagination', 'mint-lms' ); ?>">
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(1)"
												aria-label="<?php echo esc_attr__( 'First page', 'mint-lms' ); ?>"
											>«</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(overviewSafePage() - 1)"
												aria-label="<?php echo esc_attr__( 'Previous page', 'mint-lms' ); ?>"
											>‹</button>
											<span class="mint-builder-overview__pager-status" x-text="overviewPageStatusLabel()"></span>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewSafePage() + 1)"
												aria-label="<?php echo esc_attr__( 'Next page', 'mint-lms' ); ?>"
											>›</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewTotalPages())"
												aria-label="<?php echo esc_attr__( 'Last page', 'mint-lms' ); ?>"
											>»</button>
										</div>
									</div>
								</div>

								<aside class="mint-builder-overview__rail" aria-label="<?php echo esc_attr__( 'Lesson summary', 'mint-lms' ); ?>">
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail">
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="totalLessonCount()"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--lesson" aria-hidden="true">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#1A5AA8" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="12" rx="2.5"/></svg>
											</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('lesson', totalLessonCount())"><?php esc_html_e( 'Lessons', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc" x-text="overviewLessonsStatDesc()"></div>
									</div>
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail" x-show="!isStandaloneLessonOverview()" x-cloak>
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="navSectionList().length"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--section" aria-hidden="true">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#5B2BFF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h12M4 14.5h8"/></svg>
											</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('section', navSectionList().length)"><?php esc_html_e( 'Lesson Groups', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc"><?php esc_html_e( 'Chapters that organize your lessons', 'mint-lms' ); ?></div>
									</div>
								</aside>
							</div>
						</div>
					</template>

					<template x-if="overviewKind === 'quizzes'">
						<div class="mint-builder-overview mint-builder-overview--quizzes mint-builder-overview--with-rail">
							<div class="mint-builder-overview__head">
								<div class="mint-builder-overview__title-block">
									<span class="mint-builder-overview__hero-icon mint-builder-nav__icon mint-builder-nav__icon--quiz" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
									</span>
									<div>
										<div class="mint-builder-overview__title"><?php esc_html_e( 'Quizzes', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__copy" x-text="overviewQuizzesCopy()"></div>
									</div>
								</div>
								<button
									type="button"
									class="mint-builder-overview__add mint-builder-overview__add--header"
									x-show="overviewAddShown()"
									x-cloak
									:disabled="overviewAddDisabled()"
									@click="overviewAddNew()"
								>
									<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
									<?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?>
								</button>
							</div>

							<div class="mint-builder-overview__top">
								<div class="mint-builder-overview__main-top">
									<div class="mint-builder-overview__tip" role="note">
										<svg width="17" height="17" viewBox="0 0 20 20" fill="none" aria-hidden="true">
											<circle cx="10" cy="10" r="8" stroke="#0F0E1A" stroke-width="2"/>
											<path d="M10 9v5" stroke="#0F0E1A" stroke-width="2.1" stroke-linecap="round"/>
											<circle cx="10" cy="6.2" r="1.15" fill="#0F0E1A"/>
										</svg>
										<span><strong class="mint-builder-overview__tip-label"><?php esc_html_e( 'Tip:', 'mint-lms' ); ?></strong> <?php esc_html_e( 'Quizzes check understanding at the end of a lesson. Set a pass % and add questions once created.', 'mint-lms' ); ?></span>
									</div>

									<div class="mint-builder-overview__toolbar">
										<label class="mint-builder-overview__search">
											<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<circle cx="9" cy="9" r="5.5"/>
												<path d="m13.5 13.5 3 3"/>
											</svg>
											<input
												type="search"
												class="mint-builder-overview__search-input"
												x-model="overviewSearch"
												@input="overviewResetPage()"
												:placeholder="t('searchQuizzes')"
												aria-label="<?php echo esc_attr__( 'Search quizzes…', 'mint-lms' ); ?>"
												autocomplete="off"
											/>
										</label>
										<label class="mint-builder-overview__filter">
											<span class="mint-sr-only"><?php esc_html_e( 'Filter quizzes', 'mint-lms' ); ?></span>
											<select
												class="mint-builder-overview__filter-select"
												x-model="overviewQuizFilter"
												@change="overviewResetPage()"
											>
												<option value="all"><?php esc_html_e( 'All quizzes', 'mint-lms' ); ?></option>
												<option value="empty"><?php esc_html_e( 'Empty quizzes', 'mint-lms' ); ?></option>
												<option value="with_questions"><?php esc_html_e( 'With questions', 'mint-lms' ); ?></option>
											</select>
										</label>
									</div>

									<div class="mint-builder-overview__table" role="table" aria-label="<?php echo esc_attr__( 'Quizzes', 'mint-lms' ); ?>">
										<div class="mint-builder-overview__table-head" role="row">
											<div class="mint-builder-overview__th mint-builder-overview__th--title" role="columnheader"><?php esc_html_e( 'Title', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--count" role="columnheader"><?php esc_html_e( 'Questions', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--updated" role="columnheader"><?php esc_html_e( 'Updated', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--actions" role="columnheader"><span class="mint-sr-only"><?php esc_html_e( 'Actions', 'mint-lms' ); ?></span></div>
										</div>

										<template x-if="overviewItems().length === 0">
											<div class="mint-builder-overview__empty" x-text="overviewEmptyLabel()"></div>
										</template>

										<template x-for="item in overviewPagedItems()" :key="'ov-quiz-' + item.id">
											<div
												class="mint-builder-overview__table-row"
												:class="{ 'mint-builder-overview__table-row--empty': item.isEmpty }"
												role="row"
												tabindex="0"
												@click="openOverviewItem(item)"
												@keydown.enter.prevent="openOverviewItem(item)"
												@keydown.space.prevent="openOverviewItem(item)"
											>
												<div class="mint-builder-overview__td mint-builder-overview__td--title" role="cell">
													<span class="mint-builder-nav__icon mint-builder-nav__icon--quiz" aria-hidden="true">
														<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
													</span>
													<div class="mint-builder-overview__card-body">
														<div class="mint-builder-overview__card-title mint-truncate" x-text="item.title || t('untitledQuiz')"></div>
														<span class="mint-count-chip mint-builder-overview__lesson-chip" x-text="item.lessonChip"></span>
														<span class="mint-builder-overview__badge" x-show="item.isEmpty" x-cloak><?php esc_html_e( 'Empty', 'mint-lms' ); ?></span>
													</div>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--count" role="cell" data-col="<?php echo esc_attr__( 'Questions', 'mint-lms' ); ?>">
													<span class="mint-count-chip" x-text="item.countLabel || ((item.questionCount || 0) + ' questions')"></span>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--updated" role="cell" x-text="item.updatedLabel"></div>
												<div class="mint-builder-overview__td mint-builder-overview__td--actions" role="cell">
													<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-overview__card-edit" @click.stop="openOverviewItem(item)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
													<button
														type="button"
														class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-overview__card-remove"
														x-show="overviewQuizHasLesson(item)"
														x-cloak
														@click.stop="deleteOverviewQuiz(item)"
													><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
												</div>
											</div>
										</template>
									</div>

									<div
										class="mint-builder-overview__pager"
										x-show="overviewTotalCount() > 0"
										x-cloak
									>
										<div class="mint-builder-overview__pager-count" x-text="overviewItemsCountLabel()"></div>
										<div class="mint-builder-overview__pager-nav" role="navigation" aria-label="<?php echo esc_attr__( 'Quizzes pagination', 'mint-lms' ); ?>">
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(1)"
												aria-label="<?php echo esc_attr__( 'First page', 'mint-lms' ); ?>"
											>«</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(overviewSafePage() - 1)"
												aria-label="<?php echo esc_attr__( 'Previous page', 'mint-lms' ); ?>"
											>‹</button>
											<span class="mint-builder-overview__pager-status" x-text="overviewPageStatusLabel()"></span>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewSafePage() + 1)"
												aria-label="<?php echo esc_attr__( 'Next page', 'mint-lms' ); ?>"
											>›</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewTotalPages())"
												aria-label="<?php echo esc_attr__( 'Last page', 'mint-lms' ); ?>"
											>»</button>
										</div>
									</div>
								</div>

								<aside class="mint-builder-overview__rail" aria-label="<?php echo esc_attr__( 'Quiz summary', 'mint-lms' ); ?>">
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail">
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="navQuizMenuList().length"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--quiz" aria-hidden="true">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
											</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('quiz', navQuizMenuList().length)"><?php esc_html_e( 'Quizzes', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc"><?php esc_html_e( 'Checks at the end of a lesson', 'mint-lms' ); ?></div>
									</div>
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail">
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="navQuestionList().length"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--question" aria-hidden="true">?</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('questionTotal', navQuestionList().length)"><?php esc_html_e( 'Questions total', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc"><?php esc_html_e( 'Prompts inside all quizzes', 'mint-lms' ); ?></div>
									</div>
								</aside>
							</div>
						</div>
					</template>

					<template x-if="overviewKind === 'questions'">
						<div class="mint-builder-overview mint-builder-overview--questions mint-builder-overview--with-rail">
							<div class="mint-builder-overview__head">
								<div class="mint-builder-overview__title-block">
									<span class="mint-builder-overview__hero-icon mint-builder-nav__icon mint-builder-nav__icon--question" aria-hidden="true">?</span>
									<div>
										<div class="mint-builder-overview__title"><?php esc_html_e( 'Questions', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__copy" x-text="overviewQuestionsCopy()"></div>
									</div>
								</div>
								<button
									type="button"
									class="mint-builder-overview__add mint-builder-overview__add--header"
									x-show="overviewAddShown()"
									x-cloak
									:disabled="overviewAddDisabled()"
									@click="overviewAddNew()"
								>
									<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
									<?php esc_html_e( 'Add Question', 'mint-lms' ); ?>
								</button>
							</div>

							<div class="mint-builder-overview__top">
								<div class="mint-builder-overview__main-top">
									<div class="mint-builder-overview__tip" role="note">
										<svg width="17" height="17" viewBox="0 0 20 20" fill="none" aria-hidden="true">
											<circle cx="10" cy="10" r="8" stroke="#0F0E1A" stroke-width="2"/>
											<path d="M10 9v5" stroke="#0F0E1A" stroke-width="2.1" stroke-linecap="round"/>
											<circle cx="10" cy="6.2" r="1.15" fill="#0F0E1A"/>
										</svg>
										<span><strong class="mint-builder-overview__tip-label"><?php esc_html_e( 'Tip:', 'mint-lms' ); ?></strong> <?php esc_html_e( 'Questions are the individual prompts inside a quiz. They can be multiple choice, true/false, or essay answers.', 'mint-lms' ); ?></span>
									</div>

									<div class="mint-builder-overview__toolbar">
										<label class="mint-builder-overview__search">
											<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<circle cx="9" cy="9" r="5.5"/>
												<path d="m13.5 13.5 3 3"/>
											</svg>
											<input
												type="search"
												class="mint-builder-overview__search-input"
												x-model="overviewSearch"
												@input="overviewResetPage()"
												:placeholder="t('searchQuestions')"
												aria-label="<?php echo esc_attr__( 'Search questions…', 'mint-lms' ); ?>"
												autocomplete="off"
											/>
										</label>
									</div>

									<div class="mint-builder-overview__table" role="table" aria-label="<?php echo esc_attr__( 'Questions', 'mint-lms' ); ?>">
										<div class="mint-builder-overview__table-head" role="row">
											<div class="mint-builder-overview__th mint-builder-overview__th--title" role="columnheader"><?php esc_html_e( 'Title', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--count" role="columnheader"><?php esc_html_e( 'Type', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--updated" role="columnheader"><?php esc_html_e( 'Updated', 'mint-lms' ); ?></div>
											<div class="mint-builder-overview__th mint-builder-overview__th--actions" role="columnheader"><span class="mint-sr-only"><?php esc_html_e( 'Actions', 'mint-lms' ); ?></span></div>
										</div>

										<template x-if="overviewItems().length === 0">
											<div class="mint-builder-overview__empty" x-text="overviewEmptyLabel()"></div>
										</template>

										<template x-for="item in overviewPagedItems()" :key="'ov-q-' + item.id">
											<div
												class="mint-builder-overview__table-row"
												role="row"
												tabindex="0"
												@click="openOverviewItem(item)"
												@keydown.enter.prevent="openOverviewItem(item)"
												@keydown.space.prevent="openOverviewItem(item)"
											>
												<div class="mint-builder-overview__td mint-builder-overview__td--title" role="cell">
													<span class="mint-builder-nav__icon mint-builder-nav__icon--question" aria-hidden="true">?</span>
													<div class="mint-builder-overview__card-body">
														<div class="mint-builder-overview__card-title mint-truncate" x-text="item.title || t('untitledQuestion')"></div>
														<span class="mint-count-chip mint-builder-overview__lesson-chip" x-text="item.meta"></span>
													</div>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--count" role="cell" data-col="<?php echo esc_attr__( 'Type', 'mint-lms' ); ?>">
													<span class="mint-count-chip" x-text="item.typeLabel"></span>
												</div>
												<div class="mint-builder-overview__td mint-builder-overview__td--updated" role="cell" x-text="item.updatedLabel"></div>
												<div class="mint-builder-overview__td mint-builder-overview__td--actions" role="cell">
													<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary mint-builder-overview__card-edit" @click.stop="openOverviewItem(item)"><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
													<button
														type="button"
														class="mint-btn mint-btn--xs mint-btn--danger-outline mint-builder-overview__card-remove"
														x-show="overviewQuestionHasQuiz(item)"
														x-cloak
														@click.stop="deleteOverviewQuestion(item)"
													><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
												</div>
											</div>
										</template>
									</div>

									<div
										class="mint-builder-overview__pager"
										x-show="overviewTotalCount() > 0"
										x-cloak
									>
										<div class="mint-builder-overview__pager-count" x-text="overviewItemsCountLabel()"></div>
										<div class="mint-builder-overview__pager-nav" role="navigation" aria-label="<?php echo esc_attr__( 'Questions pagination', 'mint-lms' ); ?>">
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(1)"
												aria-label="<?php echo esc_attr__( 'First page', 'mint-lms' ); ?>"
											>«</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanPrevPage()"
												@click="overviewGoPage(overviewSafePage() - 1)"
												aria-label="<?php echo esc_attr__( 'Previous page', 'mint-lms' ); ?>"
											>‹</button>
											<span class="mint-builder-overview__pager-status" x-text="overviewPageStatusLabel()"></span>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewSafePage() + 1)"
												aria-label="<?php echo esc_attr__( 'Next page', 'mint-lms' ); ?>"
											>›</button>
											<button
												type="button"
												class="mint-builder-overview__pager-btn"
												:disabled="!overviewCanNextPage()"
												@click="overviewGoPage(overviewTotalPages())"
												aria-label="<?php echo esc_attr__( 'Last page', 'mint-lms' ); ?>"
											>»</button>
										</div>
									</div>
								</div>

								<aside class="mint-builder-overview__rail" aria-label="<?php echo esc_attr__( 'Question summary', 'mint-lms' ); ?>">
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail">
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="navQuestionList().length"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--question" aria-hidden="true">?</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('question', navQuestionList().length)"><?php esc_html_e( 'Questions', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc"><?php esc_html_e( 'Individual prompts inside quizzes', 'mint-lms' ); ?></div>
									</div>
									<div class="mint-builder-overview__stat mint-builder-overview__stat--rail">
										<div class="mint-builder-overview__stat-top">
											<div class="mint-builder-overview__stat-value" x-text="navQuizMenuList().length"></div>
											<span class="mint-builder-overview__stat-icon mint-builder-nav__icon mint-builder-nav__icon--quiz" aria-hidden="true">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
											</span>
										</div>
										<div class="mint-builder-overview__stat-label" x-text="overviewStatLabel('quiz', navQuizMenuList().length)"><?php esc_html_e( 'Quizzes', 'mint-lms' ); ?></div>
										<div class="mint-builder-overview__stat-desc"><?php esc_html_e( 'Containers that hold your questions', 'mint-lms' ); ?></div>
									</div>
								</aside>
							</div>
						</div>
					</template>
					<template x-if="!overviewKind">
						<div class="mint-max-w-[380px] mint-text-center">
							<template x-if="hasRealSections()">
								<div>
									<div class="mint-builder-empty__icon">
										<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4.5" width="16" height="15" rx="2.5"/><path d="M8 4.5v15"/></svg>
									</div>
									<div class="mint-builder-empty__title"><?php esc_html_e( 'Add a lesson', 'mint-lms' ); ?></div>
									<div class="mint-builder-empty__copy"><?php esc_html_e( 'Use Course Hierarchy to browse, or add a lesson to keep building your course.', 'mint-lms' ); ?></div>
									<button
										type="button"
										class="mint-builder-empty__cta"
										x-show="!isStandalone"
										:disabled="addingLesson"
										@click="addLessonToFirstSection()"
									><?php esc_html_e( 'Add lesson', 'mint-lms' ); ?></button>
								</div>
							</template>
							<template x-if="!hasRealSections()">
								<div>
									<div class="mint-builder-empty__icon">
										<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 6.5h15M4.5 12h15M4.5 17.5h9"/></svg>
									</div>
									<div class="mint-builder-empty__title"><?php esc_html_e( 'Start with a lesson group', 'mint-lms' ); ?></div>
									<div class="mint-builder-empty__copy"><?php esc_html_e( 'Add a lesson group first, then add lessons, quizzes, and questions.', 'mint-lms' ); ?></div>
									<button
										type="button"
										class="mint-builder-empty__cta"
										x-show="!isStandalone"
										:disabled="addingSection"
										@click="addSection()"
									><?php esc_html_e( 'Add lesson group', 'mint-lms' ); ?></button>
								</div>
							</template>
						</div>
					</template>
				</div>
			</template>

			<template x-if="selected && selected.type === 'section' && selectedSection">
				<div class="mint-builder-editor__canvas mint-flex mint-h-full mint-w-full mint-flex-col">
					<div class="mint-quiz-editor-layout">
					<div class="mint-quiz-editor-layout__main">
					<nav
						class="mint-flex mint-items-center mint-gap-2.5 mint-text-[15px] mint-text-ink-2"
						aria-label="<?php echo esc_attr__( 'Lesson group location', 'mint-lms' ); ?>"
						x-show="breadcrumbCourseTitle() || breadcrumbSectionTitle()"
						x-cloak
					>
						<template x-if="breadcrumbCourseTitle()">
							<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
								<a
									class="mint-breadcrumb__link mint-truncate"
									:href="parentCourseEditorUrl()"
									@click="goToParentCourse($event)"
									x-text="breadcrumbCourseTitle()"
								></a>
								<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
							</span>
						</template>
						<span
							class="mint-breadcrumb__current"
							x-text="breadcrumbSectionTitle() || selectedSection.title || t('newLessonGroup')"
						></span>
					</nav>

					<input
						type="text"
						class="mint-section-title-input mint-mt-3.5"
						x-model="selectedSection.title"
						@input="debouncedSaveSection(selectedSection)"
						:placeholder="t('newLessonGroup')"
						aria-label="<?php echo esc_attr__( 'Lesson group title', 'mint-lms' ); ?>"
					/>
					<div class="mint-mt-2 mint-text-[15px] mint-text-ink-2"><?php esc_html_e( 'Click the title to rename it.', 'mint-lms' ); ?></div>

					<div class="mint-quiz-type-chip mint-mt-4">
						<svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 6.5h15M4.5 12h15M4.5 17.5h9"/></svg>
						<?php esc_html_e( 'Lesson Group', 'mint-lms' ); ?>
					</div>

					<div class="mint-section-lessons mint-mt-4">
						<div class="mint-section-lessons__head">
							<div class="mint-section-lessons__head-copy">
								<div class="mint-section-lessons__title"><?php esc_html_e( 'Lessons in this group', 'mint-lms' ); ?></div>
								<div class="mint-section-lessons__subtitle"><?php esc_html_e( 'Students see these lessons from top to bottom.', 'mint-lms' ); ?></div>
							</div>
							<span class="mint-section-lessons__count mint-count-chip mint-count-chip--lg" x-text="sectionLessonCountLabel()"></span>
						</div>

						<ul
							class="mint-section-lessons__list"
							x-show="(selectedSection.lessons || []).length"
							x-cloak
							aria-label="<?php echo esc_attr__( 'Lessons in this lesson group', 'mint-lms' ); ?>"
						>
							<template x-for="(lesson, lessonIndex) in (selectedSection.lessons || [])" :key="'sec-les-' + lesson.id">
								<li>
									<div class="mint-section-lessons__row">
										<button
											type="button"
											class="mint-section-lessons__main"
											@click="selectItem('lesson', lesson.id, selectedSection.id)"
										>
											<span class="mint-section-lessons__index" x-text="lessonIndex + 1" aria-hidden="true"></span>
											<span class="mint-section-lessons__row-copy">
												<span
													class="mint-section-lessons__row-title"
													x-text="lesson.title || t('untitledLesson')"
												></span>
												<span class="mint-section-lessons__meta">
													<span
														class="mint-status-chip mint-section-lessons__status"
														:class="sectionLessonStatusChipClass(lesson)"
														x-text="statusLabel(sectionLessonStatus(lesson))"
													></span>
													<span
														class="mint-count-chip mint-section-lessons__quiz-count"
														x-text="sectionLessonQuizCountLabel(lesson)"
													></span>
												</span>
											</span>
											<span class="mint-section-lessons__open">
												<?php esc_html_e( 'Open lesson', 'mint-lms' ); ?>
												<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
											</span>
										</button>
										<button
											type="button"
											class="mint-btn mint-btn--xs mint-btn--danger-outline mint-section-lessons__remove"
											@click.stop="removeLessonFromGroupList(lesson)"
										><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
									</div>
								</li>
							</template>
						</ul>

						<div
							class="mint-section-lessons__empty"
							x-show="!(selectedSection.lessons || []).length"
						><?php esc_html_e( 'No lessons in this group yet.', 'mint-lms' ); ?></div>

						<div class="mint-section-lessons__tip" role="note">
							<svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true">
								<circle cx="10" cy="10" r="8" stroke="currentColor" stroke-width="1.8"/>
								<path d="M10 9v5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
								<circle cx="10" cy="6.2" r="1.05" fill="currentColor"/>
							</svg>
							<span><?php esc_html_e( 'Click any lesson to open it and edit its content, quizzes and settings.', 'mint-lms' ); ?></span>
						</div>

						<div class="mint-existing-add-row mint-section-lessons__actions">
							<button
								type="button"
								class="mint-lesson-add-quiz"
								:disabled="addingLesson || existingPicker.busy"
								@click="addLesson(selectedSection?.id || selected?.id)"
							>
								<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
								<?php esc_html_e( 'Add Lesson', 'mint-lms' ); ?>
							</button>
							<button
								type="button"
								class="mint-existing-add-btn"
								:disabled="addingLesson || existingPicker.busy"
								@click="openExistingLessonPicker(selectedSection?.id || selected?.id)"
							>
								<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
								<?php esc_html_e( 'Add existing lesson', 'mint-lms' ); ?>
							</button>
						</div>
					</div>
					</div><!-- /.mint-quiz-editor-layout__main -->

					<div class="mint-editor-rail">
						<?php require MINTLMS_PATH . 'views/admin/courses/_builder-editor-rail-actions.php'; ?>
					</div>
					</div><!-- /.mint-quiz-editor-layout -->
				</div>
			</template>

			<div
				x-show="selected && selected.type === 'quiz'"
				x-cloak
				class="mint-flex mint-h-full mint-flex-col"
			>
				<div class="mint-min-h-0 mint-flex-1 mint-overflow-y-auto">
					<div class="mint-builder-editor__canvas">
						<div x-show="quizLoading" class="mint-text-[15px] mint-text-ink-3"><?php esc_html_e( 'Loading quiz…', 'mint-lms' ); ?></div>

						<template x-if="!quizLoading && lessonQuiz">
							<div class="mint-quiz-editor-layout">
								<div class="mint-quiz-editor-layout__main">

								<!-- Quiz builder -->
								<div x-show="!quizSettingsView">
								<nav
									class="mint-flex mint-items-center mint-gap-2.5 mint-text-[15px] mint-text-ink-2"
									aria-label="<?php echo esc_attr__( 'Quiz location', 'mint-lms' ); ?>"
									x-show="(!isLessonsLibraryFlow() && !isQuizzesLibraryFlow() && breadcrumbCourseTitle()) || (!isQuizzesLibraryFlow() && breadcrumbSectionTitle()) || (showSidebarLessonParent() && breadcrumbParentLessonTitle()) || breadcrumbQuizLabel()"
									x-cloak
								>
									<template x-if="!isLessonsLibraryFlow() && !isQuizzesLibraryFlow() && breadcrumbCourseTitle()">
										<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
											<a
												class="mint-breadcrumb__link mint-truncate"
												:href="parentCourseEditorUrl()"
												@click="goToParentCourse($event)"
												x-text="breadcrumbCourseTitle()"
											></a>
											<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
										</span>
									</template>
									<template x-if="!isQuizzesLibraryFlow() && breadcrumbSectionTitle()">
										<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
											<a
												class="mint-breadcrumb__link mint-truncate"
												x-show="breadcrumbSectionUrl()"
												x-cloak
												:href="breadcrumbSectionUrl()"
												@click="followBreadcrumb($event, breadcrumbSectionUrl())"
												x-text="breadcrumbSectionTitle()"
											></a>
											<span
												class="mint-truncate"
												x-show="!breadcrumbSectionUrl()"
												x-cloak
												x-text="breadcrumbSectionTitle()"
											></span>
											<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
										</span>
									</template>
									<template x-if="showSidebarLessonParent() && breadcrumbParentLessonTitle()">
										<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
											<a
												class="mint-breadcrumb__link mint-truncate"
												x-show="breadcrumbLessonUrl()"
												x-cloak
												:href="breadcrumbLessonUrl()"
												@click="goToParentLesson($event)"
												x-text="breadcrumbParentLessonTitle()"
											></a>
											<span
												class="mint-truncate"
												x-show="!breadcrumbLessonUrl()"
												x-cloak
												x-text="breadcrumbParentLessonTitle()"
											></span>
											<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
										</span>
									</template>
									<span class="mint-breadcrumb__current" x-text="lessonQuiz?.title || breadcrumbQuizLabel()"></span>
								</nav>

								<textarea
									rows="1"
									class="mint-lesson-title-input mint-mt-3.5"
									x-model="lessonQuiz.title"
									@input="syncCourseQuizTitle()"
									:placeholder="t('newQuiz')"
								></textarea>
								<div class="mint-mt-2 mint-text-[15px] mint-text-ink-2"><?php esc_html_e( 'Click the title to rename it.', 'mint-lms' ); ?></div>

								<div class="mint-quiz-type-chip mint-mt-8">
									<svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="M8 10.2 9.3 11.5 12.4 8.3"/></svg>
									<?php esc_html_e( 'Quiz', 'mint-lms' ); ?>
								</div>

								<a
									class="mint-wp-content-link"
									x-show="standaloneQuizEditId()"
									x-cloak
									:href="nativePostEditUrl(standaloneQuizEditId())"
									@click.prevent="goToStandaloneQuizHome($event)"
								>
									<span class="mint-wp-content-link__icon" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
											<path d="M5.2 3.8h6.2L14.8 7.2v9a1 1 0 0 1-1 1H5.2a1 1 0 0 1-1-1V4.8a1 1 0 0 1 1-1Z"/>
											<path d="M11.3 3.8V7.2h3.4"/>
											<path d="M7 11.2h4.8M7 13.8h3.2"/>
											<path d="M12.6 15.2 16.1 11.7a1.1 1.1 0 0 1 1.6 1.6l-3.5 3.5H12.6v-1.6Z"/>
										</svg>
									</span>
									<span class="mint-wp-content-link__copy">
										<span class="mint-wp-content-link__title"><?php esc_html_e( 'Edit content in WordPress', 'mint-lms' ); ?></span>
										<span class="mint-wp-content-link__hint"><?php esc_html_e( 'Add quiz description, images, and media.', 'mint-lms' ); ?></span>
									</span>
									<span class="mint-wp-content-link__arrow" aria-hidden="true">
										<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10h11M11 5.5 15.5 10 11 14.5"/></svg>
									</span>
								</a>

								<div class="mint-lesson-quizzes mint-mt-5">
									<div class="mint-lesson-quizzes__label"><?php esc_html_e( 'Questions in this quiz', 'mint-lms' ); ?></div>

									<div
										class="mint-lesson-quizzes__draft"
										x-show="quizQuestionDraftOpen"
										x-cloak
									>
										<input
											id="mint-quiz-question-draft-title"
											type="text"
											class="mint-lesson-quizzes__draft-input"
											x-model="quizQuestionDraftTitle"
											@keydown.enter.prevent="saveQuizQuestionDraft()"
											@keydown.escape.prevent="cancelQuizQuestionDraft()"
											:placeholder="t('questionTitle')"
											:disabled="quizSaving"
										/>
										<button
											type="button"
											class="mint-lesson-quizzes__draft-save"
											@click="saveQuizQuestionDraft()"
											:disabled="quizSaving"
										>
											<span x-text="quizSaving ? t('saving') : t('save')"></span>
										</button>
										<button
											type="button"
											class="mint-lesson-quizzes__draft-cancel"
											@click="cancelQuizQuestionDraft()"
											:disabled="quizSaving"
										><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
									</div>

									<div
										class="mint-lesson-quizzes__empty"
										x-show="!quizQuestionDraftOpen && (!lessonQuiz.questions || lessonQuiz.questions.length === 0)"
										x-cloak
									><?php esc_html_e( 'No questions yet. Add a question to this quiz.', 'mint-lms' ); ?></div>

									<div class="mint-lesson-quizzes__list" x-show="lessonQuiz.questions && lessonQuiz.questions.length > 0" x-cloak>
										<template x-for="question in lessonQuiz.questions" :key="'quiz-question-' + (question.id || question._key)">
											<div class="mint-lesson-quizzes__row">
												<span class="mint-lesson-quizzes__grip" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>" aria-hidden="true">
													<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
												</span>
												<span class="mint-lesson-quizzes__icon mint-lesson-quizzes__icon--question" aria-hidden="true">?</span>
												<div class="mint-lesson-quizzes__meta">
													<div class="mint-lesson-quizzes__title mint-truncate" x-text="quizQuestionListTitle(question)"></div>
												</div>
												<span
													class="mint-lesson-quizzes__atype"
													:class="quizQuestionAnswerTypePending(question) ? 'is-pending' : 'is-set'"
													:title="quizQuestionAnswerTypeLabel(question)"
												>
													<span class="mint-lesson-quizzes__atype-text" x-text="quizQuestionAnswerTypeLabel(question)"></span>
												</span>
												<div class="mint-lesson-quizzes__actions">
													<button
														type="button"
														class="mint-lesson-quizzes__edit"
														@click="editQuizQuestion(question)"
														:disabled="!question.id"
													><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
													<button
														type="button"
														class="mint-lesson-quizzes__remove"
														@click="removeQuizQuestionFromList(question)"
													><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
												</div>
											</div>
										</template>
									</div>
								</div>

								<div class="mint-existing-add-row">
									<button
										type="button"
										class="mint-quiz-add-question"
										@click="addNewQuestionToQuiz()"
										:disabled="quizSaving || !lessonQuiz?.id || quizQuestionDraftOpen || existingPicker.busy"
									>
										<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10" /></svg>
										<?php esc_html_e( 'Add Question', 'mint-lms' ); ?>
									</button>
									<button
										type="button"
										class="mint-existing-add-btn"
										@click="openExistingQuestionPicker()"
										:disabled="quizSaving || !lessonQuiz?.id || quizQuestionDraftOpen || existingPicker.busy"
									>
										<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10" /></svg>
										<?php esc_html_e( 'Add existing question', 'mint-lms' ); ?>
									</button>
								</div>
								</div><!-- /quiz builder -->

								</div><!-- /.mint-quiz-editor-layout__main -->

								<div class="mint-editor-rail" x-show="!quizSettingsView" x-cloak>
								<?php require MINTLMS_PATH . 'views/admin/courses/_builder-editor-rail-actions.php'; ?>
								<aside
									class="mint-quiz-attach"
									x-show="showQuizLessonAttachPanel()"
									x-cloak
								>
									<div class="mint-quiz-attach__head">
										<span class="mint-quiz-attach__icon" aria-hidden="true">
											<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
												<path d="M4 5.5h12M4 10h8M4 14.5h5M15 12v5M12.5 14.5h5"/>
											</svg>
										</span>
										<div class="mint-quiz-attach__head-text">
											<h2 class="mint-quiz-attach__title"><?php esc_html_e( 'Attach to Lesson', 'mint-lms' ); ?></h2>
											<p class="mint-quiz-attach__copy"><?php esc_html_e( 'Pick one lesson to attach it to.', 'mint-lms' ); ?></p>
										</div>
									</div>

									<div
										class="mint-quiz-attach__selected"
										x-show="quizAttachSelectedLabel()"
										x-cloak
									>
										<span class="mint-quiz-attach__check" aria-hidden="true">
											<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 10.5 8.5 14 15 6.5"/></svg>
										</span>
										<span class="mint-quiz-attach__selected-title mint-truncate" x-text="quizAttachSelectedLabel()"></span>
										<button
											type="button"
											class="mint-btn mint-btn--xs mint-btn--danger-outline mint-quiz-attach__remove"
											:disabled="attaching"
											@click="clearQuizAttachSelection()"
										><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
									</div>

									<div
										class="mint-settings-select mint-quiz-attach__select"
										:class="quizAttachMenuOpen ? 'is-open' : ''"
										@click.outside="quizAttachMenuOpen = false; attachLessonSearch = ''"
									>
										<button type="button" class="mint-settings-select__trigger mint-settings-select__trigger--tall" @click="openQuizLessonAttachMenu()">
											<span
												class="mint-settings-select__trigger-stack"
												:class="!attach.lessonId ? 'is-placeholder' : ''"
											>
												<span
													class="mint-settings-select__trigger-title"
													x-text="attachLessonLabel() || t('selectALesson')"
												></span>
												<span
													class="mint-settings-select__trigger-meta"
													x-show="attachLessonGroupLabel()"
													x-cloak
													x-text="attachLessonGroupLabel()"
												></span>
											</span>
											<svg class="mint-settings-select__chevron" width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
										</button>
										<div class="mint-settings-select__menu" x-show="quizAttachMenuOpen" x-cloak @click.stop>
											<div class="mint-settings-select__search">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.2 13.2 3 3"/></svg>
												<input
													id="mint-quiz-attach-lesson-search"
													type="search"
													class="mint-settings-select__search-input"
													placeholder="<?php echo esc_attr__( 'Search…', 'mint-lms' ); ?>"
													autocomplete="off"
													x-model="attachLessonSearch"
													@keydown.escape.prevent="quizAttachMenuOpen = false; attachLessonSearch = ''"
												/>
											</div>
											<button
												type="button"
												class="mint-settings-select__option"
												:class="!attach.lessonId ? 'is-active' : ''"
												@click="pickAttachLesson(0); quizAttachMenuOpen = false; attachLessonSearch = ''"
											><?php esc_html_e( 'Select a lesson…', 'mint-lms' ); ?></button>
											<template x-for="l in filteredAttachLessons()" :key="'quiz-att-' + l.id">
												<button
													type="button"
													class="mint-settings-select__option mint-settings-select__option--stack"
													:class="Number(attach.lessonId) === Number(l.id) ? 'is-active' : ''"
													@click="pickAttachLesson(l.id); quizAttachMenuOpen = false; attachLessonSearch = ''"
												>
													<span class="mint-settings-select__option-title" x-text="l.lessonTitle || l.title"></span>
													<span
														class="mint-settings-select__option-meta"
														x-show="l.sectionTitle"
														x-cloak
														x-text="'<?php echo esc_js( __( 'Lesson group:', 'mint-lms' ) ); ?> ' + l.sectionTitle"
													></span>
												</button>
											</template>
											<div
												class="mint-settings-select__empty"
												x-show="filteredAttachLessons().length === 0"
												x-cloak
											><?php esc_html_e( 'No lessons found', 'mint-lms' ); ?></div>
										</div>
									</div>

									<button
										type="button"
										class="mint-quiz-attach__submit"
										@click="attachStandaloneQuizToLesson()"
										:disabled="!attach.lessonId || attaching"
									>
										<span x-text="attaching ? t('adding') : t('addToLesson')"></span>
									</button>
								</aside>
								</div><!-- /.mint-editor-rail -->
							</div>
						</template>
					</div>
				</div>
			</div>

			<div
				x-show="selected && selected.type === 'question'"
				x-cloak
				class="mint-flex mint-h-full mint-flex-col"
			>
				<div class="mint-min-h-0 mint-flex-1 mint-overflow-y-auto">
					<div class="mint-builder-editor__canvas">
						<div x-show="quizLoading" class="mint-text-[15px] mint-text-ink-3"><?php esc_html_e( 'Loading question…', 'mint-lms' ); ?></div>

						<template x-if="!quizLoading && activeQuestion">
							<div class="mint-quiz-editor-layout">
								<div class="mint-quiz-editor-layout__main">
								<nav
									class="mint-flex mint-items-center mint-gap-2.5 mint-text-[15px] mint-text-ink-2"
									aria-label="<?php echo esc_attr__( 'Question location', 'mint-lms' ); ?>"
									x-show="(!isLessonsLibraryFlow() && !isQuizzesLibraryFlow() && !isQuestionsLibraryFlow() && breadcrumbCourseTitle()) || (!isQuizzesLibraryFlow() && !isQuestionsLibraryFlow() && breadcrumbSectionTitle()) || (showSidebarLessonParent() && breadcrumbParentLessonTitle() && !isQuestionsLibraryFlow()) || (showSidebarQuizParent() && breadcrumbQuizLabel())"
									x-cloak
								>
									<template x-if="!isLessonsLibraryFlow() && !isQuizzesLibraryFlow() && !isQuestionsLibraryFlow() && breadcrumbCourseTitle()">
										<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
											<a
												class="mint-breadcrumb__link mint-truncate"
												:href="parentCourseEditorUrl()"
												@click="goToParentCourse($event)"
												x-text="breadcrumbCourseTitle()"
											></a>
											<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
										</span>
									</template>
									<template x-if="!isQuizzesLibraryFlow() && !isQuestionsLibraryFlow() && breadcrumbSectionTitle()">
										<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
											<a
												class="mint-breadcrumb__link mint-truncate"
												x-show="breadcrumbSectionUrl()"
												x-cloak
												:href="breadcrumbSectionUrl()"
												@click="followBreadcrumb($event, breadcrumbSectionUrl())"
												x-text="breadcrumbSectionTitle()"
											></a>
											<span
												class="mint-truncate"
												x-show="!breadcrumbSectionUrl()"
												x-cloak
												x-text="breadcrumbSectionTitle()"
											></span>
											<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
										</span>
									</template>
									<template x-if="showSidebarLessonParent() && breadcrumbParentLessonTitle()">
										<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
											<a
												class="mint-breadcrumb__link mint-truncate"
												x-show="breadcrumbLessonUrl()"
												x-cloak
												:href="breadcrumbLessonUrl()"
												@click="goToParentLesson($event)"
												x-text="breadcrumbParentLessonTitle()"
											></a>
											<span
												class="mint-truncate"
												x-show="!breadcrumbLessonUrl()"
												x-cloak
												x-text="breadcrumbParentLessonTitle()"
											></span>
											<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
										</span>
									</template>
									<template x-if="showSidebarQuizParent() && breadcrumbQuizLabel()">
										<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
											<a
												class="mint-breadcrumb__link mint-truncate"
												x-show="breadcrumbQuizUrl()"
												x-cloak
												:href="breadcrumbQuizUrl()"
												@click="goToParentQuiz($event)"
												x-text="breadcrumbQuizLabel()"
											></a>
											<span
												class="mint-truncate"
												x-show="!breadcrumbQuizUrl()"
												x-cloak
												x-text="breadcrumbQuizLabel()"
											></span>
											<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
										</span>
									</template>
									<span
										class="mint-breadcrumb__current"
										x-text="activeQuestion?.title || t('newQuestion')"
									></span>
								</nav>

								<textarea
									rows="1"
									class="mint-lesson-title-input mint-mt-3.5"
									x-model="activeQuestion.title"
									@input="syncActiveQuestionTitle()"
									:placeholder="t('newQuestion')"
								></textarea>
								<div class="mint-mt-2 mint-text-[15px] mint-text-ink-2"><?php esc_html_e( 'Click the title to rename it.', 'mint-lms' ); ?></div>

								<div class="mint-quiz-type-chip mint-mt-8">
									<svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="M7.5 10.2 8.8 11.5 12.5 8"/></svg>
									<?php esc_html_e( 'Question', 'mint-lms' ); ?>
								</div>

								<a
									class="mint-wp-content-link"
									x-show="standaloneQuestionEditId()"
									x-cloak
									:href="nativePostEditUrl(standaloneQuestionEditId())"
									@click.prevent="goToStandaloneQuestionHome($event)"
								>
									<span class="mint-wp-content-link__icon" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
											<path d="M5.2 3.8h6.2L14.8 7.2v9a1 1 0 0 1-1 1H5.2a1 1 0 0 1-1-1V4.8a1 1 0 0 1 1-1Z"/>
											<path d="M11.3 3.8V7.2h3.4"/>
											<path d="M7 11.2h4.8M7 13.8h3.2"/>
											<path d="M12.6 15.2 16.1 11.7a1.1 1.1 0 0 1 1.6 1.6l-3.5 3.5H12.6v-1.6Z"/>
										</svg>
									</span>
									<span class="mint-wp-content-link__copy">
										<span class="mint-wp-content-link__title"><?php esc_html_e( 'Edit content in WordPress', 'mint-lms' ); ?></span>
										<span class="mint-wp-content-link__hint"><?php esc_html_e( 'Add question text, images, and media.', 'mint-lms' ); ?></span>
									</span>
									<span class="mint-wp-content-link__arrow" aria-hidden="true">
										<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10h11M11 5.5 15.5 10 11 14.5"/></svg>
									</span>
								</a>

								<div class="mint-mt-[22px] mint-text-[13px] mint-font-bold mint-uppercase mint-tracking-[0.08em] mint-text-ink-2"><?php esc_html_e( 'Answer Type', 'mint-lms' ); ?></div>
								<div class="mint-mt-3 mint-flex mint-flex-wrap mint-gap-2.5">
									<button type="button" class="mint-question-type-btn" :class="questionAnswerReady && activeQuestion.type === 'mcq_multi' ? 'is-active' : ''" @click="setQuestionAnswerType('mcq_multi')"><?php esc_html_e( '+ Add MCQ (Multiple Choice)', 'mint-lms' ); ?></button>
									<button type="button" class="mint-question-type-btn" :class="questionAnswerReady && activeQuestion.type === 'mcq' ? 'is-active' : ''" @click="setQuestionAnswerType('mcq_single')"><?php esc_html_e( '+ Add MCQ (Single Choice)', 'mint-lms' ); ?></button>
									<button type="button" class="mint-question-type-btn" :class="questionAnswerReady && activeQuestion.type === 'true_false' ? 'is-active' : ''" @click="setQuestionAnswerType('true_false')"><?php esc_html_e( '+ Add True/False', 'mint-lms' ); ?></button>
									<button type="button" class="mint-question-type-btn" :class="questionAnswerReady && activeQuestion.type === 'essay' ? 'is-active' : ''" @click="setQuestionAnswerType('essay')"><?php esc_html_e( '+ Add Essay Answer', 'mint-lms' ); ?></button>
								</div>

								<div class="mint-quiz-question mint-mt-[22px]" x-show="questionAnswerReady" x-cloak>
									<div class="mint-qeditor__head">
										<div class="mint-qeditor__label" x-text="t('question') + ' · ' + questionTypeLabel(activeQuestion)"></div>
										<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline mint-qeditor__remove" @click="deleteActiveQuestion()"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
									</div>

									<div class="mint-qeditor__media-row">
										<button type="button" class="mint-lesson-add-media" @click="addMediaToQuestionPrompt()">
											<svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="3.5" width="15" height="13" rx="3"/><circle cx="7" cy="8" r="1.4"/><path d="m4 14 4-3.5 3 2 4.5-4"/></svg>
											<?php esc_html_e( 'Add media', 'mint-lms' ); ?>
										</button>
										<div class="mint-lesson-view-toggle">
											<button type="button" class="mint-lesson-view-toggle__item" :class="questionEditorView === 'visual' ? 'is-active' : ''" @click="setQuestionEditorView('visual')"><?php esc_html_e( 'Visual', 'mint-lms' ); ?></button>
											<button type="button" class="mint-lesson-view-toggle__item" :class="questionEditorView === 'code' ? 'is-active' : ''" @click="setQuestionEditorView('code')"><?php esc_html_e( 'Code', 'mint-lms' ); ?></button>
										</div>
									</div>

									<div class="mint-qeditor__frame mint-editor-frame" :class="{
										'is-code': questionEditorView === 'code',
										'is-visual': questionEditorView !== 'code'
									}">
										<div class="mint-qeditor__toolbar" x-show="questionEditorView === 'visual'" x-cloak @click.outside="questionFormatMenuOpen = false" @mousedown.prevent>
											<div class="mint-lesson-format">
												<button type="button" class="mint-lesson-format__trigger" @click="questionFormatMenuOpen = !questionFormatMenuOpen" :aria-expanded="questionFormatMenuOpen ? 'true' : 'false'">
													<span x-text="questionFormatLabel"></span>
													<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
												</button>
												<div class="mint-lesson-format__menu" x-show="questionFormatMenuOpen" x-cloak>
													<template x-for="option in formatOptions" :key="'qfmt-' + option.value">
														<button type="button" class="mint-lesson-format__option" :class="questionFormatLabel === option.label ? 'is-active' : ''" :style="`font-size: ${option.size}; font-weight: ${option.weight}`" @click="applyQuestionFormat(option)" x-text="option.label"></button>
													</template>
												</div>
											</div>
											<div class="mint-lesson-editor-toolbar__divider" aria-hidden="true"></div>
											<button type="button" class="mint-lesson-editor-tool" style="font-weight: 700" :class="questionEditorMarks.bold ? 'is-active' : ''" :aria-pressed="questionEditorMarks.bold ? 'true' : 'false'" @click="runQuestionEditorCommand('bold')" title="<?php echo esc_attr__( 'Bold', 'mint-lms' ); ?>">B</button>
											<button type="button" class="mint-lesson-editor-tool" style="font-weight: 500; font-style: italic" :class="questionEditorMarks.italic ? 'is-active' : ''" :aria-pressed="questionEditorMarks.italic ? 'true' : 'false'" @click="runQuestionEditorCommand('italic')" title="<?php echo esc_attr__( 'Italic', 'mint-lms' ); ?>">I</button>
											<button type="button" class="mint-lesson-editor-tool" style="font-weight: 600" :class="questionEditorMarks.h2 ? 'is-active' : ''" :aria-pressed="questionEditorMarks.h2 ? 'true' : 'false'" @click="applyQuestionFormat({ label: 'Heading 2', value: 'h2' })" title="<?php echo esc_attr__( 'Heading 2', 'mint-lms' ); ?>">H2</button>
											<button type="button" class="mint-lesson-editor-tool" style="font-weight: 600" data-tool="ul" :class="questionEditorMarks.ul ? 'is-active' : ''" :aria-pressed="questionEditorMarks.ul ? 'true' : 'false'" @click="runQuestionEditorCommand('InsertUnorderedList')" title="<?php echo esc_attr__( 'Bullet list', 'mint-lms' ); ?>">•</button>
											<button type="button" class="mint-lesson-editor-tool" style="font-weight: 500" data-tool="ol" :class="questionEditorMarks.ol ? 'is-active' : ''" :aria-pressed="questionEditorMarks.ol ? 'true' : 'false'" @click="runQuestionEditorCommand('InsertOrderedList')" title="<?php echo esc_attr__( 'Numbered list', 'mint-lms' ); ?>">1.</button>
											<button type="button" class="mint-lesson-editor-tool" :class="questionEditorMarks.link ? 'is-active' : ''" :aria-pressed="questionEditorMarks.link ? 'true' : 'false'" @click="insertQuestionLink()" :title="editorLinkTitle(questionEditorMarks)">🔗</button>
										</div>
										<div class="mint-qeditor__toolbar mint-qeditor__toolbar--code" x-show="questionEditorView === 'code'" x-cloak @mousedown.prevent>
											<template x-for="tag in codeTags" :key="'qcode-' + tag">
												<button type="button" class="mint-lesson-code-chip" @click="insertQuestionCodeTag(tag)" x-text="tag"></button>
											</template>
										</div>
										<div
											id="mint_question_prompt_visual"
											class="mint-lesson-content-area mint-lesson-content-area--visual mint-qeditor__visual"
											contenteditable="true"
											role="textbox"
											aria-multiline="true"
											x-show="questionEditorView === 'visual'"
											x-cloak
											@input="onQuestionVisualInput()"
											@blur="onQuestionVisualInput()"
											@keyup="refreshQuestionEditorMarks()"
											@mouseup="refreshQuestionEditorMarks()"
											data-:placeholder="t('writeYourQuestion')"
										></div>
										<textarea
											id="mint_question_prompt"
											name="mint_question_prompt"
											class="mint-lesson-content-area mint-lesson-content-area--code mint-qeditor__code"
											rows="8"
											x-show="questionEditorView === 'code'"
											x-cloak
											@input="onQuestionCodeInput($event)"
											:placeholder="t('writeYourQuestion')"
										></textarea>
									</div>

									<div class="mint-qeditor__attach-row">
										<button type="button" class="mint-qeditor__choose-file" @click="chooseQuestionAttachment()"><?php esc_html_e( 'Choose file', 'mint-lms' ); ?></button>
										<div class="mint-qeditor__attach-label" x-text="activeQuestion.settings.attachmentName || t('noAttachment')"></div>
									</div>

									<template x-if="activeQuestion.type === 'mcq' || activeQuestion.type === 'mcq_multi' || activeQuestion.type === 'true_false'">
										<div class="mint-qeditor__answers" x-effect="initAnswerOptionSortable()">
											<div class="mint-qeditor__answers-copy">
												<div class="mint-qeditor__answers-title"><?php esc_html_e( 'Answer options', 'mint-lms' ); ?></div>
												<p class="mint-qeditor__answers-hint" x-show="activeQuestion.type === 'mcq'"><?php esc_html_e( 'Write your two options, then pick the correct one. Add more options if you need them.', 'mint-lms' ); ?></p>
												<p class="mint-qeditor__answers-hint" x-show="activeQuestion.type === 'mcq_multi'"><?php esc_html_e( 'Write your options, then select every correct answer. Add more options if you need them.', 'mint-lms' ); ?></p>
												<p class="mint-qeditor__answers-hint" x-show="activeQuestion.type === 'true_false' && (activeQuestion.options || []).length === 1"><?php esc_html_e( 'Write the statement, then choose the correct answer: True or False.', 'mint-lms' ); ?></p>
												<p class="mint-qeditor__answers-hint" x-show="activeQuestion.type === 'true_false' && (activeQuestion.options || []).length !== 1"><?php esc_html_e( 'Write each statement, then mark that statement True or False.', 'mint-lms' ); ?></p>
											</div>
											<div id="mint-answer-options-sort" class="mint-qeditor__answers-list">
											<template x-for="(option, oIndex) in activeQuestion.options" :key="'opt-' + oIndex">
												<div class="mint-qeditor__option-card" :data-option-index="oIndex">
													<div class="mint-qeditor__option-grid">
														<div class="mint-qeditor__option-text">
															<span class="mint-qeditor__option-col-label" x-show="activeQuestion.type !== 'true_false' || (activeQuestion.options || []).length !== 1"><?php esc_html_e( 'Answer text', 'mint-lms' ); ?></span>
															<span class="mint-qeditor__option-col-label" x-show="activeQuestion.type === 'true_false' && (activeQuestion.options || []).length === 1"><?php esc_html_e( 'Statement', 'mint-lms' ); ?></span>
															<div class="mint-qeditor__option-text-row">
																<span class="mint-qeditor__answer-num" x-text="oIndex + 1"></span>
																<input
																	type="text"
																	class="mint-qeditor__answer-field"
															x-model="activeQuestion.options[oIndex]"
															@input="syncOptionImageOnly(oIndex)"
															:placeholder="'Type answer ' + (oIndex + 1) + '…'"
																/>
															</div>
															<p class="mint-qeditor__image-only" x-show="isImageOnlyOption(activeQuestion, oIndex)" x-cloak><?php esc_html_e( 'Image only', 'mint-lms' ); ?></p>
															<div class="mint-qeditor__option-image" x-show="(activeQuestion.optionMediaUrls || [])[oIndex]" x-cloak>
																<img :src="(activeQuestion.optionMediaUrls || [])[oIndex]" :alt="activeQuestion.options[oIndex] || ''" />
																<button type="button" class="mint-qeditor__btn-outline" @click="removeQuestionOptionImage(oIndex)"><?php esc_html_e( 'Remove image', 'mint-lms' ); ?></button>
															</div>
														</div>
														<div class="mint-qeditor__option-opts">
															<span class="mint-qeditor__option-col-label" x-show="activeQuestion.type !== 'true_false' || (activeQuestion.options || []).length !== 1"><?php esc_html_e( 'Options', 'mint-lms' ); ?></span>
															<span class="mint-qeditor__option-col-label" x-show="activeQuestion.type === 'true_false' && (activeQuestion.options || []).length === 1"><?php esc_html_e( 'Correct answer: True / False', 'mint-lms' ); ?></span>
															<div class="mint-qeditor__tf-flags" x-show="activeQuestion.type === 'true_false'">
																<button
																	type="button"
																	class="mint-qeditor__tf-flag"
																	:class="tfOptionFlag(oIndex) === 'true' ? 'is-on' : ''"
																	@click="setTfOptionFlag(oIndex, 'true')"
																><?php esc_html_e( 'True', 'mint-lms' ); ?></button>
																<button
																	type="button"
																	class="mint-qeditor__tf-flag"
																	:class="tfOptionFlag(oIndex) === 'false' ? 'is-on' : ''"
																	@click="setTfOptionFlag(oIndex, 'false')"
																><?php esc_html_e( 'False', 'mint-lms' ); ?></button>
															</div>
															<button
																type="button"
																class="mint-qeditor__answer-correct"
																x-show="activeQuestion.type !== 'true_false'"
																:class="isMcqOptionCorrect(activeQuestion, activeQuestion.options[oIndex], oIndex) ? 'is-on' : ''"
																@click="toggleMcqCorrect(activeQuestion, activeQuestion.options[oIndex], oIndex)"
															>
																<span
																	class="mint-qeditor__correct-mark is-multi"
																	:class="isMcqOptionCorrect(activeQuestion, activeQuestion.options[oIndex], oIndex) ? 'is-selected' : ''"
																>
																	<svg x-show="isMcqOptionCorrect(activeQuestion, activeQuestion.options[oIndex], oIndex)" width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="#FFFFFF" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 10.5 8.5 14 15 6.5"/></svg>
																</span>
																<?php esc_html_e( 'Correct answer', 'mint-lms' ); ?>
															</button>
															<?php if ( SettingsSurface::enabled( 'question.allow_html' ) ) : ?>
															<button
																type="button"
																class="mint-qeditor__answer-html"
																:class="activeQuestion.settings.allowHtml && activeQuestion.settings.allowHtml[oIndex] ? 'is-on' : ''"
																@click="toggleOptionAllowHtml(oIndex, !(activeQuestion.settings.allowHtml && activeQuestion.settings.allowHtml[oIndex]))"
															>
																<span class="mint-qeditor__html-box" :class="activeQuestion.settings.allowHtml && activeQuestion.settings.allowHtml[oIndex] ? 'is-checked' : ''"></span>
																<?php esc_html_e( 'Allow HTML', 'mint-lms' ); ?>
															</button>
															<?php endif; ?>
														</div>
													</div>
													<div class="mint-qeditor__option-actions">
														<button
															type="button"
															class="mint-qeditor__option-grip mint-handle-answer"
															title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>"
															aria-label="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>"
														>
															<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
															<span><?php esc_html_e( 'Drag to reorder', 'mint-lms' ); ?></span>
														</button>
														<button type="button" class="mint-qeditor__btn-outline" @click="addMediaToQuestionOption(oIndex)"><?php esc_html_e( 'Add media', 'mint-lms' ); ?></button>
														<button
															type="button"
															class="mint-qeditor__btn-danger"
															@click="removeMcqOption(activeQuestion, oIndex)"
															:disabled="activeQuestion.options.length <= (activeQuestion.type === 'true_false' ? 1 : 2)"
														><?php esc_html_e( 'Delete', 'mint-lms' ); ?></button>
													</div>
												</div>
											</template>
											</div>
											<p class="mint-qeditor__answers-foot" x-show="activeQuestion.type === 'mcq_multi'"><?php esc_html_e( 'Select every option that should be marked correct.', 'mint-lms' ); ?></p>
											<p class="mint-qeditor__answers-foot" x-show="activeQuestion.type === 'true_false' && (activeQuestion.options || []).length === 1"><?php esc_html_e( 'Choose True or False as the correct answer.', 'mint-lms' ); ?></p>
											<p class="mint-qeditor__answers-foot" x-show="activeQuestion.type === 'true_false' && (activeQuestion.options || []).length !== 1"><?php esc_html_e( 'Mark each statement True or False.', 'mint-lms' ); ?></p>
											<p class="mint-qeditor__answers-foot" x-show="activeQuestion.type === 'mcq'"><?php esc_html_e( 'Select which option is the correct answer.', 'mint-lms' ); ?></p>
											<button
												type="button"
												class="mint-qeditor__add-answer mint-qeditor__add-answer--solid"
												x-show="activeQuestion.options.length < 6"
												@click="addMcqOption(activeQuestion)"
											>
												<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
												<?php esc_html_e( 'Add new Answer', 'mint-lms' ); ?>
											</button>
										</div>
									</template>

									<template x-if="activeQuestion.type === 'essay'">
										<div class="mint-qeditor__essay">
											<div class="mint-qeditor__essay-head">
												<div class="mint-qeditor__essay-title"><?php esc_html_e( 'Answers (required)', 'mint-lms' ); ?></div>
												<div class="mint-qeditor__essay-chevrons" aria-hidden="true">
													<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 10 7.5 15 12.5"/></svg>
													<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7.5 10 12.5 15 7.5"/></svg>
												</div>
											</div>

											<div class="mint-qeditor__essay-hint"><?php esc_html_e( 'How should the user submit their answer?', 'mint-lms' ); ?></div>
											<div class="mint-qeditor__dropdown" @click.outside="essaySubmitOpen = false">
												<button type="button" class="mint-qeditor__dropdown-trigger" @click="essaySubmitOpen = !essaySubmitOpen">
													<span x-text="activeQuestion.settings.submitMethod || 'Text Box'"></span>
													<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
												</button>
												<div class="mint-qeditor__dropdown-menu" x-show="essaySubmitOpen" x-cloak>
													<button type="button" class="mint-qeditor__dropdown-item" :class="activeQuestion.settings.submitMethod !== 'Upload' ? 'is-active' : ''" @click="setEssaySubmitMethod('Text Box')"><?php esc_html_e( 'Text Box', 'mint-lms' ); ?></button>
													<button type="button" class="mint-qeditor__dropdown-item" :class="activeQuestion.settings.submitMethod === 'Upload' ? 'is-active' : ''" @click="setEssaySubmitMethod('Upload')"><?php esc_html_e( 'Upload', 'mint-lms' ); ?></button>
												</div>
											</div>

											<p class="mint-qeditor__essay-note"><?php esc_html_e( "If you set the question to be graded and the student doesn't have enough points to proceed, they will be blocked from continuing the course until the question has been graded.", 'mint-lms' ); ?></p>
											<p class="mint-qeditor__essay-note mint-qeditor__essay-note--tight"><?php esc_html_e( 'The student can progress if they have enough points to move on.', 'mint-lms' ); ?></p>
											<div class="mint-qeditor__essay-hint"><?php esc_html_e( 'How should the answer to this question be marked and graded upon quiz submission?', 'mint-lms' ); ?></div>

											<div class="mint-qeditor__dropdown mint-qeditor__dropdown--wide" @click.outside="essayGradingOpen = false">
												<button type="button" class="mint-qeditor__dropdown-trigger" @click="essayGradingOpen = !essayGradingOpen">
													<span x-text="activeQuestion.settings.gradingMode || 'Not Graded, No Points Awarded'"></span>
													<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
												</button>
												<div class="mint-qeditor__dropdown-menu" x-show="essayGradingOpen" x-cloak>
													<template x-for="mode in essayGradingModes" :key="mode">
														<button type="button" class="mint-qeditor__dropdown-item" :class="activeQuestion.settings.gradingMode === mode ? 'is-active' : ''" @click="setEssayGradingMode(mode)" x-text="mode"></button>
													</template>
												</div>
											</div>

											<div class="mint-qeditor__points">
												<div class="mint-qeditor__essay-head">
													<div class="mint-qeditor__essay-title"><?php esc_html_e( 'Points (required)', 'mint-lms' ); ?></div>
													<div class="mint-qeditor__essay-chevrons" aria-hidden="true">
														<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 10 7.5 15 12.5"/></svg>
														<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7.5 10 12.5 15 7.5"/></svg>
													</div>
												</div>
												<div class="mint-qeditor__essay-hint mint-qeditor__essay-hint--sm"><?php esc_html_e( 'Points for this question (Standard is 1 point)', 'mint-lms' ); ?></div>
												<div class="mint-qeditor__points-control">
													<span x-text="activeQuestion.settings.points"></span>
													<div class="mint-qeditor__points-spinners">
														<button type="button" class="mint-qeditor__points-btn" @click="bumpEssayPoints(1)" aria-label="<?php echo esc_attr__( 'Increase points', 'mint-lms' ); ?>">
															<svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12 10 7 15 12"/></svg>
														</button>
														<button type="button" class="mint-qeditor__points-btn" @click="bumpEssayPoints(-1)" aria-label="<?php echo esc_attr__( 'Decrease points', 'mint-lms' ); ?>">
															<svg width="10" height="10" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8 10 13 15 8"/></svg>
														</button>
													</div>
												</div>
											</div>
										</div>
									</template>

								</div>
								</div><!-- /.mint-quiz-editor-layout__main -->

								<div class="mint-editor-rail">
								<?php require MINTLMS_PATH . 'views/admin/courses/_builder-editor-rail-actions.php'; ?>
								<aside
									class="mint-quiz-attach"
									x-show="showQuestionQuizAttachPanel()"
									x-cloak
								>
									<div class="mint-quiz-attach__head">
										<span class="mint-quiz-attach__icon mint-quiz-attach__icon--quiz" aria-hidden="true">
											<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
												<circle cx="10" cy="10" r="7"/>
												<path d="M8 10.2 9.3 11.5 12.4 8.3"/>
											</svg>
										</span>
										<div class="mint-quiz-attach__head-text">
											<h2 class="mint-quiz-attach__title"><?php esc_html_e( 'Attach to Quiz', 'mint-lms' ); ?></h2>
											<p class="mint-quiz-attach__copy"><?php esc_html_e( 'Pick one quiz to attach it to.', 'mint-lms' ); ?></p>
										</div>
									</div>

									<div
										class="mint-quiz-attach__selected"
										x-show="questionAttachSelectedLabel()"
										x-cloak
									>
										<span class="mint-quiz-attach__check" aria-hidden="true">
											<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 10.5 8.5 14 15 6.5"/></svg>
										</span>
										<span class="mint-quiz-attach__selected-title mint-truncate" x-text="questionAttachSelectedLabel()"></span>
										<button
											type="button"
											class="mint-btn mint-btn--xs mint-btn--danger-outline mint-quiz-attach__remove"
											:disabled="attaching"
											@click="clearQuestionAttachSelection()"
										><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
									</div>

									<div
										class="mint-settings-select mint-quiz-attach__select"
										:class="questionAttachMenuOpen ? 'is-open' : ''"
										@click.outside="questionAttachMenuOpen = false; attachQuizSearch = ''"
									>
										<button type="button" class="mint-settings-select__trigger mint-settings-select__trigger--tall" @click="openQuestionQuizAttachMenu()">
											<span
												:class="!attach.quizId ? 'is-placeholder' : ''"
												x-text="attachQuizLabel() || t('selectAQuiz')"
											></span>
											<svg class="mint-settings-select__chevron" width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
										</button>
										<div class="mint-settings-select__menu" x-show="questionAttachMenuOpen" x-cloak @click.stop>
											<div class="mint-settings-select__search">
												<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.2 13.2 3 3"/></svg>
												<input
													id="mint-question-attach-quiz-search"
													type="search"
													class="mint-settings-select__search-input"
													placeholder="<?php echo esc_attr__( 'Search…', 'mint-lms' ); ?>"
													autocomplete="off"
													x-model="attachQuizSearch"
													@keydown.escape.prevent="questionAttachMenuOpen = false; attachQuizSearch = ''"
												/>
											</div>
											<button
												type="button"
												class="mint-settings-select__option"
												:class="!attach.quizId ? 'is-active' : ''"
												@click="pickAttachQuiz(0); questionAttachMenuOpen = false; attachQuizSearch = ''"
											><?php esc_html_e( 'Select a quiz…', 'mint-lms' ); ?></button>
											<template x-for="q in filteredAttachQuizzes()" :key="'q-att-' + q.id">
												<button
													type="button"
													class="mint-settings-select__option"
													:class="Number(attach.quizId) === Number(q.id) ? 'is-active' : ''"
													@click="pickAttachQuiz(q.id); questionAttachMenuOpen = false; attachQuizSearch = ''"
													x-text="q.title"
												></button>
											</template>
											<div
												class="mint-settings-select__empty"
												x-show="filteredAttachQuizzes().length === 0"
												x-cloak
											><?php esc_html_e( 'No quizzes found', 'mint-lms' ); ?></div>
										</div>
									</div>

									<button
										type="button"
										class="mint-quiz-attach__submit"
										@click="attachStandaloneQuestionToQuiz()"
										:disabled="!attach.quizId || attaching"
									>
										<span x-text="attaching ? t('adding') : t('addToQuiz')"></span>
									</button>
								</aside>
								</div><!-- /.mint-editor-rail -->
							</div>
						</template>
					</div>
				</div>
			</div>

			<div
				x-show="selected && selected.type === 'lesson'"
				x-cloak
				class="mint-flex mint-h-full mint-flex-col"
			>
				<div class="mint-min-h-0 mint-flex-1 mint-overflow-y-auto">
					<div class="mint-builder-editor__canvas">
						<div x-show="!selectedLesson || !selectedLesson.settings" class="mint-text-[15px] mint-text-ink-3"><?php esc_html_e( 'Loading lesson…', 'mint-lms' ); ?></div>
						<template x-if="selectedLesson && selectedLesson.settings">
						<div class="mint-quiz-editor-layout">
							<div class="mint-quiz-editor-layout__main">
							<div>
						<nav
							class="mint-flex mint-items-center mint-gap-2.5 mint-text-[15px] mint-text-ink-2"
							aria-label="<?php echo esc_attr__( 'Lesson location', 'mint-lms' ); ?>"
							x-show="(!isLessonsLibraryFlow() && breadcrumbCourseTitle()) || breadcrumbSectionTitle()"
							x-cloak
						>
							<template x-if="!isLessonsLibraryFlow() && breadcrumbCourseTitle()">
								<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
									<a
										class="mint-breadcrumb__link mint-truncate"
										:href="parentCourseEditorUrl()"
										@click="goToParentCourse($event)"
										x-text="breadcrumbCourseTitle()"
									></a>
									<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
								</span>
							</template>
							<template x-if="breadcrumbSectionTitle()">
								<span class="mint-inline-flex mint-min-w-0 mint-items-center mint-gap-2.5">
									<a
										class="mint-breadcrumb__link mint-truncate"
										x-show="breadcrumbSectionUrl()"
										x-cloak
										:href="breadcrumbSectionUrl()"
										@click="followBreadcrumb($event, breadcrumbSectionUrl())"
										x-text="breadcrumbSectionTitle()"
									></a>
									<span
										class="mint-truncate"
										x-show="!breadcrumbSectionUrl()"
										x-cloak
										x-text="breadcrumbSectionTitle()"
									></span>
									<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
								</span>
							</template>
							<span class="mint-breadcrumb__current" x-text="selectedLesson?.title || breadcrumbLessonLabel()"></span>
						</nav>

						<textarea
							rows="1"
							class="mint-lesson-title-input mint-mt-3.5"
							x-model="selectedLesson.title"
							@input="debouncedSaveLesson(selectedLesson)"
							:placeholder="t('newLesson')"
						></textarea>
						<div class="mint-mt-2 mint-text-[15px] mint-text-ink-2"><?php esc_html_e( 'Click the title to rename it.', 'mint-lms' ); ?></div>

						<div class="mint-quiz-type-chip mint-mt-8">
							<svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="3.5" width="13" height="13" rx="2.5"/><path d="M6.5 8h7M6.5 11.5h4.5"/></svg>
							<?php esc_html_e( 'Lesson', 'mint-lms' ); ?>
						</div>

						<a
							class="mint-wp-content-link"
							x-show="standaloneLessonEditId()"
							x-cloak
							:href="nativePostEditUrl(standaloneLessonEditId())"
							@click.prevent="goToStandaloneLessonHome($event)"
						>
							<span class="mint-wp-content-link__icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
									<path d="M5.2 3.8h6.2L14.8 7.2v9a1 1 0 0 1-1 1H5.2a1 1 0 0 1-1-1V4.8a1 1 0 0 1 1-1Z"/>
									<path d="M11.3 3.8V7.2h3.4"/>
									<path d="M7 11.2h4.8M7 13.8h3.2"/>
									<path d="M12.6 15.2 16.1 11.7a1.1 1.1 0 0 1 1.6 1.6l-3.5 3.5H12.6v-1.6Z"/>
								</svg>
							</span>
							<span class="mint-wp-content-link__copy">
								<span class="mint-wp-content-link__title"><?php esc_html_e( 'Edit content in WordPress', 'mint-lms' ); ?></span>
								<span class="mint-wp-content-link__hint"><?php esc_html_e( 'Add lesson text, images, and media.', 'mint-lms' ); ?></span>
							</span>
							<span class="mint-wp-content-link__arrow" aria-hidden="true">
								<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10h11M11 5.5 15.5 10 11 14.5"/></svg>
							</span>
						</a>

						<div class="mint-lesson-quizzes mint-mt-5">
							<div class="mint-lesson-quizzes__label"><?php esc_html_e( 'Quizzes in this lesson', 'mint-lms' ); ?></div>

							<div
								class="mint-lesson-quizzes__draft"
								x-show="lessonQuizDraftOpen"
								x-cloak
							>
								<input
									id="mint-lesson-quiz-draft-title"
									type="text"
									class="mint-lesson-quizzes__draft-input"
									x-model="lessonQuizDraftTitle"
									@keydown.enter.prevent="saveLessonQuizDraft()"
									@keydown.escape.prevent="cancelLessonQuizDraft()"
									:placeholder="t('quizTitle')"
									:disabled="quizSaving"
								/>
								<button
									type="button"
									class="mint-lesson-quizzes__draft-save"
									@click="saveLessonQuizDraft()"
									:disabled="quizSaving"
								>
									<span x-text="quizSaving ? t('saving') : t('save')"></span>
								</button>
								<button
									type="button"
									class="mint-lesson-quizzes__draft-cancel"
									@click="cancelLessonQuizDraft()"
									:disabled="quizSaving"
								><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
							</div>

							<div
								class="mint-lesson-quizzes__empty"
								x-show="!lessonQuizDraftOpen && quizzesForSelectedLesson().length === 0"
								x-cloak
							><?php esc_html_e( 'No quizzes yet.', 'mint-lms' ); ?></div>

							<div class="mint-lesson-quizzes__list" x-show="quizzesForSelectedLesson().length > 0" x-cloak>
								<template x-for="lq in quizzesForSelectedLesson()" :key="'lesson-quiz-' + lq.id">
									<div class="mint-lesson-quizzes__row">
										<span class="mint-lesson-quizzes__grip" title="<?php echo esc_attr__( 'Drag to reorder', 'mint-lms' ); ?>" aria-hidden="true">
											<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></svg>
										</span>
										<span class="mint-lesson-quizzes__icon" aria-hidden="true">
											<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
										</span>
										<div class="mint-lesson-quizzes__meta">
											<div class="mint-lesson-quizzes__title mint-truncate" x-text="lq.title || t('newQuiz')"></div>
											<span class="mint-lesson-quizzes__badge" x-text="lessonQuizBadge()"></span>
										</div>
										<span class="mint-lesson-quizzes__qcount" :title="lessonQuizQuestionLabel(lq)">
											<span class="mint-lesson-quizzes__icon mint-lesson-quizzes__icon--question mint-lesson-quizzes__qcount-icon" aria-hidden="true">?</span>
											<span class="mint-lesson-quizzes__qcount-text" x-text="lessonQuizQuestionLabel(lq)"></span>
										</span>
										<div class="mint-lesson-quizzes__actions">
											<button
												type="button"
												class="mint-lesson-quizzes__edit"
												@click="editLessonQuiz(lq)"
											><?php esc_html_e( 'Edit', 'mint-lms' ); ?></button>
											<button
												type="button"
												class="mint-lesson-quizzes__remove"
												@click="removeQuizFromLessonList(lq)"
											><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
										</div>
									</div>
								</template>
							</div>
						</div>

						<div class="mint-existing-add-row">
							<button
								type="button"
								class="mint-lesson-add-quiz"
								@click="addNewQuizToLesson()"
								:disabled="!selectedLesson?.id || quizSaving || lessonQuizDraftOpen || existingPicker.busy"
							>
								<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
								<?php esc_html_e( 'Add Quiz', 'mint-lms' ); ?>
							</button>
							<button
								type="button"
								class="mint-existing-add-btn"
								@click="openExistingQuizPicker()"
								:disabled="!selectedLesson?.id || quizSaving || lessonQuizDraftOpen || existingPicker.busy"
							>
								<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M10 5v10M5 10h10"/></svg>
								<?php esc_html_e( 'Add existing quiz', 'mint-lms' ); ?>
							</button>
						</div>
							</div><!-- /lesson editor main -->
							</div><!-- /.mint-quiz-editor-layout__main -->

							<div class="mint-editor-rail" x-show="!lessonSettingsView" x-cloak>
							<?php require MINTLMS_PATH . 'views/admin/courses/_builder-editor-rail-actions.php'; ?>
							<aside
								class="mint-settings-featured mint-settings-featured--rail"
								x-show="showLessonCourseAttachPanel()"
								x-cloak
							>
								<div class="mint-settings-featured__head">
									<span class="mint-settings-featured__icon" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h8M4 14.5h5M15 12v5M12.5 14.5h5"/></svg>
									</span>
									<div>
										<div class="mint-settings-featured__title"><?php esc_html_e( 'Add to a course', 'mint-lms' ); ?></div>
										<div class="mint-settings-featured__copy"><?php esc_html_e( 'Attach this lesson (and its quiz, if any) to a course. Lesson group is optional.', 'mint-lms' ); ?></div>
									</div>
								</div>
								<div class="mint-settings-featured__body">
									<div
										class="mint-quiz-attach__selected mint-mb-3"
										x-show="lessonCourseIsLinked() && !attach.changing"
										x-cloak
									>
										<span class="mint-quiz-attach__check" aria-hidden="true">
											<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 10.5 8.5 14 15 6.5"/></svg>
										</span>
										<span class="mint-quiz-attach__selected-title mint-truncate" x-text="lessonCourseAttachLabel()"></span>
										<button
											type="button"
											class="mint-btn mint-btn--xs mint-btn--danger-outline mint-quiz-attach__remove"
											:disabled="attaching"
											@click="detachLessonFromCourse()"
										><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
									</div>
									<div class="mint-settings-featured__field" x-show="!lessonCourseIsLinked() || attach.changing" x-cloak>
										<label class="mint-settings-featured__label"><?php esc_html_e( 'Course', 'mint-lms' ); ?></label>
										<div
											class="mint-settings-select"
											:class="settingsDropdowns.lessonCourse ? 'is-open' : ''"
											@click.outside="settingsDropdowns.lessonCourse = false; attachCourseSearch = ''"
										>
											<button type="button" class="mint-settings-select__trigger mint-settings-select__trigger--tall" @click="openLessonCourseMenu()">
												<span
													:class="!attach.courseId ? 'is-placeholder' : ''"
													x-text="attachCourseLabel() || t('selectACourse')"
												></span>
												<svg class="mint-settings-select__chevron" width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
											</button>
											<div class="mint-settings-select__menu" x-show="settingsDropdowns.lessonCourse" x-cloak @click.stop>
												<div class="mint-settings-select__search">
													<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.2 13.2 3 3"/></svg>
													<input
														id="mint-lesson-course-search"
														type="search"
														class="mint-settings-select__search-input"
														placeholder="<?php echo esc_attr__( 'Search…', 'mint-lms' ); ?>"
														autocomplete="off"
														x-model="attachCourseSearch"
														@keydown.escape.prevent="settingsDropdowns.lessonCourse = false; attachCourseSearch = ''"
													/>
												</div>
												<button
													type="button"
													class="mint-settings-select__option"
													:class="!attach.courseId ? 'is-active' : ''"
													@click="pickAttachCourse(0); settingsDropdowns.lessonCourse = false; attachCourseSearch = ''"
												><?php esc_html_e( 'Select a course…', 'mint-lms' ); ?></button>
												<template x-for="c in filteredAttachCourses()" :key="'lesson-rail-c-' + c.id">
													<button
														type="button"
														class="mint-settings-select__option"
														:class="Number(attach.courseId) === Number(c.id) ? 'is-active' : ''"
														@click="pickAttachCourse(c.id); settingsDropdowns.lessonCourse = false; attachCourseSearch = ''"
														x-text="c.title"
													></button>
												</template>
												<div
													class="mint-settings-select__empty"
													x-show="filteredAttachCourses().length === 0"
													x-cloak
												><?php esc_html_e( 'No courses found', 'mint-lms' ); ?></div>
											</div>
										</div>
									</div>
									<div class="mint-settings-featured__field" x-show="!lessonCourseIsLinked() || attach.changing" x-cloak>
										<label class="mint-settings-featured__label"><?php esc_html_e( 'Lesson group (optional)', 'mint-lms' ); ?></label>
										<div
											class="mint-settings-select"
											:class="settingsDropdowns.lessonGroup ? 'is-open' : ''"
											@click.outside="settingsDropdowns.lessonGroup = false; attachSectionSearch = ''"
										>
											<button type="button" class="mint-settings-select__trigger mint-settings-select__trigger--tall" @click="openLessonGroupMenu()" :disabled="!attach.courseId">
												<span
													:class="!attach.sectionId ? 'is-placeholder' : ''"
													x-text="attachSectionLabel() || t('none')"
												></span>
												<svg class="mint-settings-select__chevron" width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
											</button>
											<div class="mint-settings-select__menu" x-show="settingsDropdowns.lessonGroup" x-cloak @click.stop>
												<div class="mint-settings-select__search">
													<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.2 13.2 3 3"/></svg>
													<input
														id="mint-lesson-group-search"
														type="search"
														class="mint-settings-select__search-input"
														placeholder="<?php echo esc_attr__( 'Search…', 'mint-lms' ); ?>"
														autocomplete="off"
														x-model="attachSectionSearch"
														@keydown.escape.prevent="settingsDropdowns.lessonGroup = false; attachSectionSearch = ''"
													/>
												</div>
												<button
													type="button"
													class="mint-settings-select__option"
													:class="!attach.sectionId ? 'is-active' : ''"
													@click="pickAttachSection(0); settingsDropdowns.lessonGroup = false; attachSectionSearch = ''"
												><?php esc_html_e( 'None', 'mint-lms' ); ?></button>
												<template x-for="s in filteredAttachSections()" :key="'lesson-rail-s-' + s.id">
													<button
														type="button"
														class="mint-settings-select__option"
														:class="Number(attach.sectionId) === Number(s.id) ? 'is-active' : ''"
														@click="pickAttachSection(s.id); settingsDropdowns.lessonGroup = false; attachSectionSearch = ''"
														x-text="s.title"
													></button>
												</template>
												<div
													class="mint-settings-select__empty"
													x-show="filteredAttachSections().length === 0"
													x-cloak
												><?php esc_html_e( 'No lesson groups found', 'mint-lms' ); ?></div>
											</div>
										</div>
									</div>
									<div class="mint-flex mint-flex-wrap mint-gap-2" x-show="lessonCourseIsLinked() && !attach.changing" x-cloak>
										<button
											type="button"
											class="mint-lesson-choose-file"
											:disabled="attaching"
											@click="startChangeCourse()"
										><?php esc_html_e( 'Change', 'mint-lms' ); ?></button>
									</div>
									<button
										type="button"
										class="mint-builder-btn-publish"
										x-show="attach.courseId && (!lessonCourseIsLinked() || attach.changing)"
										x-cloak
										@click="attachStandaloneToCourse()"
										:disabled="!attach.courseId || attaching"
									>
										<span x-text="attaching ? t('adding') : (attach.changing ? t('save') : t('addToCourse'))"></span>
									</button>
									<button
										type="button"
										class="mint-assoc-card__cancel"
										x-show="attach.changing"
										x-cloak
										:disabled="attaching"
										@click="cancelChangeAssociation()"
									><?php esc_html_e( 'Cancel', 'mint-lms' ); ?></button>
								</div>
							</aside>

							<aside
								class="mint-settings-featured mint-settings-featured--rail"
								x-show="!lessonSettingsView && showLessonSectionAttachPanel()"
								x-cloak
							>
								<div class="mint-settings-featured__head">
									<span class="mint-settings-featured__icon" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h8M4 14.5h5M15 12v5M12.5 14.5h5"/></svg>
									</span>
									<div>
										<div class="mint-settings-featured__title"><?php esc_html_e( 'Linked course', 'mint-lms' ); ?></div>
										<div class="mint-settings-featured__copy"><?php esc_html_e( 'This lesson is attached to a course. Change the lesson group or remove it from the course anytime.', 'mint-lms' ); ?></div>
									</div>
								</div>
								<div class="mint-settings-featured__body">
									<div
										class="mint-quiz-attach__selected mint-mb-3"
										x-show="breadcrumbCourseTitle() || Number(selectedLesson?.courseId || courseId || linkedCourseId) > 0"
										x-cloak
									>
										<span class="mint-quiz-attach__check" aria-hidden="true">
											<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 10.5 8.5 14 15 6.5"/></svg>
										</span>
										<span class="mint-quiz-attach__selected-title mint-truncate" x-text="breadcrumbCourseTitle() || t('course')"></span>
										<button
											type="button"
											class="mint-btn mint-btn--xs mint-btn--danger-outline mint-quiz-attach__remove"
											:disabled="attaching"
											@click="detachLessonFromCourse()"
										><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
									</div>
									<div class="mint-settings-featured__field">
										<label class="mint-settings-featured__label"><?php esc_html_e( 'Lesson group (optional)', 'mint-lms' ); ?></label>
										<div
											class="mint-settings-select"
											:class="lessonSectionAttachMenuOpen ? 'is-open' : ''"
											@click.outside="lessonSectionAttachMenuOpen = false; attachSectionSearch = ''"
										>
											<button type="button" class="mint-settings-select__trigger mint-settings-select__trigger--tall" @click="openLessonSectionAttachMenu()">
												<span
													:class="!lessonAttachSelectedLabel() && !attachSectionLabel() ? 'is-placeholder' : ''"
													x-text="lessonAttachSelectedLabel() || attachSectionLabel() || t('none')"
												></span>
												<svg class="mint-settings-select__chevron" width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#17222B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
											</button>
											<div class="mint-settings-select__menu" x-show="lessonSectionAttachMenuOpen" x-cloak @click.stop>
												<div class="mint-settings-select__search">
													<svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.2 13.2 3 3"/></svg>
													<input
														id="mint-lesson-attach-section-search"
														type="search"
														class="mint-settings-select__search-input"
														placeholder="<?php echo esc_attr__( 'Search…', 'mint-lms' ); ?>"
														autocomplete="off"
														x-model="attachSectionSearch"
														@keydown.escape.prevent="lessonSectionAttachMenuOpen = false; attachSectionSearch = ''"
													/>
												</div>
												<button
													type="button"
													class="mint-settings-select__option"
													:class="!attach.sectionId ? 'is-active' : ''"
													@click="pickAttachSection(0); lessonSectionAttachMenuOpen = false; attachSectionSearch = ''"
												><?php esc_html_e( 'None', 'mint-lms' ); ?></button>
												<template x-for="s in filteredAttachSections()" :key="'lesson-att-s-' + s.id">
													<button
														type="button"
														class="mint-settings-select__option"
														:class="Number(attach.sectionId) === Number(s.id) ? 'is-active' : ''"
														@click="pickAttachSection(s.id); lessonSectionAttachMenuOpen = false; attachSectionSearch = ''"
														x-text="s.title"
													></button>
												</template>
												<div
													class="mint-settings-select__empty"
													x-show="filteredAttachSections().length === 0"
													x-cloak
												><?php esc_html_e( 'No lesson groups found', 'mint-lms' ); ?></div>
											</div>
										</div>
									</div>
									<button
										type="button"
										class="mint-builder-btn-publish"
										x-show="Number(attach.sectionId) > 0 && Number(attach.sectionId) !== Number(selected?.sectionId || resolveSectionIdForLesson(selectedLesson?.id || selected?.id) || 0)"
										x-cloak
										@click="attachLessonToSection()"
										:disabled="!attach.sectionId || attaching"
									>
										<span x-text="attaching ? t('adding') : t('addToLessonGroup')"></span>
									</button>
								</div>
							</aside>
							</div><!-- /.mint-editor-rail -->
						</div><!-- /.mint-quiz-editor-layout -->
						</template>
					</div>
				</div>
			</div>
		</section>
	</div>

	<div
		class="mint-existing-picker"
		x-show="existingPicker.open"
		x-cloak
		role="presentation"
		@keydown.escape.window="closeExistingPicker()"
	>
		<div class="mint-existing-picker__backdrop" @click="closeExistingPicker()"></div>
		<div
			class="mint-existing-picker__box"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-existing-picker-title"
			aria-describedby="mint-existing-picker-subtitle"
			@click.stop
		>
			<div class="mint-existing-picker__top">
				<div class="mint-existing-picker__lead">
					<div class="mint-existing-picker__icon" aria-hidden="true">
						<svg
							x-show="existingPicker.kind === 'lesson'"
							width="20"
							height="20"
							viewBox="0 0 20 20"
							fill="none"
							stroke="#0F0E1A"
							stroke-width="2"
							stroke-linecap="round"
							stroke-linejoin="round"
						>
							<path d="M5 3.5h7.2L15 6.3V16.5H5V3.5z" />
							<path d="M12.2 3.5V6.3H15" />
							<path d="M7.5 10h5M7.5 13h3.5" />
						</svg>
						<svg
							x-show="existingPicker.kind === 'quiz'"
							width="20"
							height="20"
							viewBox="0 0 20 20"
							fill="none"
							stroke="#0F0E1A"
							stroke-width="2"
							stroke-linecap="round"
							stroke-linejoin="round"
						>
							<circle cx="10" cy="10" r="7" />
							<path d="M7.2 10.2 9.1 12.1 13.2 7.8" />
						</svg>
						<svg
							x-show="existingPicker.kind === 'question'"
							width="20"
							height="20"
							viewBox="0 0 20 20"
							fill="none"
							stroke="#0F0E1A"
							stroke-width="2"
							stroke-linecap="round"
							stroke-linejoin="round"
						>
							<circle cx="10" cy="10" r="7" />
							<path d="M8.2 7.8c.4-1.1 1.4-1.7 2.5-1.7 1.3 0 2.3.8 2.3 2.1 0 1.2-1 1.7-1.8 2.2-.7.4-1.1.8-1.1 1.6" />
							<path d="M10 14.6h.01" />
						</svg>
					</div>
					<div class="mint-existing-picker__heading">
						<div id="mint-existing-picker-title" class="mint-existing-picker__title" x-text="existingPicker.title"></div>
						<div id="mint-existing-picker-subtitle" class="mint-existing-picker__subtitle" x-text="existingPickerSubtitle()"></div>
					</div>
				</div>
				<button
					type="button"
					class="mint-existing-picker__close"
					@click="closeExistingPicker()"
					aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
				>
					<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
				</button>
			</div>

			<div class="mint-existing-picker__search">
				<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.5 13.5 3.5 3.5"/></svg>
				<input
					type="search"
					class="mint-existing-picker__search-input"
					:placeholder="existingPickerSearchPlaceholder()"
					:aria-label="existingPickerSearchPlaceholder()"
					autocomplete="off"
					x-model="existingPicker.search"
					@input="onExistingPickerSearchInput()"
					:disabled="existingPicker.loading || existingPicker.busy"
				/>
			</div>

			<div class="mint-existing-picker__list" role="list">
				<template x-if="existingPicker.loading">
					<div class="mint-existing-picker__empty"><?php esc_html_e( 'Loading…', 'mint-lms' ); ?></div>
				</template>
				<template x-if="!existingPicker.loading && existingPicker.error">
					<div class="mint-existing-picker__empty" x-text="existingPicker.error"></div>
				</template>
				<template x-if="!existingPicker.loading && !existingPicker.error && filteredExistingPickerItems().length === 0">
					<div class="mint-existing-picker__empty" x-text="existingPickerEmptyLabel()"></div>
				</template>
				<template x-for="item in pagedExistingPickerItems()" :key="'existing-' + existingPicker.kind + '-' + item.id">
					<div
						class="mint-existing-picker__row"
						:class="{ 'is-added': isExistingPickerAdded(item) }"
						role="listitem"
					>
						<span class="mint-existing-picker__row-icon" aria-hidden="true">
							<svg
								x-show="existingPicker.kind === 'lesson'"
								width="16"
								height="16"
								viewBox="0 0 20 20"
								fill="none"
								stroke="#0F0E1A"
								stroke-width="2"
								stroke-linecap="round"
								stroke-linejoin="round"
							>
								<path d="M5 3.5h7.2L15 6.3V16.5H5V3.5z" />
								<path d="M12.2 3.5V6.3H15" />
								<path d="M7.5 10h5M7.5 13h3.5" />
							</svg>
							<svg
								x-show="existingPicker.kind === 'quiz'"
								width="16"
								height="16"
								viewBox="0 0 20 20"
								fill="none"
								stroke="#0F0E1A"
								stroke-width="2.4"
								stroke-linecap="round"
								stroke-linejoin="round"
							>
								<path d="M4.5 10.5 8 14 15.5 5.5" />
							</svg>
							<svg
								x-show="existingPicker.kind === 'question'"
								width="16"
								height="16"
								viewBox="0 0 20 20"
								fill="none"
								stroke="#0F0E1A"
								stroke-width="2"
								stroke-linecap="round"
								stroke-linejoin="round"
							>
								<circle cx="10" cy="10" r="7" />
								<path d="M8.2 7.8c.4-1.1 1.4-1.7 2.5-1.7 1.3 0 2.3.8 2.3 2.1 0 1.2-1 1.7-1.8 2.2-.7.4-1.1.8-1.1 1.6" />
								<path d="M10 14.6h.01" />
							</svg>
						</span>
						<div class="mint-existing-picker__row-copy">
							<div class="mint-existing-picker__row-title" x-text="item.title"></div>
							<div class="mint-existing-picker__row-meta">
								<span
									class="mint-existing-picker__type"
									x-show="existingPickerBadge(item)"
									x-text="existingPickerBadge(item)"
								></span>
								<span
									class="mint-count-chip"
									x-show="existingPickerItemCountLabel(item)"
									x-text="existingPickerItemCountLabel(item)"
								></span>
							</div>
						</div>
						<button
							type="button"
							class="mint-existing-picker__add"
							:class="{ 'is-ghost': isExistingPickerAdded(item) }"
							:disabled="existingPicker.busy || isExistingPickerAdded(item)"
							@click="addExistingPickerItem(item)"
							x-text="isExistingPickerAdded(item) ? 'Added' : existingPickerAddLabel()"
						></button>
					</div>
				</template>
			</div>

			<div class="mint-existing-picker__footer">
				<span
					class="mint-existing-picker__count"
					x-show="!existingPicker.loading && !existingPicker.error"
					x-text="existingPickerCountLabel()"
				></span>
				<div
					class="mint-existing-picker__pager"
					x-show="!existingPicker.loading && !existingPicker.error && filteredExistingPickerItems().length > 0"
					x-cloak
				>
					<button
						type="button"
						class="mint-existing-picker__pg-arrow"
						aria-label="<?php echo esc_attr__( 'Previous page', 'mint-lms' ); ?>"
						data-tip="<?php echo esc_attr__( 'Previous page', 'mint-lms' ); ?>"
						:disabled="existingPickerCurrentPage() <= 1"
						@click="existingPickerPrevPage()"
					>
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 4.5-6 5.5 6 5.5" /></svg>
					</button>
					<span class="mint-existing-picker__pg-label" x-text="existingPickerPageLabel()"></span>
					<button
						type="button"
						class="mint-existing-picker__pg-arrow"
						aria-label="<?php echo esc_attr__( 'Next page', 'mint-lms' ); ?>"
						data-tip="<?php echo esc_attr__( 'Next page', 'mint-lms' ); ?>"
						:disabled="existingPickerCurrentPage() >= existingPickerPageTotal()"
						@click="existingPickerNextPage()"
					>
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 6 5.5-6 5.5" /></svg>
					</button>
				</div>
				<button type="button" class="mint-existing-picker__done" @click="closeExistingPicker()">
					<?php esc_html_e( 'Done', 'mint-lms' ); ?>
				</button>
			</div>
		</div>
	</div>

	<div
		class="mint-move-confirm"
		x-show="moveConfirm.open"
		x-cloak
		role="presentation"
		@keydown.escape.window="cancelMoveConfirm()"
	>
		<div class="mint-move-confirm__backdrop" @click="cancelMoveConfirm()"></div>
		<div
			class="mint-move-confirm__dialog"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-move-confirm-title"
			aria-describedby="mint-move-confirm-body"
			@click.stop
		>
			<button
				type="button"
				class="mint-move-confirm__close"
				@click="cancelMoveConfirm()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-move-confirm__top">
				<div class="mint-move-confirm__icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10h11M11 6l4 4-4 4" /></svg>
				</div>
				<h2 id="mint-move-confirm-title" class="mint-move-confirm__title" x-text="moveConfirm.title"></h2>
			</div>

			<p id="mint-move-confirm-body" class="mint-move-confirm__body">
				<b x-text="moveConfirm.itemTitle"></b>
				<span class="mint-count-chip" x-show="moveConfirm.countLabel" x-cloak x-text="moveConfirm.countLabel" style="margin:0 6px;vertical-align:middle"></span>
				<span> <?php esc_html_e( 'is already linked to', 'mint-lms' ); ?> </span>
				<span x-text="moveConfirm.linkedLabel"></span>
				<span> </span>
				<b x-text="moveConfirm.linkedName"></b><span>.</span>
				<span x-show="moveConfirm.groupSentence" x-cloak>
					<span> <?php esc_html_e( 'It is part of the lesson group', 'mint-lms' ); ?> </span>
					<b x-text="moveConfirm.groupSentence"></b><span>.</span>
				</span>
			</p>
			<div class="mint-move-confirm__note" x-text="moveConfirm.note"></div>

			<div class="mint-move-confirm__foot">
				<button type="button" class="mint-move-confirm__cancel" @click="cancelMoveConfirm()">
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button
					type="button"
					class="mint-move-confirm__submit"
					:class="{ 'is-busy': moveConfirm.busy }"
					:disabled="moveConfirm.busy"
					@click="acceptMoveConfirm()"
				>
					<?php esc_html_e( 'Move', 'mint-lms' ); ?>
					<span class="mint-move-confirm__arw" aria-hidden="true">
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10h11M11 6l4 4-4 4" /></svg>
					</span>
				</button>
			</div>
		</div>
	</div>

	<div
		class="mint-detach-confirm"
		x-show="detachConfirm.open"
		x-cloak
		role="presentation"
		@keydown.escape.window="cancelDetachConfirm()"
	>
		<div class="mint-detach-confirm__backdrop" @click="cancelDetachConfirm()"></div>
		<div
			class="mint-detach-confirm__dialog"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-detach-confirm-title"
			aria-describedby="mint-detach-confirm-body"
			@click.stop
		>
			<button
				type="button"
				class="mint-detach-confirm__close"
				@click="cancelDetachConfirm()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-detach-confirm__top">
				<div class="mint-detach-confirm__icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M8.2 11.8a3.2 3.2 0 0 1 0-4.5l1.2-1.2a3.2 3.2 0 0 1 4.5 4.5l-.6.6"/>
						<path d="M11.8 8.2a3.2 3.2 0 0 1 0 4.5l-1.2 1.2a3.2 3.2 0 1 1-4.5-4.5l.6-.6"/>
						<path d="M4.5 4.5l11 11"/>
					</svg>
				</div>
				<h2 id="mint-detach-confirm-title" class="mint-detach-confirm__title" x-text="detachConfirm.title"></h2>
			</div>

			<p id="mint-detach-confirm-body" class="mint-detach-confirm__body">
				<b x-text="detachConfirm.name"></b>
				<span class="mint-count-chip" x-show="detachConfirm.countLabel" x-cloak x-text="detachConfirm.countLabel" style="margin:0 6px;vertical-align:middle"></span>
				<span x-text="' ' + (detachConfirm.body || '')"></span>
			</p>
			<div class="mint-detach-confirm__note" x-text="detachConfirm.note"></div>

			<div class="mint-detach-confirm__foot">
				<button type="button" class="mint-detach-confirm__cancel" @click="cancelDetachConfirm()">
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button
					type="button"
					class="mint-detach-confirm__submit"
					:class="{ 'is-busy': detachConfirm.busy }"
					:disabled="detachConfirm.busy"
					@click="acceptDetachConfirm()"
				>
					<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M8.2 11.8a3.2 3.2 0 0 1 0-4.5l1.2-1.2a3.2 3.2 0 0 1 4.5 4.5l-.6.6"/>
						<path d="M11.8 8.2a3.2 3.2 0 0 1 0 4.5l-1.2 1.2a3.2 3.2 0 1 1-4.5-4.5l.6-.6"/>
						<path d="M4.5 4.5l11 11"/>
					</svg>
					<span x-text="detachConfirm.confirmLabel || '<?php echo esc_js( __( 'Detach', 'mint-lms' ) ); ?>'"></span>
				</button>
			</div>
		</div>
	</div>

	<div
		class="mint-move-confirm"
		x-show="publishConfirm.open"
		x-cloak
		role="presentation"
		@keydown.escape.window="cancelPublishConfirm()"
		@keydown.tab="trapPublishConfirmFocus($event)"
	>
		<div class="mint-move-confirm__backdrop" @click="cancelPublishConfirm()"></div>
		<div
			class="mint-move-confirm__dialog mint-move-confirm__dialog--publish"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-publish-confirm-title"
			aria-describedby="mint-publish-confirm-body"
			@click.stop
		>
			<button
				type="button"
				class="mint-move-confirm__close"
				@click="cancelPublishConfirm()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-move-confirm__top">
				<div class="mint-move-confirm__icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10h11M11 6l4 4-4 4" /></svg>
				</div>
				<h2 id="mint-publish-confirm-title" class="mint-move-confirm__title"><?php esc_html_e( 'Publish course', 'mint-lms' ); ?></h2>
			</div>

			<div id="mint-publish-confirm-body" class="mint-publish-confirm__body">
				<p class="mint-move-confirm__body"><?php esc_html_e( 'Some content is still in draft:', 'mint-lms' ); ?></p>
				<p class="mint-publish-confirm__counts" x-text="publishConfirm.counts"></p>

				<fieldset class="mint-publish-choices">
					<legend class="mint-sr-only"><?php esc_html_e( 'Publish options', 'mint-lms' ); ?></legend>
					<label
						class="mint-publish-choice"
						:class="{ 'is-selected': !publishConfirm.includeDrafts }"
					>
						<input
							id="mint-publish-option-course-only"
							class="mint-sr-only"
							type="radio"
							name="mint-publish-scope"
							value="course"
							:checked="!publishConfirm.includeDrafts"
							@change="publishConfirm.includeDrafts = false"
						/>
						<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
						<span class="mint-publish-choice__copy">
							<span class="mint-publish-choice__label"><?php esc_html_e( 'Publish the course only', 'mint-lms' ); ?></span>
							<span class="mint-publish-choice__help"><?php esc_html_e( 'Drafts stay hidden from students.', 'mint-lms' ); ?></span>
						</span>
					</label>
					<label
						class="mint-publish-choice"
						:class="{ 'is-selected': publishConfirm.includeDrafts }"
					>
						<input
							id="mint-publish-option-with-drafts"
							class="mint-sr-only"
							type="radio"
							name="mint-publish-scope"
							value="drafts"
							:checked="publishConfirm.includeDrafts"
							@change="publishConfirm.includeDrafts = true"
						/>
						<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
						<span class="mint-publish-choice__copy">
							<span class="mint-publish-choice__label"><?php esc_html_e( 'Publish the course and its drafts', 'mint-lms' ); ?></span>
							<span class="mint-publish-choice__help"><?php esc_html_e( 'Ready drafts go live too. Unfinished questions stay draft.', 'mint-lms' ); ?></span>
						</span>
					</label>
				</fieldset>
			</div>

			<div class="mint-move-confirm__foot mint-move-confirm__foot--publish">
				<button type="button" class="mint-publish-confirm__cancel" @click="cancelPublishConfirm()">
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button
					type="button"
					id="mint-publish-confirm-submit"
					class="mint-move-confirm__submit"
					@click="confirmPublishCourse()"
				>
					<span
						x-text="publishConfirm.includeDrafts
							? '<?php echo esc_js( __( 'Publish course and drafts', 'mint-lms' ) ); ?>'
							: '<?php echo esc_js( __( 'Publish course', 'mint-lms' ) ); ?>'"
					></span>
				</button>
			</div>
		</div>
	</div>

	<div
		class="mint-confirm"
		x-show="trashConfirm.open"
		x-cloak
		x-transition.opacity.duration.200ms
		role="presentation"
		@keydown.escape.window="cancelTrashConfirm()"
	>
		<div class="mint-confirm__backdrop" @click="cancelTrashConfirm()"></div>
		<div
			class="mint-confirm__panel"
			:class="{ 'is-toss': trashConfirm.tossing }"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-builder-trash-title"
			aria-describedby="mint-builder-trash-body"
			@click.stop
		>
			<button
				type="button"
				class="mint-confirm__close"
				@click="cancelTrashConfirm()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-confirm__top">
				<div class="mint-confirm__icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<g><path d="M3.5 6h13M7.5 6V4.2h5V6" /></g>
						<path d="M5.2 6l.9 10h7.8l.9-10" />
						<path d="M8.5 9v5M11.5 9v5" />
					</svg>
				</div>
				<h2 id="mint-builder-trash-title" class="mint-confirm__title" x-text="trashConfirm.title"></h2>
			</div>

			<p id="mint-builder-trash-body" class="mint-confirm__body">
				<b x-text="trashConfirm.name"></b>
				<span class="mint-count-chip" x-show="trashConfirm.countLabel" x-cloak x-text="trashConfirm.countLabel" style="margin:0 6px;vertical-align:middle"></span>
				<span x-text="' ' + (trashConfirm.body || '')"></span>
			</p>
			<div class="mint-confirm__note" x-text="trashConfirm.note"></div>

			<div class="mint-confirm__actions">
				<button type="button" class="mint-confirm__cancel" @click="cancelTrashConfirm()">
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button
					type="button"
					class="mint-confirm__submit"
					:class="{ 'is-busy': trashConfirm.busy }"
					@click="acceptTrashConfirm()"
				>
					<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<g class="mint-confirm__lid"><path d="M3.5 5.5h13M7.5 5.5V3.8h5v1.7" /></g>
						<g class="mint-confirm__bin"><path d="M5.2 5.5l.9 10.2h7.8l.9-10.2" /><path d="M8.3 8.6v5M11.7 8.6v5" /></g>
					</svg>
					<?php esc_html_e( 'Move to trash', 'mint-lms' ); ?>
				</button>
			</div>
		</div>
	</div>

	<div
		class="mint-confirm"
		x-show="dangerConfirm.open"
		x-cloak
		x-transition.opacity.duration.200ms
		role="presentation"
		@keydown.escape.window="cancelDangerConfirm()"
		@keydown.tab="trapDangerConfirmFocus($event)"
	>
		<div class="mint-confirm__backdrop" @click="cancelDangerConfirm()"></div>
		<div
			id="mint-builder-danger-dialog"
			class="mint-confirm__panel"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-builder-danger-title"
			aria-describedby="mint-builder-danger-body"
			@click.stop
		>
			<button
				type="button"
				class="mint-confirm__close"
				@click="cancelDangerConfirm()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-confirm__top">
				<div class="mint-confirm__icon mint-confirm__icon--warn" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M10 3.5 18 17H2L10 3.5Z" />
						<path d="M10 8v4" />
						<path d="M10 14.5h.01" />
					</svg>
				</div>
				<h2 id="mint-builder-danger-title" class="mint-confirm__title" x-text="dangerConfirm.title"></h2>
			</div>

			<p id="mint-builder-danger-body" class="mint-confirm__body" x-text="dangerConfirm.body"></p>

			<div class="mint-confirm__actions">
				<button
					type="button"
					id="mint-builder-danger-cancel"
					class="mint-confirm__cancel"
					@click="cancelDangerConfirm()"
				>
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button
					type="button"
					class="mint-btn mint-btn--danger"
					@click="acceptDangerConfirm()"
					x-text="dangerConfirm.confirmLabel"
				></button>
			</div>
		</div>
	</div>

	<div
		class="mint-confirm"
		x-show="linkPrompt.open"
		x-cloak
		x-transition.opacity.duration.200ms
		role="presentation"
		@keydown.escape.window="cancelLinkPrompt()"
		@keydown.tab="trapLinkPromptFocus($event)"
	>
		<div class="mint-confirm__backdrop" @click="cancelLinkPrompt()"></div>
		<div
			id="mint-builder-link-dialog"
			class="mint-confirm__panel"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-builder-link-title"
			:aria-describedby="linkPrompt.error ? 'mint-builder-link-error' : null"
			@click.stop
		>
			<button
				type="button"
				class="mint-confirm__close"
				@click="cancelLinkPrompt()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-confirm__top">
				<div class="mint-confirm__icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M8 12.5 12 8.5" />
						<path d="M7 9.2 5.4 10.8a2.5 2.5 0 0 0 3.5 3.5L10.5 12.7" />
						<path d="M13 10.8 14.6 9.2a2.5 2.5 0 0 0-3.5-3.5L9.5 7.3" />
					</svg>
				</div>
				<h2 id="mint-builder-link-title" class="mint-confirm__title" x-text="linkDialogTitle()"><?php esc_html_e( 'Add a link', 'mint-lms' ); ?></h2>
			</div>

			<div class="mint-confirm__field">
				<label class="mint-confirm__field-label" for="mint-builder-link-url"><?php esc_html_e( 'URL', 'mint-lms' ); ?></label>
				<input
					id="mint-builder-link-url"
					class="mint-input"
					type="text"
					inputmode="url"
					autocomplete="url"
					x-model="linkPrompt.value"
					:aria-invalid="linkPrompt.error ? 'true' : 'false'"
					:aria-describedby="linkPrompt.error ? 'mint-builder-link-error' : null"
					@input="linkPrompt.error = false"
					@keydown.enter.prevent="acceptLinkPrompt()"
				/>
				<p
					id="mint-builder-link-error"
					class="mint-confirm__field-error"
					x-show="linkPrompt.error"
					x-cloak
					role="alert"
				><?php esc_html_e( 'Enter a web address that starts with https://', 'mint-lms' ); ?></p>
			</div>

			<div class="mint-confirm__actions">
				<button type="button" class="mint-confirm__cancel" @click="cancelLinkPrompt()">
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button type="button" class="mint-confirm__submit" @click="acceptLinkPrompt()" x-text="linkDialogSubmitLabel()">
					<?php esc_html_e( 'Insert link', 'mint-lms' ); ?>
				</button>
			</div>
		</div>
	</div>

	<?php
	$mintlms_link_popover_id = 'mint-builder-link-popover';
	require MINTLMS_PATH . 'views/admin/courses/_link-popover.php';
	?>
	<?php echo ( new MintLMS\Infrastructure\Admin\ViewRenderer() )->component( 'toast' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
