<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;
?>
	<div
		class="mint-confirm"
		x-show="dangerConfirm.open"
		x-cloak
		x-transition.opacity.duration.200ms
		role="presentation"
		@keydown.escape.window="cancelDangerConfirm()"
		@keydown.tab="trapDangerConfirmFocus($event)"
	>
		<div class="mint-confirm__backdrop" @click="cancelDangerConfirm()"></div>
		<div
			id="mint-edit-danger-dialog"
			class="mint-confirm__panel"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-edit-danger-title"
			aria-describedby="mint-edit-danger-body"
			@click.stop
		>
			<button
				type="button"
				class="mint-confirm__close"
				@click="cancelDangerConfirm()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-confirm__top">
				<div class="mint-confirm__icon mint-confirm__icon--warn" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M10 3.5 18 17H2L10 3.5Z" />
						<path d="M10 8v4" />
						<path d="M10 14.5h.01" />
					</svg>
				</div>
				<h2 id="mint-edit-danger-title" class="mint-confirm__title" x-text="dangerConfirm.title"></h2>
			</div>

			<p id="mint-edit-danger-body" class="mint-confirm__body" x-text="dangerConfirm.body"></p>

			<div class="mint-confirm__actions">
				<button
					type="button"
					id="mint-edit-danger-cancel"
					class="mint-confirm__cancel"
					@click="cancelDangerConfirm()"
				>
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button
					type="button"
					class="mint-btn mint-btn--danger"
					@click="acceptDangerConfirm()"
					x-text="dangerConfirm.confirmLabel"
				></button>
			</div>
		</div>
	</div>

	<div
		class="mint-confirm"
		x-show="linkPrompt.open"
		x-cloak
		x-transition.opacity.duration.200ms
		role="presentation"
		@keydown.escape.window="cancelLinkPrompt()"
		@keydown.tab="trapLinkPromptFocus($event)"
	>
		<div class="mint-confirm__backdrop" @click="cancelLinkPrompt()"></div>
		<div
			id="mint-edit-link-dialog"
			class="mint-confirm__panel"
			role="dialog"
			aria-modal="true"
			aria-labelledby="mint-edit-link-title"
			:aria-describedby="linkPrompt.error ? 'mint-edit-link-error' : null"
			@click.stop
		>
			<button
				type="button"
				class="mint-confirm__close"
				@click="cancelLinkPrompt()"
				aria-label="<?php echo esc_attr__( 'Close', 'mint-lms' ); ?>"
			>
				<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
			</button>

			<div class="mint-confirm__top">
				<div class="mint-confirm__icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M8 12.5 12 8.5" />
						<path d="M7 9.2 5.4 10.8a2.5 2.5 0 0 0 3.5 3.5L10.5 12.7" />
						<path d="M13 10.8 14.6 9.2a2.5 2.5 0 0 0-3.5-3.5L9.5 7.3" />
					</svg>
				</div>
				<h2 id="mint-edit-link-title" class="mint-confirm__title" x-text="linkDialogTitle()"><?php esc_html_e( 'Add a link', 'mint-lms' ); ?></h2>
			</div>

			<div class="mint-confirm__field">
				<label class="mint-confirm__field-label" for="mint-edit-link-url"><?php esc_html_e( 'URL', 'mint-lms' ); ?></label>
				<input
					id="mint-edit-link-url"
					class="mint-input"
					type="text"
					inputmode="url"
					autocomplete="url"
					x-model="linkPrompt.value"
					:aria-invalid="linkPrompt.error ? 'true' : 'false'"
					:aria-describedby="linkPrompt.error ? 'mint-edit-link-error' : null"
					@input="linkPrompt.error = false"
					@keydown.enter.prevent="acceptLinkPrompt()"
				/>
				<p
					id="mint-edit-link-error"
					class="mint-confirm__field-error"
					x-show="linkPrompt.error"
					x-cloak
					role="alert"
				><?php esc_html_e( 'Enter a web address that starts with https://', 'mint-lms' ); ?></p>
			</div>

			<div class="mint-confirm__actions">
				<button type="button" class="mint-confirm__cancel" @click="cancelLinkPrompt()">
					<?php esc_html_e( 'Cancel', 'mint-lms' ); ?>
				</button>
				<button type="button" class="mint-confirm__submit" @click="acceptLinkPrompt()" x-text="linkDialogSubmitLabel()">
					<?php esc_html_e( 'Insert link', 'mint-lms' ); ?>
				</button>
			</div>
		</div>
	</div>
