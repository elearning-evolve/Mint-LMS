<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Quiz;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\OptionTextSanitizerInterface;
use MintLMS\Application\Quiz\OptionTextSanitizer;

/**
 * Option text sanitizer for REST and AI create.
 * Does not strip tags: options are stored as typed and escaped on output.
 */
final class WpOptionTextSanitizer implements OptionTextSanitizerInterface {

	public function sanitize( string $text ): string {
		return OptionTextSanitizer::clean( wp_check_invalid_utf8( $text ) );
	}
}
