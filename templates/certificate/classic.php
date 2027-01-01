<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Certificate template variables.

$certificate = isset( $certificate ) && is_array( $certificate ) ? $certificate : array();
$accent      = (string) ( $certificate['accent'] ?? '#5FE6AE' );
?>
<div class="mint-cert-page mint-cert mint-cert--classic" style="background:#ffffff;color:#0F0E1A;">
	<table width="100%" cellpadding="0" cellspacing="0" style="width:100%;border:8px solid <?php echo esc_attr( $accent ); ?>;">
		<tr>
			<td align="center" valign="middle" style="padding:24px 36px;border:2px solid #0F0E1A;">
				<?php if ( '' !== (string) ( $certificate['logo_src'] ?? '' ) ) : ?>
					<img src="<?php echo esc_attr( (string) $certificate['logo_src'] ); ?>" alt="" style="max-height:64px;max-width:180px;margin-bottom:16px;" />
				<?php endif; ?>
				<div style="font-family:'Mint Cert Serif', DejaVu Serif, serif;font-size:36px;line-height:1.2;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['title'] ?? '' ) ); ?></div>
				<div style="width:120px;height:3px;background:<?php echo esc_attr( $accent ); ?>;margin:16px auto;"></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:16px;color:#5C5C77;">This certifies that</div>
				<div style="font-family:'Mint Cert Serif', DejaVu Serif, serif;font-size:32px;margin:10px 0;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['student_name'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:16px;color:#33334A;"><?php echo esc_html( (string) ( $certificate['line'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Serif', DejaVu Serif, serif;font-size:22px;margin:10px 0 18px;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['course_name'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:14px;color:#5C5C77;"><?php echo esc_html( (string) ( $certificate['completion_date'] ?? '' ) ); ?></div>
				<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:28px;">
					<tr>
						<td align="center" style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:12px;color:#5C5C77;">
							<?php if ( '' !== (string) ( $certificate['signature_src'] ?? '' ) ) : ?>
								<img src="<?php echo esc_attr( (string) $certificate['signature_src'] ); ?>" alt="" style="max-height:48px;max-width:160px;" /><br />
							<?php endif; ?>
							<span style="font-family:'Mint Cert Script', cursive;font-size:26px;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['signed_by'] ?? '' ) ); ?></span><br />
							<?php echo esc_html( (string) ( $certificate['role'] ?? '' ) ); ?><br />
							<?php echo esc_html( (string) ( $certificate['certificate_id'] ?? '' ) ); ?>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</div>
