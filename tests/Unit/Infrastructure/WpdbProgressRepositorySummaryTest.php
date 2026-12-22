<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Domain\Progress\ProgressSummary;
use MintLMS\Infrastructure\Database\Repository\WpdbProgressRepository;
use PHPUnit\Framework\TestCase;

/**
 * Counts batched summary reads and checks write-path cache invalidation.
 */
final class MintlmsSummaryWpdb extends \wpdb {

	public int $getResultsCalls = 0;

	public int $prepareCalls = 0;

	/** @var list<string> */
	public array $preparedSql = array();

	/**
	 * @param mixed ...$args Prepare args.
	 */
	public function prepare( $query, ...$args ) { // phpcs:ignore
		unset( $args );
		++$this->prepareCalls;
		$this->preparedSql[] = (string) $query;

		return (string) $query;
	}

	/**
	 * @param string|null $query SQL.
	 * @return list<object>
	 */
	public function get_results( $query = null ) { // phpcs:ignore
		++$this->getResultsCalls;
		$sql = (string) $query;

		if ( str_contains( $sql, 'mintlms_progress_summary' ) || str_contains( $sql, 'last_lesson_id' ) ) {
			return $this->summaryRows();
		}

		if ( str_contains( $sql, 'COUNT(*)' ) ) {
			return $this->totalRows();
		}

		return $this->doneRows();
	}

	/**
	 * @param string|null $query SQL.
	 * @return list<string>
	 */
	public function get_col( $query = null ) { // phpcs:ignore
		unset( $query );

		return array( '101' );
	}

	/**
	 * @param string|null $query SQL.
	 */
	public function get_var( $query = null ) { // phpcs:ignore
		unset( $query );

		return '101';
	}

	/**
	 * @param string               $table Table.
	 * @param array<string, mixed> $data  Row.
	 * @param list<string>|null    $format Formats.
	 */
	public function replace( $table, $data, $format = null ) { // phpcs:ignore
		unset( $table, $data, $format );

		return 1;
	}

	/**
	 * @param string $query SQL.
	 */
	public function query( $query ) { // phpcs:ignore
		unset( $query );

		return 1;
	}

	/**
	 * @return list<object>
	 */
	private function summaryRows(): array {
		$rows = array();
		for ( $courseId = 1; $courseId <= 20; $courseId++ ) {
			$rows[] = (object) array(
				'user_id'        => 7,
				'course_id'      => $courseId,
				'lessons_done'   => 1,
				'lessons_total'  => 2,
				'pct_complete'   => 50.0,
				'last_lesson_id' => 101,
				'updated_at'     => '2026-01-15 10:00:00',
			);
		}

		return $rows;
	}

	/**
	 * @return list<object>
	 */
	private function totalRows(): array {
		$rows = array();
		for ( $courseId = 1; $courseId <= 20; $courseId++ ) {
			$rows[] = (object) array(
				'course_id' => (string) $courseId,
				'total'     => 2,
			);
		}

		return $rows;
	}

	/**
	 * @return list<object>
	 */
	private function doneRows(): array {
		$rows = array();
		for ( $courseId = 1; $courseId <= 20; $courseId++ ) {
			$rows[] = (object) array(
				'course_id'    => $courseId,
				'lesson_id'    => 101,
				'completed_at' => '2026-01-15 10:00:00',
				'id'           => $courseId,
			);
		}

		return $rows;
	}
}

final class WpdbProgressRepositorySummaryTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['mintlms_test_wp_query_count'] = 0;
	}

	public function test_get_summaries_for_twenty_courses_uses_three_prepared_queries(): void {
		$wpdb       = new MintlmsSummaryWpdb();
		$repository = new WpdbProgressRepository( $wpdb );
		$courseIds  = range( 1, 20 );

		$summaries = $repository->getSummariesForUser( 7, $courseIds );

		$this->assertCount( 20, $summaries );
		$this->assertInstanceOf( ProgressSummary::class, $summaries[1] );
		$this->assertSame( 3, $wpdb->getResultsCalls );
		$this->assertSame( 3, $wpdb->prepareCalls );
		$this->assertSame( 0, $GLOBALS['mintlms_test_wp_query_count'] );

		foreach ( $wpdb->preparedSql as $sql ) {
			$this->assertStringContainsString( 'IN (', $sql );
			$this->assertMatchesRegularExpression( '/%[ds]/', $sql );
		}

		$again = $repository->getSummary( 7, 1 );
		$this->assertInstanceOf( ProgressSummary::class, $again );
		$this->assertSame( 3, $wpdb->getResultsCalls );
	}

	public function test_recalculate_clears_cached_summary(): void {
		$wpdb       = new MintlmsSummaryWpdb();
		$repository = new WpdbProgressRepository( $wpdb );

		$repository->getSummariesForUser( 7, array( 1, 2 ) );
		$this->assertSame( 3, $wpdb->getResultsCalls );

		$repository->recalculateSummary( 7, 1, new \DateTimeImmutable( '2026-01-16 10:00:00' ) );
		$this->assertGreaterThan( 0, $GLOBALS['mintlms_test_wp_query_count'] );

		$repository->getSummary( 7, 1 );
		$this->assertSame( 6, $wpdb->getResultsCalls );

		$repository->getSummary( 7, 2 );
		$this->assertSame( 6, $wpdb->getResultsCalls );
	}
}
