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

	/** Grace seconds for client/server clock skew. */
	public const GRACE_SECONDS = 15;

	public function __construct(
		private Clock $clock,
	) {
	}

	/**
	 * @param array<string, mixed> $settings Quiz runtime settings.
	 * @return array{startedAt:int, deadlineAt:int, remainingSeconds:int, limitSeconds:int}|null
	 */
	public function start( int $userId, int $quizId, array $settings, bool $restart = false ): ?array {
		$limit = $this->limitSeconds( $settings );
		if ( $limit <= 0 || $userId <= 0 || $quizId <= 0 ) {
			return null;
		}

		$now      = $this->clock->now()->getTimestamp();
		$existing = $this->readStart( $userId, $quizId );

		// An abandoned start past the limit must not block a new attempt.
		if ( $restart || ( null !== $existing && $this->isStale( $existing, $limit, $now ) ) ) {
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

	private function isStale( int $started, int $limit, int $now ): bool {
		return ( $now - $started ) > ( $limit + self::GRACE_SECONDS );
	}

	public function clear( int $userId, int $quizId ): void {
		if ( $userId <= 0 || $quizId <= 0 ) {
			return;
		}

		delete_user_meta( $userId, self::META_PREFIX . $quizId );
	}

	public function rememberTimeout( int $userId, int $quizId, int $attemptId ): void {
		if ( $userId <= 0 || $quizId <= 0 || $attemptId <= 0 ) {
			return;
		}

		update_user_meta( $userId, self::TIMEOUT_PREFIX . $quizId, (string) $attemptId );
	}

	public function forgetTimeout( int $userId, int $quizId ): void {
		if ( $userId <= 0 || $quizId <= 0 ) {
			return;
		}

		delete_user_meta( $userId, self::TIMEOUT_PREFIX . $quizId );
	}

	public function attemptTimedOut( int $userId, int $quizId, int $attemptId ): bool {
		if ( $userId <= 0 || $quizId <= 0 || $attemptId <= 0 ) {
			return false;
		}

		return (int) get_user_meta( $userId, self::TIMEOUT_PREFIX . $quizId, true ) === $attemptId;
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
