<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Application\Event\DomainEventPublisher;
use MintLMS\Application\Progress\ProgressService;
use MintLMS\Domain\Enrollment\Enrollment;
use MintLMS\Domain\Enrollment\EnrollmentRepositoryInterface;
use MintLMS\Domain\Enrollment\EnrollmentStatus;
use MintLMS\Domain\Progress\ProgressRepositoryInterface;
use MintLMS\Domain\Progress\ProgressSummary;
use MintLMS\Domain\Shared\Clock;
use MintLMS\Domain\Shared\UserId;
use MintLMS\Infrastructure\Progress\ContentStatusProgressSync;
use PHPUnit\Framework\TestCase;

final class ContentStatusProgressSyncTest extends TestCase
{
	private ProgressRepositoryInterface $progressRepository;

	private EnrollmentRepositoryInterface $enrollmentRepository;

	private ContentStatusProgressSync $sync;

	protected function setUp(): void
	{
		$GLOBALS['mintlms_test_scheduled'] = array();
		$GLOBALS['mintlms_test_schedule_calls'] = array();

		$this->progressRepository = $this->createMock(ProgressRepositoryInterface::class);
		$this->enrollmentRepository = $this->createMock(EnrollmentRepositoryInterface::class);
		$clock = $this->createMock(Clock::class);
		$clock->method('now')->willReturn(new \DateTimeImmutable('2026-01-15 10:00:00'));
		$dispatcher = $this->createMock(\MintLMS\Application\Contract\EventDispatcherInterface::class);
		$events = new DomainEventPublisher($dispatcher);
		$service = new ProgressService(
			$this->progressRepository,
			$events,
			$clock,
			null,
			null,
			null,
			null,
			null,
			null,
			$this->enrollmentRepository,
		);
		$this->sync = new ContentStatusProgressSync($service);
	}

	public function test_small_course_runs_inline(): void
	{
		$courseId = 4;
		$userId = 7;
		$enrollment = new Enrollment(1, $userId, $courseId, EnrollmentStatus::Active, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null);
		$summary = new ProgressSummary(UserId::fromInt($userId), $courseId, 1, 2, 50.0, null, new \DateTimeImmutable('2026-01-15 10:00:00'));

		$this->enrollmentRepository
			->expects($this->exactly(2))
			->method('listByCourse')
			->willReturn(array(
				'enrollments' => array( $enrollment ),
				'total'       => 50,
			));
		$this->progressRepository->method('isEnrollmentCompleted')->with($userId, $courseId)->willReturn(false);
		$this->progressRepository->expects($this->once())->method('recalculateSummary')->willReturn($summary);
		$this->progressRepository->method('markEnrollmentCompletedIfNeeded')->willReturn(false);

		$this->sync->queueCourseRefresh($courseId);

		$this->assertSame(array(), $GLOBALS['mintlms_test_schedule_calls']);
	}

	public function test_large_course_schedules_one_event_per_batch(): void
	{
		$courseId = 4;

		$this->enrollmentRepository
			->expects($this->once())
			->method('listByCourse')
			->with($courseId, 1, 1, null)
			->willReturn(array(
				'enrollments' => array(),
				'total'       => 51,
			));
		$this->progressRepository->expects($this->never())->method('recalculateSummary');

		$this->sync->queueCourseRefresh($courseId);

		$this->assertCount(2, $GLOBALS['mintlms_test_schedule_calls']);
		$this->assertSame(array( $courseId, 0 ), $GLOBALS['mintlms_test_schedule_calls'][0]['args']);
		$this->assertSame(array( $courseId, 50 ), $GLOBALS['mintlms_test_schedule_calls'][1]['args']);
		$this->assertSame(ContentStatusProgressSync::CRON_HOOK, $GLOBALS['mintlms_test_schedule_calls'][0]['hook']);
	}

	public function test_duplicate_status_change_does_not_schedule_twice(): void
	{
		$courseId = 4;

		$this->enrollmentRepository
			->method('listByCourse')
			->with($courseId, 1, 1, null)
			->willReturn(array(
				'enrollments' => array(),
				'total'       => 51,
			));
		$this->progressRepository->expects($this->never())->method('recalculateSummary');

		$this->sync->queueCourseRefresh($courseId);
		$this->sync->queueCourseRefresh($courseId);

		$this->assertCount(2, $GLOBALS['mintlms_test_schedule_calls']);
	}
}
