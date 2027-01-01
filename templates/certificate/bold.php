<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Certificate template variables.

$certificate = isset( $certificate ) && is_array( $certificate ) ? $certificate : array();
$accent      = (string) ( $certificate['accent'] ?? '#5FE6AE' );
?>
<div class="mint-cert-page mint-cert mint-cert--bold" style="background:#0F0E1A;color:#ffffff;">
	<table width="100%" height="100%" cellpadding="0" cellspacing="0" style="width:100%;height:100%;">
		<tr>
			<td valign="top" style="background:<?php echo esc_attr( $accent ); ?>;padding:22px 36px;color:#0F0E1A;">
				<table width="100%" cellpadding="0" cellspacing="0">
					<tr>
						<td style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:28px;font-weight:bold;"><?php echo esc_html( (string) ( $certificate['title'] ?? '' ) ); ?></td>
						<td align="right">
							<?php if ( '' !== (string) ( $certificate['logo_src'] ?? '' ) ) : ?>
								<img src="<?php echo esc_attr( (string) $certificate['logo_src'] ); ?>" alt="" style="max-height:48px;max-width:140px;" />
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</td>
		</tr>
		<tr>
			<td align="center" valign="middle" style="padding:28px 40px;">
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:15px;color:#CFEFE6;">Awarded to</div>
				<div style="font-family:'Mint Cert Serif', DejaVu Serif, serif;font-size:38px;margin:10px 0;color:#ffffff;"><?php echo esc_html( (string) ( $certificate['student_name'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:16px;color:#E7E4F3;"><?php echo esc_html( (string) ( $certificate['line'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:24px;margin-top:8px;color:<?php echo esc_attr( $accent ); ?>;"><?php echo esc_html( (string) ( $certificate['course_name'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:13px;color:#CFEFE6;margin-top:16px;"><?php echo esc_html( (string) ( $certificate['completion_date'] ?? '' ) ); ?></div>
			</td>
		</tr>
		<tr>
			<td style="padding:0 36px 28px;">
				<table width="100%" cellpadding="0" cellspacing="0">
					<tr>
						<td style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:12px;color:#CFEFE6;"><?php echo esc_html( (string) ( $certificate['certificate_id'] ?? '' ) ); ?></td>
						<td align="right">
							<?php if ( '' !== (string) ( $certificate['signature_src'] ?? '' ) ) : ?>
								<img src="<?php echo esc_attr( (string) $certificate['signature_src'] ); ?>" alt="" style="max-height:42px;max-width:140px;" /><br />
							<?php endif; ?>
							<span style="font-family:'Mint Cert Script', cursive;font-size:26px;color:#ffffff;"><?php echo esc_html( (string) ( $certificate['signed_by'] ?? '' ) ); ?></span><br />
							<span style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:12px;color:#CFEFE6;"><?php echo esc_html( (string) ( $certificate['role'] ?? '' ) ); ?></span>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</div>
