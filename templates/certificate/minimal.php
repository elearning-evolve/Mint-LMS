<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Certificate template variables.

$certificate = isset( $certificate ) && is_array( $certificate ) ? $certificate : array();
$accent      = (string) ( $certificate['accent'] ?? '#5FE6AE' );
?>
<div class="mint-cert-page mint-cert mint-cert--minimal" style="background:#ffffff;color:#0F0E1A;">
	<table width="100%" height="100%" cellpadding="0" cellspacing="0" style="width:100%;height:100%;">
		<tr>
			<td align="center" valign="middle" style="padding:48px 64px;">
				<?php if ( '' !== (string) ( $certificate['logo_src'] ?? '' ) ) : ?>
					<img src="<?php echo esc_attr( (string) $certificate['logo_src'] ); ?>" alt="" style="max-height:52px;max-width:150px;margin-bottom:22px;" />
				<?php endif; ?>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:14px;letter-spacing:3px;color:#5C5C77;"><?php echo esc_html( (string) ( $certificate['title'] ?? '' ) ); ?></div>
				<div style="width:48px;height:2px;background:<?php echo esc_attr( $accent ); ?>;margin:18px auto;"></div>
				<div style="font-family:'Mint Cert Serif', DejaVu Serif, serif;font-size:36px;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['student_name'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:16px;color:#33334A;margin-top:14px;"><?php echo esc_html( (string) ( $certificate['line'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:20px;margin-top:8px;color:#0F0E1A;"><?php echo esc_html( (string) ( $certificate['course_name'] ?? '' ) ); ?></div>
				<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:13px;color:#5C5C77;margin-top:28px;"><?php echo esc_html( (string) ( $certificate['completion_date'] ?? '' ) ); ?></div>
				<div style="margin-top:28px;">
					<?php if ( '' !== (string) ( $certificate['signature_src'] ?? '' ) ) : ?>
						<img src="<?php echo esc_attr( (string) $certificate['signature_src'] ); ?>" alt="" style="max-height:42px;max-width:140px;" /><br />
					<?php endif; ?>
					<span style="font-family:'Mint Cert Script', cursive;font-size:24px;"><?php echo esc_html( (string) ( $certificate['signed_by'] ?? '' ) ); ?></span>
					<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:12px;color:#5C5C77;margin-top:4px;"><?php echo esc_html( (string) ( $certificate['role'] ?? '' ) ); ?></div>
					<div style="font-family:'Mint Cert Sans', DejaVu Sans, sans-serif;font-size:11px;color:#5C5C77;margin-top:10px;"><?php echo esc_html( (string) ( $certificate['certificate_id'] ?? '' ) ); ?></div>
				</div>
			</td>
		</tr>
	</table>
</div>
