<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$certificateHtml = $certificateHtml ?? '';
$downloadUrl     = $downloadUrl ?? '';
?>
<div class="mint-max-w-content mint-mx-auto mint-px-4 sm:mint-px-6 mint-py-8 print:mint-max-w-none print:mint-p-0">
	<div class="mint-mb-6 mint-flex mint-flex-wrap mint-gap-3 print:mint-hidden">
		<?php if ( '' !== $downloadUrl ) : ?>
			<a href="<?php echo esc_url( $downloadUrl ); ?>" class="lv-cta mint-no-underline" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Open printable certificate', 'mint-lms' ); ?>
			</a>
		<?php endif; ?>
		<button type="button" class="lv-cta ghost" onclick="window.print()">
			<?php esc_html_e( 'Print', 'mint-lms' ); ?>
		</button>
	</div>

	<div class="lv-card print:mint-mx-auto print:mint-max-w-[800px]">
		<div class="lv-body">
			<?php echo \MintLMS\Infrastructure\Security\OutputKses::certificate( (string) $certificateHtml ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Allowlisted certificate HTML. ?>
		</div>
	</div>
</div>
