<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface CertificateSettingsInterface {

	/**
	 * @return array<string, mixed>
	 */
	public function getSettings(): array;

	public function getDateFormat(): string;
}
