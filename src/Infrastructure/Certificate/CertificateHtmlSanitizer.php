<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Certificate;

defined( 'ABSPATH' ) || exit;

/**
 * Allowlist for custom certificate HTML. Scripts, iframes, and event attributes are removed.
 */
final class CertificateHtmlSanitizer {

	public static function sanitize( string $html ): string {
		$html = self::stripDangerousMarkup( $html );

		return wp_kses( $html, self::allowedHtml() );
	}

	/**
	 * Defense in depth before wp_kses, including unit tests whose kses stub is a passthrough.
	 */
	public static function stripDangerousMarkup( string $html ): string {
		$withoutBlocks = preg_replace( '#<(script|iframe|object|embed|form)\b[^>]*>.*?</\1>#is', '', $html );
		$html          = is_string( $withoutBlocks ) ? $withoutBlocks : $html;
		$withoutTags   = preg_replace( '#</?(script|iframe|object|embed|form)\b[^>]*>#is', '', $html );
		$html          = is_string( $withoutTags ) ? $withoutTags : $html;
		$withoutEvents = preg_replace( '/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html );

		return is_string( $withoutEvents ) ? $withoutEvents : $html;
	}

	/**
	 * @return array<string, array<string, bool>>
	 */
	public static function allowedHtml(): array {
		$common = array(
			'class' => true,
			'style' => true,
			'id'    => true,
		);

		return array(
			'html'   => array(),
			'head'   => array(),
			'body'   => array(),
			'meta'   => array( 'charset' => true ),
			'style'  => array(),
			'div'    => $common,
			'span'   => $common,
			'p'      => $common,
			'h1'     => $common,
			'h2'     => $common,
			'h3'     => $common,
			'strong' => $common,
			'em'     => $common,
			'b'      => $common,
			'i'      => $common,
			'br'     => array(),
			'hr'     => $common,
			'table'  => array_merge(
				$common,
				array(
					'width'       => true,
					'cellpadding' => true,
					'cellspacing' => true,
					'border'      => true,
					'align'       => true,
				)
			),
			'thead'  => $common,
			'tbody'  => $common,
			'tr'     => $common,
			'td'     => array_merge(
				$common,
				array(
					'width'   => true,
					'align'   => true,
					'valign'  => true,
					'colspan' => true,
				)
			),
			'th'     => array_merge(
				$common,
				array(
					'width'   => true,
					'align'   => true,
					'valign'  => true,
					'colspan' => true,
				)
			),
			'img'    => array_merge(
				$common,
				array(
					'src'    => true,
					'alt'    => true,
					'width'  => true,
					'height' => true,
				)
			),
			'a'      => array_merge(
				$common,
				array(
					'href' => true,
				)
			),
		);
	}
}
