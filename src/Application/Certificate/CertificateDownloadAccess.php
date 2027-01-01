<?php
declare(strict_types=1);

namespace MintLMS\Application\Certificate;

defined( 'ABSPATH' ) || exit;

/**
 * Who may download a student's certificate PDF.
 */
final class CertificateDownloadAccess {

	public static function canDownload( int $actorUserId, int $ownerUserId, bool $isAdmin, bool $isCourseInstructor ): bool {
		if ( $actorUserId <= 0 || $ownerUserId <= 0 ) {
			return false;
		}

		if ( $actorUserId === $ownerUserId ) {
			return true;
		}

		return $isAdmin || $isCourseInstructor;
	}
}
