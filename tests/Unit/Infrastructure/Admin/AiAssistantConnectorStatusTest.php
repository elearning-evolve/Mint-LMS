<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure\Admin;

use MintLMS\Infrastructure\Admin\AiAssistantConnectorStatus;
use PHPUnit\Framework\TestCase;

final class AiAssistantConnectorStatusTest extends TestCase
{
	public function test_desktop_card_is_enabled_when_requirements_are_met(): void
	{
		$cards = $this->cards(true, 'active', true, 'active', 'active', true);

		$this->assertTrue($cards['desktop']['enabled']);
		$this->assertSame('', $cards['desktop']['missing']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_NONE, $cards['desktop']['remedy']);
	}

	public function test_desktop_card_is_disabled_when_mcp_adapter_is_missing(): void
	{
		$cards = $this->cards(true, 'missing', true, 'active', 'active', true);

		$this->assertFalse($cards['desktop']['enabled']);
		$this->assertSame('missing', $cards['desktop']['plugin_state']);
		$this->assertSame('mcp-adapter', $cards['desktop']['plugin_slug']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_INSTALL, $cards['desktop']['remedy']);
		$this->assertSame('First install and activate the MCP Adapter plugin.', $cards['desktop']['missing']);
	}

	public function test_desktop_card_asks_to_activate_when_mcp_adapter_is_installed_but_inactive(): void
	{
		$cards = $this->cards(true, 'inactive', true, 'active', 'active', true);

		$this->assertFalse($cards['desktop']['enabled']);
		$this->assertSame('inactive', $cards['desktop']['plugin_state']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_ACTIVATE, $cards['desktop']['remedy']);
		$this->assertSame('First activate the MCP Adapter plugin.', $cards['desktop']['missing']);
	}

	public function test_desktop_card_asks_admin_when_user_cannot_install_plugins(): void
	{
		$cards = $this->cards(true, 'missing', true, 'active', 'active', false);

		$this->assertSame(AiAssistantConnectorStatus::REMEDY_ASK_ADMIN, $cards['desktop']['remedy']);
		$this->assertSame('Ask your site administrator to install MCP Adapter.', $cards['desktop']['ask']);
	}

	public function test_desktop_card_is_disabled_when_abilities_or_application_passwords_are_missing(): void
	{
		$abilities = $this->cards(false, 'active', true, 'active', 'active', true);
		$passwords = $this->cards(true, 'active', false, 'active', 'active', true);

		$this->assertFalse($abilities['desktop']['enabled']);
		$this->assertSame('abilities', $abilities['desktop']['requirement']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_NONE, $abilities['desktop']['remedy']);
		$this->assertFalse($passwords['desktop']['enabled']);
		$this->assertSame('app_passwords', $passwords['desktop']['requirement']);
	}

	public function test_wpvibe_card_is_enabled_when_wpvibe_is_active(): void
	{
		$cards = $this->cards(true, 'active', true, 'active', 'missing', true);

		$this->assertTrue($cards['wpvibe']['enabled']);
		$this->assertSame('', $cards['wpvibe']['missing']);
	}

	public function test_wpvibe_card_is_disabled_when_wpvibe_is_missing(): void
	{
		$cards = $this->cards(true, 'active', true, 'missing', 'active', true);

		$this->assertFalse($cards['wpvibe']['enabled']);
		$this->assertSame('vibe-ai', $cards['wpvibe']['plugin_slug']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_INSTALL, $cards['wpvibe']['remedy']);
		$this->assertSame('First install and activate the WPVibe plugin.', $cards['wpvibe']['missing']);
	}

	public function test_wpvibe_card_asks_to_activate_when_wpvibe_is_installed_but_inactive(): void
	{
		$cards = $this->cards(true, 'active', true, 'inactive', 'active', true);

		$this->assertFalse($cards['wpvibe']['enabled']);
		$this->assertSame('inactive', $cards['wpvibe']['plugin_state']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_ACTIVATE, $cards['wpvibe']['remedy']);
		$this->assertSame('First activate the WPVibe plugin.', $cards['wpvibe']['missing']);
	}

	public function test_wpunbound_card_is_enabled_when_wpunbound_and_mcp_adapter_are_active(): void
	{
		$cards = $this->cards(true, 'active', true, 'missing', 'active', true);

		$this->assertTrue($cards['wpunbound']['enabled']);
		$this->assertTrue($cards['render_unbound_action']);
	}

