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

			if ( ! $user instanceof \WP_User ) {
				return array();
			}

			return array(
				$this->mapUser( $user ),
			);
		}

		$wpdb = mintlms_wpdb();
		$like = null !== $wpdb
			? '*' . $wpdb->esc_like( $query ) . '*'
			: '*' . $query . '*';

		$userQuery = new \WP_User_Query(
			array(
				'number'         => $limit,
				'search'         => $like,
				'search_columns' => array( 'user_login', 'user_email', 'user_nicename', 'display_name' ),
				'orderby'        => 'display_name',
				'order'          => 'ASC',
			)
		);

		$results = array();

		foreach ( $userQuery->get_results() as $user ) {
			if ( ! $user instanceof \WP_User ) {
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

		return $this->runUserQuery( $page, $perPage, $search, array() );
	}

	public function listEnrollCandidates( int $page = 1, int $perPage = 100, string $search = '' ): array {
		$page    = max( 1, $page );
		$perPage = max( 1, min( 200, $perPage ) );
		$search  = trim( $search );

		// Typed search: any matching WP user (same privacy gate as listUsers).
		if ( strlen( $search ) >= 2 || ctype_digit( $search ) ) {
			return $this->runUserQuery( $page, $perPage, $search, array() );
		}

		// Default dual-list pool: learner-like roles only — not admins/instructors dump.
		$roles = array( Roles::STUDENT, 'subscriber' );
		if ( get_role( 'customer' ) ) {
			$roles[] = 'customer';
		}

		return $this->runUserQuery(
			$page,
			$perPage,
			'',
			array(
				'role__in' => $roles,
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
			$args['search_columns'] = array( 'user_login', 'user_email', 'user_nicename', 'display_name' );
		}

		$query = new \WP_User_Query( $args );
		$users = array();

		foreach ( $query->get_results() as $user ) {
			if ( $user instanceof \WP_User ) {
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
	 * Minimal fields for enroll pickers (no user_login dump).
	 *
	 * @return array{id: int, email: string, display_name: string}
	 */
	private function mapUser( \WP_User $user ): array {
		return array(
			'id'           => (int) $user->ID,
			'email'        => (string) $user->user_email,
			'display_name' => (string) $user->display_name,
		);
	}
}
