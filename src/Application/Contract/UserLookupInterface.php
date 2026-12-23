<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface UserLookupInterface {

	/**
	 * @return list<array{id: int, email: string, display_name: string}>
	 */
	public function searchUsers( string $query, int $limit = 10 ): array;

	/**
	 * @return array{users: list<array{id: int, email: string, display_name: string}>, total: int}
	 */
	public function listUsers( int $page = 1, int $perPage = 100, string $search = '' ): array;

	/**
	 * Course Settings / enroll dual-list candidates.
	 * Empty search: learner-like roles only (Student, Subscriber, Customer).
	 * With search: learner-like roles, unless the current user can list_users.
	 *
	 * @return array{users: list<array{id: int, email: string, display_name: string}>, total: int}
	 */
	public function listEnrollCandidates( int $page = 1, int $perPage = 100, string $search = '' ): array;

	public function getDisplayName( int $userId ): ?string;
}
