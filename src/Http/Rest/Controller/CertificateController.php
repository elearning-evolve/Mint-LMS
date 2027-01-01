<?php
declare(strict_types=1);

namespace MintLMS\Http\Rest\Controller;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Certificate\CertificateService;
use MintLMS\Http\Rest\Response\ApiResponse;
use MintLMS\Infrastructure\Certificate\WpCertificateSettings;

final class CertificateController {

	private const NAMESPACE = 'mintlms/v1';

	public function __construct(
		private CertificateService $certificateService,
		private WpCertificateSettings $settings,
	) {
	}

	public function registerRoutes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/certificate/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/certificate/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getSettings' ),
					'permission_callback' => array( $this, 'canManage' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'saveSettings' ),
					'permission_callback' => array( $this, 'canManage' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/certificate/sample',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'sample' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);
	}

	public function canManage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 */
	public function preview( \WP_REST_Request $request ): \WP_REST_Response {
		$settings = $this->settings->sanitize( $this->requestSettings( $request ) );

		return ApiResponse::success(
			array(
				'html' => $this->certificateService->previewHtml( $settings ),
			)
		);
	}

	public function getSettings(): \WP_REST_Response {
		return ApiResponse::success( $this->settings->designerPayload() );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 */
	public function saveSettings( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! current_user_can( 'manage_options' ) ) {
			return ApiResponse::error( 'forbidden', __( 'You cannot save certificate settings.', 'mint-lms' ), 403 );
		}

		$this->settings->save( $this->requestSettings( $request ) );

		return ApiResponse::success( $this->settings->designerPayload() );
	}

	/**
	 * Stream a sample PDF. Does not issue a certificate.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function sample( \WP_REST_Request $request ): void {
		$settings = $this->settings->sanitize( $this->requestSettings( $request ) );
		$pdf      = $this->certificateService->samplePdf( $settings );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="certificate-sample.pdf"' );
		header( 'Content-Length: ' . (string) strlen( $pdf['bytes'] ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF download.
		echo $pdf['bytes'];
		exit;
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function requestSettings( \WP_REST_Request $request ): array {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		return is_array( $params ) ? $params : array();
	}
}
