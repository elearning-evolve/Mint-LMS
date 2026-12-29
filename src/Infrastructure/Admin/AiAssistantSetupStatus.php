<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Admin;

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\Ai\McpAdapterNotice;

/**
 * Read-only setup checks for the AI Assistant admin page.
 */
final class AiAssistantSetupStatus {

	public const REASON_HTTPS      = 'https';
	public const REASON_BASIC_AUTH = 'basic_auth';
	public const REASON_RESTRICTED = 'restricted';

	/**
	 * @return array{
	 *   abilities: bool,
	 *   mcp: bool,
	 *   app_passwords: bool,
	 *   app_password_reason: string,
	 *   endpoint: string,
	 *   endpoint_ok: bool,
	 *   can_activate_plugins: bool,
	 *   can_manage_options: bool,
	 *   show_mcp_install_link: bool,
	 *   ask_admin_for_mcp: bool,
	 *   ask_admin_for_app_passwords: bool
	 * }
	 */
	public static function collect(): array {
		$user_id = get_current_user_id();
		$app_ok  = false;

		if ( $user_id > 0 && function_exists( 'wp_is_application_passwords_available_for_user' ) ) {
			$app_ok = (bool) wp_is_application_passwords_available_for_user( $user_id );
		}

		$supported  = ! function_exists( 'wp_is_application_passwords_supported' ) || wp_is_application_passwords_supported();
		$basic_auth = function_exists( 'wp_is_site_protected_by_basic_auth' ) && wp_is_site_protected_by_basic_auth();
		$endpoint   = rest_url( 'mcp/mcp-adapter-default-server' );
		$mcp_active = McpAdapterNotice::isMcpAdapterActive();

		return self::evaluate(
			function_exists( 'wp_register_ability' ),
			$mcp_active,
			$app_ok,
			$basic_auth,
			is_string( $endpoint ) ? $endpoint : '',
			current_user_can( 'activate_plugins' ),
			current_user_can( 'manage_options' ),
			$supported,
			$mcp_active && self::mcpEndpointRouteRegistered()
		);
	}

	/**
	 * @return array{
	 *   abilities: bool,
	 *   mcp: bool,
	 *   app_passwords: bool,
	 *   app_password_reason: string,
	 *   endpoint: string,
	 *   endpoint_ok: bool,
	 *   can_activate_plugins: bool,
	 *   can_manage_options: bool,
	 *   show_mcp_install_link: bool,
	 *   ask_admin_for_mcp: bool,
	 *   ask_admin_for_app_passwords: bool
	 * }
	 */
	public static function evaluate(
		bool $abilities_available,
		bool $mcp_active,
		bool $app_passwords_available,
		bool $basic_auth_protected,
		string $endpoint,
		bool $can_activate_plugins,
		bool $can_manage_options,
		bool $app_passwords_supported = true,
		bool $endpoint_route_registered = true
	): array {
		$reason = '';
		if ( ! $app_passwords_available ) {
			if ( ! $app_passwords_supported ) {
				$reason = self::REASON_HTTPS;
			} elseif ( $basic_auth_protected ) {
				$reason = self::REASON_BASIC_AUTH;
			} else {
				$reason = self::REASON_RESTRICTED;
			}
		}

		$endpoint = trim( $endpoint );

		return array(
			'abilities'                   => $abilities_available,
			'mcp'                         => $mcp_active,
			'app_passwords'               => $app_passwords_available,
			'app_password_reason'         => $reason,
			'endpoint'                    => $endpoint,
			'endpoint_ok'                 => $mcp_active && $endpoint_route_registered && '' !== $endpoint,
			'can_activate_plugins'        => $can_activate_plugins,
			'can_manage_options'          => $can_manage_options,
			'show_mcp_install_link'       => ! $mcp_active && $can_activate_plugins,
			'ask_admin_for_mcp'           => ! $mcp_active && ! $can_activate_plugins,
			'ask_admin_for_app_passwords' => ! $app_passwords_available && ! $can_manage_options,
		);
	}

	/**
	 * Whether MCP Adapter has registered the default MCP REST route.
	 */
	private static function mcpEndpointRouteRegistered(): bool {
		if ( ! function_exists( 'rest_get_server' ) ) {
			return false;
		}

		$server = rest_get_server();
		if ( ! is_object( $server ) || ! method_exists( $server, 'get_routes' ) ) {
			return false;
		}

		$routes = $server->get_routes();
		if ( ! is_array( $routes ) ) {
			return false;
		}

		$route = '/mcp/mcp-adapter-default-server';
		foreach ( array_keys( $routes ) as $registered ) {
			if ( ! is_string( $registered ) ) {
				continue;
			}
			if ( $route === $registered || str_starts_with( $registered, $route . '/' ) || str_starts_with( $registered, $route . '(' ) ) {
				return true;
			}
		}

		return false;
	}

	public static function mcpMissingText( bool $can_activate_plugins ): string {
		if ( $can_activate_plugins ) {
			return __( 'Install or activate MCP Adapter.', 'mint-lms' );
		}

		return __( 'Ask your site administrator to install and activate the MCP Adapter plugin.', 'mint-lms' );
	}

	public static function appPasswordMissingText( string $reason, bool $can_manage_options ): string {
		if ( self::REASON_HTTPS === $reason ) {
			$text = __( 'Application Passwords need HTTPS. This site is not using HTTPS. (For a local development site, set WP_ENVIRONMENT_TYPE to local.)', 'mint-lms' );
		} elseif ( self::REASON_BASIC_AUTH === $reason ) {
			$text = __( 'Server Basic Authentication blocks Application Passwords.', 'mint-lms' );
		} else {
			$text = __( 'Your site or a plugin restricts Application Passwords for your role.', 'mint-lms' );
		}

		if ( ! $can_manage_options ) {
			$text .= ' ' . __( 'Ask your site administrator.', 'mint-lms' );
		}

		return $text;
	}

	public static function claudeDesktopConfig( string $endpoint, string $username ): string {
		$config = array(
			'mcpServers' => array(
				'mint-lms' => array(
					'command' => 'npx',
					'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
					'env'     => array(
						'WP_API_URL'      => $endpoint,
						'WP_API_USERNAME' => $username,
						'WP_API_PASSWORD' => 'YOUR_APPLICATION_PASSWORD',
					),
				),
			),
		);

		$json = wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		return is_string( $json ) ? $json : '';
	}
}
