<?php
declare(strict_types=1);

namespace MintLMS\Application\Quiz;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Domain\Shared\Clock;

/**
 * Server-side quiz time-limit deadlines (user meta), so reload cannot reset the clock.
 */
final class QuizTimerService {

	public const META_PREFIX = 'mintlms_quiz_started_';

	public const TIMEOUT_PREFIX = 'mintlms_quiz_timeout_';

	public const LATE_PREFIX = 'mintlms_quiz_late_';

	/** Grace seconds for client/server clock skew. */
	public const GRACE_SECONDS = 15;

	public function __construct(
		private Clock $clock,
	) {
	}

	/**
	 * A start that is still inside the limit plus grace is reused, so a second
	 * start call cannot reset the clock. A missing or stale start begins fresh.
	 *
	 * @param array<string, mixed> $settings Quiz runtime settings.
	 * @return array{startedAt:int, deadlineAt:int, remainingSeconds:int, limitSeconds:int}|null
	 */
	public function start( int $userId, int $quizId, array $settings ): ?array {
		$limit = $this->limitSeconds( $settings );
		if ( $limit <= 0 || $userId <= 0 || $quizId <= 0 ) {
			return null;
		}

		$now      = $this->clock->now()->getTimestamp();
		$existing = $this->readStart( $userId, $quizId );

		// An abandoned start past the limit must not block a new attempt.
		if ( null !== $existing && $this->isStale( $existing, $limit, $now ) ) {
			$this->clear( $userId, $quizId );
			$existing = null;
		}

		if ( null === $existing ) {
			update_user_meta( $userId, self::META_PREFIX . $quizId, (string) $now );
			$started = $now;
		} else {
			$started = $existing;
		}

		$deadline  = $started + $limit;
		$remaining = max( 0, $deadline - $now );

		return array(
			'startedAt'        => $started,
			'deadlineAt'       => $deadline,
			'remainingSeconds' => $remaining,
			'limitSeconds'     => $limit,
		);
	}

	/**
	 * @param array<string, mixed> $settings Quiz runtime settings.
	 */
	public function assertStarted( int $userId, int $quizId, array $settings ): void {
		$limit = $this->limitSeconds( $settings );
		if ( $limit <= 0 || $userId <= 0 ) {
			return;
		}

		if ( null === $this->readStart( $userId, $quizId ) ) {
			throw new ForbiddenException( 'Quiz timer was not started.' );
		}
	}

	/**
	 * True when the stored start has reached the time limit.
	 *
	 * @param array<string, mixed> $settings Quiz runtime settings.
	 */
	public function limitReached( int $userId, int $quizId, array $settings ): bool {
		$limit = $this->limitSeconds( $settings );
		if ( $limit <= 0 || $userId <= 0 ) {
			return false;
		}

		$started = $this->readStart( $userId, $quizId );
		if ( null === $started ) {
			return false;
		}

		return ( $this->clock->now()->getTimestamp() - $started ) >= $limit;
	}

	/**
	 * True when the stored start is past the limit plus grace.
	 *
	 * @param array<string, mixed> $settings Quiz runtime settings.
	 */
	public function hasExpired( int $userId, int $quizId, array $settings ): bool {
		$limit = $this->limitSeconds( $settings );
		if ( $limit <= 0 || $userId <= 0 ) {
			return false;
		}

		$started = $this->readStart( $userId, $quizId );
		if ( null === $started ) {
			return false;
		}

		return $this->isStale( $started, $limit, $this->clock->now()->getTimestamp() );
	}

	/**
	 * Seconds since the stored start, capped at the limit plus grace.
	 *
	 * @param array<string, mixed> $settings Quiz runtime settings.
	 */
	public function elapsedSeconds( int $userId, int $quizId, array $settings ): int {
		$limit = $this->limitSeconds( $settings );
		if ( $limit <= 0 || $userId <= 0 ) {
			return 0;
		}

		$started = $this->readStart( $userId, $quizId );
		if ( null === $started ) {
			return 0;
		}

		$elapsed = max( 0, $this->clock->now()->getTimestamp() - $started );

		return min( $elapsed, $limit + self::GRACE_SECONDS );
	}

	private function isStale( int $started, int $limit, int $now ): bool {
		return ( $now - $started ) > ( $limit + self::GRACE_SECONDS );
	}

	public function clear( int $userId, int $quizId ): void {
		if ( $userId <= 0 || $quizId <= 0 ) {
			return;
		}

		delete_user_meta( $userId, self::META_PREFIX . $quizId );
	}

	public function rememberTimeout( int $userId, int $quizId, int $attemptId, bool $late = false ): void {
		if ( $userId <= 0 || $quizId <= 0 || $attemptId <= 0 ) {
			return;
		}

		update_user_meta( $userId, self::TIMEOUT_PREFIX . $quizId, (string) $attemptId );
		if ( $late ) {
			update_user_meta( $userId, self::LATE_PREFIX . $quizId, (string) $attemptId );
			return;
		}

		delete_user_meta( $userId, self::LATE_PREFIX . $quizId );
	}

	public function forgetTimeout( int $userId, int $quizId ): void {
		if ( $userId <= 0 || $quizId <= 0 ) {
			return;
		}

		delete_user_meta( $userId, self::TIMEOUT_PREFIX . $quizId );
		delete_user_meta( $userId, self::LATE_PREFIX . $quizId );
	}

	public function attemptTimedOut( int $userId, int $quizId, int $attemptId ): bool {
		if ( $userId <= 0 || $quizId <= 0 || $attemptId <= 0 ) {
			return false;
		}

		return (int) get_user_meta( $userId, self::TIMEOUT_PREFIX . $quizId, true ) === $attemptId;
	}

	/**
	 * True when this attempt arrived after the limit plus grace and was not graded.
	 */
	public function attemptLate( int $userId, int $quizId, int $attemptId ): bool {
		if ( $userId <= 0 || $quizId <= 0 || $attemptId <= 0 ) {
			return false;
		}

		return (int) get_user_meta( $userId, self::LATE_PREFIX . $quizId, true ) === $attemptId;
	}

	/**
	 * @param array<string, mixed> $settings Quiz runtime settings.
	 */
	public function limitSeconds( array $settings ): int {
		if ( empty( $settings['timeLimitEnabled'] ) ) {
			return 0;
		}

		$hours   = max( 0, (int) ( $settings['timeLimitHours'] ?? 0 ) );
		$minutes = max( 0, (int) ( $settings['timeLimitMinutes'] ?? 0 ) );
		$seconds = max( 0, (int) ( $settings['timeLimitSeconds'] ?? 0 ) );

		return ( $hours * 3600 ) + ( $minutes * 60 ) + $seconds;
	}

	private function readStart( int $userId, int $quizId ): ?int {
		$raw = get_user_meta( $userId, self::META_PREFIX . $quizId, true );
		if ( '' === $raw || null === $raw || false === $raw ) {
			return null;
		}

		$ts = (int) $raw;

		return $ts > 0 ? $ts : null;
	}
}
