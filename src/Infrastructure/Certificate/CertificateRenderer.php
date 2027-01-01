<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Certificate;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Certificate\CertificateDefaults;
use MintLMS\Application\Contract\CertificateRendererInterface;

/**
 * Builds certificate HTML for both the live preview and the PDF.
 */
final class CertificateRenderer implements CertificateRendererInterface {

	public function __construct(
		private string $pluginPath,
	) {
	}

	/**
	 * @param array<string, mixed>  $settings Certificate settings.
	 * @param array<string, string> $student  Student and course values.
	 */
	public function render( array $settings, array $student ): string {
		$settings = array_merge( CertificateDefaults::settings(), $settings );
		$mode     = (string) ( $settings['mode'] ?? 'design' );

		if ( 'custom' === $mode ) {
			return $this->renderCustom( $settings, $student );
		}

		return $this->renderDesign( $settings, $student );
	}

	/**
	 * @param array<string, mixed>  $settings Settings.
	 * @param array<string, string> $student  Values.
	 */
	private function renderDesign( array $settings, array $student ): string {
		$design = (string) ( $settings['design'] ?? 'classic' );
		if ( ! in_array( $design, CertificateDefaults::designs(), true ) ) {
			$design = 'classic';
		}

		$paper       = $this->paperSize( $settings );
		$certificate = array(
			'design'          => $design,
			'title'           => (string) ( $settings['title'] ?? '' ),
			'line'            => (string) ( $settings['line'] ?? '' ),
			'signed_by'       => (string) ( $settings['signed_by'] ?? '' ),
			'role'            => (string) ( $settings['role'] ?? '' ),
			'accent'          => (string) ( $settings['accent'] ?? '#5FE6AE' ),
			'student_name'    => (string) ( $student['student_name'] ?? '' ),
			'course_name'     => (string) ( $student['course_name'] ?? '' ),
			'completion_date' => (string) ( $student['completion_date'] ?? '' ),
			'certificate_id'  => (string) ( $student['certificate_id'] ?? '' ),
			'logo_src'        => $this->attachmentDataUri( (int) ( $settings['logo_id'] ?? 0 ) ),
			'signature_src'   => $this->attachmentDataUri( (int) ( $settings['signature_id'] ?? 0 ) ),
			'width'           => $paper['width'],
			'height'          => $paper['height'],
			'page_css'        => $paper['css'],
		);

		$template = $this->pluginPath . 'templates/certificate/' . $design . '.php';
		if ( ! is_readable( $template ) ) {
			$template = $this->pluginPath . 'templates/certificate/classic.php';
		}

		ob_start();
		include $template;
		$body = (string) ob_get_clean();

		return $this->document( $body, $paper['css'], (string) $certificate['width'], (string) $certificate['height'] );
	}

	/**
	 * @param array<string, mixed>  $settings Settings.
	 * @param array<string, string> $student  Values.
	 */
	private function renderCustom( array $settings, array $student ): string {
		$html  = CertificateHtmlSanitizer::sanitize( (string) ( $settings['custom_html'] ?? '' ) );
		$map   = array(
			'{{student_name}}'    => esc_html( (string) ( $student['student_name'] ?? '' ) ),
			'{{course_name}}'     => esc_html( (string) ( $student['course_name'] ?? '' ) ),
			'{{completion_date}}' => esc_html( (string) ( $student['completion_date'] ?? '' ) ),
			'{{certificate_id}}'  => esc_html( (string) ( $student['certificate_id'] ?? '' ) ),
		);
		$html  = str_replace( array_keys( $map ), array_values( $map ), $html );
		$html  = $this->localizeImages( $html );
		$paper = $this->paperSize( $settings );

		return $this->document( '<div class="mint-cert-custom">' . $html . '</div>', $paper['css'], $paper['width'], $paper['height'] );
	}

