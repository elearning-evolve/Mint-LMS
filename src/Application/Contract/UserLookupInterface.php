<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface UserLookupInterface {

	/**
	 * Name, login, or user ID search. A full email matches one account.
	 * Email is returned only when the current user can list_users, or the query is that full email.
	 *
	 * @return list<array{id: int, email: string, display_name: string}>
	 */
	public function searchUsers( string $query, int $limit = 10 ): array;

	/**
	 * @return array{users: list<array{id: int, email: string, display_name: string}>, total: int}
	 */
	public function listUsers( int $page = 1, int $perPage = 100, string $search = '' ): array;

	/**
	 * Course Settings / enroll dual-list candidates.
	 * Empty search: learner-like roles only when the current user can list_users; otherwise no users.
	 * With search: learner-like roles, unless the current user can list_users.
	 * Without list_users, partial search does not use email, and a full email returns that one account.
	 *
	 * @return array{users: list<array{id: int, email: string, display_name: string}>, total: int}
	 */
	public function listEnrollCandidates( int $page = 1, int $perPage = 100, string $search = '' ): array;

	public function getDisplayName( int $userId ): ?string;
}
