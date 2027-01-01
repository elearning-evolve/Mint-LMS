<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Migration;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Certificate\CertificateDefaults;
use MintLMS\Infrastructure\Database\Schema;

/**
 * Certificate designer settings and the issued-certificate table.
 *
 * An untouched legacy template becomes the Classic design. An edited template
 * is kept exactly and switches the site to custom HTML.
 */
final class Migration_015_CertificateDesigner implements MigrationInterface {

	public function version(): string {
		return '015';
	}

	public function up( \wpdb $wpdb ): void {
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset = $wpdb->get_charset_collate();
		$table   = Schema::validateTable( Schema::certificatesTable( $wpdb->prefix ), $wpdb->prefix );

		dbDelta(
			"CREATE TABLE {$table} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                code varchar(64) NOT NULL,
                user_id bigint(20) unsigned NOT NULL,
                course_id bigint(20) unsigned NOT NULL,
                issued_at datetime NOT NULL,
                snapshot longtext NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY code (code),
                UNIQUE KEY user_course (user_id, course_id),
                KEY course_id (course_id)
            ) {$charset};"
		);

		if ( false !== get_option( CertificateDefaults::OPTION, false ) ) {
			return;
		}

		$stored   = get_option( CertificateDefaults::LEGACY_OPTION, '' );
		$stored   = is_string( $stored ) ? $stored : '';
		$settings = CertificateDefaults::settings();

		if ( CertificateDefaults::isUntouchedTemplate( $stored, $this->translatedDefaults() ) ) {
			$settings['mode']   = 'design';
			$settings['design'] = 'classic';
		} else {
			$settings['mode']        = 'custom';
			$settings['custom_html'] = $stored;
		}

		add_option( CertificateDefaults::OPTION, $settings, '', false );
		unset( $stored );
	}

	/**
	 * Translated copies of the historical defaults, so a translated untouched template stays Classic.
	 *
	 * @return list<string>
	 */
	private function translatedDefaults(): array {
		$migration = '<div class="mint-certificate">
	<h1 class="mint-certificate__title">' . esc_html__( 'Certificate of Completion', 'mint-lms' ) . '</h1>
	<p class="mint-certificate__body">' .
			esc_html__( 'This certifies that', 'mint-lms' ) . ' <strong>{{student_name}}</strong> ' .
			esc_html__( 'has successfully completed', 'mint-lms' ) . ' <strong>{{course_name}}</strong> ' .
			esc_html__( 'on', 'mint-lms' ) . ' <strong>{{completion_date}}</strong>.</p>
</div>';

		$provider = '<div class="mint-certificate"><h1>' . esc_html__( 'Certificate of Completion', 'mint-lms' ) . '</h1><p>' .
			esc_html__( 'This certifies that', 'mint-lms' ) . ' {{student_name}} ' .
			esc_html__( 'has successfully completed', 'mint-lms' ) . ' {{course_name}} ' .
			esc_html__( 'on', 'mint-lms' ) . ' {{completion_date}}.</p></div>';

		return array( $migration, $provider );
	}
}
