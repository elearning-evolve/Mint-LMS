<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Certificate;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\CertificatePdfInterface;
use MintLMS\Vendor\Dompdf\Dompdf;
use MintLMS\Vendor\Dompdf\Options;

final class DompdfCertificatePdf implements CertificatePdfInterface {

	public function __construct(
		private string $pluginPath,
	) {
	}

	/**
	 * @param array<string, mixed> $settings Certificate settings.
	 */
	public function render( string $html, array $settings ): string {
		$prefixed = $this->pluginPath . 'vendor-prefixed/autoload.php';
		if ( ! class_exists( Dompdf::class ) && is_readable( $prefixed ) ) {
			require_once $prefixed;
		}

		$fontDir = $this->fontDirectory();
		$uploads = $this->uploadsDirectory();

		$options = new Options();
		$options->setIsRemoteEnabled( false );
		$options->setIsPhpEnabled( false );
		$options->setIsHtml5ParserEnabled( true );
		$options->setChroot( array_values( array_filter( array( $this->pluginPath, $uploads, $fontDir ) ) ) );
		$options->setFontDir( $fontDir );
		$options->setFontCache( $fontDir );
		$options->setTempDir( $fontDir );
		$options->setDefaultFont( 'DejaVu Sans' );

		$dompdf = new Dompdf( $options );
		$paper  = ( isset( $settings['paper'] ) && 'letter' === $settings['paper'] ) ? 'letter' : 'A4';
		$orient = ( isset( $settings['orientation'] ) && 'portrait' === $settings['orientation'] ) ? 'portrait' : 'landscape';
		$dompdf->setPaper( $paper, $orient );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->render();

		$output = $dompdf->output();

		return is_string( $output ) ? $output : '';
	}

	private function fontDirectory(): string {
		$uploads = $this->uploadsDirectory();
		$dir     = '' !== $uploads ? trailingslashit( $uploads ) . 'mintlms-dompdf' : trailingslashit( $this->pluginPath ) . 'assets/fonts/certificate/cache';

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return $dir;
	}

	private function uploadsDirectory(): string {
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return '';
		}

		$uploads = wp_upload_dir();

		return isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
	}
}
