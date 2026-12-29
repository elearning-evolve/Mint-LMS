<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$card = isset( $card ) && is_array( $card ) ? $card : array();
if ( ! empty( $card['enabled'] ) ) {
	return;
}

$missing   = isset( $card['missing'] ) ? (string) $card['missing'] : '';
$notice_id = 'mintlms-ai-req-' . sanitize_html_class( isset( $card['id'] ) ? (string) $card['id'] : 'card' );
?>
<div class="mint-ai-page__notice" role="status">
	<p class="mint-ai-page__missing" id="<?php echo esc_attr( $notice_id ); ?>-text"><?php echo esc_html( $missing ); ?></p>
	<?php require MINTLMS_PATH . 'views/admin/_ai-assistant-remedy.php'; ?>
</div>
