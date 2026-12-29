<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\User;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\UserLookupInterface;
use MintLMS\Infrastructure\Capability\Roles;

final class WpUserLookup implements UserLookupInterface {

	public function searchUsers( string $query, int $limit = 10 ): array {
		$query = trim( $query );

		// Require a real search term so instructors cannot dump the full user directory.
		if ( strlen( $query ) < 2 && ! ctype_digit( $query ) ) {
			return array();
		}

		$limit = max( 1, min( $limit, 20 ) );

		if ( ctype_digit( $query ) ) {
			$user = get_userdata( (int) $query );

			if ( ! $user instanceof \WP_User || ! $this->canRevealUser( $user ) ) {
				return array();
			}

			return array(
				$this->mapUser( $user ),
			);
		}

		$exact = $this->findExactEmailMatch( $query );
		if ( null !== $exact ) {
			return $exact;
		}

		$wpdb = mintlms_wpdb();
		$like = null !== $wpdb
			? '*' . $wpdb->esc_like( $query ) . '*'
			: '*' . $query . '*';

		$queryArgs = array(
			'number'         => $limit,
			'search'         => $like,
			'search_columns' => $this->searchColumns(),
			'orderby'        => 'display_name',
			'order'          => 'ASC',
		);
		$queryArgs = $this->restrictToEnrollableRoles( $queryArgs );

		$userQuery = new \WP_User_Query( $queryArgs );

		$results = array();

		foreach ( $userQuery->get_results() as $user ) {
			if ( ! $user instanceof \WP_User || ! $this->canRevealUser( $user ) ) {
				continue;
			}

			$results[] = $this->mapUser( $user );
		}

		return $results;
	}

	public function listUsers( int $page = 1, int $perPage = 100, string $search = '' ): array {
		$page    = max( 1, $page );
		$perPage = max( 1, min( 200, $perPage ) );
		$search  = trim( $search );

		// Unscoped directory listing leaks emails; require a real search term.
		if ( strlen( $search ) < 2 && ! ctype_digit( $search ) ) {
			return array(
				'users' => array(),
				'total' => 0,
			);
		}

		$exact = $this->findExactEmailMatch( $search );
		if ( null !== $exact ) {
			return array(
				'users' => $exact,
				'total' => count( $exact ),
			);
		}

		return $this->runUserQuery( $page, $perPage, $search, $this->restrictToEnrollableRoles( array() ) );
	}

	public function listEnrollCandidates( int $page = 1, int $perPage = 100, string $search = '' ): array {
		$page    = max( 1, $page );
		$perPage = max( 1, min( 200, $perPage ) );
		$search  = trim( $search );

		// Typed search stays inside enrollable learner roles unless the actor can list the directory.
		if ( strlen( $search ) >= 2 || ctype_digit( $search ) ) {
			$exact = $this->findExactEmailMatch( $search );
			if ( null !== $exact ) {
				return array(
					'users' => $exact,
					'total' => count( $exact ),
				);
			}

			return $this->runUserQuery( $page, $perPage, $search, $this->restrictToEnrollableRoles( array() ) );
		}

		// Unsearched listing returns emails. Instructors can enroll, but listing the site directory needs list_users.
		if ( ! current_user_can( 'list_users' ) ) {
			return array(
				'users' => array(),
				'total' => 0,
			);
		}

		// Default dual-list pool: learner-like roles only — not admins/instructors dump.
		return $this->runUserQuery(
			$page,
			$perPage,
			'',
			array(
				'role__in' => $this->enrollableRoles(),
			)
		);
	}

	/**
	 * @param array<string, mixed> $extraArgs
	 * @return array{users: list<array{id: int, email: string, display_name: string}>, total: int}
	 */
	private function runUserQuery( int $page, int $perPage, string $search, array $extraArgs ): array {
		$args = array_merge(
			array(
				'number'  => $perPage,
				'paged'   => $page,
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'fields'  => 'all',
			),
			$extraArgs
		);

		if ( '' !== $search ) {
			$wpdb = mintlms_wpdb();
			$like = null !== $wpdb
				? '*' . $wpdb->esc_like( $search ) . '*'
				: '*' . $search . '*';

			$args['search']         = $like;
			$args['search_columns'] = $this->searchColumns();
		}

		$query = new \WP_User_Query( $args );
		$users = array();

		foreach ( $query->get_results() as $user ) {
			if ( $user instanceof \WP_User && $this->canRevealUser( $user ) ) {
				$users[] = $this->mapUser( $user );
			}
		}

		return array(
			'users' => $users,
			'total' => (int) $query->get_total(),
		);
	}

	public function getDisplayName( int $userId ): ?string {
		$user = get_userdata( $userId );

		if ( ! $user instanceof \WP_User ) {
			return null;
		}

		$name = trim( (string) $user->display_name );

		return '' !== $name ? $name : null;
	}

	/**
	 * Directory-wide lookup needs list_users. Enrollment staff without that cap only see learner roles.
	 */
	private function canRevealUser( \WP_User $user ): bool {
		if ( current_user_can( 'list_users' ) ) {
			return true;
		}

		return (bool) array_intersect( (array) $user->roles, $this->enrollableRoles() );
	}

	/**
	 * @param array<string, mixed> $args User query args.
	 * @return array<string, mixed>
	 */
	private function restrictToEnrollableRoles( array $args ): array {
		if ( current_user_can( 'list_users' ) ) {
			return $args;
		}

		$args['role__in'] = $this->enrollableRoles();

		return $args;
	}

	/**
	 * @return list<string>
	 */
	private function enrollableRoles(): array {
		$roles = array( Roles::STUDENT, 'subscriber' );
		if ( get_role( 'customer' ) ) {
			$roles[] = 'customer';
		}

		return $roles;
	}

	/**
	 * Users without list_users may look up one account by a full email they already know.
	 * Partial email search stays closed, matching WordPress core user search.
	 *
	 * @return list<array{id: int, email: string, display_name: string}>|null Null when this is not an exact-email lookup.
	 */
	private function findExactEmailMatch( string $query ): ?array {
		if ( current_user_can( 'list_users' ) || ! is_email( $query ) ) {
			return null;
		}

		$user = get_user_by( 'email', sanitize_email( $query ) );
		if ( ! $user instanceof \WP_User || ! $this->canRevealUser( $user ) ) {
			return array();
		}

		return array(
			$this->mapUser( $user, true ),
		);
	}

	/**
	 * Core user search omits user_email unless the current user can list_users.
	 *
	 * @return list<string>
	 */
	private function searchColumns(): array {
		if ( current_user_can( 'list_users' ) ) {
			return array( 'user_login', 'user_email', 'user_nicename', 'display_name' );
		}

		return array( 'ID', 'user_login', 'user_nicename', 'display_name' );
	}

	/**
	 * Minimal fields for enroll pickers (no user_login dump).
	 * Email is included for list_users, or when the actor already supplied that full email.
	 *
	 * @return array{id: int, email: string, display_name: string}
	 */
	private function mapUser( \WP_User $user, bool $includeEmail = false ): array {
		$email = '';
		if ( $includeEmail || current_user_can( 'list_users' ) ) {
			$email = (string) $user->user_email;
		}

		return array(
			'id'           => (int) $user->ID,
			'email'        => $email,
			'display_name' => (string) $user->display_name,
		);
	}
}
