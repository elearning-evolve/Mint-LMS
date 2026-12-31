<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$message = $message ?? __( 'We couldn\'t load this course. Please try again.', 'mint-lms' );
?>
<div class="mint-flex mint-min-h-[50vh] mint-items-center mint-justify-center mint-px-4 mint-py-16">
	<div class="lv-card">
		<span class="lv-kicker"><?php esc_html_e( 'Error', 'mint-lms' ); ?></span>
		<h2><?php esc_html_e( 'Something went wrong', 'mint-lms' ); ?></h2>
		<div class="lv-body">
			<p role="alert"><?php echo esc_html( $message ); ?></p>
		</div>
		<div class="lv-action">
			<button type="button" class="lv-cta" onclick="window.location.reload()">
				<?php esc_html_e( 'Try again', 'mint-lms' ); ?>
			</button>
		</div>
	</div>
</div>
