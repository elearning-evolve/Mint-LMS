<?php
declare(strict_types=1);

namespace MintLMS\Application\Exception;

defined( 'ABSPATH' ) || exit;

final class AiQuizAttemptsException extends \RuntimeException {

	public function __construct() {
		parent::__construct( 'mintlms_ai_quiz_has_attempts' );
	}
}
