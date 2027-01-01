<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface CertificateRendererInterface {

	/**
	 * @param array<string, mixed> $settings Certificate settings.
	 * @param array<string, string> $student Student and course values.
	 */
	public function render( array $settings, array $student ): string;
}
