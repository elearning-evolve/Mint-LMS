<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Quiz;

defined( 'ABSPATH' ) || exit;

/**
 * Converts option text that the old Add media button filled with HTML.
 */
final class OptionHtmlMediaConverter {

	/**
	 * @param callable(string): int $resolveAttachmentId Maps an image URL to an attachment ID, or 0.
	 * @return array{changed: bool, text: string, mediaId: int|null, reason: string}
	 */
	public function convert( string $option, callable $resolveAttachmentId ): array {
		$unchanged = array(
			'changed' => false,
			'text'    => $option,
			'mediaId' => null,
			'reason'  => '',
		);

		$hasImage = 1 === preg_match( '/<img\b[^>]*\bsrc\s*=/i', $option );
		$hasLink  = 1 === preg_match( '/<a\b[^>]*\bhref\s*=/i', $option );

		if ( ! $hasImage && ! $hasLink ) {
			return $unchanged;
		}

		if ( $hasLink && ! $hasImage ) {
			$unchanged['reason'] = 'Option contains a link, not an image.';
			return $unchanged;
		}

		if ( preg_match_all( '/<img\b[^>]*>/i', $option, $images ) > 1 ) {
			$unchanged['reason'] = 'Option contains more than one image.';
			return $unchanged;
		}

		if ( ! preg_match( '/<img\b[^>]*\bsrc\s*=\s*([\'"])(.*?)\1[^>]*>/i', $option, $match ) ) {
			$unchanged['reason'] = 'Image HTML has no usable src.';
			return $unchanged;
		}

		$src = html_entity_decode( (string) $match[2], ENT_QUOTES, 'UTF-8' );
		$id  = (int) $resolveAttachmentId( $src );
		if ( $id <= 0 ) {
			$unchanged['reason'] = 'Image URL did not match a media attachment.';
			return $unchanged;
		}

		$text = preg_replace( '/<img\b[^>]*>/i', '', $option );
		$text = is_string( $text ) ? $text : $option;
		$text = trim( preg_replace( '/\s+/', ' ', $text ) ?? '' );

		if ( '' === $text || preg_match( '/<[^>]+>/', $text ) ) {
			$unchanged['reason'] = 'Option text would be empty or still contain HTML after removing the image.';
			return $unchanged;
		}

		return array(
			'changed' => true,
			'text'    => $text,
			'mediaId' => $id,
			'reason'  => '',
		);
	}
}
