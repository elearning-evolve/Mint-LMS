<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Certificate;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Certificate\CertificateDefaults;
use MintLMS\Application\Contract\CertificateSettingsInterface;

final class WpCertificateSettings implements CertificateSettingsInterface {

	/**
	 * @return array<string, mixed>
	 */
	public function getSettings(): array {
		$stored = get_option( CertificateDefaults::OPTION, null );
		if ( ! is_array( $stored ) ) {
			return $this->sanitize( CertificateDefaults::settings() );
		}

		return $this->sanitize( array_merge( CertificateDefaults::settings(), $stored ) );
	}

	public function getDateFormat(): string {
		$format = get_option( 'date_format' );

		return is_string( $format ) && '' !== $format ? $format : 'F j, Y';
	}

	/**
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $input ): array {
		$defaults = CertificateDefaults::settings();
		$mode     = isset( $input['mode'] ) ? sanitize_key( (string) $input['mode'] ) : 'design';
		$design   = isset( $input['design'] ) ? sanitize_key( (string) $input['design'] ) : 'classic';
		$paper    = isset( $input['paper'] ) ? sanitize_key( (string) $input['paper'] ) : 'a4';
		$orient   = isset( $input['orientation'] ) ? sanitize_key( (string) $input['orientation'] ) : 'landscape';
		$accent   = isset( $input['accent'] ) ? (string) $input['accent'] : (string) $defaults['accent'];
		$accent   = sanitize_hex_color( $accent );

		return array(
			'mode'         => in_array( $mode, array( 'design', 'custom' ), true ) ? $mode : 'design',
			'design'       => in_array( $design, CertificateDefaults::designs(), true ) ? $design : 'classic',
			'logo_id'      => isset( $input['logo_id'] ) ? max( 0, absint( $input['logo_id'] ) ) : 0,
			'signature_id' => isset( $input['signature_id'] ) ? max( 0, absint( $input['signature_id'] ) ) : 0,
			'accent'       => is_string( $accent ) && '' !== $accent ? $accent : (string) $defaults['accent'],
			'title'        => isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : (string) $defaults['title'],
			'line'         => isset( $input['line'] ) ? sanitize_text_field( (string) $input['line'] ) : (string) $defaults['line'],
			'signed_by'    => isset( $input['signed_by'] ) ? sanitize_text_field( (string) $input['signed_by'] ) : '',
			'role'         => isset( $input['role'] ) ? sanitize_text_field( (string) $input['role'] ) : '',
			'paper'        => in_array( $paper, array( 'a4', 'letter' ), true ) ? $paper : 'a4',
			'orientation'  => in_array( $orient, array( 'landscape', 'portrait' ), true ) ? $orient : 'landscape',
			'custom_html'  => CertificateHtmlSanitizer::sanitize( isset( $input['custom_html'] ) ? (string) $input['custom_html'] : (string) $defaults['custom_html'] ),
		);
	}

	/**
	 * @param array<string, mixed> $settings Sanitized settings.
	 */
	public function save( array $settings ): void {
		$clean = $this->sanitize( $settings );
		update_option( CertificateDefaults::OPTION, $clean, false );

		if ( 'custom' === $clean['mode'] ) {
			update_option( CertificateDefaults::LEGACY_OPTION, (string) $clean['custom_html'], false );
		}
	}

	/**
	 * Settings plus media previews for the designer.
	 *
	 * @return array<string, mixed>
	 */
	public function designerPayload(): array {
		$settings                  = $this->getSettings();
		$settings['logo_url']      = $this->attachmentUrl( (int) $settings['logo_id'] );
		$settings['signature_url'] = $this->attachmentUrl( (int) $settings['signature_id'] );

		return $settings;
	}

	private function attachmentUrl( int $attachmentId ): string {
		if ( $attachmentId <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $attachmentId, 'medium' );

		return is_string( $url ) ? $url : '';
	}
}
