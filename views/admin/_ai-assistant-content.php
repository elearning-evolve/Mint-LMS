<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Infrastructure\Admin\AiAssistantConnectorStatus;
use MintLMS\Infrastructure\Admin\AiAssistantSetupStatus;

$status     = isset( $status ) && is_array( $status ) ? $status : array();
$config     = isset( $config ) ? (string) $config : '';
$connectors = isset( $connectors ) && is_array( $connectors ) ? $connectors : array();

$abilities_ok = ! empty( $status['abilities'] );
$mcp_ok       = ! empty( $status['mcp'] );
$app_ok       = ! empty( $status['app_passwords'] );
$endpoint_ok  = ! empty( $status['endpoint_ok'] );
$endpoint     = isset( $status['endpoint'] ) ? (string) $status['endpoint'] : '';
$app_reason   = isset( $status['app_password_reason'] ) ? (string) $status['app_password_reason'] : '';
$can_activate = ! empty( $status['can_activate_plugins'] );
$can_manage   = ! empty( $status['can_manage_options'] );

$desktop               = isset( $connectors['desktop'] ) && is_array( $connectors['desktop'] ) ? $connectors['desktop'] : array();
$wpvibe                = isset( $connectors['wpvibe'] ) && is_array( $connectors['wpvibe'] ) ? $connectors['wpvibe'] : array();
$unbound               = isset( $connectors['wpunbound'] ) && is_array( $connectors['wpunbound'] ) ? $connectors['wpunbound'] : array();
$unbound_url           = isset( $connectors['wpunbound_url'] ) ? (string) $connectors['wpunbound_url'] : '';
$render_unbound_action = ! empty( $connectors['render_unbound_action'] );
$unbound_hook_ready    = $render_unbound_action && AiAssistantConnectorStatus::connectorHookHasCallback();

$mcp_install   = self_admin_url( 'plugin-install.php?s=MCP%20Adapter&tab=search&type=term' );
$app_passwords = admin_url( 'profile.php#application-passwords-section' );
$ok_label      = __( 'OK', 'mint-lms' );
$missing_label = __( 'Missing', 'mint-lms' );
$vibe_mcp_url  = 'https://mcp.wpvibe.ai/mcp';

