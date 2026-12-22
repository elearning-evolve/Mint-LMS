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
use MintLMS\Infrastructure\PostType\PostTypes;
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

	public function test_first_call_schedules_only_offset_zero(): void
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

		$this->assertCount(1, $GLOBALS['mintlms_test_schedule_calls']);
		$this->assertSame(array( $courseId, 0 ), $GLOBALS['mintlms_test_schedule_calls'][0]['args']);
		$this->assertSame(ContentStatusProgressSync::CRON_HOOK, $GLOBALS['mintlms_test_schedule_calls'][0]['hook']);
	}

	public function test_full_batch_schedules_the_next_offset(): void
	{
		$courseId = 4;
		$rows = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$rows[] = new Enrollment($i, $i, $courseId, EnrollmentStatus::Cancelled, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null);
		}

		$this->enrollmentRepository
			->expects($this->once())
			->method('listByCourse')
			->with($courseId, 1, 50, null)
			->willReturn(array(
				'enrollments' => $rows,
				'total'       => 51,
			));
		$this->progressRepository->expects($this->never())->method('recalculateSummary');

		$this->sync->processScheduledBatch($courseId, 0);

		$this->assertCount(1, $GLOBALS['mintlms_test_schedule_calls']);
		$this->assertSame(array( $courseId, 50 ), $GLOBALS['mintlms_test_schedule_calls'][0]['args']);
	}

	public function test_short_batch_schedules_nothing(): void
	{
		$courseId = 4;
		$row = new Enrollment(1, 7, $courseId, EnrollmentStatus::Cancelled, new \DateTimeImmutable('2026-01-01 00:00:00'), null, null);

		$this->enrollmentRepository
			->expects($this->once())
			->method('listByCourse')
			->with($courseId, 2, 50, null)
			->willReturn(array(
				'enrollments' => array( $row ),
				'total'       => 51,
			));
		$this->progressRepository->expects($this->never())->method('recalculateSummary');

		$this->sync->processScheduledBatch($courseId, 50);

		$this->assertSame(array(), $GLOBALS['mintlms_test_schedule_calls']);
	}

	public function test_duplicate_status_change_while_pending_does_not_schedule_again(): void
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

		$this->assertCount(1, $GLOBALS['mintlms_test_schedule_calls']);
	}

	public function test_question_status_change_does_not_refresh_progress(): void
	{
		$post = new \WP_Post();
		$post->ID = 90;
		$post->post_type = PostTypes::QUESTION;

		$this->enrollmentRepository->expects($this->never())->method('listByCourse');
		$this->progressRepository->expects($this->never())->method('recalculateSummary');

		$this->sync->onStatusChange('publish', 'draft', $post);

		$this->assertSame(array(), $GLOBALS['mintlms_test_schedule_calls']);
	}
}
