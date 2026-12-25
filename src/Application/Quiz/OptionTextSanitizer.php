<?php
declare(strict_types=1);

namespace MintLMS\Application\Quiz;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\OptionTextSanitizerInterface;

/**
 * Plain-text option sanitizer used when no WordPress implementation is injected.
 * Keeps <, >, and & so stored answers still match what the author typed.
 */
final class OptionTextSanitizer implements OptionTextSanitizerInterface {

	public function sanitize( string $text ): string {
		if ( '' !== $text && 1 !== preg_match( '//u', $text ) ) {
			return '';
		}

		return self::clean( $text );
	}

	/**
	 * Remove control characters, collapse whitespace, and trim.
	 */
	public static function clean( string $text ): string {
		$withoutControls = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
		$text            = is_string( $withoutControls ) ? $withoutControls : '';
		$collapsed       = preg_replace( '/[\r\n\t ]+/', ' ', $text );

		return trim( is_string( $collapsed ) ? $collapsed : '' );
	}
}
