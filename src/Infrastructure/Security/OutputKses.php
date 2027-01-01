<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Late-output allowlists for Mint student / embed HTML (wp.org review).
 */
final class OutputKses {

	/**
	 * Filter provider oEmbed / embed markup before echo.
	 */
	public static function embed( string $html ): string {
		if ( '' === $html ) {
			return '';
		}

		return wp_kses( $html, self::embedAllowedHtml() );
	}

	/**
	 * Student mint-rich-text HTML. External links open in a new tab on output only.
	 */
	public static function studentRichText( string $html ): string {
		if ( '' === $html ) {
			return '';
		}

		$clean = wp_kses_post( $html );
		if ( '' === $clean || ! str_contains( $clean, '<a' ) ) {
			return $clean;
		}

		return wp_kses( self::markExternalLinks( $clean ), self::studentRichTextAllowedHtml() );
	}

	/**
	 * Certificate body HTML (admin template + escaped placeholders).
	 */
	public static function certificate( string $html ): string {
		if ( '' === $html ) {
			return '';
		}

		return \MintLMS\Infrastructure\Certificate\CertificateHtmlSanitizer::sanitize( $html );
	}

	/**
	 * Hidden note referenced by external student links. Printed once per request.
	 */
	public static function studentExternalLinkNote(): string {
		static $printed = false;
		if ( $printed ) {
			return '';
		}
		$printed = true;

		return '<span id="mint-lms-ext-link-note" class="mint-sr-only">' . esc_html__( '(opens in a new tab)', 'mint-lms' ) . '</span>';
	}

	/**
	 * Full student canvas (Alpine UI + embeds). Strips foreign scripts.
	 */
	public static function studentCanvas( string $html ): string {
		if ( '' === $html ) {
			return '';
		}

		return wp_kses( $html, self::studentCanvasAllowedHtml() );
	}

	/**
	 * @return array<string, array<string, bool>>
	 */
	private static function studentRichTextAllowedHtml(): array {
		$allowed                          = wp_kses_allowed_html( 'post' );
		$allowed['a']['class']            = true;
		$allowed['a']['target']           = true;
		$allowed['a']['rel']              = true;
		$allowed['a']['aria-describedby'] = true;
		$allowed['span']                  = array_merge(
			isset( $allowed['span'] ) && is_array( $allowed['span'] ) ? $allowed['span'] : array(),
			array(
				'class' => true,
			)
		);

		return $allowed;
	}

	/**
	 * Add new-tab attributes to links that leave this site. Saved HTML is not changed.
	 */
	private static function markExternalLinks( string $html ): string {
		$processor = new \WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$href = $processor->get_attribute( 'href' );
			$href = is_string( $href ) ? trim( $href ) : '';
			if ( ! self::isExternalStudentUrl( $href ) ) {
				continue;
			}

			$class = $processor->get_attribute( 'class' );
			if ( is_string( $class ) && str_contains( $class, 'mint-ext-link' ) ) {
				continue;
			}

			$processor->set_attribute( 'target', '_blank' );
			$processor->set_attribute( 'rel', 'noopener noreferrer' );
			$processor->add_class( 'mint-ext-link' );
			$processor->set_attribute( 'aria-describedby', 'mint-lms-ext-link-note' );
		}

