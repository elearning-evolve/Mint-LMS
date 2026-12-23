<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface HtmlEscaperInterface {

	public function escape( string $text ): string;
}
