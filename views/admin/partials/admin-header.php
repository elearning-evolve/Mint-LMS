<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

$pageLabel         = $pageLabel ?? '';
$pageLabelHtml     = $pageLabelHtml ?? '';
$headerActions     = $headerActions ?? '';
$showHeaderActions = $showHeaderActions ?? true;
$maxWidthClass     = $maxWidthClass ?? 'mint-max-w-content';
$headerWidth       = $maxWidthClass;
?>
<header class="mint-admin-header">
	<div class="mint-admin-header__inner mint-mx-auto <?php echo esc_attr( $headerWidth ); ?>">
		<div class="mint-admin-brand">
			<div class="mint-admin-brand__mark" aria-hidden="true">
				<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h12M4 10h8M4 14.5h5"/></svg>
			</div>
			<span class="mint-admin-brand__name"><?php esc_html_e( 'Mint LMS', 'mint-lms' ); ?></span>
			<?php if ( '' !== $pageLabelHtml ) : ?>
				<div class="mint-admin-brand__sep" aria-hidden="true"></div>
				<span class="mint-admin-brand__page mint-admin-brand__page--crumb"><?php echo $pageLabelHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Caller-escaped crumb HTML. ?></span>
			<?php elseif ( '' !== $pageLabel ) : ?>
				<div class="mint-admin-brand__sep" aria-hidden="true"></div>
				<span class="mint-admin-brand__page"><?php echo esc_html( $pageLabel ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( $showHeaderActions ) : ?>
			<?php if ( '' !== $headerActions ) : ?>
				<div class="mint-admin-header__actions">
					<?php echo $headerActions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Caller-constructed button markup. ?>
				</div>
			<?php else : ?>
				<div class="mint-admin-header__actions">
					<div
						class="mint-dash-header-search"
						x-data="mintAdminHeaderSearch()"
						@keydown.escape.window="close()"
						@click.outside="close()"
					>
						<label class="mint-relative mint-block">
							<span class="mint-sr-only"><?php esc_html_e( 'Search for lesson, quiz, question or course setting', 'mint-lms' ); ?></span>
							<span class="mint-pointer-events-none mint-absolute mint-left-[13px] mint-top-1/2 mint--translate-y-1/2 mint-text-ink-2" aria-hidden="true">
								<svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="9" r="5.5"/><path d="m13.2 13.2 3 3"/></svg>
							</span>
							<input
								type="search"
								class="mint-search-input mint-h-[38px] mint-min-w-[320px] mint-rounded-md mint-border-[1.5px] mint-border-[#B9B6CE] mint-bg-white mint-py-0 mint-pl-10 mint-pr-[13px] mint-text-[15px] mint-text-ink-2 placeholder:mint-text-ink-2 focus:mint-outline-none"
								placeholder="<?php echo esc_attr__( 'Search for lesson, quiz, question or course setting', 'mint-lms' ); ?>"
								autocomplete="off"
								role="combobox"
								:aria-expanded="open ? 'true' : 'false'"
								aria-controls="mint-admin-header-search-results"
								aria-autocomplete="list"
								x-model="q"
								@input="onInput()"
								@focus="onFocus()"
								@keydown="onKeydown($event)"
							/>
						</label>
						<div
							id="mint-admin-header-search-results"
							class="mint-header-search-results"
							x-show="open"
							x-cloak
							role="listbox"
						>
							<template x-if="loading && !results.length">
								<div class="mint-header-search-results__empty"><?php esc_html_e( 'Searching…', 'mint-lms' ); ?></div>
							</template>
							<template x-if="!loading && !results.length && String(q || '').trim()">
								<div class="mint-header-search-results__empty"><?php esc_html_e( 'No matches', 'mint-lms' ); ?></div>
							</template>
							<template x-for="(item, index) in results" :key="(item.type || 'item') + '-' + (item.id || 0) + '-' + (item.page || '') + '-' + index">
								<button
									type="button"
									class="mint-header-search-results__item"
									role="option"
									:aria-selected="active === index ? 'true' : 'false'"
									:class="{ 'is-active': active === index }"
									@mouseenter="active = index"
									@click="go(item)"
								>
									<span class="mint-header-search-results__title" x-text="item.title"></span>
									<span class="mint-header-search-results__page" x-text="item.page"></span>
								</button>
							</template>
						</div>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</header>
