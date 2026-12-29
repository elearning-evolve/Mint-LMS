<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

/**
 * Whether AI may edit a published Mint LMS item.
 */
interface AiPublishedEditGateInterface {

	/**
	 * @param string $ability    Ability name, for example mint-lms/update-lesson.
	 * @param string $objectType course, lesson, lesson-group, quiz, or question.
	 * @param int    $objectId   Object id.
	 * @param int    $userId     Acting user id.
	 */
	public function allows( string $ability, string $objectType, int $objectId, int $userId ): bool;
}
