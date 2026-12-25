<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface ImageAttachmentAccessInterface {

	/**
	 * Image attachment IDs the user may use.
	 *
	 * @param list<int> $attachmentIds Attachment IDs to check.
	 * @return array<int, true> Usable IDs keyed by ID.
	 */
	public function usableImageIds( array $attachmentIds, int $userId ): array;
}
