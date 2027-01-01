<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application\Quiz;

use MintLMS\Application\Quiz\QuizTimerService;
use MintLMS\Domain\Shared\Clock;
use PHPUnit\Framework\TestCase;

final class QuizTimerServiceTest extends TestCase
{
	protected function setUp(): void
	{
		$GLOBALS['mintlms_test_user_meta'] = array();
	}

	public function test_start_writes_a_fresh_deadline(): void
	{
		$timer = new QuizTimerService( $this->clockAt( 1_700_000_000 ) );
		$start = $timer->start( 7, 5, $this->timedSettings() );

		$this->assertIsArray( $start );
		$this->assertSame( 1_700_000_000, $start['startedAt'] );
		$this->assertSame( 60, $start['remainingSeconds'] );
	}

	public function test_second_start_keeps_the_first_deadline(): void
	{
		$timer = new QuizTimerService( $this->clockAt( 1_700_000_000 ) );
		$first = $timer->start( 7, 5, $this->timedSettings() );
		$later = new QuizTimerService( $this->clockAt( 1_700_000_020 ) );
		$again = $later->start( 7, 5, $this->timedSettings() );

		$this->assertIsArray( $first );
		$this->assertIsArray( $again );
		$this->assertSame( $first['startedAt'], $again['startedAt'] );
		$this->assertSame( $first['deadlineAt'], $again['deadlineAt'] );
		$this->assertSame( 40, $again['remainingSeconds'] );
		$this->assertSame( '1700000000', (string) get_user_meta( 7, QuizTimerService::META_PREFIX . '5', true ) );
	}

	public function test_stale_abandoned_start_can_be_replaced(): void
	{
		update_user_meta( 7, QuizTimerService::META_PREFIX . '5', (string) ( 1_700_000_000 - 60 - QuizTimerService::GRACE_SECONDS - 1 ) );
		$timer = new QuizTimerService( $this->clockAt( 1_700_000_000 ) );
		$start = $timer->start( 7, 5, $this->timedSettings() );

		$this->assertIsArray( $start );
		$this->assertSame( 1_700_000_000, $start['startedAt'] );
		$this->assertFalse( $timer->hasExpired( 7, 5, $this->timedSettings() ) );
	}

	public function test_limit_seconds_from_settings(): void
	{
		$timer = new QuizTimerService($this->clockAt(1_700_000_000));

		$this->assertSame(
			3661,
			$timer->limitSeconds(
				array(
					'timeLimitEnabled' => true,
					'timeLimitHours' => '01',
					'timeLimitMinutes' => '01',
					'timeLimitSeconds' => '01',
				)
			)
		);

		$this->assertSame(0, $timer->limitSeconds(array('timeLimitEnabled' => false)));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function timedSettings(): array
	{
		return array(
			'timeLimitEnabled'  => true,
			'timeLimitHours'    => '00',
			'timeLimitMinutes'  => '01',
			'timeLimitSeconds'  => '00',
		);
	}

	private function clockAt(int $timestamp): Clock
	{
		return new class ($timestamp) implements Clock {
			public function __construct(private int $timestamp)
			{
			}

			public function now(): \DateTimeImmutable
			{
				return (new \DateTimeImmutable('@' . $this->timestamp))->setTimezone(new \DateTimeZone('UTC'));
			}
		};
	}
}
