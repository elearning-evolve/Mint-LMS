<?php
declare(strict_types=1);

namespace MintLMS\Application\Exception;

defined( 'ABSPATH' ) || exit;

/**
 * A quiz cannot be published until every question has an answer type.
 */
final class AiQuizIncompleteException extends \RuntimeException {

	public int $incomplete = 0;

	public function __construct() {
		parent::__construct( 'quiz_incomplete' );
	}
}
