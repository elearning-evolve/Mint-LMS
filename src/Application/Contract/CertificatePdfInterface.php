<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface CertificatePdfInterface {

	/**
	 * @param array<string, mixed> $settings Certificate settings used for paper size.
	 */
	public function render( string $html, array $settings ): string;
}
