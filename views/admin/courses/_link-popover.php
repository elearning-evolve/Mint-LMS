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
	<p class="mint-link-popover__url" :title="linkPopover.url">
		<svg class="mint-link-popover__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
		<span class="mint-link-popover__url-text" x-text="linkPopover.url"></span>
	</p>
	<div class="mint-link-popover__actions">
		<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary" @click="openLinkPopoverUrl()" :aria-label="t('openLink', 'Open link')">
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 5h5v5"/><path d="M10 14 19 5"/><path d="M19 13v6H5V5h6"/></svg>
			<?php esc_html_e( 'Open', 'mint-lms' ); ?>
		</button>
		<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary" @click="copyLinkPopoverUrl()" :aria-label="t('copyLink', 'Copy link')">
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
			<span x-show="!linkPopover.copied"><?php esc_html_e( 'Copy', 'mint-lms' ); ?></span>
			<span x-show="linkPopover.copied" x-cloak><?php esc_html_e( 'Copied', 'mint-lms' ); ?></span>
		</button>
		<button type="button" class="mint-btn mint-btn--xs mint-btn--secondary" @click="editLinkPopover()" :aria-label="t('editLink', 'Edit link')">
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
			<?php esc_html_e( 'Edit', 'mint-lms' ); ?>
		</button>
		<button type="button" class="mint-btn mint-btn--xs mint-btn--danger-outline" @click="removeLinkPopover()" :aria-label="t('removeLink', 'Remove link')">
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/><path d="m4 4 16 16"/></svg>
			<?php esc_html_e( 'Remove', 'mint-lms' ); ?>
		</button>
	</div>
</div>
