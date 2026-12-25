<?php
declare(strict_types=1);

namespace MintLMS\Application\Exception;

defined( 'ABSPATH' ) || exit;

final class AiPublishedLockedException extends \RuntimeException {

	public function __construct(
		public readonly string $objectType,
		public readonly string $state,
	) {
		parent::__construct( 'mintlms_ai_published_locked' );
	}
}
