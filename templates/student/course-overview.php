<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Student\Dto\StudentCourseOverviewDto;
use MintLMS\Frontend\StudentCopy;

/** @var StudentCourseOverviewDto $overview */
$overview      = $overview;
$playerUrl     = $playerUrl ?? home_url( '/' );
$enrollUrl     = $enrollUrl ?? '';
$enrollMessage = $enrollMessage ?? '';
$purchaseUrl   = $purchaseUrl ?? '';
$productPrice  = $productPrice ?? '';

$featuredUrl      = is_string( $featuredUrl ?? null ) ? $featuredUrl : '';
$categoryName     = is_string( $categoryName ?? null ) ? trim( $categoryName ) : '';
$previewDraftsUrl = is_string( $previewDraftsUrl ?? null ) ? $previewDraftsUrl : '';
$expandAll        = ! empty( $expandAll );

$startLessonId = $overview->lastLessonId ?? $overview->firstLessonId;
$playerArgs    = array();
if ( $overview->courseId > 0 ) {
	$playerArgs['mint_course']    = (string) $overview->courseId;
	$playerArgs['mintlms_course'] = (string) $overview->courseId;
}
if ( $startLessonId ) {
	$playerArgs['mint_lesson'] = (string) $startLessonId;
}
$continueUrl = array() === $playerArgs ? $playerUrl : add_query_arg( $playerArgs, $playerUrl );

$pct = null !== $overview->progressPct ? (int) round( $overview->progressPct ) : 0;
// Prefer edge-localized outline from ShortcodeRegistrar; fall back to Application payload.
$outline = isset( $contentOutline ) && is_array( $contentOutline )
	? $contentOutline
	: ( is_array( $overview->contentOutline ) ? $overview->contentOutline : array() );

$editorOutline = isset( $editorOutline ) && is_array( $editorOutline )
	? $editorOutline
	: array();

$tableOutline = $overview->canEditCourse ? $editorOutline : $outline;

$lessonPlayerUrls = array();
$group_count      = 0;
$lesson_count     = 0;
$quiz_count       = 0;
foreach ( $outline as $section ) {
	++$group_count;
	foreach ( $section['lessons'] as $lesson ) {
		++$lesson_count;
		$lessonPlayerUrls[ (int) $lesson['id'] ] = add_query_arg(
			array(
				'mint_course' => (string) $overview->courseId,
				'mint_lesson' => (string) $lesson['id'],
			),
			$playerUrl
		);
		$quiz_count += count( is_array( $lesson['quizzes'] ?? null ) ? $lesson['quizzes'] : array() );
	}
}

if ( $overview->canEditCourse ) {
	foreach ( $tableOutline as $section ) {
		foreach ( is_array( $section['lessons'] ?? null ) ? $section['lessons'] : array() as $lesson ) {
			$lessonId = (int) ( $lesson['id'] ?? 0 );
			if ( $lessonId <= 0 ) {
				continue;
			}
			if ( ! empty( $lesson['isDraft'] ) || 'draft' === $overview->status ) {
				$lessonPlayerUrls[ $lessonId ] = add_query_arg(
					array(
						'mint_preview'   => 'lesson',
						'mint_lesson'    => (string) $lessonId,
						'mint_course'    => (string) $overview->courseId,
						'mintlms_course' => (string) $overview->courseId,
					),
					$playerUrl
				);
			} elseif ( ! isset( $lessonPlayerUrls[ $lessonId ] ) ) {
				$lessonPlayerUrls[ $lessonId ] = add_query_arg(
					array(
						'mint_course' => (string) $overview->courseId,
						'mint_lesson' => (string) $lessonId,
					),
					$playerUrl
				);
			}
		}
	}
}

$showEditorDrafts  = $overview->canEditCourse && $overview->hasDraftContent;
$noPublishedLesson = $overview->publishedLessonCount <= 0;
if ( $showEditorDrafts ) {
	$lesson_count = $overview->publishedLessonCount;
	$quiz_count   = $overview->publishedQuizCount;
}

$done_count = count( $overview->completedLessonIds );
$ring_circ  = 389.56;
$ring_off   = $ring_circ - ( $ring_circ * ( max( 0, min( 100, $pct ) ) / 100 ) );

$showCta = $overview->isEnrolled || $overview->isEditorPreview || $overview->canEnroll || ( 'paid' === $overview->enrollmentType && '' !== $purchaseUrl ) || ! $overview->isLoggedIn;

$cta_label = ( $overview->isEnrolled && null !== $overview->progressPct && $overview->progressPct > 0 )
	? __( 'Continue lesson', 'mint-lms' )
	: __( 'Start course', 'mint-lms' );