		return $processor->get_updated_html();
	}

	/**
	 * True when the URL points at another site.
	 */
	private static function isExternalStudentUrl( string $href ): bool {
		if ( '' === $href || str_starts_with( $href, '#' ) ) {
			return false;
		}

		$scheme = strtolower( (string) wp_parse_url( $href, PHP_URL_SCHEME ) );
		if ( in_array( $scheme, array( 'mailto', 'tel', 'sms' ), true ) ) {
			return false;
		}

		$host = wp_parse_url( $href, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}

		$siteHosts = array();
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $siteUrl ) {
			$siteHost = wp_parse_url( $siteUrl, PHP_URL_HOST );
			if ( is_string( $siteHost ) && '' !== $siteHost ) {
				$siteHosts[] = self::normalizeSiteHost( $siteHost );
			}
		}

		return ! in_array( self::normalizeSiteHost( $host ), $siteHosts, true );
	}

	/**
	 * Lowercase host, treating a leading www. as the same site.
	 */
	private static function normalizeSiteHost( string $host ): string {
		$host = strtolower( $host );
		if ( str_starts_with( $host, 'www.' ) ) {
			return substr( $host, 4 );
		}

		return $host;
	}

	/**
	 * @return array<string, array<string, bool>>
	 */
	private static function embedAllowedHtml(): array {
		return array(
			'iframe'     => array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'frameborder'     => true,
				'allow'           => true,
				'allowfullscreen' => true,
				'loading'         => true,
				'title'           => true,
				'style'           => true,
				'class'           => true,
				'referrerpolicy'  => true,
				'sandbox'         => true,
			),
			'video'      => array(
				'src'         => true,
				'controls'    => true,
				'autoplay'    => true,
				'playsinline' => true,
				'muted'       => true,
				'loop'        => true,
				'poster'      => true,
				'class'       => true,
				'width'       => true,
				'height'      => true,
				'preload'     => true,
				'x-on:ended'  => true,
			),
			'source'     => array(
				'src'  => true,
				'type' => true,
			),
			'blockquote' => array(
				'class' => true,
				'cite'  => true,
			),
			'a'          => array(
				'href'   => true,
				'class'  => true,
				'target' => true,
				'rel'    => true,
			),
			'div'        => array(
				'class' => true,
				'id'    => true,
				'style' => true,
			),
			'span'       => array(
				'class' => true,
			),
			'p'          => array(
				'class' => true,
			),
			'img'        => array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
				'class'  => true,
			),
		);
	}

	/**
	 * @return array<string, array<string, bool>>
	 */
	private static function studentCanvasAllowedHtml(): array {
		$allowed = wp_kses_allowed_html( 'post' );
		$alpine  = self::alpineAttributes();

		$tags = array(
			'div',
			'span',
			'section',
			'main',
			'nav',
			'header',
			'footer',
			'aside',
			'article',
			'button',
			'a',
			'p',
			'ul',
			'ol',
			'li',
			'label',
			'input',
			'textarea',
			'select',
			'option',
			'progress',
			'template',
			'svg',
			'path',
			'polyline',
			'line',
			'circle',
			'rect',
			'g',
			'defs',
			'linearGradient',
			'stop',
			'filter',
			'feDropShadow',
			'form',
			'h1',
			'h2',
			'h3',
			'h4',
			'h5',
			'h6',
			'strong',
			'em',
			'b',
			'i',
			'small',
			'code',
			'sup',
			'sub',
			'time',
			'abbr',
			'mark',
			'br',
			'hr',
			'img',
			'video',
			'source',
			'iframe',
		);

		foreach ( $tags as $tag ) {
			$base            = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] ) ? $allowed[ $tag ] : array();
			$allowed[ $tag ] = array_merge( $base, $alpine, self::commonUiAttributes() );
		}

		$allowed['iframe']         = array_merge( $allowed['iframe'] ?? array(), self::embedAllowedHtml()['iframe'] );
		$allowed['video']          = array_merge( $allowed['video'] ?? array(), self::embedAllowedHtml()['video'], $alpine );
		$allowed['svg']            = array_merge(
			$allowed['svg'] ?? array(),
			array(
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'width'           => true,
				'height'          => true,
				'class'           => true,
			),
			$alpine
		);
		$allowed['path']           = array_merge(
			$allowed['path'] ?? array(),
			array(
				'd'               => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			)
		);
		$allowed['rect']           = array_merge(
			$allowed['rect'] ?? array(),
			array(
				'x'               => true,
				'y'               => true,
				'width'           => true,
				'height'          => true,
				'rx'              => true,
				'ry'              => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			)
		);
		$allowed['svg']            = array_merge(
			$allowed['svg'] ?? array(),
			array(
				'viewBox' => true,
			)
		);
		$allowed['polyline']       = array_merge(
			$allowed['polyline'] ?? array(),
			array(
				'points'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			)
		);
		$allowed['line']           = array_merge(
			$allowed['line'] ?? array(),
			array(
				'x1'             => true,
				'y1'             => true,
				'x2'             => true,
				'y2'             => true,
				'stroke'         => true,
				'stroke-width'   => true,
				'stroke-linecap' => true,
			)
		);
		$allowed['circle']         = array_merge(
			$allowed['circle'] ?? array(),
			array(
				'cx'                => true,
				'cy'                => true,
				'r'                 => true,
				'fill'              => true,
				'stroke'            => true,
				'stroke-width'      => true,
				'stroke-linecap'    => true,
				'stroke-dasharray'  => true,
				'stroke-dashoffset' => true,
				'class'             => true,
			)
		);
		$allowed['defs']           = array_merge( $allowed['defs'] ?? array(), $alpine );
		$allowed['linearGradient'] = array_merge(
			$allowed['linearGradient'] ?? array(),
			array(
				'id' => true,
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			$alpine
		);
		$allowed['stop']           = array_merge(
			$allowed['stop'] ?? array(),
			array(
				'offset'     => true,
				'stop-color' => true,
			)
		);
		$allowed['filter']         = array_merge(
			$allowed['filter'] ?? array(),
			array(
				'id'     => true,
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
			)
		);
		$allowed['feDropShadow']   = array_merge(
			$allowed['feDropShadow'] ?? array(),
			array(
				'dx'            => true,
				'dy'            => true,
				'stdDeviation'  => true,
				'flood-color'   => true,
				'flood-opacity' => true,
			)
		);
		$allowed['text']           = array_merge(
			$allowed['text'] ?? array(),
			array(
				'x'           => true,
				'y'           => true,
				'fill'        => true,
				'class'       => true,
				'text-anchor' => true,
			),
			$alpine
		);
		$allowed['g']              = array_merge( $allowed['g'] ?? array(), $alpine );
		$allowed['rect']           = array_merge(
			$allowed['rect'] ?? array(),
			array(
				'filter' => true,
			),
			$alpine
		);
		$allowed['progress']       = array_merge(
			$allowed['progress'] ?? array(),
			array(
				'value'      => true,
				'max'        => true,
				'aria-label' => true,
				'class'      => true,
			),
			$alpine
		);
		$allowed['input']          = array_merge(
			$allowed['input'] ?? array(),
			array(
				'type'        => true,
				'name'        => true,
				'value'       => true,
				'checked'     => true,
				'disabled'    => true,
				'placeholder' => true,
				'class'       => true,
				'id'          => true,
				'min'         => true,
				'max'         => true,
				'step'        => true,
			),
			$alpine
		);
		$allowed['button']         = array_merge(
			$allowed['button'] ?? array(),
			array(
				'type'     => true,
				'disabled' => true,
				'class'    => true,
				'id'       => true,
			),
			$alpine
		);
		$allowed['template']       = array_merge( $allowed['template'] ?? array(), $alpine );
		$allowed['a']              = array_merge(
			isset( $allowed['a'] ) && is_array( $allowed['a'] ) ? $allowed['a'] : array(),
			array(
				'target'           => true,
				'rel'              => true,
				'class'            => true,
				'aria-describedby' => true,
			)
		);
		$allowed['span']           = array_merge(
			isset( $allowed['span'] ) && is_array( $allowed['span'] ) ? $allowed['span'] : array(),
			array(
				'class' => true,
			)
		);

		return $allowed;
	}

	/**
	 * @return array<string, bool>
	 */
	private static function alpineAttributes(): array {
		return array(
			'x-data'              => true,
			'x-show'              => true,
			'x-cloak'             => true,
			'x-text'              => true,
			'x-html'              => true,
			'x-model'             => true,
			'x-ref'               => true,
			'x-bind'              => true,
			'x-bind:hidden'       => true,
			'x-bind:class'        => true,
			'x-effect'            => true,
			'x-init'              => true,
			'x-if'                => true,
			'x-for'               => true,
			'x-transition'        => true,
			'x-on:click'          => true,
			'x-on:ended'          => true,
			'x-on:submit'         => true,
			'x-on:change'         => true,
			'x-on:input'          => true,
			'@click'              => true,
			'@click.stop'         => true,
			'@change'             => true,
			'@keydown.enter'      => true,
			'@input'              => true,
			'@mint-quiz-progress' => true,
			':class'              => true,
			':value'              => true,
			':disabled'           => true,
			':href'               => true,
			':aria-pressed'       => true,
			':aria-expanded'      => true,
			':aria-label'         => true,
			':aria-valuemin'      => true,
			':aria-valuenow'      => true,
			':aria-valuemax'      => true,
			':checked'            => true,
			':data-tip'           => true,
			':d'                  => true,
			':key'                => true,
			':name'               => true,
			':style'              => true,
			':x'                  => true,
			':y'                  => true,
			':cx'                 => true,
			':width'              => true,
			':height'             => true,
			':fill'               => true,
			':filter'             => true,
		);
	}

	/**
	 * @return array<string, bool>
	 */
	private static function commonUiAttributes(): array {
		return array(
			'class'         => true,
			'id'            => true,
			'style'         => true,
			'role'          => true,
			'title'         => true,
			'hidden'        => true,
			'aria-label'    => true,
			'aria-hidden'   => true,
			'aria-pressed'  => true,
			'aria-expanded' => true,
			'aria-disabled' => true,
			'tabindex'      => true,
			'data-mint'     => true,
			'data-tip'      => true,
		);
	}
}
