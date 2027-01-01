<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Repository;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\IssuedCertificateRepositoryInterface;
use MintLMS\Infrastructure\Database\Schema;

final class WpdbIssuedCertificateRepository implements IssuedCertificateRepositoryInterface {

	public function __construct(
		private \wpdb $wpdb,
	) {
	}

	/**
	 * @return array{id: int, code: string, user_id: int, course_id: int, issued_at: string, snapshot: array<string, mixed>}|null
	 */
	public function findByUserAndCourse( int $userId, int $courseId ): ?array {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::certificatesTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Issued certificate lookup.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, code, user_id, course_id, issued_at, snapshot FROM %i WHERE user_id = %d AND course_id = %d LIMIT 1',
				$table,
				$userId,
				$courseId
			),
			ARRAY_A
		);

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	public function codeExists( string $code ): bool {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::certificatesTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Unique certificate code check.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE code = %s LIMIT 1',
				$table,
				$code
			)
		);

		return null !== $found;
	}

	/**
	 * @param array<string, mixed> $snapshot Snapshot stored with the issued certificate.
	 * @return array{id: int, code: string, user_id: int, course_id: int, issued_at: string, snapshot: array<string, mixed>}
	 */
	public function insert( string $code, int $userId, int $courseId, string $issuedAt, array $snapshot ): array {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::certificatesTable( $wpdb->prefix ), $wpdb->prefix );
		$json  = wp_json_encode( $snapshot );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert issued certificate.
		$wpdb->insert(
			$table,
			array(
				'code'      => $code,
				'user_id'   => $userId,
				'course_id' => $courseId,
				'issued_at' => $issuedAt,
				'snapshot'  => is_string( $json ) ? $json : '{}',
			),
			array( '%s', '%d', '%d', '%s', '%s' )
		);

		$existing = $this->findByUserAndCourse( $userId, $courseId );
		if ( null !== $existing ) {
			return $existing;
		}

		return array(
			'id'        => (int) $wpdb->insert_id,
			'code'      => $code,
			'user_id'   => $userId,
			'course_id' => $courseId,
			'issued_at' => $issuedAt,
			'snapshot'  => $snapshot,
		);
	}

	/**
	 * @param array<string, mixed> $row Database row.
	 * @return array{id: int, code: string, user_id: int, course_id: int, issued_at: string, snapshot: array<string, mixed>}
	 */
	private function hydrate( array $row ): array {
		$decoded = json_decode( (string) ( $row['snapshot'] ?? '' ), true );

		return array(
			'id'        => (int) ( $row['id'] ?? 0 ),
			'code'      => (string) ( $row['code'] ?? '' ),
			'user_id'   => (int) ( $row['user_id'] ?? 0 ),
			'course_id' => (int) ( $row['course_id'] ?? 0 ),
			'issued_at' => (string) ( $row['issued_at'] ?? '' ),
			'snapshot'  => is_array( $decoded ) ? $decoded : array(),
		);
	}
}