$canOpenLessons = $overview->isEnrolled || $overview->isEditorPreview;

$expandKeys = array();
foreach ( $tableOutline as $section ) {
	$sectionId = (int) ( $section['id'] ?? 0 );
	if ( $sectionId > 0 ) {
		$expandKeys[] = 'sec-' . $sectionId;
	}
	foreach ( is_array( $section['lessons'] ?? null ) ? $section['lessons'] : array() as $lesson ) {
		$quizzes = is_array( $lesson['quizzes'] ?? null ) ? $lesson['quizzes'] : array();
		if ( array() !== $quizzes ) {
			$expandKeys[] = 'lesson-' . (int) ( $lesson['id'] ?? 0 );
		}
	}
}

$overview_alpine = array(
	'startTip'         => sprintf(
		/* translators: %s: bold Start course label */
		__( 'Click %s to open this lesson and attempt its quiz.', 'mint-lms' ),
		'<b>' . esc_html__( 'Start course', 'mint-lms' ) . '</b>'
	),
	'lockedTip'        => esc_html__( 'Complete the previous lesson first.', 'mint-lms' ),
	'expandKeys'       => $expandKeys,
	'expandAllDefault' => $expandAll,
);
?>

<div id="courseView" class="cv-frame">
<?php if ( '' !== $enrollMessage ) : ?>
	<div class="wrap" style="padding-bottom:0">
		<div class="course-tip show" role="status"><?php echo esc_html( $enrollMessage ); ?></div>
	</div>
