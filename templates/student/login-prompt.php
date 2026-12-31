<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$message = $message ?? __( 'You need to sign in before you can access this course content.', 'mint-lms' );
?>
<div class="mint-flex mint-min-h-[50vh] mint-items-center mint-justify-center mint-px-4 mint-py-16">
	<div class="lv-card">
		<span class="lv-kicker"><?php esc_html_e( 'Sign in', 'mint-lms' ); ?></span>
		<h2><?php esc_html_e( 'Sign in to continue', 'mint-lms' ); ?></h2>
		<div class="lv-body">
			<p><?php echo esc_html( $message ); ?></p>
		</div>
		<div class="lv-action">
			<a
				href="<?php echo esc_url( wp_login_url( get_permalink() ? get_permalink() : home_url( '/' ) ) ); ?>"
				class="lv-cta mint-no-underline"
			>
				<?php esc_html_e( 'Sign in', 'mint-lms' ); ?>
			</a>
		</div>
	</div>
</div>
