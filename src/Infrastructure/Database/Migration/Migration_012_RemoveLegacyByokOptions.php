<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Migration;

defined( 'ABSPATH' ) || exit;

use MintLMS\Infrastructure\Admin\AiAssistantPage;

/**
 * Drop leftover Bring-Your-Own-Key AI options from older releases.
 */
final class Migration_012_RemoveLegacyByokOptions implements MigrationInterface {

	public function version(): string {
		return '012';
	}

	public function up( \wpdb $wpdb ): void {
		unset( $wpdb );

		AiAssistantPage::cleanupLegacyByokOptions();
	}
}
