<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Certificate template variables.

$certificate = isset( $certificate ) && is_array( $certificate ) ? $certificate : array();
$accent      = (string) ( $certificate['accent'] ?? '#5FE6AE' );
?>
<div class="mint-cert-page mint-cert mint-cert--modern" style="background:#ffffff;color:#0F0E1A;">
	<table width="100%" height="100%" cellpadding="0" cellspacing="0" style="width:100%;height:100%;">
		<tr>
			<td width="18" style="width:18px;background:<?php echo esc_attr( $accent ); ?>;"></td>
			<td valign="middle" style="padding:40px 52px;">
				<table width="100%" cellpadding="0" cellspacing="0">
					<tr>
						<td valign="middle">
							<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:13px;letter-spacing:2px;color:<?php echo esc_attr( $accent ); ?>;">CERTIFICATE</div>
							<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:34px;font-weight:bold;margin-top:8px;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['title'] ?? '' ) ); ?></div>
						</td>
						<td align="right" valign="middle" width="180">
							<?php if ( '' !== (string) ( $certificate['logo_src'] ?? '' ) ) : ?>
								<img src="<?php echo esc_attr( (string) $certificate['logo_src'] ); ?>" alt="" style="max-height:64px;max-width:160px;" />
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<div style="height:2px;background:#E7E4F3;margin:22px 0;"></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:15px;color:#5C5C77;">Awarded to</div>
				<div style="font-family:'Mint Cert Serif', DejaVu Serif, serif;font-size:34px;margin:8px 0;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['student_name'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:16px;color:#33334A;"><?php echo esc_html( (string) ( $certificate['line'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:22px;margin-top:8px;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['course_name'] ?? '' ) ); ?></div>
				<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:36px;">
					<tr>
						<td valign="bottom" style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:13px;color:#5C5C77;">
							<?php echo esc_html( (string) ( $certificate['completion_date'] ?? '' ) ); ?><br />
							<?php echo esc_html( (string) ( $certificate['certificate_id'] ?? '' ) ); ?>
						</td>
						<td align="right" valign="bottom">
							<?php if ( '' !== (string) ( $certificate['signature_src'] ?? '' ) ) : ?>
								<img src="<?php echo esc_attr( (string) $certificate['signature_src'] ); ?>" alt="" style="max-height:46px;max-width:150px;" /><br />
							<?php endif; ?>
							<span style="font-family:'Mint Cert Script', cursive;font-size:26px;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['signed_by'] ?? '' ) ); ?></span><br />
							<span style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:13px;color:#5C5C77;"><?php echo esc_html( (string) ( $certificate['role'] ?? '' ) ); ?></span>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</div>