<?php endif; ?>
<?php if ( isset( $_GET['mint_enroll_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<div class="wrap" style="padding-bottom:0">
		<div class="course-tip show" role="alert"><?php esc_html_e( 'Unable to enroll. This course may require purchase or manual enrollment.', 'mint-lms' ); ?></div>
	</div>
<?php endif; ?>

<main class="wrap" x-data="mintCourseOverview(<?php echo esc_attr( wp_json_encode( $overview_alpine ) ); ?>)">
	<section class="hero">
		<div>
			<span class="eyebrow"><i></i><?php esc_html_e( 'Course preview', 'mint-lms' ); ?></span>
			<h1><?php echo esc_html( $overview->title ); ?></h1>
			<?php if ( '' !== $overview->authorName ) : ?>
				<p class="hero-by"><?php esc_html_e( 'by', 'mint-lms' ); ?> <b><?php echo esc_html( $overview->authorName ); ?></b></p>
			<?php endif; ?>
			<div class="chips">
				<span class="chipx">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: lesson group count */
							_n( '%d lesson group', '%d lesson groups', $group_count, 'mint-lms' ),
							$group_count
						)
					);
					?>
				</span>
				<span class="chipx">
					<?php
					if ( $showEditorDrafts ) {
						echo esc_html(
							sprintf(
								/* translators: %d: published lesson count */
								_n( '%d published lesson', '%d published lessons', $lesson_count, 'mint-lms' ),
								$lesson_count
							)
						);
					} else {
						echo esc_html(
							sprintf(
								/* translators: %d: lesson count */
								_n( '%d lesson', '%d lessons', $lesson_count, 'mint-lms' ),
								$lesson_count
							)
						);
					}
					?>
				</span>
				<span class="chipx">
					<?php
					if ( $showEditorDrafts ) {
						echo esc_html(
							sprintf(
								/* translators: %d: published quiz count */
								_n( '%d published quiz', '%d published quizzes', $quiz_count, 'mint-lms' ),
								$quiz_count
							)
						);
					} else {
						echo esc_html(
							sprintf(
								/* translators: %d: quiz count */
								_n( '%d quiz', '%d quizzes', $quiz_count, 'mint-lms' ),
								$quiz_count
							)
						);
					}
					?>
				</span>
			</div>
			<?php if ( $showCta ) : ?>
				<?php if ( ( $overview->isEnrolled || $overview->isEditorPreview ) && ! $noPublishedLesson ) : ?>
					<a href="<?php echo esc_url( $continueUrl ); ?>" class="cta mint-no-underline">
						<?php echo esc_html( $cta_label ); ?>
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#33334A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10h11M11 6l4 4-4 4" /></svg>
					</a>
				<?php elseif ( $overview->canEditCourse && $noPublishedLesson && '' !== $previewDraftsUrl ) : ?>
					<a href="<?php echo esc_url( $previewDraftsUrl ); ?>" class="cta mint-no-underline">
						<?php esc_html_e( 'Preview drafts', 'mint-lms' ); ?>
						<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#33334A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10h11M11 6l4 4-4 4" /></svg>
					</a>
				<?php elseif ( $overview->canEnroll ) : ?>
					<a href="<?php echo esc_url( $enrollUrl ); ?>" class="cta mint-no-underline"><?php esc_html_e( 'Enroll for free', 'mint-lms' ); ?></a>
				<?php elseif ( 'paid' === $overview->enrollmentType && '' !== $purchaseUrl ) : ?>
					<a href="<?php echo esc_url( $purchaseUrl ); ?>" class="cta mint-no-underline">
						<?php
						echo '' !== $productPrice
							? esc_html(
								sprintf(
									/* translators: %s: formatted product price */
									__( 'Buy course — %s', 'mint-lms' ),
									function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( (float) $productPrice ) ) : $productPrice
								)
							)
							: esc_html__( 'Buy course', 'mint-lms' );
						?>
					</a>
				<?php elseif ( ! $overview->isLoggedIn ) : ?>
					<a href="<?php echo esc_url( wp_login_url( get_permalink() ? get_permalink() : home_url( '/' ) ) ); ?>" class="cta mint-no-underline"><?php esc_html_e( 'Log in to enroll', 'mint-lms' ); ?></a>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<div class="ringbox">
			<div class="ring">
				<svg viewBox="0 0 150 150" aria-hidden="true">
					<circle class="ring-bg" cx="75" cy="75" r="62"></circle>
					<circle class="ring-fg" cx="75" cy="75" r="62" stroke-dasharray="<?php echo esc_attr( (string) $ring_circ ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) $ring_off ); ?>"></circle>
				</svg>
				<div class="ring-txt"><b><?php echo esc_html( (string) $pct ); ?>%</b><span><?php esc_html_e( 'complete', 'mint-lms' ); ?></span></div>
			</div>
			<div class="ring-foot">
				<?php
				printf(
					/* translators: 1: completed lessons, 2: total lessons */
					esc_html__( '%1$d of %2$d lessons done', 'mint-lms' ),
					(int) $done_count,
					(int) $lesson_count
				);
				?>
			</div>
		</div>
	</section>

	<?php if ( '' !== $featuredUrl ) : ?>
		<div class="content" style="margin-top:18px">
			<div class="ov-featured">
				<img src="<?php echo esc_url( $featuredUrl ); ?>" alt="<?php echo esc_attr( $overview->title ); ?>" />
			</div>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $overview->description ) : ?>
		<section class="content">
			<div class="mint-course-overview__description">
				<?php echo wp_kses_post( wpautop( $overview->description ) ); ?>
			</div>
		</section>
	<?php endif; ?>

	<section class="content">
		<div class="sec-t"><?php esc_html_e( 'Course content', 'mint-lms' ); ?></div>
		<div class="sec-s"><?php esc_html_e( "Here's how your course is put together. Open a lesson group to see its lessons, open a lesson to see its quiz.", 'mint-lms' ); ?></div>

		<?php if ( $showEditorDrafts ) : ?>
			<div class="course-tip show" role="status">
				<?php echo esc_html( StudentCopy::editorDraftNotice( $overview->draftLessonCount, $overview->draftQuizCount, $overview->draftQuestionCount ) ); ?>
			</div>
		<?php endif; ?>

		<?php if ( ! $overview->curriculumVisible ) : ?>
			<div class="course-tip show" role="status"><?php esc_html_e( 'Enroll to see the lessons in this course.', 'mint-lms' ); ?></div>
		<?php elseif ( array() === $tableOutline && ! $showEditorDrafts ) : ?>
			<div class="course-tip show" role="status"><?php esc_html_e( 'No lesson groups yet. Add content in the course builder.', 'mint-lms' ); ?></div>
		<?php elseif ( array() !== $tableOutline ) : ?>
			<div class="course-tip" id="courseTip" role="status" :class="{ 'show': tipVisible }" x-html="tipHtml"></div>
			<div class="mint-course-overview__toolbar">
				<button
					type="button"
					class="mint-course-overview__expand-all"
					@click="allOpen() ? collapseAll() : expandAll()"
					:aria-expanded="allOpen() ? 'true' : 'false'"
					aria-controls="courseTree"
				>
					<span x-text="allOpen() ? '<?php echo esc_js( __( 'Collapse all', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Expand all', 'mint-lms' ) ); ?>'"><?php echo $expandAll ? esc_html__( 'Collapse all', 'mint-lms' ) : esc_html__( 'Expand all', 'mint-lms' ); ?></span>
				</button>
			</div>
			<div class="content-box" id="courseTree">
				<?php
				$gi        = 0;
				$global_li = 0;
				foreach ( $tableOutline as $section ) :
					++$gi;
					$sectionId    = (int) ( $section['id'] ?? 0 );
					$sectionKey   = 'sec-' . $sectionId;
					$sectionTitle = (string) ( $section['title'] ?? '' );
					$lessons      = is_array( $section['lessons'] ?? null ) ? $section['lessons'] : array();
					$isUngrouped  = 0 === $sectionId;
					$sec_quizzes  = 0;
					foreach ( $lessons as $lesson_row ) {
						$sec_quizzes += count( is_array( $lesson_row['quizzes'] ?? null ) ? $lesson_row['quizzes'] : array() );
					}
					$sec_meta = sprintf(
						/* translators: %d: lesson count in group */
						_n( '%d lesson', '%d lessons', count( $lessons ), 'mint-lms' ),
						count( $lessons )
					);
					if ( $sec_quizzes > 0 ) {
						$sec_meta .= ' · ' . sprintf(
							/* translators: %d: quiz count in group */
							_n( '%d quiz', '%d quizzes', $sec_quizzes, 'mint-lms' ),
							$sec_quizzes
						);
					}
					?>
					<section class="ov-grp<?php echo $isUngrouped ? ' open' : ''; ?>" <?php echo $isUngrouped ? '' : ':class="{ \'open\': isOpen(\'' . esc_js( $sectionKey ) . '\') }"'; ?>>
						<?php if ( ! $isUngrouped ) : ?>
							<button
								class="ov-h"
								type="button"
								@click="toggle('<?php echo esc_js( $sectionKey ); ?>')"
								:aria-expanded="isOpen('<?php echo esc_js( $sectionKey ); ?>') ? 'true' : 'false'"
							>
								<span class="ov-n"><?php echo esc_html( (string) $gi ); ?></span>
								<span class="ov-ht">
									<b><?php echo esc_html( $sectionTitle ); ?></b>
									<span><?php echo esc_html( $sec_meta ); ?></span>
								</span>
								<span class="ov-pill">
									<span class="ov-pill__label" x-text="isOpen('<?php echo esc_js( $sectionKey ); ?>') ? '<?php echo esc_js( __( 'Collapse', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Expand', 'mint-lms' ) ); ?>'"><?php esc_html_e( 'Expand', 'mint-lms' ); ?></span>
									<svg class="lv-chev" width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#33334A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
								</span>
							</button>
						<?php endif; ?>
						<ol class="ov-list">
							<?php
							foreach ( $lessons as $lesson ) :
								++$global_li;
								$lessonId    = (int) ( $lesson['id'] ?? 0 );
								$lessonTitle = (string) ( $lesson['title'] ?? '' );
								$lessonUrl   = $lessonPlayerUrls[ $lessonId ] ?? $continueUrl;
								$accessible  = ! empty( $lesson['accessible'] );
								$quizzes     = is_array( $lesson['quizzes'] ?? null ) ? $lesson['quizzes'] : array();
								$locked_tip  = __( 'Complete the previous lesson first', 'mint-lms' );
								$lessonDraft = $overview->canEditCourse && ! empty( $lesson['isDraft'] );
								$lessonKey   = 'lesson-' . $lessonId;
								$quizListId  = 'mint-course-overview-quizzes-' . $lessonId;
								$canNavigate = $accessible && $canOpenLessons;
								?>
								<li
									class="mint-course-overview__lesson<?php echo $accessible ? '' : ' locked'; ?>"
									:class="{ 'open': isOpen('<?php echo esc_js( $lessonKey ); ?>') }"
								>
									<div
										class="ov-row<?php echo $accessible ? '' : ' locked'; ?>"
										<?php if ( ! $accessible ) : ?>
											aria-disabled="true"
											data-tip="<?php echo esc_attr( $locked_tip ); ?>"
										<?php endif; ?>
									>
										<span class="ov-i"><?php echo esc_html( (string) $global_li ); ?></span>
										<?php if ( $canNavigate ) : ?>
											<a class="ov-t mint-course-overview__lesson-title mint-no-underline" href="<?php echo esc_url( $lessonUrl ); ?>"><?php echo esc_html( $lessonTitle ); ?></a>
										<?php elseif ( $accessible ) : ?>
											<button type="button" class="ov-t mint-course-overview__lesson-title" @click="showStartTip()"><?php echo esc_html( $lessonTitle ); ?></button>
										<?php else : ?>
											<button type="button" class="ov-t mint-course-overview__lesson-title" @click="showLockedTip()"><?php echo esc_html( $lessonTitle ); ?></button>
										<?php endif; ?>
										<?php if ( $lessonDraft ) : ?>
											<span class="ov-q mint-course-overview__draft"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
										<?php endif; ?>
										<?php if ( array() !== $quizzes ) : ?>
											<button
												type="button"
												class="ov-pill mint-course-overview__lesson-toggle"
												@click.stop="toggle('<?php echo esc_js( $lessonKey ); ?>')"
												:aria-expanded="isOpen('<?php echo esc_js( $lessonKey ); ?>') ? 'true' : 'false'"
												aria-controls="<?php echo esc_attr( $quizListId ); ?>"
												aria-label="<?php echo esc_attr( sprintf( /* translators: %s: lesson title */ __( 'Show quizzes for %s', 'mint-lms' ), $lessonTitle ) ); ?>"
											>
												<span class="ov-pill__label" x-text="isOpen('<?php echo esc_js( $lessonKey ); ?>') ? '<?php echo esc_js( __( 'Collapse', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'Expand', 'mint-lms' ) ); ?>'"><?php esc_html_e( 'Expand', 'mint-lms' ); ?></span>
												<svg class="lv-chev" width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#33334A" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
											</button>
										<?php endif; ?>
									</div>
									<?php if ( array() !== $quizzes ) : ?>
										<ol class="mint-course-overview__quiz-list" id="<?php echo esc_attr( $quizListId ); ?>">
											<?php foreach ( $quizzes as $quiz ) : ?>
												<?php
												$quizId             = (int) ( $quiz['id'] ?? 0 );
												$quizTitle          = (string) ( $quiz['title'] ?? '' );
												$quizQuestions      = is_array( $quiz['questions'] ?? null ) ? $quiz['questions'] : array();
												$quizQCount         = array() !== $quizQuestions
													? count( $quizQuestions )
													: (int) ( $quiz['questionCount'] ?? 0 );
												$quizDraft          = $overview->canEditCourse && ! empty( $quiz['isDraft'] );
												$draftQuestionCount = $overview->canEditCourse ? (int) ( $quiz['draftQuestionCount'] ?? 0 ) : 0;
												$quizUrl            = $lessonUrl;
												if ( $overview->canEditCourse && $quizId > 0 ) {
													$quizUrl = add_query_arg(
														array(
															'mint_preview'   => 'quiz',
															'mint_quiz'      => (string) $quizId,
															'mint_lesson'    => (string) $lessonId,
															'mint_course'    => (string) $overview->courseId,
															'mintlms_course' => (string) $overview->courseId,
														),
														$playerUrl
													);
												}
												?>
												<li
													class="ov-row mint-course-overview__quiz-row<?php echo $accessible ? '' : ' locked'; ?>"
													<?php if ( ! $accessible ) : ?>
														aria-disabled="true"
														data-tip="<?php echo esc_attr( $locked_tip ); ?>"
													<?php endif; ?>
												>
													<?php if ( $canNavigate && '' !== $quizUrl ) : ?>
														<a class="ov-t mint-course-overview__quiz-title mint-no-underline" href="<?php echo esc_url( $quizUrl ); ?>"><?php echo esc_html( $quizTitle ); ?></a>
													<?php elseif ( $accessible ) : ?>
														<button type="button" class="ov-t mint-course-overview__quiz-title" @click="showStartTip()"><?php echo esc_html( $quizTitle ); ?></button>
													<?php else : ?>
														<button type="button" class="ov-t mint-course-overview__quiz-title" @click="showLockedTip()"><?php echo esc_html( $quizTitle ); ?></button>
													<?php endif; ?>
													<span class="ov-q">
														<?php
														printf(
															/* translators: %d: question count */
															esc_html( _n( '%d question', '%d questions', $quizQCount, 'mint-lms' ) ),
															(int) $quizQCount
														);
														?>
													</span>
													<?php if ( $quizDraft ) : ?>
														<span class="ov-q mint-course-overview__draft"><?php esc_html_e( 'Draft', 'mint-lms' ); ?></span>
													<?php elseif ( $draftQuestionCount > 0 ) : ?>
														<span class="ov-q mint-course-overview__draft">
															<?php
															printf(
																/* translators: %d: draft question count */
																esc_html( _n( '%d draft question', '%d draft questions', $draftQuestionCount, 'mint-lms' ) ),
																(int) $draftQuestionCount
															);
															?>
														</span>
													<?php endif; ?>
												</li>
											<?php endforeach; ?>
										</ol>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ol>
					</section>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>
</main>
<div class="tipbox" id="mintLvTip" aria-hidden="true"></div>
</div>