$desktop_off      = empty( $desktop['enabled'] );
$wpvibe_off       = empty( $wpvibe['enabled'] );
$unbound_off      = empty( $unbound['enabled'] );
$desktop_copy_tip = $desktop_off ? AiAssistantConnectorStatus::copyBlockedTip( $desktop ) : '';
$wpvibe_copy_tip  = $wpvibe_off ? AiAssistantConnectorStatus::copyBlockedTip( $wpvibe ) : '';
$desktop_chip     = AiAssistantConnectorStatus::statusChip( $desktop );
$wpvibe_chip      = AiAssistantConnectorStatus::statusChip( $wpvibe );
$unbound_chip     = AiAssistantConnectorStatus::statusChip( $unbound );
$open_steps       = __( 'Open steps', 'mint-lms' );
$hide_steps       = __( 'Hide steps', 'mint-lms' );
?>
<div class="mint-settings mint-ai-page">
	<div class="mint-settings__hero mint-ai-page__hero">
		<div class="mint-ai-page__hero-icon" aria-hidden="true">
			<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#0F0E1A" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
				<path d="M12 3v3M12 18v3M3 12h3M18 12h3"/>
				<path d="M7.5 7.5 9.5 9.5M14.5 14.5l2 2M16.5 7.5 14.5 9.5M9.5 14.5l-2 2"/>
				<circle cx="12" cy="12" r="3.2"/>
			</svg>
		</div>
		<div>
			<h1 class="mint-settings__title"><?php esc_html_e( 'AI Assistant', 'mint-lms' ); ?></h1>
			<p class="mint-settings__sub"><?php esc_html_e( 'Set up an AI connection for Mint LMS. This page shows what is ready and how to connect. Mint LMS does not store AI passwords.', 'mint-lms' ); ?></p>
		</div>
	</div>

	<div class="mint-ai-page__primary">
		<section class="mint-settings-card" id="mintlms-ai-status">
			<header class="mint-settings-card__head">
				<h2 class="mint-settings-card__title"><?php esc_html_e( 'Status checks', 'mint-lms' ); ?></h2>
				<p class="mint-settings-card__desc"><?php esc_html_e( 'These checks are read-only. Fix anything marked Missing before connecting an AI client.', 'mint-lms' ); ?></p>
			</header>
			<div class="mint-settings-card__body">
				<ul class="mint-ai-page__checks">
					<li class="mint-ai-page__check">
						<div class="mint-ai-page__check-head">
							<strong><?php esc_html_e( 'Abilities API', 'mint-lms' ); ?></strong>
							<span class="mint-ai-page__badge <?php echo esc_attr( $abilities_ok ? 'mint-ai-page__badge--ok' : 'mint-ai-page__badge--missing' ); ?>">
								<?php echo esc_html( $abilities_ok ? $ok_label : $missing_label ); ?>
							</span>
						</div>
						<?php if ( $abilities_ok ) : ?>
							<p class="mint-ai-page__check-fix"><?php esc_html_e( 'WordPress can register Mint LMS AI abilities.', 'mint-lms' ); ?></p>
						<?php else : ?>
							<p class="mint-ai-page__check-fix"><?php esc_html_e( 'Update WordPress to 6.9 or newer so the Abilities API is available.', 'mint-lms' ); ?></p>
						<?php endif; ?>
					</li>
					<li class="mint-ai-page__check">
						<div class="mint-ai-page__check-head">
							<strong><?php esc_html_e( 'MCP Adapter', 'mint-lms' ); ?></strong>
							<span class="mint-ai-page__badge <?php echo esc_attr( $mcp_ok ? 'mint-ai-page__badge--ok' : 'mint-ai-page__badge--missing' ); ?>">
								<?php echo esc_html( $mcp_ok ? $ok_label : $missing_label ); ?>
							</span>
						</div>
						<?php if ( $mcp_ok ) : ?>
							<p class="mint-ai-page__check-fix"><?php esc_html_e( 'MCP Adapter is active on this site.', 'mint-lms' ); ?></p>
						<?php elseif ( $can_activate ) : ?>
							<p class="mint-ai-page__check-fix">
								<?php
								printf(
									/* translators: 1: install instruction, 2: MCP Adapter install URL */
									wp_kses_post( __( '%1$s <a href="%2$s">Search plugins for MCP Adapter</a>.', 'mint-lms' ) ),
									esc_html( AiAssistantSetupStatus::mcpMissingText( true ) ),
									esc_url( $mcp_install )
								);
								?>
							</p>
						<?php else : ?>
							<p class="mint-ai-page__check-fix"><?php echo esc_html( AiAssistantSetupStatus::mcpMissingText( false ) ); ?></p>
						<?php endif; ?>
					</li>
					<li class="mint-ai-page__check">
						<div class="mint-ai-page__check-head">
							<strong><?php esc_html_e( 'Application Passwords', 'mint-lms' ); ?></strong>
							<span class="mint-ai-page__badge <?php echo esc_attr( $app_ok ? 'mint-ai-page__badge--ok' : 'mint-ai-page__badge--missing' ); ?>">
								<?php echo esc_html( $app_ok ? $ok_label : $missing_label ); ?>
							</span>
						</div>
						<?php if ( $app_ok ) : ?>
							<p class="mint-ai-page__check-fix">
								<?php
								printf(
									/* translators: %s: profile Application Passwords URL */
									wp_kses_post( __( 'Application Passwords are available for your account. <a href="%s">Open your profile</a>.', 'mint-lms' ) ),
									esc_url( $app_passwords )
								);
								?>
							</p>
						<?php else : ?>
							<p class="mint-ai-page__check-fix">
								<?php
								printf(
									/* translators: 1: Application Passwords reason, 2: profile Application Passwords URL */
									wp_kses_post( __( '%1$s <a href="%2$s">Open your profile</a>.', 'mint-lms' ) ),
									esc_html( AiAssistantSetupStatus::appPasswordMissingText( $app_reason, $can_manage ) ),
									esc_url( $app_passwords )
								);
								?>
							</p>
						<?php endif; ?>
					</li>
					<li class="mint-ai-page__check">
						<div class="mint-ai-page__check-head">
							<strong><?php esc_html_e( 'MCP endpoint', 'mint-lms' ); ?></strong>
							<span class="mint-ai-page__badge <?php echo esc_attr( $endpoint_ok ? 'mint-ai-page__badge--ok' : 'mint-ai-page__badge--missing' ); ?>">
								<?php echo esc_html( $endpoint_ok ? $ok_label : $missing_label ); ?>
							</span>
						</div>
						<?php if ( $endpoint_ok ) : ?>
							<p class="mint-ai-page__check-fix"><?php esc_html_e( 'Use this URL in your AI client. Copy it if you need the address on its own.', 'mint-lms' ); ?></p>
						<?php else : ?>
							<p class="mint-ai-page__check-fix"><?php esc_html_e( 'WordPress did not return an MCP endpoint URL. Reload this page after confirming the site REST API is reachable.', 'mint-lms' ); ?></p>
						<?php endif; ?>
						<div class="mint-ai-page__endpoint">
							<label class="mint-settings-field__label" for="mintlms_mcp_endpoint"><?php esc_html_e( 'MCP endpoint', 'mint-lms' ); ?></label>
							<div class="mint-ai-page__endpoint-row">
								<input
									type="text"
									id="mintlms_mcp_endpoint"
									class="mint-settings-input mint-ai-page__endpoint-input"
									readonly
									value="<?php echo esc_attr( $endpoint ); ?>"
									onclick="this.select();"
								/>
								<button
									type="button"
									class="mint-settings-btn mint-settings-btn--primary mint-ai-page__endpoint-copy mint-ai-page__copy"
									data-copy-target="mintlms_mcp_endpoint"
									aria-label="<?php echo esc_attr__( 'Copy MCP endpoint', 'mint-lms' ); ?>"
									data-label-copy="<?php echo esc_attr__( 'Copy', 'mint-lms' ); ?>"
									data-label-copied="<?php echo esc_attr__( 'Copied', 'mint-lms' ); ?>"
									data-label-copy-aria="<?php echo esc_attr__( 'Copy MCP endpoint', 'mint-lms' ); ?>"
								>
									<?php esc_html_e( 'Copy', 'mint-lms' ); ?>
								</button>
							</div>
						</div>
					</li>
				</ul>
			</div>
		</section>

		<section
			class="mint-settings-card mint-ai-page__mcp<?php echo $desktop_off ? ' mint-ai-page__card--off' : ''; ?>"
			id="mintlms-ai-desktop"
			<?php echo $desktop_off ? ' data-mint-ai-off="1" aria-describedby="mintlms-ai-req-desktop-text"' : ''; ?>
		>
			<header class="mint-settings-card__head">
				<div class="mint-ai-page__card-top">
					<h2 class="mint-settings-card__title"><?php esc_html_e( 'Option A: Claude Desktop', 'mint-lms' ); ?></h2>
					<span class="mint-ai-page__chip <?php echo esc_attr( $desktop_off ? 'mint-ai-page__chip--needs' : 'mint-ai-page__chip--ready' ); ?>"><?php echo esc_html( $desktop_chip ); ?></span>
				</div>
				<p class="mint-settings-card__desc"><?php esc_html_e( 'For technical users who can edit a local config file. Requires Node.js on your computer.', 'mint-lms' ); ?></p>
			</header>
			<div class="mint-settings-card__body">
				<?php
				$card = $desktop;
				require MINTLMS_PATH . 'views/admin/_ai-assistant-card-gate.php';
				?>
				<button
					type="button"
					class="mint-settings-btn mint-settings-btn--outline mint-ai-page__steps-toggle"
					aria-expanded="false"
					aria-controls="mintlms-ai-steps-desktop"
					data-label-open="<?php echo esc_attr( $open_steps ); ?>"
					data-label-hide="<?php echo esc_attr( $hide_steps ); ?>"
				><?php echo esc_html( $open_steps ); ?></button>
				<div class="mint-ai-page__steps-panel" id="mintlms-ai-steps-desktop" hidden>
				<ol class="mint-ai-page__steps">
					<li>
						<strong><?php esc_html_e( 'Create an Application Password', 'mint-lms' ); ?></strong>
						<span>
							<?php
							printf(
								/* translators: %s: profile URL */
								wp_kses_post( __( 'In your <a href="%s">WordPress profile</a>, create an Application Password for Claude. Use a user who can edit Mint LMS content. Copy the password when WordPress shows it.', 'mint-lms' ) ),
								esc_url( $app_passwords )
							);
							?>
						</span>
					</li>
					<li>
						<strong><?php esc_html_e( 'Paste the config', 'mint-lms' ); ?></strong>
						<span><?php esc_html_e( 'If claude_desktop_config.json is empty, paste the whole snippet. If it already has content, copy only the "mint-lms" entry into the existing "mcpServers" section and keep everything else in the file.', 'mint-lms' ); ?></span>
						<div class="mint-ai-page__config">
							<div class="mint-ai-page__endpoint-row">
								<span class="mint-settings-field__label"><?php esc_html_e( 'claude_desktop_config.json', 'mint-lms' ); ?></span>
								<button
									type="button"
									class="mint-settings-btn mint-settings-btn--primary mint-ai-page__endpoint-copy mint-ai-page__copy"
									data-copy-target="mintlms_claude_config"
									aria-label="<?php echo esc_attr__( 'Copy Claude Desktop config', 'mint-lms' ); ?>"
									data-label-copy="<?php echo esc_attr__( 'Copy', 'mint-lms' ); ?>"
									data-label-copied="<?php echo esc_attr__( 'Copied', 'mint-lms' ); ?>"
									data-label-copy-aria="<?php echo esc_attr__( 'Copy Claude Desktop config', 'mint-lms' ); ?>"
									<?php echo $desktop_off ? ' aria-disabled="true" aria-describedby="mintlms-ai-copy-tip-desktop"' : ''; ?>
								>
									<?php esc_html_e( 'Copy', 'mint-lms' ); ?>
								</button>
								<?php if ( $desktop_off ) : ?>
									<div
										class="mint-ai-page__copy-tip"
										id="mintlms-ai-copy-tip-desktop"
										role="tooltip"
										hidden
									><?php echo esc_html( $desktop_copy_tip ); ?></div>
								<?php endif; ?>
							</div>
							<pre
								id="mintlms_claude_config"
								class="mint-ai-page__config-pre<?php echo $desktop_off ? ' mint-ai-page__config-pre--locked' : ''; ?>"
								<?php echo $desktop_off ? ' tabindex="-1"' : ''; ?>
							><?php echo esc_html( $config ); ?></pre>
						</div>
					</li>
					<li>
						<strong><?php esc_html_e( 'Quit and reopen Claude Desktop', 'mint-lms' ); ?></strong>
						<span><?php esc_html_e( 'Fully quit Claude Desktop, including from the system tray, then open it again.', 'mint-lms' ); ?></span>
					</li>
					<li>
						<strong><?php esc_html_e( 'Start a new chat', 'mint-lms' ); ?></strong>
						<span><?php esc_html_e( 'Open a new chat so Claude Desktop loads the Mint LMS connection.', 'mint-lms' ); ?></span>
					</li>
				</ol>
				<p class="mint-settings-field__help"><?php esc_html_e( 'This connection requires Node.js on the computer that runs Claude Desktop.', 'mint-lms' ); ?></p>
				</div>
			</div>
		</section>

		<section
			class="mint-settings-card<?php echo $wpvibe_off ? ' mint-ai-page__card--off' : ''; ?>"
			id="mintlms-ai-wpvibe"
			<?php echo $wpvibe_off ? ' data-mint-ai-off="1" aria-describedby="mintlms-ai-req-wpvibe-text"' : ''; ?>
		>
			<header class="mint-settings-card__head">
				<div class="mint-ai-page__card-top">
					<h2 class="mint-settings-card__title"><?php esc_html_e( 'Option B: WPVibe', 'mint-lms' ); ?></h2>
					<span class="mint-ai-page__chip <?php echo esc_attr( $wpvibe_off ? 'mint-ai-page__chip--needs' : 'mint-ai-page__chip--ready' ); ?>"><?php echo esc_html( $wpvibe_chip ); ?></span>
				</div>
				<p class="mint-settings-card__desc"><?php esc_html_e( 'Use Claude in the browser. WPVibe connects your site without a local config file.', 'mint-lms' ); ?></p>
			</header>
			<div class="mint-settings-card__body">
				<?php
				$card = $wpvibe;
				require MINTLMS_PATH . 'views/admin/_ai-assistant-card-gate.php';
				?>
				<button
					type="button"
					class="mint-settings-btn mint-settings-btn--outline mint-ai-page__steps-toggle"
					aria-expanded="false"
					aria-controls="mintlms-ai-steps-wpvibe"
					data-label-open="<?php echo esc_attr( $open_steps ); ?>"
					data-label-hide="<?php echo esc_attr( $hide_steps ); ?>"
				><?php echo esc_html( $open_steps ); ?></button>
				<div class="mint-ai-page__steps-panel" id="mintlms-ai-steps-wpvibe" hidden>
				<ol class="mint-ai-page__steps">
					<li>
						<strong><?php esc_html_e( 'Connect your site in WPVibe', 'mint-lms' ); ?></strong>
						<span><?php esc_html_e( 'Open WPVibe in WordPress admin and connect your site.', 'mint-lms' ); ?></span>
					</li>
					<li>
						<strong><?php esc_html_e( 'Add the connector in Claude', 'mint-lms' ); ?></strong>
						<span><?php esc_html_e( 'In Claude.ai go to Customize, then Connectors, then Add custom connector, and paste this address.', 'mint-lms' ); ?></span>
						<div class="mint-ai-page__config">
							<div class="mint-ai-page__endpoint-row">
								<span class="mint-settings-field__label"><?php esc_html_e( 'WPVibe connector address', 'mint-lms' ); ?></span>
								<button
									type="button"
									class="mint-settings-btn mint-settings-btn--primary mint-ai-page__endpoint-copy mint-ai-page__copy"
									data-copy-target="mintlms_wpvibe_mcp"
									aria-label="<?php echo esc_attr__( 'Copy WPVibe connector address', 'mint-lms' ); ?>"
									data-label-copy="<?php echo esc_attr__( 'Copy', 'mint-lms' ); ?>"
									data-label-copied="<?php echo esc_attr__( 'Copied', 'mint-lms' ); ?>"
									data-label-copy-aria="<?php echo esc_attr__( 'Copy WPVibe connector address', 'mint-lms' ); ?>"
									<?php echo $wpvibe_off ? ' aria-disabled="true" aria-describedby="mintlms-ai-copy-tip-wpvibe"' : ''; ?>
								>
									<?php esc_html_e( 'Copy', 'mint-lms' ); ?>
								</button>
								<?php if ( $wpvibe_off ) : ?>
									<div
										class="mint-ai-page__copy-tip"
										id="mintlms-ai-copy-tip-wpvibe"
										role="tooltip"
										hidden
									><?php echo esc_html( $wpvibe_copy_tip ); ?></div>
								<?php endif; ?>
							</div>
							<pre
								id="mintlms_wpvibe_mcp"
								class="mint-ai-page__config-pre<?php echo $wpvibe_off ? ' mint-ai-page__config-pre--locked' : ''; ?>"
								<?php echo $wpvibe_off ? ' tabindex="-1"' : ''; ?>
							><?php echo esc_html( $vibe_mcp_url ); ?></pre>
						</div>
					</li>
					<li>
						<strong><?php esc_html_e( 'Start a new chat', 'mint-lms' ); ?></strong>
						<span><?php esc_html_e( 'Open a new chat so Claude loads the WPVibe connection.', 'mint-lms' ); ?></span>
					</li>
				</ol>
				<ul class="mint-ai-page__bullets">
					<li><?php esc_html_e( 'Connect with a limited account, for example a Mint LMS instructor, not an administrator. The connector acts with that account\'s permissions.', 'mint-lms' ); ?></li>
					<li><?php esc_html_e( 'Connector plugins can also use general WordPress tools outside Mint LMS. Mint draft-only rules apply only to Mint LMS AI actions. Through the connector\'s general tools, content may be changed or published without Mint asking for approval.', 'mint-lms' ); ?></li>
				</ul>
				</div>
			</div>
		</section>

		<?php if ( ! $unbound_hook_ready && $render_unbound_action ) : ?>
			<section class="mint-settings-card<?php echo $unbound_off ? ' mint-ai-page__card--off' : ''; ?>" id="mintlms-ai-wpunbound"<?php echo $unbound_off ? ' data-mint-ai-off="1"' : ''; ?>>
				<header class="mint-settings-card__head">
					<div class="mint-ai-page__card-top">
						<h2 class="mint-settings-card__title"><?php esc_html_e( 'Option C: WPUnbound', 'mint-lms' ); ?></h2>
						<span class="mint-ai-page__chip <?php echo esc_attr( $unbound_off ? 'mint-ai-page__chip--needs' : 'mint-ai-page__chip--ready' ); ?>"><?php echo esc_html( $unbound_chip ); ?></span>
					</div>
					<p class="mint-settings-card__desc"><?php esc_html_e( 'AI changes to published content, publishing, and trashing need your approval, and changes can be undone for a day.', 'mint-lms' ); ?></p>
				</header>
				<div class="mint-settings-card__body">
					<?php
					$card = $unbound;
					require MINTLMS_PATH . 'views/admin/_ai-assistant-card-gate.php';
					?>
					<button
						type="button"
						class="mint-settings-btn mint-settings-btn--outline mint-ai-page__steps-toggle"
						aria-expanded="false"
						aria-controls="mintlms-ai-steps-wpunbound"
						data-label-open="<?php echo esc_attr( $open_steps ); ?>"
						data-label-hide="<?php echo esc_attr( $hide_steps ); ?>"
					><?php echo esc_html( $open_steps ); ?></button>
					<div class="mint-ai-page__steps-panel" id="mintlms-ai-steps-wpunbound" hidden>
						<p class="mint-ai-page__plain"><?php esc_html_e( 'AI changes to published content, publishing, and trashing need your approval, and changes can be undone for a day.', 'mint-lms' ); ?></p>
					</div>
				</div>
			</section>
		<?php elseif ( ! $unbound_hook_ready ) : ?>
			<section
				class="mint-settings-card mint-ai-page__card--off"
				id="mintlms-ai-wpunbound"
				data-mint-ai-off="1"
				aria-describedby="mintlms-ai-req-wpunbound-text"
			>
				<header class="mint-settings-card__head">
					<div class="mint-ai-page__card-top">
						<h2 class="mint-settings-card__title"><?php esc_html_e( 'Option C: WPUnbound', 'mint-lms' ); ?></h2>
						<span class="mint-ai-page__chip mint-ai-page__chip--needs"><?php echo esc_html( $unbound_chip ); ?></span>
					</div>
					<p class="mint-settings-card__desc"><?php esc_html_e( 'AI changes to published content, publishing, and trashing need your approval. Changes can be undone for a day.', 'mint-lms' ); ?></p>
				</header>
				<div class="mint-settings-card__body">
					<?php
					$card = $unbound;
					require MINTLMS_PATH . 'views/admin/_ai-assistant-card-gate.php';
					?>
					<button
						type="button"
						class="mint-settings-btn mint-settings-btn--outline mint-ai-page__steps-toggle"
						aria-expanded="false"
						aria-controls="mintlms-ai-steps-wpunbound"
						data-label-open="<?php echo esc_attr( $open_steps ); ?>"
						data-label-hide="<?php echo esc_attr( $hide_steps ); ?>"
					><?php echo esc_html( $open_steps ); ?></button>
					<div class="mint-ai-page__steps-panel" id="mintlms-ai-steps-wpunbound" hidden>
						<p class="mint-ai-page__plain"><?php esc_html_e( 'AI changes to published content, publishing, and trashing need your approval. Changes can be undone for a day.', 'mint-lms' ); ?></p>
						<?php if ( '' !== $unbound_url ) : ?>
							<p class="mint-ai-page__plain">
								<a href="<?php echo esc_url( $unbound_url ); ?>"><?php esc_html_e( 'Learn about WPUnbound', 'mint-lms' ); ?></a>
							</p>
						<?php endif; ?>
					</div>
				</div>
			</section>
		<?php endif; ?>

		<?php AiAssistantConnectorStatus::renderConnectorCards(); ?>

		<section class="mint-settings-card mint-ai-page__safety">
			<header class="mint-settings-card__head">
				<h2 class="mint-settings-card__title"><?php esc_html_e( 'What AI can and cannot do in Mint LMS', 'mint-lms' ); ?></h2>
			</header>
			<div class="mint-settings-card__body">
				<p class="mint-settings-card__desc"><?php esc_html_e( 'By default, AI can create drafts and edit drafts. Published content stays locked unless you approve a change through a connector plugin that supports Mint LMS approvals.', 'mint-lms' ); ?></p>
				<ul class="mint-ai-page__bullets">
					<li><?php esc_html_e( 'AI can create Mint LMS drafts: courses, lessons, lesson groups, quizzes, and questions.', 'mint-lms' ); ?></li>
					<li><?php esc_html_e( 'AI can edit Mint LMS drafts. AI can also rename a lesson group.', 'mint-lms' ); ?></li>
					<li><?php esc_html_e( 'AI can read existing Mint LMS courses, lessons, and quizzes that the connected user can view.', 'mint-lms' ); ?></li>
					<li><?php esc_html_e( 'By default, AI cannot publish, unpublish, trash, or delete content. A connector plugin that supports Mint LMS approvals can allow publishing or trashing after you approve each change.', 'mint-lms' ); ?></li>
					<li><?php esc_html_e( 'AI cannot change answers, scoring, or the passing score of a quiz that students have taken.', 'mint-lms' ); ?></li>
					<li><?php esc_html_e( 'AI works only on Mint LMS content. It does not change WordPress pages, posts, menus, media, or other plugins.', 'mint-lms' ); ?></li>
					<li><?php esc_html_e( 'AI uses the permissions of the WordPress user who connects.', 'mint-lms' ); ?></li>
				</ul>
			</div>
		</section>
	</div>
</div>
