<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Security;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\HtmlEscaperInterface;

final class WpHtmlEscaper implements HtmlEscaperInterface {

	public function escape( string $text ): string {
		return esc_html( $text );
	}
}
