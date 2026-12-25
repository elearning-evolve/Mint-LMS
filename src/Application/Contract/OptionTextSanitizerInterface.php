<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface OptionTextSanitizerInterface {

	/**
	 * Clean option, statement, or correct-answer text without removing <, >, or &.
	 */
	public function sanitize( string $text ): string;
}
