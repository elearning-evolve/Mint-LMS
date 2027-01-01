<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View partial.

use MintLMS\Infrastructure\Admin\SettingsSurface;

/** @var string $inputClass */
?>
		<nav class="mint-cs-crumb" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'mint-lms' ); ?>">
			<a :href="coursesDashboardUrl()" @click="rememberCoursesTab(form.status)"><?php esc_html_e( 'Courses', 'mint-lms' ); ?></a>
			<svg width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#5C5C77" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4.5 5.5 5.5L8 15.5"/></svg>
			<span x-text="form.title || t('untitled')"></span>
		</nav>

		<h1 class="mint-cs-title"><?php esc_html_e( 'Course settings', 'mint-lms' ); ?></h1>

		<div class="mint-cs-layout">
			<aside class="mint-cs-sidenav" aria-label="<?php echo esc_attr__( 'Settings sections', 'mint-lms' ); ?>">
				<div class="mint-cs-sidenav__kicker"><?php esc_html_e( 'Sections', 'mint-lms' ); ?></div>
				<a
					href="#mint-cs-join"
					class="mint-cs-sidenav__link"
					:class="settingsNavId === 'join' ? 'is-on' : ''"
					@click="goSettingsSection('join', $event)"
				><span class="mint-cs-sidenav__num" aria-hidden="true">1</span><?php esc_html_e( 'How students join', 'mint-lms' ); ?></a>
				<a
					href="#mint-cs-students"
					class="mint-cs-sidenav__link"
					:class="settingsNavId === 'students' ? 'is-on' : ''"
					@click="goSettingsSection('students', $event)"
				><span class="mint-cs-sidenav__num" aria-hidden="true">2</span><?php esc_html_e( 'Course students', 'mint-lms' ); ?></a>
				<a
					href="#mint-cs-display"
					class="mint-cs-sidenav__link"
					:class="settingsNavId === 'display' ? 'is-on' : ''"
					@click="goSettingsSection('display', $event)"
				><span class="mint-cs-sidenav__num" aria-hidden="true">3</span><?php esc_html_e( 'Display and content', 'mint-lms' ); ?></a>
				<a
					href="#mint-cs-access"
					class="mint-cs-sidenav__link"
					:class="settingsNavId === 'access' ? 'is-on' : ''"
					@click="goSettingsSection('access', $event)"
				><span class="mint-cs-sidenav__num" aria-hidden="true">4</span><?php esc_html_e( 'Access settings', 'mint-lms' ); ?></a>
				<a
					href="#mint-cs-rewards"
					class="mint-cs-sidenav__link"
					:class="settingsNavId === 'rewards' ? 'is-on' : ''"
					@click="goSettingsSection('rewards', $event)"
				><span class="mint-cs-sidenav__num" aria-hidden="true">5</span><?php esc_html_e( 'Rewards', 'mint-lms' ); ?></a>
				<a
					href="#mint-cs-flow"
					class="mint-cs-sidenav__link"
					:class="settingsNavId === 'flow' ? 'is-on' : ''"
					@click="goSettingsSection('flow', $event)"
				><span class="mint-cs-sidenav__num" aria-hidden="true">6</span><?php esc_html_e( 'Lesson flow', 'mint-lms' ); ?></a>
				<div class="mint-cs-sidenav__foot">
					<strong><?php esc_html_e( 'Changes apply on save', 'mint-lms' ); ?></strong>
					<?php esc_html_e( 'Students see new access rules right away.', 'mint-lms' ); ?>
				</div>
			</aside>

			<div class="mint-cs-main">
		<form class="mint-cs-form" @submit.prevent="save()">

			<!-- How students join -->
			<section id="mint-cs-join" class="mint-cs-card" data-mint-cs-section="join">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">1</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'How students join', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Choose how students get into this course', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body mint-cs-card__body--join">
					<div class="mint-cs-field-label"><?php esc_html_e( 'Joining method', 'mint-lms' ); ?></div>
					<div class="mint-cs-choices">
						<button type="button" class="mint-cs-choice" :class="form.enrollmentType === 'open' ? 'is-selected' : ''" @click="form.enrollmentType = 'open'">
							<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
							<span class="mint-cs-choice__copy">
								<span class="mint-cs-choice__label"><?php esc_html_e( 'Open to everyone', 'mint-lms' ); ?></span>
								<span class="mint-cs-choice__desc"><?php esc_html_e( 'Anyone can open this course. No sign-up or login is needed.', 'mint-lms' ); ?></span>
							</span>
						</button>
						<button type="button" class="mint-cs-choice" :class="form.enrollmentType === 'free' ? 'is-selected' : ''" @click="form.enrollmentType = 'free'">
							<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
							<span class="mint-cs-choice__copy">
								<span class="mint-cs-choice__label"><?php esc_html_e( 'Free sign-up', 'mint-lms' ); ?></span>
								<span class="mint-cs-choice__desc"><?php esc_html_e( 'Students create a free account and join with one click. They must log in to see the lessons.', 'mint-lms' ); ?></span>
							</span>
						</button>
						<button type="button" class="mint-cs-choice" :class="form.enrollmentType === 'paid' ? 'is-selected' : ''" @click="form.enrollmentType = 'paid'">
							<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
							<span class="mint-cs-choice__copy">
								<span class="mint-cs-choice__label"><?php esc_html_e( 'One-time payment', 'mint-lms' ); ?></span>
								<span class="mint-cs-choice__desc"><?php esc_html_e( 'Students pay once, through Stripe or PayPal, and keep access.', 'mint-lms' ); ?></span>
							</span>
						</button>
						<div x-show="form.enrollmentType === 'paid'" x-cloak class="mint-cs-nested">
							<div class="mint-cs-nested-row">
								<div class="mint-cs-nested-row__label"><?php esc_html_e( 'Price', 'mint-lms' ); ?></div>
								<div class="mint-cs-nested-row__tip" aria-hidden="true"></div>
								<div class="mint-cs-nested-row__control mint-cs-nested-row__control--row">
									<input
										id="mint-wc-price"
										type="text"
										inputmode="decimal"
										class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--sm"
										x-model="wcPrice"
										placeholder="29.00"
									/>
									<button
										type="button"
										class="mint-cs-btn-mint"
										:disabled="creatingProduct || !wcPrice || !woocommerceAvailable"
										@click="createWooProduct()"
									>
										<span x-text="commerce.productId ? t('updateProduct') : t('createProduct')"></span>
									</button>
									<template x-if="commerce.editUrl">
										<a :href="commerce.editUrl" target="_blank" rel="noopener noreferrer" class="mint-cs-link"><?php esc_html_e( 'Edit in WooCommerce', 'mint-lms' ); ?></a>
									</template>
								</div>
							</div>
							<p x-show="!woocommerceAvailable" x-cloak class="mint-cs-error"><?php esc_html_e( 'WooCommerce is not active.', 'mint-lms' ); ?></p>
							<p x-show="commerce.productId" x-cloak class="mint-cs-hint">
								<span><?php esc_html_e( 'Linked product #', 'mint-lms' ); ?></span><span x-text="commerce.productId"></span>
							</p>
						</div>
						<button type="button" class="mint-cs-choice" :class="form.enrollmentType === 'manual' ? 'is-selected' : ''" @click="form.enrollmentType = 'manual'">
							<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
							<span class="mint-cs-choice__copy">
								<span class="mint-cs-choice__label"><?php esc_html_e( 'Invite only', 'mint-lms' ); ?></span>
								<span class="mint-cs-choice__desc"><?php esc_html_e( 'Only you can add students, by hand, in a group, or through a shop or membership. No join button is shown unless you add a link.', 'mint-lms' ); ?></span>
							</span>
						</button>
					</div>
				</div>
			</section>

			<!-- Enroll site users -->
			<?php
			$mint_cs_enroll_json = wp_json_encode(
				array(
					'courseId'     => (int) $courseId,
					'canListUsers' => current_user_can( 'list_users' ),
				)
			);
			if ( ! is_string( $mint_cs_enroll_json ) ) {
				$mint_cs_enroll_json = '{}';
			}
			$mint_cs_enroll_placeholder = current_user_can( 'list_users' )
				? __( 'Search by name or email…', 'mint-lms' )
				: __( 'Search by name, or type a full email…', 'mint-lms' );
			?>
			<section id="mint-cs-students" class="mint-cs-card" data-mint-cs-section="students" x-data="mintCourseSettingsEnroll(<?php echo esc_attr( $mint_cs_enroll_json ); ?>)">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">2</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'Course Students', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Move people into Assigned to enroll them in this course. Move them back to remove access.', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body">
					<div class="mint-assign" :class="busy ? 'is-busy' : ''">
						<div class="mint-assign__col">
							<div class="mint-assign__col-head">
								<span><?php esc_html_e( 'People you can assign', 'mint-lms' ); ?></span>
								<span class="mint-assign__count" x-text="availableUsers().length">0</span>
							</div>
							<input
								type="search"
								class="mint-assign__search"
								placeholder="<?php echo esc_attr( $mint_cs_enroll_placeholder ); ?>"
								autocomplete="off"
								x-model="leftQuery"
							/>
							<ul class="mint-assign__list" role="listbox" aria-multiselectable="true">
								<template x-if="filteredAvailable().length === 0">
									<li class="mint-assign__empty" x-text="availableEmptyLabel()"></li>
								</template>
								<template x-for="user in filteredAvailable()" :key="'avail-' + user.id">
									<li
										class="mint-assign__item"
										role="option"
										:class="isLeftSelected(user.id) ? 'is-selected' : ''"
										@click="toggleLeft(user.id)"
										@dblclick.prevent="assignOne(user)"
										x-text="userLabel(user)"
									></li>
								</template>
							</ul>
						</div>
						<div class="mint-assign__actions">
							<span
								class="mint-assign__arrow-wrap"
								:data-tip="selectedLeft.length ? '<?php echo esc_js( __( 'Assign selected users', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'First select a user from the table', 'mint-lms' ) ); ?>'"
							>
								<button type="button" class="mint-assign__arrow" :disabled="busy || selectedLeft.length === 0" @click="assignSelected()" :aria-label="selectedLeft.length ? '<?php echo esc_js( __( 'Assign selected users', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'First select a user from the table', 'mint-lms' ) ); ?>'">
									<svg class="mint-assign__arrow-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
										<path d="M4 12h14M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
									</svg>
								</button>
							</span>
							<span
								class="mint-assign__arrow-wrap"
								:data-tip="selectedRight.length ? '<?php echo esc_js( __( 'Remove selected users', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'First select an assigned user from the table', 'mint-lms' ) ); ?>'"
							>
								<button type="button" class="mint-assign__arrow" :disabled="busy || selectedRight.length === 0" @click="unassignSelected()" :aria-label="selectedRight.length ? '<?php echo esc_js( __( 'Remove selected users', 'mint-lms' ) ); ?>' : '<?php echo esc_js( __( 'First select an assigned user from the table', 'mint-lms' ) ); ?>'">
									<svg class="mint-assign__arrow-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
										<path d="M20 12H6M11 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
									</svg>
								</button>
							</span>
						</div>
						<div class="mint-assign__col">
							<div class="mint-assign__col-head">
								<span><?php esc_html_e( 'Assigned course users', 'mint-lms' ); ?></span>
								<span class="mint-assign__count" x-text="assignedUsers.length">0</span>
							</div>
							<input
								type="search"
								class="mint-assign__search"
								placeholder="<?php echo esc_attr__( 'Search assigned course users…', 'mint-lms' ); ?>"
								autocomplete="off"
								x-model="rightQuery"
							/>
							<ul class="mint-assign__list" role="listbox" aria-multiselectable="true">
								<template x-if="filteredAssigned().length === 0">
									<li class="mint-assign__empty"><?php esc_html_e( 'No students assigned yet.', 'mint-lms' ); ?></li>
								</template>
								<template x-for="user in filteredAssigned()" :key="'asgn-' + user.id">
									<li
										class="mint-assign__item"
										role="option"
										:class="isRightSelected(user.id) ? 'is-selected' : ''"
										@click="toggleRight(user.id)"
										@dblclick.prevent="unassignOne(user)"
										x-text="userLabel(user)"
									></li>
								</template>
							</ul>
						</div>
					</div>
				</div>
			</section>

			<!-- Display and content options -->
			<section id="mint-cs-display" class="mint-cs-card" data-mint-cs-section="display">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">3</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'Display and content options', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Choose what students see on the course page', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body mint-cs-card__body--rows">
					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Course materials', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Add notes, links or downloads to the course page', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-row__main">
								<div class="mint-cs-toggle-line">
									<button
										type="button"
										class="mint-cs-toggle"
										:class="display.materialsEnabled ? 'is-on' : ''"
										role="switch"
										:aria-checked="display.materialsEnabled ? 'true' : 'false'"
										@click="toggleMaterialsEnabled()"
									><span class="mint-cs-toggle__knob"></span></button>
									<span class="mint-cs-toggle-hint"><?php esc_html_e( 'Any content added below is displayed on the main Course page', 'mint-lms' ); ?></span>
								</div>
								<div x-show="display.materialsEnabled" x-cloak class="mint-cs-materials">
									<div class="mint-cs-materials__actions">
										<button type="button" class="mint-cs-materials__add-media" @click="addMediaToMaterials()">
											<svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="3.5" width="15" height="13" rx="3"/><circle cx="7" cy="8" r="1.4"/><path d="m4 14 4-3.5 3 2 4.5-4"/></svg>
											<?php esc_html_e( 'Add media', 'mint-lms' ); ?>
										</button>
										<div class="mint-cs-materials__view-toggle">
											<button
												type="button"
												class="mint-cs-materials__view-btn"
												:class="materialsEditorView === 'visual' ? 'is-active' : ''"
												@click="setMaterialsEditorView('visual')"
											><?php esc_html_e( 'Visual', 'mint-lms' ); ?></button>
											<button
												type="button"
												class="mint-cs-materials__view-btn"
												:class="materialsEditorView === 'code' ? 'is-active' : ''"
												@click="setMaterialsEditorView('code')"
											><?php esc_html_e( 'Code', 'mint-lms' ); ?></button>
										</div>
									</div>

									<div
										class="mint-cs-materials__frame"
										:class="materialsEditorView === 'code' ? 'is-code' : 'is-visual'"
									>
										<div
											class="mint-cs-materials__toolbar"
											x-show="materialsEditorView === 'visual'"
											x-cloak
											@click.outside="materialsFormatMenuOpen = false"
											@mousedown.prevent
										>
											<div class="mint-cs-materials__format">
												<button
													type="button"
													class="mint-cs-materials__format-trigger"
													@click="materialsFormatMenuOpen = !materialsFormatMenuOpen"
													:aria-expanded="materialsFormatMenuOpen ? 'true' : 'false'"
												>
													<span x-text="materialsFormatLabel"></span>
													<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8 10 12.5 14.5 8"/></svg>
												</button>
												<div class="mint-cs-materials__format-menu" x-show="materialsFormatMenuOpen" x-cloak>
													<template x-for="option in materialsFormatOptions" :key="'mat-fmt-' + option.value">
														<button
															type="button"
															class="mint-cs-materials__format-option"
															:class="materialsFormatLabel === option.label ? 'is-active' : ''"
															@click="applyMaterialsFormat(option)"
															x-text="option.label"
														></button>
													</template>
												</div>
											</div>
											<span class="mint-cs-materials__toolbar-divider" aria-hidden="true"></span>
											<button type="button" class="mint-cs-materials__tool" style="font-weight:700" @click="runMaterialsCommand('bold')" :title="t('bold')">B</button>
											<button type="button" class="mint-cs-materials__tool" style="font-weight:500;font-style:italic" @click="runMaterialsCommand('italic')" :title="t('italic')">I</button>
											<button type="button" class="mint-cs-materials__tool" @click="runMaterialsCommand('InsertUnorderedList')" :title="t('bulletList')">•</button>
											<button type="button" class="mint-cs-materials__tool" @click="runMaterialsCommand('InsertOrderedList')" :title="t('numberedList')">1.</button>
											<button type="button" class="mint-cs-materials__tool" :class="materialsLink ? 'is-active' : ''" :aria-pressed="materialsLink ? 'true' : 'false'" @click="insertMaterialsLink()" :title="materialsLink && materialsLinkUrl ? materialsLinkUrl : t('link')">🔗</button>
										</div>
										<div
											class="mint-cs-materials__toolbar mint-cs-materials__toolbar--code"
											x-show="materialsEditorView === 'code'"
											x-cloak
											@mousedown.prevent
										>
											<template x-for="tag in materialsCodeTags" :key="'mat-code-' + tag">
												<button type="button" class="mint-cs-materials__code-chip" @click="insertMaterialsCodeTag(tag)" x-text="tag"></button>
											</template>
										</div>
										<div
											id="mint_course_materials_visual"
											class="mint-cs-materials__visual"
											contenteditable="true"
											role="textbox"
											aria-multiline="true"
											x-show="materialsEditorView === 'visual'"
											x-cloak
											@input="onMaterialsVisualInput(); refreshMaterialsLinkMark()"
											@blur="onMaterialsVisualInput()"
											@keyup="refreshMaterialsLinkMark()"
											@mouseup="refreshMaterialsLinkMark()"
											:data-placeholder="t('materialsPlaceholder')"
										></div>
										<textarea
											id="mint_course_materials_code"
											class="mint-cs-materials__code"
											rows="8"
											x-show="materialsEditorView === 'code'"
											x-cloak
											@input="onMaterialsCodeInput($event)"
											:placeholder="t('materialsPlaceholder')"
										></textarea>
									</div>
									<div class="mint-cs-materials__save">
										<button
											type="button"
											class="mint-btn mint-btn--secondary"
											@click="saveMaterials()"
											:disabled="materialsSaving || saving"
										>
											<span x-show="!materialsSaving && materialsSaveStatus !== 'saved'"><?php esc_html_e( 'Save materials', 'mint-lms' ); ?></span>
											<span x-show="materialsSaving" x-cloak><?php esc_html_e( 'Saving…', 'mint-lms' ); ?></span>
											<span x-show="!materialsSaving && materialsSaveStatus === 'saved'" x-cloak><?php esc_html_e( 'Saved', 'mint-lms' ); ?></span>
										</button>
									</div>
								</div>
							</div>
						</div>
					</div>

					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Who can see the lesson list', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Control whether people can see what is inside before they enroll', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-choices">
								<button type="button" class="mint-cs-choice" :class="display.lessonListVisibility === 'everyone' ? 'is-selected' : ''" @click="display.lessonListVisibility = 'everyone'">
									<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
									<span class="mint-cs-choice__copy">
										<span class="mint-cs-choice__label"><?php esc_html_e( 'Everyone', 'mint-lms' ); ?></span>
										<span class="mint-cs-choice__desc"><?php esc_html_e( 'Anyone who opens the course page can see the list of lessons.', 'mint-lms' ); ?></span>
									</span>
								</button>
								<button type="button" class="mint-cs-choice" :class="display.lessonListVisibility === 'enrolled' ? 'is-selected' : ''" @click="display.lessonListVisibility = 'enrolled'">
									<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
									<span class="mint-cs-choice__copy">
										<span class="mint-cs-choice__label"><?php esc_html_e( 'Only students who enrolled', 'mint-lms' ); ?></span>
										<span class="mint-cs-choice__desc"><?php esc_html_e( 'The lesson list stays hidden until a student enrolls.', 'mint-lms' ); ?></span>
									</span>
								</button>
							</div>
						</div>
					</div>

					<?php if ( SettingsSurface::enabled( 'course.pagination' ) ) : ?>
					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Split long lists into pages', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Useful when your course has many lessons', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-row__main">
								<div class="mint-cs-toggle-line">
									<button
										type="button"
										class="mint-cs-toggle"
										:class="display.paginationEnabled ? 'is-on' : ''"
										role="switch"
										:aria-checked="display.paginationEnabled ? 'true' : 'false'"
										@click="display.paginationEnabled = !display.paginationEnabled"
									><span class="mint-cs-toggle__knob"></span></button>
									<span class="mint-cs-toggle-hint" x-text="display.paginationEnabled ? t('paginationOn') : t('paginationOff')"></span>
								</div>
								<div x-show="display.paginationEnabled" x-cloak class="mint-cs-nested mint-cs-nested--tight">
									<div class="mint-cs-inline-field">
										<span class="mint-cs-inline-field__label"><?php esc_html_e( 'Lessons', 'mint-lms' ); ?></span>
										<input type="number" min="1" max="100" class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--xs" x-model.number="display.lessonsPerPage" />
										<span class="mint-cs-toggle-hint"><?php esc_html_e( 'per page', 'mint-lms' ); ?></span>
									</div>
									<div class="mint-cs-inline-field">
										<span class="mint-cs-inline-field__label"><?php esc_html_e( 'Lesson groups', 'mint-lms' ); ?></span>
										<input type="number" min="1" max="100" class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--xs" x-model.number="display.groupsPerPage" />
										<span class="mint-cs-toggle-hint"><?php esc_html_e( 'per page', 'mint-lms' ); ?></span>
									</div>
								</div>
							</div>
						</div>
					</div>
					<?php endif; ?>

					<?php if ( SettingsSurface::enabled( 'course.completion_redirect' ) ) : ?>
					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'When a student finishes', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Choose where students go after completing the course', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-row__main">
								<input
									type="url"
									class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--md"
									x-model="display.completionRedirect"
									:placeholder="t('completionRedirectPh')"
								/>
								<p class="mint-cs-field-hint"><?php esc_html_e( 'Pick a page, for example a “Congratulations” page. Leave it empty to stay on the course.', 'mint-lms' ); ?></p>
							</div>
						</div>
					</div>
					<?php endif; ?>
				</div>
			</section>

			<!-- Access settings -->
			<section id="mint-cs-access" class="mint-cs-card" data-mint-cs-section="access">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">4</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'Access settings', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Set what students must do before joining, and how long they keep access', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body mint-cs-card__body--rows">
					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'What students need before joining', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Choose if students must finish something before they can join', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-choices">
								<button type="button" class="mint-cs-choice" :class="!form.prerequisitesEnabled ? 'is-selected' : ''" @click="form.prerequisitesEnabled = false">
									<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
									<span class="mint-cs-choice__copy">
										<span class="mint-cs-choice__label"><?php esc_html_e( 'Nothing needed. Anyone can join.', 'mint-lms' ); ?></span>
										<span class="mint-cs-choice__desc"><?php esc_html_e( 'Students can join this course without finishing anything first.', 'mint-lms' ); ?></span>
									</span>
								</button>
								<button type="button" class="mint-cs-choice" :class="form.prerequisitesEnabled ? 'is-selected' : ''" @click="form.prerequisitesEnabled = true">
									<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
									<span class="mint-cs-choice__copy">
										<span class="mint-cs-choice__label"><?php esc_html_e( 'Finish other courses first', 'mint-lms' ); ?></span>
										<span class="mint-cs-choice__desc"><?php esc_html_e( 'Students must complete the courses you pick below before they can join.', 'mint-lms' ); ?></span>
									</span>
								</button>
								<div x-show="form.prerequisitesEnabled" x-cloak class="mint-cs-nested">
									<div class="mint-cs-nested-block">
										<div class="mint-cs-nested-block__label"><?php esc_html_e( 'How many must they finish?', 'mint-lms' ); ?></div>
										<div class="mint-cs-choices">
											<button type="button" class="mint-cs-choice" :class="form.prerequisiteCompare === 'ANY' ? 'is-selected' : ''" @click="form.prerequisiteCompare = 'ANY'">
												<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
												<span class="mint-cs-choice__copy">
													<span class="mint-cs-choice__label"><?php esc_html_e( 'Any one of them', 'mint-lms' ); ?></span>
													<span class="mint-cs-choice__desc"><?php esc_html_e( 'Finishing just one of the selected courses is enough.', 'mint-lms' ); ?></span>
												</span>
											</button>
											<button type="button" class="mint-cs-choice" :class="form.prerequisiteCompare === 'ALL' ? 'is-selected' : ''" @click="form.prerequisiteCompare = 'ALL'">
												<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
												<span class="mint-cs-choice__copy">
													<span class="mint-cs-choice__label"><?php esc_html_e( 'All of them', 'mint-lms' ); ?></span>
													<span class="mint-cs-choice__desc"><?php esc_html_e( 'Students must finish every selected course.', 'mint-lms' ); ?></span>
												</span>
											</button>
										</div>
									</div>
									<div class="mint-cs-nested-block">
										<div class="mint-cs-nested-block__label"><?php esc_html_e( 'Courses to finish', 'mint-lms' ); ?></div>
										<div class="mint-cs-prereq-list">
											<template x-for="course in prerequisiteChoices" :key="course.id">
												<button
													type="button"
													class="mint-cs-prereq"
													:class="isPrerequisiteSelected(course.id) ? 'is-selected' : ''"
													@click="togglePrerequisite(course.id)"
												>
													<span class="mint-cs-prereq__check" aria-hidden="true">
														<svg x-show="isPrerequisiteSelected(course.id)" width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5 8 14 15.5 5.5"/></svg>
													</span>
													<span x-text="course.title"></span>
												</button>
											</template>
											<p x-show="prerequisiteChoices.length === 0" class="mint-cs-hint"><?php esc_html_e( 'No other courses yet.', 'mint-lms' ); ?></p>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>

					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Limit how long students keep access', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Access can end automatically after a number of days', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-row__main">
								<div class="mint-cs-toggle-line">
									<button
										type="button"
										class="mint-cs-toggle"
										:class="form.expireAccess ? 'is-on' : ''"
										role="switch"
										:aria-checked="form.expireAccess ? 'true' : 'false'"
										@click="form.expireAccess = !form.expireAccess"
									><span class="mint-cs-toggle__knob"></span></button>
									<span class="mint-cs-toggle-hint" x-text="form.expireAccess ? t('accessEndsAfterDays') : t('accessNoTimeLimit')"></span>
								</div>
								<div x-show="form.expireAccess" x-cloak class="mint-cs-nested mint-cs-nested--tight">
									<div class="mint-cs-inline-field">
										<span class="mint-cs-inline-field__label"><?php esc_html_e( 'Access lasts', 'mint-lms' ); ?></span>
										<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Counted from the day the student joins', 'mint-lms' ); ?>">?</span>
										<input
											id="mint-expire-days"
											type="number"
											min="1"
											max="3650"
											class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--xs"
											x-model.number="form.expireAccessDays"
										/>
										<span class="mint-cs-toggle-hint"><?php esc_html_e( 'days', 'mint-lms' ); ?></span>
									</div>
								</div>
							</div>
						</div>
					</div>

					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Course opens on', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Students can’t join before this date. Leave empty to open right away', 'mint-lms' ); ?>">?</span>
							<input id="mint-access-start" type="date" class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--date" x-model="form.accessStartAt" />
						</div>
					</div>

					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Course closes on', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'After this date nobody can join, and enrolled students can no longer open lessons.', 'mint-lms' ); ?>">?</span>
							<input id="mint-access-end" type="date" class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--date" x-model="form.accessEndAt" />
						</div>
					</div>

					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Maximum students', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'The most students who can join. Use 0 for no limit', 'mint-lms' ); ?>">?</span>
							<input
								type="number"
								min="0"
								class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--xs"
								x-model.number="form.seatLimit"
							/>
						</div>
					</div>
				</div>
			</section>

			<!-- Rewards -->
			<section id="mint-cs-rewards" class="mint-cs-card" data-mint-cs-section="rewards">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">5</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'Rewards for finishing', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Choose what students receive when they complete this course', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body mint-cs-card__body--rows">
					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Certificate', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Students can download this certificate once they finish the course', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-row__main">
								<div class="mint-cs-select" @click.outside="certMenuOpen = false" @keydown.escape="certMenuOpen = false">
									<button
										type="button"
										class="mint-cs-select__btn"
										@click="certMenuOpen = !certMenuOpen"
										@keydown.arrow-down.prevent="certMenuOpen = true; $nextTick(() => $el.parentElement.querySelector('.mint-cs-select__option')?.focus())"
										:class="certMenuOpen ? 'is-open' : ''"
										:aria-expanded="certMenuOpen ? 'true' : 'false'"
										aria-haspopup="listbox"
									>
										<span x-text="certificateLabel()"></span>
										<svg width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="#0F0E1A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" :style="{ transform: 'rotate(' + (certMenuOpen ? 180 : 0) + 'deg)' }"><path d="m5 8 5 5 5-5"/></svg>
									</button>
									<div class="mint-cs-select__menu" x-show="certMenuOpen" x-cloak role="listbox">
										<button type="button" role="option" class="mint-cs-select__option" :aria-selected="!optionOn('certificate') ? 'true' : 'false'" :class="!optionOn('certificate') ? 'is-selected' : ''" @click="setCertificate(false); certMenuOpen = false" @keydown.arrow-down.prevent="$el.nextElementSibling && $el.nextElementSibling.focus()" @keydown.arrow-up.prevent="$el.previousElementSibling ? $el.previousElementSibling.focus() : $el.parentElement.previousElementSibling.focus()"><?php esc_html_e( 'No certificate', 'mint-lms' ); ?></button>
										<button type="button" role="option" class="mint-cs-select__option" :aria-selected="optionOn('certificate') ? 'true' : 'false'" :class="optionOn('certificate') ? 'is-selected' : ''" @click="setCertificate(true); certMenuOpen = false" @keydown.arrow-down.prevent="$el.nextElementSibling && $el.nextElementSibling.focus()" @keydown.arrow-up.prevent="$el.previousElementSibling ? $el.previousElementSibling.focus() : $el.parentElement.previousElementSibling.focus()"><?php esc_html_e( 'Course completion certificate', 'mint-lms' ); ?></button>
									</div>
								</div>
								<p class="mint-cs-field-hint"><?php esc_html_e( 'Pick a certificate to give students when they finish. Leave it empty to give none.', 'mint-lms' ); ?></p>
							</div>
						</div>
					</div>

					<?php if ( SettingsSurface::enabled( 'course.points_on_complete' ) ) : ?>
					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Points for finishing', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Points are added to the student’s total when they complete the course', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-row__main">
								<div class="mint-cs-inline-field">
									<input type="number" min="0" class="<?php echo esc_attr( $inputClass ); ?> mint-cs-input--xs" x-model.number="display.pointsOnComplete" placeholder="0" />
									<span class="mint-cs-toggle-hint"><?php esc_html_e( 'point(s)', 'mint-lms' ); ?></span>
								</div>
								<p class="mint-cs-field-hint"><?php esc_html_e( 'Students earn this many points when they finish. Leave empty for none.', 'mint-lms' ); ?></p>
							</div>
						</div>
					</div>
					<?php endif; ?>
				</div>
			</section>

			<!-- Progression / Lesson flow -->
			<section id="mint-cs-flow" class="mint-cs-card" data-mint-cs-section="flow">
				<header class="mint-cs-card__head">
					<span class="mint-cs-card__num" aria-hidden="true">6</span>
					<div class="mint-cs-card__head-text">
						<div class="mint-cs-card__title"><?php esc_html_e( 'How students move through the course', 'mint-lms' ); ?></div>
						<div class="mint-cs-card__sub"><?php esc_html_e( 'Choose if students follow your lesson order or explore on their own', 'mint-lms' ); ?></div>
					</div>
				</header>
				<div class="mint-cs-card__body mint-cs-card__body--rows">
					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Lesson order', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Choose how students move through your lessons', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-choices">
								<button type="button" class="mint-cs-choice" :class="form.progression === 'linear' ? 'is-selected' : ''" @click="form.progression = 'linear'">
									<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
									<span class="mint-cs-choice__copy">
										<span class="mint-cs-choice__label"><?php esc_html_e( 'Step by step', 'mint-lms' ); ?></span>
										<span class="mint-cs-choice__desc"><?php esc_html_e( 'Students must finish each lesson before the next one opens, in the order you set. Open courses still follow this order after a student joins.', 'mint-lms' ); ?></span>
									</span>
								</button>
								<button type="button" class="mint-cs-choice" :class="form.progression === 'freeform' ? 'is-selected' : ''" @click="form.progression = 'freeform'">
									<span class="mint-cs-choice__radio" aria-hidden="true"><span></span></span>
									<span class="mint-cs-choice__copy">
										<span class="mint-cs-choice__label"><?php esc_html_e( 'Any order', 'mint-lms' ); ?></span>
										<span class="mint-cs-choice__desc"><?php esc_html_e( 'Students can open any lesson they like, in any order. Nothing is locked.', 'mint-lms' ); ?></span>
									</span>
								</button>
							</div>
						</div>
					</div>

					<div class="mint-cs-divider"></div>

					<div class="mint-cs-row">
						<div class="mint-cs-row__label"><?php esc_html_e( 'Mark lessons complete', 'mint-lms' ); ?></div>
						<div class="mint-cs-row__right">
							<span class="mint-cs-tip" title="<?php echo esc_attr__( 'Let students click a button to mark a lesson finished, like LearnDash Mark Complete', 'mint-lms' ); ?>">?</span>
							<div class="mint-cs-row__main">
								<div class="mint-cs-toggle-line">
									<button
										type="button"
										class="mint-cs-toggle"
										:class="optionOn('studentComplete') ? 'is-on' : ''"
										role="switch"
										:aria-checked="optionOn('studentComplete') ? 'true' : 'false'"
										@click="toggleStudentComplete()"
									><span class="mint-cs-toggle__knob"></span></button>
									<span class="mint-cs-toggle-hint"><?php esc_html_e( 'On: students click Mark complete. Off: lessons complete automatically when video/quiz requirements are met.', 'mint-lms' ); ?></span>
								</div>
							</div>
						</div>
					</div>
				</div>
			</section>

		</form>
			</div>
		</div>
