<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Application\Exception\ForbiddenException;

$message     = is_string( $message ?? null ) ? $message : '';
$overviewUrl = $overviewUrl ?? home_url( '/' );
$isLoggedIn  = ! empty( $isLoggedIn );
$loginUrl    = $loginUrl ?? wp_login_url();
$enrollUrl   = $enrollUrl ?? $overviewUrl;
$enrollLabel = is_string( $enrollLabel ?? null ) ? $enrollLabel : '';
$reason      = is_string( $reason ?? null ) && '' !== $reason
	? $reason
	: ForbiddenException::REASON_ENROLLMENT;

$needsEnrollment = ForbiddenException::REASON_ENROLLMENT === $reason;

if ( '' === $message ) {
	switch ( $reason ) {
		case ForbiddenException::REASON_PROGRESSION:
			$message = __( 'Finish the previous lesson first.', 'mint-lms' );
			break;
		case ForbiddenException::REASON_DRIP:
			$message = __( 'This lesson is not available yet.', 'mint-lms' );
			break;
		case ForbiddenException::REASON_EXPIRED:
			$message = __( 'Your access to this course has expired.', 'mint-lms' );
			break;
		case ForbiddenException::REASON_UNAVAILABLE:
			$message = __( 'This lesson is not available.', 'mint-lms' );
			break;
		case ForbiddenException::REASON_CLOSED:
			$message = __( 'You can no longer open lessons in this course.', 'mint-lms' );
			break;
		default:
			$message = __( 'This lesson is part of a course that requires enrollment. Enroll to unlock all lessons.', 'mint-lms' );
			break;
	}
}

$primaryUrl     = $needsEnrollment ? $enrollUrl : $overviewUrl;
$primaryLabel   = $needsEnrollment
	? ( '' !== $enrollLabel ? $enrollLabel : __( 'Enroll for free', 'mint-lms' ) )
	: __( 'Back to course', 'mint-lms' );
$loginIsPrimary = $needsEnrollment && ! $isLoggedIn && __( 'Log in to enroll', 'mint-lms' ) === $primaryLabel;
?>
<div class="mint-flex mint-min-h-[50vh] mint-items-center mint-justify-center mint-px-4 mint-py-16">
	<div class="lv-card">
		<span class="lv-kicker"><?php esc_html_e( 'Locked', 'mint-lms' ); ?></span>
		<h2><?php echo ForbiddenException::REASON_CLOSED === $reason ? esc_html__( 'This course has closed', 'mint-lms' ) : esc_html__( 'This lesson is locked', 'mint-lms' ); ?></h2>
		<div class="lv-body">
			<p role="alert"><?php echo esc_html( $message ); ?></p>
		</div>
		<div class="lv-action">
			<a href="<?php echo esc_url( $primaryUrl ); ?>" class="lv-cta mint-no-underline">
				<?php echo esc_html( $primaryLabel ); ?>
			</a>
			<?php if ( $needsEnrollment && ! $isLoggedIn && ! $loginIsPrimary ) : ?>
				<a href="<?php echo esc_url( $loginUrl ); ?>" class="lv-cta ghost mint-no-underline">
					<?php esc_html_e( 'Sign in', 'mint-lms' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
</div>
