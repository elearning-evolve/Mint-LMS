<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Admin;

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\Ai\McpAdapterNotice;

/**
 * Connection-card status for the AI Assistant admin page.
 */
final class AiAssistantConnectorStatus {

	public const STATE_ACTIVE   = 'active';
	public const STATE_INACTIVE = 'inactive';
	public const STATE_MISSING  = 'missing';

	public const REMEDY_NONE      = 'none';
	public const REMEDY_INSTALL   = 'install';
	public const REMEDY_ACTIVATE  = 'activate';
	public const REMEDY_ASK_ADMIN = 'ask_admin';

	public const SLUG_MCP  = 'mcp-adapter';
	public const SLUG_VIBE = 'vibe-ai';

	public const NAME_MCP     = 'MCP Adapter';
	public const NAME_VIBE    = 'WPVibe';
	public const NAME_UNBOUND = 'WPUnbound';

	public const CARD_DESKTOP = 'desktop';
	public const CARD_WPVIBE  = 'wpvibe';
	public const CARD_UNBOUND = 'wpunbound';

	/**
	 * @return array{
	 *   desktop: array<string, mixed>,
	 *   wpvibe: array<string, mixed>,
	 *   wpunbound: array<string, mixed>,
	 *   mcp_adapter: array<string, mixed>,
	 *   wpunbound_url: string,
	 *   render_unbound_action: bool,
	 *   can_install_plugins: bool
	 * }
	 */
	public static function collect( array $setup ): array {
		$cards = self::evaluate(
			! empty( $setup['abilities'] ),
			self::mcpState(),
			! empty( $setup['app_passwords'] ),
			isset( $setup['app_password_reason'] ) ? (string) $setup['app_password_reason'] : '',
			! empty( $setup['can_manage_options'] ),
			self::vibeState(),
			self::unboundState(),
			current_user_can( 'install_plugins' )
		);

		$cards['desktop']['install_url']      = self::installModalUrl( self::SLUG_MCP );
		$cards['desktop']['activate_url']     = self::pluginsScreenUrl();
		$cards['wpvibe']['install_url']       = self::installModalUrl( self::SLUG_VIBE );
		$cards['wpvibe']['activate_url']      = self::pluginsScreenUrl();
		$cards['wpunbound']['install_url']    = '';
		$cards['wpunbound']['activate_url']   = self::pluginsScreenUrl();
		$cards['mcp_adapter']['install_url']  = self::installModalUrl( self::SLUG_MCP );
		$cards['mcp_adapter']['activate_url'] = self::pluginsScreenUrl();

		return $cards;
	}

	/**
	 * @return array{
	 *   desktop: array<string, mixed>,
	 *   wpvibe: array<string, mixed>,
	 *   wpunbound: array<string, mixed>,
	 *   mcp_adapter: array<string, mixed>,
	 *   wpunbound_url: string,
	 *   render_unbound_action: bool,
	 *   can_install_plugins: bool
	 * }
	 */
	public static function evaluate(
		bool $abilities_available,
		string $mcp_state,
		bool $app_passwords_available,
		string $app_password_reason,
		bool $can_manage_options,
		string $vibe_state,
		string $unbound_state,
		bool $can_install_plugins
	): array {
		$mcp_state     = self::normalizeState( $mcp_state );
		$vibe_state    = self::normalizeState( $vibe_state );
		$unbound_state = self::normalizeState( $unbound_state );

		$desktop = self::desktopCard(
			$abilities_available,
			$mcp_state,
			$app_passwords_available,
			$app_password_reason,
			$can_manage_options,
			$can_install_plugins
		);
		$wpvibe  = self::pluginCard(
			self::CARD_WPVIBE,
			$vibe_state,
			self::SLUG_VIBE,
			self::NAME_VIBE,
			$can_install_plugins,
			true
		);
		$unbound = self::unboundCard( $unbound_state, $mcp_state, $can_install_plugins );

		return array(
			'desktop'               => $desktop,
			'wpvibe'                => $wpvibe,
			'wpunbound'             => $unbound,
			'mcp_adapter'           => self::mcpAdapterCard( $mcp_state, $can_install_plugins ),
			'wpunbound_url'         => self::wpunboundUrl(),
			'render_unbound_action' => self::STATE_ACTIVE === $unbound_state,
			'can_install_plugins'   => $can_install_plugins,
		);
	}

