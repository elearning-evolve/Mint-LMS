<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Student\Dto\StudentCatalogCourseDto;
use MintLMS\Infrastructure\Ui\MintUi;

/** @var list<StudentCatalogCourseDto> $courses */
$courses       = $courses ?? array();
$courseUrl     = $courseUrl ?? static fn( int $id ): string => home_url( '/' );
$excerptLength = 140;
$pageTitle     = __( 'Courses', 'mint-lms' );
$userName      = '';
require MINTLMS_PATH . 'views/student/partials/student-header.php';
?>

<div class="mint-max-w-content mint-mx-auto mint-px-4 sm:mint-px-6 mint-pb-10">

	<div class="mint-mb-8">
		<h1 class="mint-text-h1 mint-font-semibold mint-text-ink mint-tracking-tight"><?php esc_html_e( 'Courses', 'mint-lms' ); ?></h1>
		<p class="mint-mt-2 mint-text-body mint-text-ink-2"><?php esc_html_e( 'Browse available courses and start learning.', 'mint-lms' ); ?></p>
	</div>

	<?php if ( array() === $courses ) : ?>
		<div class="lv-card">
			<span class="lv-kicker"><?php esc_html_e( 'Courses', 'mint-lms' ); ?></span>
			<div class="lv-body">
				<p><?php esc_html_e( 'No courses are available yet. Check back soon.', 'mint-lms' ); ?></p>
			</div>
		</div>
	<?php else : ?>
		<div class="mint-grid mint-grid-cols-1 sm:mint-grid-cols-2 lg:mint-grid-cols-3 mint-gap-5">
			<?php
			foreach ( $courses as $course ) :
				$initial     = MintUi::courseInitial( $course->title );
				$overviewUrl = $courseUrl( $course->courseId );
				$excerpt     = wp_trim_words( wp_strip_all_tags( $course->description ), 20, '…' );
				if ( '' === $excerpt && strlen( $course->description ) > $excerptLength ) {
					$excerpt = substr( wp_strip_all_tags( $course->description ), 0, $excerptLength ) . '…';
				}
				$fallback = '';
				if ( '' === $excerpt ) {
					$count_parts = array();
					if ( $course->lessonCount > 0 ) {
						$count_parts[] = sprintf(
							/* translators: %d: lesson count */
							_n( '%d lesson', '%d lessons', $course->lessonCount, 'mint-lms' ),
							$course->lessonCount
						);
					}
					if ( $course->quizCount > 0 ) {
						$count_parts[] = sprintf(
							/* translators: %d: quiz count */
							_n( '%d quiz', '%d quizzes', $course->quizCount, 'mint-lms' ),
							$course->quizCount
						);
					}
					$fallback = implode( ' · ', $count_parts );
				}
				?>
				<article class="lv-card">
					<span class="lv-node mint-text-display"><?php echo esc_html( $initial ); ?></span>
					<h2>
						<a href="<?php echo esc_url( $overviewUrl ); ?>" class="mint-no-underline"><?php echo esc_html( $course->title ); ?></a>
					</h2>
					<?php if ( '' !== $excerpt ) : ?>
						<div class="lv-body">
							<p><?php echo esc_html( $excerpt ); ?></p>
						</div>
					<?php elseif ( '' !== $fallback ) : ?>
						<div class="lv-body">
							<p><?php echo esc_html( $fallback ); ?></p>
						</div>
					<?php endif; ?>
					<span class="q-chip"><?php echo esc_html( ucfirst( $course->enrollmentType ) ); ?></span>
					<a href="<?php echo esc_url( $overviewUrl ); ?>" class="lv-cta mint-no-underline">
						<?php esc_html_e( 'View course', 'mint-lms' ); ?>
					</a>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
