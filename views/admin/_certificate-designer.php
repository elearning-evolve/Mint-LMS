<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$cert_tags = array(
	'student_name'    => __( 'Student name', 'mint-lms' ),
	'course_name'     => __( 'Course', 'mint-lms' ),
	'completion_date' => __( 'Completion date', 'mint-lms' ),
	'certificate_id'  => __( 'Certificate ID', 'mint-lms' ),
);

$designs = array(
	'classic' => __( 'Classic', 'mint-lms' ),
	'modern'  => __( 'Modern', 'mint-lms' ),
	'minimal' => __( 'Minimal', 'mint-lms' ),
	'bold'    => __( 'Bold', 'mint-lms' ),
);

$swatches = array(
	array(
		'color' => '#5FE6AE',
		'label' => __( 'Mint', 'mint-lms' ),
	),
	array(
		'color' => '#3F00FF',
		'label' => __( 'Indigo', 'mint-lms' ),
	),
	array(
		'color' => '#1A5AA8',
		'label' => __( 'Blue', 'mint-lms' ),
	),
	array(
		'color' => '#C98A1B',
		'label' => __( 'Gold', 'mint-lms' ),
	),
	array(
		'color' => '#0F0E1A',
		'label' => __( 'Ink', 'mint-lms' ),
	),
);
?>
<section class="mint-cert-designer" aria-labelledby="mint-cert-designer-title">
	<div class="mint-cert-designer__bar">
		<div>
			<h2 id="mint-cert-designer-title" class="mint-settings-card__title"><?php esc_html_e( 'Certificate', 'mint-lms' ); ?></h2>
			<p class="mint-settings-card__desc"><?php esc_html_e( 'Pick a design, add your logo, and save. Students download a PDF.', 'mint-lms' ); ?></p>
		</div>
		<div class="mint-cert-designer__actions">
			<button type="button" class="mint-settings-btn mint-settings-btn--outline" @click="downloadSamplePdf()" :disabled="certBusy">
				<?php esc_html_e( 'Download sample PDF', 'mint-lms' ); ?>
			</button>
			<button type="button" class="mint-settings-btn mint-settings-btn--primary" @click="saveCertificate()" :disabled="certBusy">
				<?php esc_html_e( 'Save certificate', 'mint-lms' ); ?>
			</button>
		</div>
	</div>
	<p class="mint-cert-designer__status" x-show="certStatus" x-text="certStatus" role="status"></p>

	<div class="mint-cert-designer__layout">
		<div class="mint-cert-designer__settings">
			<section class="mint-settings-card">
				<header class="mint-settings-card__head">
					<h3 class="mint-settings-card__title"><?php esc_html_e( '1. Choose a design', 'mint-lms' ); ?></h3>
				</header>
				<div class="mint-settings-card__body">
					<div class="mint-cert-designs" role="group" aria-label="<?php esc_attr_e( 'Certificate designs', 'mint-lms' ); ?>">
						<?php foreach ( $designs as $design_key => $design_label ) : ?>
							<button
								type="button"
								class="mint-cert-design"
								:class="{ 'is-selected': cert.design === <?php echo esc_attr( wp_json_encode( $design_key ) ); ?> && cert.mode === 'design' }"
								:aria-pressed="cert.design === <?php echo esc_attr( wp_json_encode( $design_key ) ); ?> && cert.mode === 'design' ? 'true' : 'false'"
								@click="pickDesign(<?php echo esc_attr( wp_json_encode( $design_key ) ); ?>)"
							>
								<span class="mint-cert-design__thumb mint-cert-design__thumb--<?php echo esc_attr( $design_key ); ?>" aria-hidden="true"></span>
								<span class="mint-cert-design__name"><?php echo esc_html( $design_label ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>
				</div>
			</section>

			<section class="mint-settings-card">
				<header class="mint-settings-card__head">
					<h3 class="mint-settings-card__title"><?php esc_html_e( '2. Brand it', 'mint-lms' ); ?></h3>
				</header>
				<div class="mint-settings-card__body">
					<div class="mint-cert-media">
						<div class="mint-cert-media__item">
							<div class="mint-settings-toggle-row__title"><?php esc_html_e( 'Logo', 'mint-lms' ); ?></div>
							<div class="mint-cert-media__preview" x-show="cert.logo_url">
								<img :src="cert.logo_url" alt="" />
							</div>
							<div class="mint-cert-media__buttons">
								<button type="button" class="mint-settings-btn mint-settings-btn--outline" @click="pickMedia('logo')" x-text="cert.logo_id ? <?php echo esc_attr( wp_json_encode( __( 'Replace', 'mint-lms' ) ) ); ?> : <?php echo esc_attr( wp_json_encode( __( 'Upload logo', 'mint-lms' ) ) ); ?>"></button>
								<button type="button" class="mint-settings-btn mint-settings-btn--outline" x-show="cert.logo_id" @click="clearMedia('logo')"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
							</div>
						</div>
						<div class="mint-cert-media__item">
							<div class="mint-settings-toggle-row__title"><?php esc_html_e( 'Signature', 'mint-lms' ); ?></div>
							<div class="mint-cert-media__preview" x-show="cert.signature_url">
								<img :src="cert.signature_url" alt="" />
							</div>
							<div class="mint-cert-media__buttons">
								<button type="button" class="mint-settings-btn mint-settings-btn--outline" @click="pickMedia('signature')" x-text="cert.signature_id ? <?php echo esc_attr( wp_json_encode( __( 'Replace', 'mint-lms' ) ) ); ?> : <?php echo esc_attr( wp_json_encode( __( 'Upload signature', 'mint-lms' ) ) ); ?>"></button>
								<button type="button" class="mint-settings-btn mint-settings-btn--outline" x-show="cert.signature_id" @click="clearMedia('signature')"><?php esc_html_e( 'Remove', 'mint-lms' ); ?></button>
							</div>
						</div>
					</div>
					<div class="mint-cert-swatches" role="group" aria-label="<?php esc_attr_e( 'Accent colour', 'mint-lms' ); ?>">
						<?php foreach ( $swatches as $swatch ) : ?>
							<button
								type="button"
								class="mint-cert-swatch"
								style="background: <?php echo esc_attr( $swatch['color'] ); ?>;"
								aria-label="<?php echo esc_attr( $swatch['label'] ); ?>"
								:aria-pressed="cert.accent.toLowerCase() === <?php echo esc_attr( wp_json_encode( strtolower( $swatch['color'] ) ) ); ?> ? 'true' : 'false'"
								:class="{ 'is-selected': cert.accent.toLowerCase() === <?php echo esc_attr( wp_json_encode( strtolower( $swatch['color'] ) ) ); ?> }"
								@click="pickAccent(<?php echo esc_attr( wp_json_encode( $swatch['color'] ) ); ?>)"
							></button>
						<?php endforeach; ?>
						<label class="mint-cert-swatch mint-cert-swatch--custom">
							<span class="screen-reader-text"><?php esc_html_e( 'Custom colour', 'mint-lms' ); ?></span>
							<input type="color" :value="cert.accent" @input="pickAccent($event.target.value)" aria-label="<?php esc_attr_e( 'Custom colour', 'mint-lms' ); ?>" />
						</label>
					</div>
				</div>
			</section>

			<section class="mint-settings-card">
				<header class="mint-settings-card__head">
					<h3 class="mint-settings-card__title"><?php esc_html_e( '3. Wording', 'mint-lms' ); ?></h3>
				</header>
				<div class="mint-settings-card__body">
					<label class="mint-settings-field">
						<span class="mint-settings-field__label"><?php esc_html_e( 'Title', 'mint-lms' ); ?></span>
						<input class="mint-settings-input" type="text" x-model="cert.title" @input="queuePreview()" />
					</label>
					<label class="mint-settings-field">
						<span class="mint-settings-field__label"><?php esc_html_e( 'Line under the name', 'mint-lms' ); ?></span>
						<input class="mint-settings-input" type="text" x-model="cert.line" @input="queuePreview()" />
					</label>
					<label class="mint-settings-field">
						<span class="mint-settings-field__label"><?php esc_html_e( 'Signed by', 'mint-lms' ); ?></span>
						<input class="mint-settings-input" type="text" x-model="cert.signed_by" @input="queuePreview()" />
					</label>
					<label class="mint-settings-field">
						<span class="mint-settings-field__label"><?php esc_html_e( 'Role', 'mint-lms' ); ?></span>
						<input class="mint-settings-input" type="text" x-model="cert.role" @input="queuePreview()" />
					</label>
					<div class="mint-cert-pills" role="group" aria-label="<?php esc_attr_e( 'Paper', 'mint-lms' ); ?>">
						<button type="button" class="mint-cert-pill" :class="{ 'is-selected': cert.paper === 'a4' }" :aria-pressed="cert.paper === 'a4' ? 'true' : 'false'" @click="setPaper('a4')"><?php esc_html_e( 'A4', 'mint-lms' ); ?></button>
						<button type="button" class="mint-cert-pill" :class="{ 'is-selected': cert.paper === 'letter' }" :aria-pressed="cert.paper === 'letter' ? 'true' : 'false'" @click="setPaper('letter')"><?php esc_html_e( 'Letter', 'mint-lms' ); ?></button>
					</div>
					<div class="mint-cert-pills" role="group" aria-label="<?php esc_attr_e( 'Orientation', 'mint-lms' ); ?>">
						<button type="button" class="mint-cert-pill" :class="{ 'is-selected': cert.orientation === 'landscape' }" :aria-pressed="cert.orientation === 'landscape' ? 'true' : 'false'" @click="setOrientation('landscape')"><?php esc_html_e( 'Landscape', 'mint-lms' ); ?></button>
						<button type="button" class="mint-cert-pill" :class="{ 'is-selected': cert.orientation === 'portrait' }" :aria-pressed="cert.orientation === 'portrait' ? 'true' : 'false'" @click="setOrientation('portrait')"><?php esc_html_e( 'Portrait', 'mint-lms' ); ?></button>
					</div>
					<div class="mint-settings-tags">
						<span class="mint-settings-tags__label"><?php esc_html_e( 'Filled in for each student:', 'mint-lms' ); ?></span>
						<?php foreach ( $cert_tags as $tag_label ) : ?>
							<span class="mint-settings-tag"><?php echo esc_html( $tag_label ); ?></span>
						<?php endforeach; ?>
					</div>
				</div>
			</section>

			<details class="mint-settings-card mint-cert-advanced">
				<summary class="mint-settings-card__head">
					<span class="mint-settings-card__title"><?php esc_html_e( 'Advanced: custom HTML', 'mint-lms' ); ?></span>
				</summary>
				<div class="mint-settings-card__body">
					<p class="mint-settings-card__desc"><?php esc_html_e( 'Custom HTML replaces the design. Merge tags are filled in for each student.', 'mint-lms' ); ?></p>
					<div class="mint-settings-tags">
						<span class="mint-settings-tags__label"><?php esc_html_e( 'Insert:', 'mint-lms' ); ?></span>
						<?php foreach ( array_keys( $cert_tags ) as $tag ) : ?>
							<button type="button" class="mint-settings-tag" @click="insertCertTag(<?php echo esc_attr( wp_json_encode( $tag ) ); ?>)">{<?php echo esc_html( $tag ); ?>}</button>
						<?php endforeach; ?>
					</div>
					<textarea
						id="mintlms_certificate_template"
						class="mint-settings-textarea"
						rows="10"
						x-ref="certTextarea"
						x-model="cert.custom_html"
						@input="useCustomHtml()"
					></textarea>
				</div>
			</details>
		</div>

		<aside class="mint-cert-designer__preview">
			<section class="mint-settings-card">
				<header class="mint-settings-card__head">
					<h3 class="mint-settings-card__title"><?php esc_html_e( 'Live preview', 'mint-lms' ); ?></h3>
				</header>
				<div class="mint-settings-card__body">
					<div class="mint-cert-preview" x-ref="certPreviewFrame">
						<iframe
							class="mint-cert-preview__frame"
							title="<?php esc_attr_e( 'Certificate preview', 'mint-lms' ); ?>"
							x-ref="certPreview"
							sandbox=""
						></iframe>
					</div>
					<p class="mint-settings-card__desc"><?php esc_html_e( 'Certificates already earned keep the design they were issued with.', 'mint-lms' ); ?></p>
				</div>
			</section>
		</aside>
	</div>
</section>