	/**
	 * MCP Adapter gap used by the status tile and the Option A card.
	 *
	 * The remedy comes from the same plugin-gap rules as the option cards.
	 *
	 * @return array<string, mixed>
	 */
	public static function mcpAdapterCard( string $mcp_state, bool $can_install_plugins ): array {
		$card      = self::emptyCard( 'mcp_adapter' );
		$mcp_state = self::normalizeState( $mcp_state );

		if ( self::STATE_ACTIVE === $mcp_state ) {
			$card['enabled']      = true;
			$card['plugin_state'] = $mcp_state;
			$card['plugin_slug']  = self::SLUG_MCP;
			$card['plugin_name']  = self::NAME_MCP;
			return $card;
		}

		return self::applyPluginGap(
			$card,
			$mcp_state,
			self::SLUG_MCP,
			self::NAME_MCP,
			$can_install_plugins,
			true
		);
	}

	/**
	 * Product URL for the WPUnbound card on the AI Assistant page.
	 *
	 * An empty value means Mint LMS shows no link and no button.
	 *
	 * @since 1.1.168
	 */
	public static function wpunboundUrl(): string {
		/**
		 * Filters the WPUnbound product URL shown on the AI Assistant page.
		 *
		 * Return an empty string to show no link and no button.
		 *
		 * @since 1.1.168
		 *
		 * @param string $url Product URL. Empty by default.
		 */
		$url = apply_filters( 'mintlms_ai_wpunbound_url', '' );
		if ( ! is_string( $url ) ) {
			return '';
		}

		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		if ( function_exists( 'esc_url_raw' ) ) {
			$url = (string) esc_url_raw( $url );
		}

		if ( 1 !== preg_match( '#^https?://#i', $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Whether a plugin has attached a callback to the connectors action.
	 *
	 * @since 1.1.169
	 */
	public static function connectorHookHasCallback(): bool {
		return function_exists( 'has_action' ) && false !== has_action( 'mintlms_ai_assistant_connectors' );
	}

	/**
	 * Lets a connector plugin render its own AI Assistant card.
	 *
	 * Mint LMS calls this after the built-in AI Assistant cards, so any
	 * connector plugin can add a card.
	 *
	 * @since 1.1.168
	 */
	public static function renderConnectorCards(): void {
		/**
		 * Fires on the Mint LMS AI Assistant page so a connector plugin can render its card.
		 *
		 * Mint LMS fires this action on every AI Assistant page load, after the
		 * built-in cards. When WPUnbound is active and a callback is attached,
		 * Mint LMS does not render its own WPUnbound card.
		 *
		 * To match the built-in option cards, render a section with class
		 * `mint-settings-card`. Wrap the title and status chip in
		 * `div.mint-ai-page__card-top`. Put the title in
		 * `h2.mint-settings-card__title` and the one-line description in
		 * `p.mint-settings-card__desc`, after that wrapper so the description
		 * sits on its own line below the title and chip. Add a status chip with
		 * class `mint-ai-page__chip`, plus `mint-ai-page__chip--ready` or
		 * `mint-ai-page__chip--needs`. Keep any missing-requirement notice
		 * outside any collapsible region, using `mint-ai-page__notice`. Add an
		 * Open steps toggle only when the card has real steps. Put that button
		 * in `div.mint-ai-page__card-top`, after the status chip. Use
		 * `type="button"`, class `mint-ai-page__steps-toggle`,
		 * `aria-expanded="false"`, `aria-controls` set to the id of the steps
		 * region, and `data-label-open` / `data-label-hide` for the Open steps
		 * and Hide steps labels. Inside the button, put the visible label in
		 * `span.mint-ai-page__steps-toggle-label`, then a chevron element with
		 * class `mint-ai-page__steps-chevron` and `aria-hidden="true"`. The
		 * chevron points down while the steps are closed and up while they are
		 * open.
		 * Give that region class `mint-ai-page__steps-panel` and the `hidden`
		 * attribute while it is closed. Mint LMS opens and closes every such
		 * toggle on the page. While the steps are closed, a card body with no
		 * `mint-ai-page__notice` takes no space. Mint LMS adds
		 * `mint-ai-page__card-body--collapsed` for that state.
		 * A card with no steps may put one action link in
		 * `div.mint-ai-page__card-top` after the chip, with class
		 * `mint-ai-page__card-action` plus Mint's button classes. It sits
		 * where the Open steps toggle sits.
		 *
		 * @since 1.1.168
		 * @since 1.1.170 Fires on every AI Assistant page load, after the built-in cards.
		 * @since 1.1.172 Documents the option-card markup and Open steps toggle.
		 * @since 1.1.173 Documents the header order and when to omit the Open steps toggle.
		 * @since 1.1.174 Documents the header Open steps toggle and chevron.
		 * @since 1.1.175 Documents the collapsed body when closed steps have no notice.
		 * @since 1.1.177 Documents the header action slot for a card with no steps.
		 */
		do_action( 'mintlms_ai_assistant_connectors' );
	}

	public static function installModalUrl( string $slug ): string {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			return '';
		}

		return network_admin_url(
			'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&TB_iframe=true&width=600&height=550'
		);
	}

	public static function pluginsScreenUrl(): string {
		return admin_url( 'plugins.php' );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function desktopCard(
		bool $abilities_available,
		string $mcp_state,
		bool $app_passwords_available,
		string $app_password_reason,
		bool $can_manage_options,
		bool $can_install_plugins
	): array {
		$card = self::emptyCard( self::CARD_DESKTOP );

		if ( ! $abilities_available ) {
			$card['missing']     = __( 'First update WordPress to 6.9 or newer so the Abilities API is available.', 'mint-lms' );
			$card['requirement'] = 'abilities';
			return $card;
		}

		if ( self::STATE_ACTIVE !== $mcp_state ) {
			$gap       = self::mcpAdapterCard( $mcp_state, $can_install_plugins );
			$gap['id'] = self::CARD_DESKTOP;
			return $gap;
		}

		if ( ! $app_passwords_available ) {
			$card['missing']     = AiAssistantSetupStatus::appPasswordMissingText( $app_password_reason, $can_manage_options );
			$card['requirement'] = 'app_passwords';
			return $card;
		}

		$card['enabled'] = true;
		return $card;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function pluginCard(
		string $id,
		string $state,
		string $slug,
		string $name,
		bool $can_install_plugins,
		bool $allow_install
	): array {
		$card = self::emptyCard( $id );
		if ( self::STATE_ACTIVE === $state ) {
			$card['enabled']      = true;
			$card['plugin_state'] = $state;
			$card['plugin_slug']  = $slug;
			$card['plugin_name']  = $name;
			return $card;
		}

		return self::applyPluginGap( $card, $state, $slug, $name, $can_install_plugins, $allow_install );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function unboundCard( string $unbound_state, string $mcp_state, bool $can_install_plugins ): array {
		$card = self::pluginCard(
			self::CARD_UNBOUND,
			$unbound_state,
			'',
			self::NAME_UNBOUND,
			$can_install_plugins,
			false
		);

		if ( ! empty( $card['enabled'] ) && self::STATE_ACTIVE !== $mcp_state ) {
			$card['enabled'] = false;
			return self::applyPluginGap(
				$card,
				$mcp_state,
				self::SLUG_MCP,
				self::NAME_MCP,
				$can_install_plugins,
				true
			);
		}

		return $card;
	}

	/**
	 * @param array<string, mixed> $card Card status.
	 * @return array<string, mixed>
	 */
	private static function applyPluginGap(
		array $card,
		string $state,
		string $slug,
		string $name,
		bool $can_install_plugins,
		bool $allow_install
	): array {
		$card['enabled']      = false;
		$card['plugin_state'] = $state;
		$card['plugin_slug']  = $slug;
		$card['plugin_name']  = $name;
		$card['requirement']  = '' !== $slug ? $slug : 'wpunbound';

		if ( self::STATE_INACTIVE === $state ) {
			$card['missing'] = sprintf(
				/* translators: %s: plugin name */
				__( 'First activate the %s plugin.', 'mint-lms' ),
				$name
			);
			$card['remedy'] = $can_install_plugins ? self::REMEDY_ACTIVATE : self::REMEDY_ASK_ADMIN;
			$card['ask']    = sprintf(
				/* translators: %s: plugin name */
				__( 'Ask your site administrator to activate %s.', 'mint-lms' ),
				$name
			);
			return $card;
		}

		$card['missing'] = sprintf(
			/* translators: %s: plugin name */
			__( 'First install and activate the %s plugin.', 'mint-lms' ),
			$name
		);

		if ( $allow_install && $can_install_plugins ) {
			$card['remedy'] = self::REMEDY_INSTALL;
			return $card;
		}

		if ( ! $allow_install && $can_install_plugins ) {
			$card['remedy'] = self::REMEDY_NONE;
			return $card;
		}

		$card['remedy'] = self::REMEDY_ASK_ADMIN;
		$card['ask']    = sprintf(
			/* translators: %s: plugin name */
			__( 'Ask your site administrator to install %s.', 'mint-lms' ),
			$name
		);

		return $card;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function emptyCard( string $id ): array {
		return array(
			'id'           => $id,
			'enabled'      => false,
			'missing'      => '',
			'requirement'  => '',
			'plugin_state' => '',
			'plugin_slug'  => '',
			'plugin_name'  => '',
			'remedy'       => self::REMEDY_NONE,
			'ask'          => '',
			'install_url'  => '',
			'activate_url' => '',
		);
	}

	/**
	 * Status chip text for an AI Assistant option card.
	 *
	 * @param array<string, mixed> $card Card status.
	 */
	public static function statusChip( array $card ): string {
		if ( ! empty( $card['enabled'] ) ) {
			return __( 'Ready', 'mint-lms' );
		}

		$requirement = isset( $card['requirement'] ) ? (string) $card['requirement'] : '';
		if ( 'abilities' === $requirement ) {
			return sprintf(
				/* translators: %s: requirement name */
				__( 'Needs %s', 'mint-lms' ),
				__( 'Abilities API', 'mint-lms' )
			);
		}
		if ( 'app_passwords' === $requirement ) {
			return sprintf(
				/* translators: %s: requirement name */
				__( 'Needs %s', 'mint-lms' ),
				__( 'Application Passwords', 'mint-lms' )
			);
		}

		$name = isset( $card['plugin_name'] ) ? (string) $card['plugin_name'] : '';
		if ( '' === $name ) {
			$name = __( 'setup', 'mint-lms' );
		}

		return sprintf(
			/* translators: %s: plugin or requirement name */
			__( 'Needs %s', 'mint-lms' ),
			$name
		);
	}

	/**
	 * Tooltip text for a Copy button on a disabled AI Assistant card.
	 *
	 * @param array<string, mixed> $card Card status.
	 */
	public static function copyBlockedTip( array $card ): string {
		$requirement = isset( $card['requirement'] ) ? (string) $card['requirement'] : '';
		if ( 'abilities' === $requirement || 'app_passwords' === $requirement ) {
			return isset( $card['missing'] ) ? (string) $card['missing'] : '';
		}

		$name = isset( $card['plugin_name'] ) ? (string) $card['plugin_name'] : '';
		if ( '' === $name ) {
			return isset( $card['missing'] ) ? (string) $card['missing'] : '';
		}

		return sprintf(
			/* translators: %s: plugin name */
			__( 'Install and activate %s first to copy this.', 'mint-lms' ),
			$name
		);
	}

	private static function normalizeState( string $state ): string {
		if ( self::STATE_ACTIVE === $state || self::STATE_INACTIVE === $state ) {
			return $state;
		}

		return self::STATE_MISSING;
	}

	private static function mcpState(): string {
		if ( McpAdapterNotice::isMcpAdapterActive() ) {
			return self::STATE_ACTIVE;
		}

		if ( self::pluginInstalled( array( 'mcp-adapter/mcp-adapter.php', 'mcp-adapter/plugin.php' ), array( 'MCP Adapter' ) ) ) {
			return self::STATE_INACTIVE;
		}

		return self::STATE_MISSING;
	}

	private static function vibeState(): string {
		$files = self::installedPluginFiles();
		$found = '';

		foreach ( $files as $file => $data ) {
			$name = isset( $data['Name'] ) ? (string) $data['Name'] : '';
			if ( str_starts_with( (string) $file, 'vibe-ai/' ) || false !== stripos( $name, 'WPVibe' ) || false !== stripos( $name, 'Vibe AI' ) ) {
				$found = (string) $file;
				if ( self::pluginFileActive( $found ) ) {
					return self::STATE_ACTIVE;
				}
			}
		}

		return '' !== $found ? self::STATE_INACTIVE : self::STATE_MISSING;
	}

	private static function unboundState(): string {
		if ( defined( 'EE_WP_UNBOUND_VERSION' ) ) {
			return self::STATE_ACTIVE;
		}

		if ( self::pluginInstalled( array( 'wp-unbound/ee-wp-unbound.php', 'ee-wp-unbound/ee-wp-unbound.php' ), array( 'WPUnbound' ) ) ) {
			return self::STATE_INACTIVE;
		}

		foreach ( self::installedPluginFiles() as $file => $data ) {
			unset( $data );
			if ( str_ends_with( (string) $file, '/ee-wp-unbound.php' ) ) {
				return self::STATE_INACTIVE;
			}
		}

		return self::STATE_MISSING;
	}

	/**
	 * @param list<string>   $candidates Plugin files.
	 * @param list<string>   $names      Plugin names.
	 */
	private static function pluginInstalled( array $candidates, array $names ): bool {
		$files = self::installedPluginFiles();

		foreach ( $candidates as $candidate ) {
			if ( isset( $files[ $candidate ] ) ) {
				return true;
			}
		}

		foreach ( $files as $data ) {
			$name = isset( $data['Name'] ) ? (string) $data['Name'] : '';
			foreach ( $names as $wanted ) {
				if ( 0 === strcasecmp( $name, $wanted ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function installedPluginFiles(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		return is_array( $plugins ) ? $plugins : array();
	}

	private static function pluginFileActive( string $file ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( is_plugin_active( $file ) ) {
			return true;
		}

		return is_multisite() && function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file );
	}
}