	public function test_wpunbound_card_is_disabled_when_wpunbound_is_missing(): void
	{
		$cards = $this->cards(true, 'active', true, 'active', 'missing', true);

		$this->assertFalse($cards['wpunbound']['enabled']);
		$this->assertFalse($cards['render_unbound_action']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_NONE, $cards['wpunbound']['remedy']);
		$this->assertSame('First install and activate the WPUnbound plugin.', $cards['wpunbound']['missing']);
		$this->assertSame('', $cards['wpunbound']['plugin_slug']);

		$instructor = $this->cards(true, 'active', true, 'active', 'missing', false);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_ASK_ADMIN, $instructor['wpunbound']['remedy']);
		$this->assertSame('Ask your site administrator to install WPUnbound.', $instructor['wpunbound']['ask']);
	}

	public function test_wpunbound_card_asks_to_activate_when_wpunbound_is_installed_but_inactive(): void
	{
		$cards = $this->cards(true, 'active', true, 'active', 'inactive', true);

		$this->assertFalse($cards['wpunbound']['enabled']);
		$this->assertFalse($cards['render_unbound_action']);
		$this->assertSame('inactive', $cards['wpunbound']['plugin_state']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_ACTIVATE, $cards['wpunbound']['remedy']);
		$this->assertSame('First activate the WPUnbound plugin.', $cards['wpunbound']['missing']);
	}

	public function test_wpunbound_card_is_disabled_when_mcp_adapter_is_missing(): void
	{
		$cards = $this->cards(true, 'missing', true, 'active', 'active', true);

		$this->assertFalse($cards['wpunbound']['enabled']);
		$this->assertTrue($cards['render_unbound_action']);
		$this->assertSame('mcp-adapter', $cards['wpunbound']['plugin_slug']);
		$this->assertSame('First install and activate the MCP Adapter plugin.', $cards['wpunbound']['missing']);
	}

	public function test_connector_hook_has_no_callback_by_default(): void
	{
		unset($GLOBALS['mintlms_test_actions']['mintlms_ai_assistant_connectors']);

		$this->assertFalse(AiAssistantConnectorStatus::connectorHookHasCallback());
	}

	public function test_connector_hook_detects_an_attached_callback(): void
	{
		unset($GLOBALS['mintlms_test_actions']['mintlms_ai_assistant_connectors']);
		add_action(
			'mintlms_ai_assistant_connectors',
			static function (): void {
			}
		);

		$this->assertTrue(AiAssistantConnectorStatus::connectorHookHasCallback());
		unset($GLOBALS['mintlms_test_actions']['mintlms_ai_assistant_connectors']);
	}

	public function test_wpunbound_url_filter_defaults_to_empty(): void
	{
		$cards = $this->cards(true, 'active', true, 'active', 'missing', true);

		$this->assertSame('', $cards['wpunbound_url']);
	}

	public function test_status_chip_says_ready_or_needs_the_missing_item(): void
	{
		$ready   = $this->cards(true, 'active', true, 'active', 'missing', true);
		$mcp     = $this->cards(true, 'missing', true, 'active', 'missing', true);
		$vibe    = $this->cards(true, 'active', true, 'missing', 'missing', true);
		$ability = $this->cards(false, 'active', true, 'active', 'missing', true);

		$this->assertSame('Ready', AiAssistantConnectorStatus::statusChip($ready['desktop']));
		$this->assertSame('Needs MCP Adapter', AiAssistantConnectorStatus::statusChip($mcp['desktop']));
		$this->assertSame('Needs WPVibe', AiAssistantConnectorStatus::statusChip($vibe['wpvibe']));
		$this->assertSame('Needs Abilities API', AiAssistantConnectorStatus::statusChip($ability['desktop']));
	}

	public function test_copy_blocked_tip_names_the_missing_plugin(): void
	{
		$desktop = $this->cards(true, 'missing', true, 'active', 'missing', true);
		$wpvibe  = $this->cards(true, 'active', true, 'missing', 'missing', true);

		$this->assertSame('Install and activate MCP Adapter first to copy this.', AiAssistantConnectorStatus::copyBlockedTip($desktop['desktop']));
		$this->assertSame('Install and activate WPVibe first to copy this.', AiAssistantConnectorStatus::copyBlockedTip($wpvibe['wpvibe']));
	}

	public function test_mcp_adapter_tile_reuses_the_option_a_install_activate_and_ask_remedies(): void
	{
		$missing  = $this->cards(true, 'missing', true, 'active', 'active', true);
		$inactive = $this->cards(true, 'inactive', true, 'active', 'active', true);
		$ask      = $this->cards(true, 'missing', true, 'active', 'active', false);
		$abilities_missing = $this->cards(false, 'missing', true, 'active', 'active', true);

		$this->assertSame(AiAssistantConnectorStatus::REMEDY_INSTALL, $missing['mcp_adapter']['remedy']);
		$this->assertSame($missing['desktop']['remedy'], $missing['mcp_adapter']['remedy']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_ACTIVATE, $inactive['mcp_adapter']['remedy']);
		$this->assertSame($inactive['desktop']['remedy'], $inactive['mcp_adapter']['remedy']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_ASK_ADMIN, $ask['mcp_adapter']['remedy']);
		$this->assertSame('Ask your site administrator to install MCP Adapter.', $ask['mcp_adapter']['ask']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_NONE, $abilities_missing['desktop']['remedy']);
		$this->assertSame(AiAssistantConnectorStatus::REMEDY_INSTALL, $abilities_missing['mcp_adapter']['remedy']);
	}

	public function test_copy_blocked_tip_uses_the_plain_abilities_or_password_reason(): void
	{
		$abilities = $this->cards(false, 'active', true, 'active', 'missing', true);
		$passwords = $this->cards(true, 'active', false, 'active', 'missing', true);

		$this->assertSame($abilities['desktop']['missing'], AiAssistantConnectorStatus::copyBlockedTip($abilities['desktop']));
		$this->assertSame($passwords['desktop']['missing'], AiAssistantConnectorStatus::copyBlockedTip($passwords['desktop']));
		$this->assertSame('First update WordPress to 6.9 or newer so the Abilities API is available.', $abilities['desktop']['missing']);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function cards(
		bool $abilities,
		string $mcp,
		bool $app_passwords,
		string $vibe,
		string $unbound,
		bool $can_install
	): array {
		return AiAssistantConnectorStatus::evaluate(
			$abilities,
			$mcp,
			$app_passwords,
			'',
			true,
			$vibe,
			$unbound,
			$can_install
		);
	}
}
