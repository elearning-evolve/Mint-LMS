<?php
declare(strict_types=1);

namespace MintLMS\Application\Certificate;

defined( 'ABSPATH' ) || exit;

/**
 * Certificate designer defaults and the historical HTML templates.
 *
 * Legacy strings stay here so migration, the settings fallback, and the
 * template provider share one source. Do not change a legacy string: an
 * untouched stored template is recognized by an exact match.
 */
final class CertificateDefaults {

	public const OPTION = 'mintlms_certificate_settings';

	public const LEGACY_OPTION = 'mintlms_certificate_template';

	/**
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		return array(
			'mode'         => 'design',
			'design'       => 'classic',
			'logo_id'      => 0,
			'signature_id' => 0,
			'accent'       => '#5FE6AE',
			'title'        => 'Certificate of Completion',
			'line'         => 'has successfully completed',
			'signed_by'    => '',
			'role'         => '',
			'paper'        => 'a4',
			'orientation'  => 'landscape',
			'custom_html'  => self::providerDefaultTemplate(),
		);
	}

	/**
	 * Template written by Migration_004 when the option was missing.
	 */
	public static function migrationDefaultTemplate(): string {
		return '<div class="mint-certificate">
	<h1 class="mint-certificate__title">Certificate of Completion</h1>
	<p class="mint-certificate__body">This certifies that <strong>{{student_name}}</strong> has successfully completed <strong>{{course_name}}</strong> on <strong>{{completion_date}}</strong>.</p>
</div>';
	}

	/**
	 * Fallback used by the certificate template provider.
	 */
	public static function providerDefaultTemplate(): string {
		return '<div class="mint-certificate"><h1>Certificate of Completion</h1><p>This certifies that {{student_name}} has successfully completed {{course_name}} on {{completion_date}}.</p></div>';
	}

	/**
	 * Fallback shown in Settings when the stored template was empty.
	 */
	public static function settingsFallbackTemplate(): string {
		return "<div class=\"mint-certificate\">\n  <h1>Certificate of Completion</h1>\n  <p>This certifies that <strong>{{student_name}}</strong> has completed <strong>{{course_name}}</strong> on <strong>{{completion_date}}</strong>.</p>\n</div>";
	}

	/**
	 * Historical defaults that count as untouched.
	 *
	 * @return list<string>
	 */
	public static function untouchedTemplates(): array {
		return array(
			self::migrationDefaultTemplate(),
			self::providerDefaultTemplate(),
			self::settingsFallbackTemplate(),
		);
	}

	/**
	 * Whether a stored template is still one of the shipped defaults.
	 *
	 * @param list<string> $extraCandidates Translated copies of the same defaults.
	 */
	public static function isUntouchedTemplate( string $stored, array $extraCandidates = array() ): bool {
		$normalized = self::normalizeTemplate( $stored );
		if ( '' === $normalized ) {
			return true;
		}

		$candidates = array_merge( self::untouchedTemplates(), $extraCandidates );
		foreach ( $candidates as $candidate ) {
			if ( $normalized === self::normalizeTemplate( $candidate ) ) {
				return true;
			}
		}

		return false;
	}

	public static function normalizeTemplate( string $template ): string {
		$collapsed = preg_replace( '/\s+/', ' ', trim( $template ) );

		return is_string( $collapsed ) ? $collapsed : trim( $template );
	}

	/**
	 * @return list<string>
	 */
	public static function designs(): array {
		return array( 'classic', 'modern', 'minimal', 'bold' );
	}
}
