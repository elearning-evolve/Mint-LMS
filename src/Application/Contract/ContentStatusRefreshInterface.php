<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

/**
 * Coalesce learner progress refresh for one course across a batch of status changes.
 */
interface ContentStatusRefreshInterface {

	public function beginCourseRefreshBatch( int $courseId ): void;

	public function endCourseRefreshBatch( int $courseId ): void;
}