	private function document( string $body, string $pageCss, string $width, string $height ): string {
		$serif  = $this->fontFace( 'Mint Cert Serif', 'SourceSerif4-Regular.ttf' );
		$sans   = $this->fontFace( 'Mint Cert Sans', 'SourceSans3-Regular.ttf' );
		$script = $this->fontFace( 'Mint Cert Script', 'GreatVibes-Regular.ttf' );

		return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
			. $serif . $sans . $script
			. '@page { margin: 0; size: ' . $pageCss . '; }'
			. 'html, body { margin: 0; padding: 0; }'
			. '.mint-cert-page { position: relative; width: ' . $width . '; height: ' . $height . '; overflow: hidden; }'
			. '.mint-cert-custom { padding: 48px; font-family: "Mint Cert Sans", DejaVu Sans, sans-serif; color: #0F0E1A; }'
			. '</style></head><body>' . $body . '</body></html>';
	}

	private function fontFace( string $family, string $file ): string {
		$path = $this->pluginPath . 'assets/fonts/certificate/' . $file;
		if ( ! is_readable( $path ) ) {
			return '';
		}

		$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled certificate font.
		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return '';
		}

		$uri = 'data:font/ttf;base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Embedded certificate font.

		return '@font-face { font-family: "' . $family . '"; font-style: normal; font-weight: normal; src: url("' . $uri . '") format("truetype"); }';
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 * @return array{width: string, height: string, css: string}
	 */
	private function paperSize( array $settings ): array {
		$paper  = (string) ( $settings['paper'] ?? 'a4' );
		$orient = (string) ( $settings['orientation'] ?? 'landscape' );
		$land   = 'portrait' !== $orient;

		if ( 'letter' === $paper ) {
			return array(
				'width'  => $land ? '11in' : '8.5in',
				'height' => $land ? '8.5in' : '11in',
				'css'    => $land ? 'letter landscape' : 'letter portrait',
			);
		}

		return array(
			'width'  => $land ? '297mm' : '210mm',
			'height' => $land ? '210mm' : '297mm',
			'css'    => $land ? 'A4 landscape' : 'A4 portrait',
		);
	}

	private function attachmentDataUri( int $attachmentId ): string {
		if ( $attachmentId <= 0 || ! function_exists( 'get_attached_file' ) ) {
			return '';
		}

		$path = get_attached_file( $attachmentId );
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}

		return $this->fileDataUri( $path );
	}

	private function fileDataUri( string $path ): string {
		$real = realpath( $path );
		if ( false === $real || ! is_readable( $real ) || ! $this->isAllowedImagePath( $real ) ) {
			return '';
		}

		$bytes = file_get_contents( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local certificate image bytes.
		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return '';
		}

		$mime = 'image/png';
		if ( function_exists( 'wp_check_filetype' ) ) {
			$type = wp_check_filetype( $real );
			if ( ! empty( $type['type'] ) && str_starts_with( (string) $type['type'], 'image/' ) ) {
				$mime = (string) $type['type'];
			}
		}

		return 'data:' . $mime . ';base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Data URI for a local image.
	}

	private function isAllowedImagePath( string $path ): bool {
		$plugin = realpath( $this->pluginPath );
		if ( is_string( $plugin ) && str_starts_with( $path, $plugin ) ) {
			return true;
		}

		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return false;
		}

		$uploads = wp_upload_dir();
		$base    = isset( $uploads['basedir'] ) ? realpath( (string) $uploads['basedir'] ) : false;

		return is_string( $base ) && str_starts_with( $path, $base );
	}

	private function localizeImages( string $html ): string {
		$replaced = preg_replace_callback(
			'/<img\b[^>]*\bsrc=("|\')([^"\']+)\1/i',
			function ( array $imgMatch ): string {
				$src  = $imgMatch[2];
				$path = $this->pathFromImageSrc( $src );
				$uri  = '' !== $path ? $this->fileDataUri( $path ) : '';
				if ( '' === $uri ) {
					return '<img src=""';
				}

				return '<img src="' . esc_attr( $uri ) . '"';
			},
			$html
		);

		return is_string( $replaced ) ? $replaced : $html;
	}

	private function pathFromImageSrc( string $src ): string {
		if ( str_starts_with( $src, 'data:' ) ) {
			return '';
		}

		if ( function_exists( 'attachment_url_to_postid' ) && function_exists( 'get_attached_file' ) ) {
			$id = attachment_url_to_postid( $src );
			if ( $id > 0 ) {
				$path = get_attached_file( $id );
				return is_string( $path ) ? $path : '';
			}
		}

		return '';
	}
}
