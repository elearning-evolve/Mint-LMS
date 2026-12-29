<?php
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View/template variables scoped to this file.

use MintLMS\Infrastructure\Admin\AiAssistantConnectorStatus;
use MintLMS\Infrastructure\Admin\AiAssistantSetupStatus;
use MintLMS\Infrastructure\Admin\ViewRenderer;

$renderer   = new ViewRenderer();
$user       = wp_get_current_user();
$username   = ( $user instanceof WP_User ) ? (string) $user->user_login : '';
$status     = AiAssistantSetupStatus::collect();
$connectors = AiAssistantConnectorStatus::collect( $status );

$content = $renderer->render(
	'admin/_ai-assistant-content',
	array(
		'renderer'   => $renderer,
		'status'     => $status,
		'connectors' => $connectors,
		'config'     => AiAssistantSetupStatus::claudeDesktopConfig( $status['endpoint'], $username ),
	)
);

$renderer->echo(
	'admin/layout',
	array(
		'pageLabel'     => __( 'AI Assistant', 'mint-lms' ),
		'content'       => $content,
		'maxWidthClass' => 'mint-max-w-wide',
		'headerActions' => '<span class="mint-hidden" aria-hidden="true"></span>',
	)
);
