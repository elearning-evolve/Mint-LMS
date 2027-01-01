<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Migration;

defined( 'ABSPATH' ) || exit;

final class Migration_004_CertificateTemplate implements MigrationInterface {

	public function version(): string {
		return '004';
	}

	public function up( \wpdb $wpdb ): void {
		unset( $wpdb );

		if ( false !== get_option( 'mintlms_certificate_template', false ) ) {
			return;
		}

		add_option( 'mintlms_certificate_template', \MintLMS\Application\Certificate\CertificateDefaults::migrationDefaultTemplate(), '', false );
	}
}
