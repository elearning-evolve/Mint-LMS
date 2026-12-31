<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Student\Dto\StudentCourseItemDto;
use MintLMS\Infrastructure\Ui\MintUi;

/** @var list<StudentCourseItemDto> $courses */
$courses    = $courses ?? array();
$filter     = $filter ?? 'all';
$pageUrl    = $pageUrl ?? home_url( '/' );
$playerUrl  = $playerUrl ?? home_url( '/' );
$catalogUrl = is_string( $catalogUrl ?? null ) ? $catalogUrl : '';

$totalCount    = count( $courses );
$finishedCount = 0;
foreach ( $courses as $c ) {
	if ( $c->isComplete ) {
		++$finishedCount;
	}
}

$pageTitle = __( 'My courses', 'mint-lms' );
$userName  = '';
require MINTLMS_PATH . 'views/student/partials/student-header.php';
?>

<div class="mint-max-w-content mint-mx-auto mint-px-4 sm:mint-px-6 mint-pb-10">

	<div class="mint-mb-8">
		<h1 class="mint-text-h1 mint-font-semibold mint-text-ink mint-tracking-tight">
			<?php esc_html_e( 'My courses', 'mint-lms' ); ?>
		</h1>
		<p class="mint-mt-2 mint-text-body mint-text-ink-2">
			<?php
			printf(
				/* translators: 1: total course count, 2: finished course count */
				esc_html__( '%1$d courses · %2$d finished', 'mint-lms' ),
				absint( $totalCount ),
				absint( $finishedCount )
			);
			?>
		</p>
	</div>

	<?php
	$filters = array(
		'all'         => __( 'All', 'mint-lms' ),
		'in_progress' => __( 'In progress', 'mint-lms' ),
		'completed'   => __( 'Completed', 'mint-lms' ),
	);
	?>
	<div class="mint-flex mint-flex-wrap mint-gap-2 mint-mb-7">
		<?php
		foreach ( $filters as $key => $label ) :
			$isActive = $filter === $key;
			?>
			<a
				href="<?php echo esc_url( add_query_arg( 'filter', $key, $pageUrl ) ); ?>"
				class="q-chip mint-no-underline<?php echo $isActive ? ' is-active' : ''; ?>"
				<?php echo $isActive ? 'aria-current="page"' : ''; ?>
			><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</div>

	<?php if ( array() === $courses ) : ?>
		<div class="lv-card">
			<span class="lv-kicker"><?php esc_html_e( 'My courses', 'mint-lms' ); ?></span>
			<div class="lv-body">
				<p><?php esc_html_e( 'No courses found. Enroll in a course to get started.', 'mint-lms' ); ?></p>
			</div>
			<?php if ( '' !== $catalogUrl ) : ?>
				<div class="lv-action">
					<a class="lv-cta mint-no-underline" href="<?php echo esc_url( $catalogUrl ); ?>"><?php esc_html_e( 'Browse courses', 'mint-lms' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="mint-grid mint-grid-cols-1 sm:mint-grid-cols-2 lg:mint-grid-cols-3 mint-gap-5">
			<?php
			foreach ( $courses as $course ) :
				$initial = MintUi::courseInitial( $course->title );
				$pctVal  = (int) round( $course->progressPct );
				$isDone  = $course->isComplete;

				$targetLesson = $isDone
					? $course->firstLessonId
					: ( $course->lastLessonId ?? $course->firstLessonId );
				$actionArgs   = array();
				if ( $course->courseId > 0 ) {
					$actionArgs['mint_course']    = (string) $course->courseId;
					$actionArgs['mintlms_course'] = (string) $course->courseId;
				}
				if ( $targetLesson ) {
					$actionArgs['mint_lesson'] = (string) $targetLesson;
				}
				$actionUrl = array() === $actionArgs ? $playerUrl : add_query_arg( $actionArgs, $playerUrl );

				$ctaLabel = $isDone ? __( 'Review course', 'mint-lms' ) : __( 'Continue', 'mint-lms' );
				$btnClass = $isDone ? 'lv-cta ghost mint-no-underline' : 'lv-cta mint-no-underline';
				?>
				<article class="lv-card">
					<span class="lv-kicker mint-text-display"><?php echo esc_html( $initial ); ?></span>
					<?php if ( $isDone ) : ?>
						<span class="q-chip"><?php esc_html_e( 'Completed', 'mint-lms' ); ?></span>
					<?php endif; ?>
					<h2><?php echo esc_html( $course->title ); ?></h2>
					<span class="q-chip"><?php echo esc_html( $course->enrollmentType ); ?></span>
					<div class="lv-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) absint( $pctVal ) ); ?>" aria-label="<?php echo esc_attr( $course->title ); ?>">
						<i style="width: <?php echo esc_attr( (string) absint( $pctVal ) ); ?>%"></i>
					</div>
					<div class="lv-action">
						<a href="<?php echo esc_url( $actionUrl ); ?>" class="<?php echo esc_attr( $btnClass ); ?>">
							<?php echo esc_html( $ctaLabel ); ?>
						</a>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
