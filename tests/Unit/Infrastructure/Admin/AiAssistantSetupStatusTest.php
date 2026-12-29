<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure\Admin;

use MintLMS\Infrastructure\Admin\AiAssistantSetupStatus;
use PHPUnit\Framework\TestCase;

final class AiAssistantSetupStatusTest extends TestCase
{
	public function test_each_check_can_be_ok(): void
	{
		$status = AiAssistantSetupStatus::evaluate(
			true,
			true,
			true,
			false,
			'https://example.com/wp-json/mcp/mcp-adapter-default-server',
			true,
			true
		);

		$this->assertTrue($status['abilities']);
		$this->assertTrue($status['mcp']);
		$this->assertTrue($status['app_passwords']);
		$this->assertSame('', $status['app_password_reason']);
		$this->assertTrue($status['endpoint_ok']);
	}

	public function test_each_check_can_be_missing(): void
	{
		$status = AiAssistantSetupStatus::evaluate(false, false, false, false, '', true, true);

		$this->assertFalse($status['abilities']);
		$this->assertFalse($status['mcp']);
		$this->assertFalse($status['app_passwords']);
		$this->assertFalse($status['endpoint_ok']);
	}

	public function test_missing_application_passwords_reports_basic_auth_only_when_protected(): void
	{
		$basic = AiAssistantSetupStatus::evaluate(true, true, false, true, 'https://example.com/mcp', true, true);
		$other = AiAssistantSetupStatus::evaluate(true, true, false, false, 'https://example.com/mcp', true, true);

		$this->assertSame(AiAssistantSetupStatus::REASON_BASIC_AUTH, $basic['app_password_reason']);
		$this->assertSame(AiAssistantSetupStatus::REASON_RESTRICTED, $other['app_password_reason']);
	}

	public function test_available_application_passwords_ignore_basic_auth_flag(): void
	{
		$status = AiAssistantSetupStatus::evaluate(true, true, true, true, 'https://example.com/mcp', true, true);

		$this->assertTrue($status['app_passwords']);
		$this->assertSame('', $status['app_password_reason']);
	}

	public function test_claude_config_keeps_password_placeholder(): void
	{
		$json = AiAssistantSetupStatus::claudeDesktopConfig(
			'https://example.com/wp-json/mcp/mcp-adapter-default-server',
			'editor'
		);

		$this->assertStringContainsString('YOUR_APPLICATION_PASSWORD', $json);
		$this->assertStringContainsString('https://example.com/wp-json/mcp/mcp-adapter-default-server', $json);
		$this->assertStringContainsString('"WP_API_USERNAME": "editor"', $json);
		$this->assertStringNotContainsString('xxxx', $json);
	}

	public function test_instructor_status_output_asks_admin_and_hides_plugin_install_link(): void
	{
		$status = AiAssistantSetupStatus::evaluate(
			true,
			false,
			false,
			false,
			'https://example.com/wp-json/mcp/mcp-adapter-default-server',
			false,
			false
		);

		$this->assertFalse($status['can_activate_plugins']);
		$this->assertFalse($status['can_manage_options']);
		$this->assertFalse($status['show_mcp_install_link']);
		$this->assertTrue($status['ask_admin_for_mcp']);
		$this->assertTrue($status['ask_admin_for_app_passwords']);
		$this->assertSame(
			'Ask your site administrator to install and activate the MCP Adapter plugin.',
			AiAssistantSetupStatus::mcpMissingText(false)
		);
		$this->assertSame(
			'Your site or a plugin restricts Application Passwords for your role. Ask your site administrator.',
			AiAssistantSetupStatus::appPasswordMissingText($status['app_password_reason'], false)
		);
		$this->assertSame('https://example.com/wp-json/mcp/mcp-adapter-default-server', $status['endpoint']);
		$this->assertFalse($status['endpoint_ok']);
	}

	public function test_admin_status_output_keeps_plugin_install_link_and_plain_password_reason(): void
	{
		$status = AiAssistantSetupStatus::evaluate(
			true,
			false,
			false,
			true,
			'https://example.com/wp-json/mcp/mcp-adapter-default-server',
			true,
			true
		);

		$this->assertTrue($status['can_activate_plugins']);
		$this->assertTrue($status['can_manage_options']);
		$this->assertTrue($status['show_mcp_install_link']);
		$this->assertFalse($status['ask_admin_for_mcp']);
		$this->assertFalse($status['ask_admin_for_app_passwords']);
		$this->assertSame('Install or activate MCP Adapter.', AiAssistantSetupStatus::mcpMissingText(true));
		$this->assertSame(
			'Server Basic Authentication blocks Application Passwords.',
			AiAssistantSetupStatus::appPasswordMissingText($status['app_password_reason'], true)
		);
		$this->assertSame('https://example.com/wp-json/mcp/mcp-adapter-default-server', $status['endpoint']);
		$this->assertFalse($status['endpoint_ok']);
	}

	public function test_missing_mcp_adapter_keeps_the_endpoint_check_missing_even_when_an_address_exists(): void
	{
		$status = AiAssistantSetupStatus::evaluate(
			true,
			false,
			true,
			false,
			'https://example.com/wp-json/mcp/mcp-adapter-default-server',
			true,
			true,
			true,
			true
		);

		$this->assertFalse($status['mcp']);
		$this->assertSame('https://example.com/wp-json/mcp/mcp-adapter-default-server', $status['endpoint']);
		$this->assertFalse($status['endpoint_ok']);
	}

	public function test_endpoint_check_is_missing_when_the_mcp_route_is_not_registered(): void
	{
		$status = AiAssistantSetupStatus::evaluate(
			true,
			true,
			true,
			false,
			'https://example.com/wp-json/mcp/mcp-adapter-default-server',
			true,
			true,
			true,
			false
		);

		$this->assertTrue($status['mcp']);
		$this->assertFalse($status['endpoint_ok']);
	}

	public function test_missing_application_passwords_reports_https_before_other_reasons(): void
	{
		$status = AiAssistantSetupStatus::evaluate(
			true,
			true,
			false,
			true,
			'https://example.com/mcp',
			true,
			false,
			false
		);

		$this->assertSame(AiAssistantSetupStatus::REASON_HTTPS, $status['app_password_reason']);
		$this->assertSame(
			'Application Passwords need HTTPS. This site is not using HTTPS. (For a local development site, set WP_ENVIRONMENT_TYPE to local.) Ask your site administrator.',
			AiAssistantSetupStatus::appPasswordMissingText($status['app_password_reason'], false)
		);
	}
}
