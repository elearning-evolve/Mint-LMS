<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Infrastructure\Admin\AiAssistantConnectorStatus;

$card = isset( $card ) && is_array( $card ) ? $card : array();
if ( ! empty( $card['enabled'] ) ) {
	return;
}

$missing     = isset( $card['missing'] ) ? (string) $card['missing'] : '';
$remedy      = isset( $card['remedy'] ) ? (string) $card['remedy'] : '';
$ask         = isset( $card['ask'] ) ? (string) $card['ask'] : '';
$install     = isset( $card['install_url'] ) ? (string) $card['install_url'] : '';
$activate    = isset( $card['activate_url'] ) ? (string) $card['activate_url'] : '';
$plugin_name = isset( $card['plugin_name'] ) ? (string) $card['plugin_name'] : '';
$pop_id      = 'mintlms-ai-req-' . sanitize_html_class( isset( $card['id'] ) ? (string) $card['id'] : 'card' );
?>
<div class="mint-ai-page__notice" role="status">
	<p class="mint-ai-page__missing" id="<?php echo esc_attr( $pop_id ); ?>-text"><?php echo esc_html( $missing ); ?></p>
	<?php if ( AiAssistantConnectorStatus::REMEDY_INSTALL === $remedy && '' !== $install ) : ?>
		<p class="mint-ai-page__gate-action">
			<a
				href="<?php echo esc_url( $install ); ?>"
				class="mint-settings-btn mint-settings-btn--primary thickbox open-plugin-details-modal"
				data-title="<?php echo esc_attr( $plugin_name ); ?>"
			>
				<?php esc_html_e( 'Install now', 'mint-lms' ); ?>
			</a>
		</p>
	<?php elseif ( AiAssistantConnectorStatus::REMEDY_ACTIVATE === $remedy && '' !== $activate ) : ?>
		<p class="mint-ai-page__gate-action">
			<a href="<?php echo esc_url( $activate ); ?>" class="mint-settings-btn mint-settings-btn--primary">
				<?php esc_html_e( 'Activate', 'mint-lms' ); ?>
			</a>
		</p>
	<?php elseif ( AiAssistantConnectorStatus::REMEDY_ASK_ADMIN === $remedy && '' !== $ask ) : ?>
		<p class="mint-ai-page__ask"><?php echo esc_html( $ask ); ?></p>
	<?php endif; ?>
</div>
<div
	class="mint-ai-page__req-pop"
	id="<?php echo esc_attr( $pop_id ); ?>"
	role="tooltip"
	hidden
>
	<?php echo esc_html( $missing ); ?>
</div>
