<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface IssuedCertificateRepositoryInterface {

	/**
	 * @return array{id: int, code: string, user_id: int, course_id: int, issued_at: string, snapshot: array<string, mixed>}|null
	 */
	public function findByUserAndCourse( int $userId, int $courseId ): ?array;

	public function codeExists( string $code ): bool;

	/**
	 * @param array<string, mixed> $snapshot Snapshot stored with the issued certificate.
	 * @return array{id: int, code: string, user_id: int, course_id: int, issued_at: string, snapshot: array<string, mixed>}
	 */
	public function insert( string $code, int $userId, int $courseId, string $issuedAt, array $snapshot ): array;
}
