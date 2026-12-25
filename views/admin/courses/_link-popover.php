<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$mintlms_link_popover_id = isset( $mintlms_link_popover_id ) ? (string) $mintlms_link_popover_id : 'mint-builder-link-popover';
?>
<div
	id="<?php echo esc_attr( $mintlms_link_popover_id ); ?>"
	class="mint-link-popover"
	x-show="linkPopover.open"
	x-cloak
	role="dialog"
	aria-modal="false"
	:aria-label="t('linkActions', 'Link actions')"
	:style="'top:' + linkPopover.top + 'px;left:' + linkPopover.left + 'px'"
	@mousedown.stop
>
	<p class="mint-link-popover__url" :title="linkPopover.url" x-text="linkPopover.url"></p>
	<div class="mint-link-popover__actions">
		<button type="button" class="mint-link-popover__btn" @click="openLinkPopoverUrl()" :aria-label="t('openLink', 'Open link')">
			<?php esc_html_e( 'Open', 'mint-lms' ); ?>
		</button>
		<button type="button" class="mint-link-popover__btn" @click="copyLinkPopoverUrl()" :aria-label="t('copyLink', 'Copy link')">
			<span x-show="!linkPopover.copied"><?php esc_html_e( 'Copy', 'mint-lms' ); ?></span>
			<span x-show="linkPopover.copied" x-cloak><?php esc_html_e( 'Copied', 'mint-lms' ); ?></span>
		</button>
		<button type="button" class="mint-link-popover__btn" @click="editLinkPopover()" :aria-label="t('editLink', 'Edit link')">
			<?php esc_html_e( 'Edit', 'mint-lms' ); ?>
		</button>
		<button type="button" class="mint-link-popover__btn" @click="removeLinkPopover()" :aria-label="t('removeLink', 'Remove link')">
			<?php esc_html_e( 'Remove', 'mint-lms' ); ?>
		</button>
	</div>
</div>
