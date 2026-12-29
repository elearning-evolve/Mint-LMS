<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\AiPublishedEditGateInterface;

/**
 * Reads the published-edit filter for AI content changes.
 */
final class WpAiPublishedEditGate implements AiPublishedEditGateInterface {

	/**
	 * {@inheritdoc}
	 */
	public function allows( string $ability, string $objectType, int $objectId, int $userId ): bool {
		return (bool) apply_filters( 'mintlms_ai_can_edit_published', false, $ability, $objectType, $objectId, $userId );
	}
}
