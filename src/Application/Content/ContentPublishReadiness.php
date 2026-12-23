<?php
declare(strict_types=1);

namespace MintLMS\Application\Content;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;

/**
 * Shared publish readiness for single-item publish and course publish-all.
 * Returns reason codes only; Http translates them.
 */
final class ContentPublishReadiness {

	public const REASON_CANNOT_PUBLISH        = 'cannot_publish';
	public const REASON_ANSWER_TYPE_MISSING   = 'answer_type_missing';
	public const REASON_QUESTION_TEXT_MISSING = 'question_text_missing';
	public const REASON_PUBLISH_FAILED        = 'publish_failed';
	public const REASON_QUIZ_INCOMPLETE       = 'quiz_incomplete';

	private const PLACEHOLDER_PROMPT = 'New Question';

	public function __construct(
		private AuthorizationInterface $authorization,
		private QuizRepositoryInterface $quizzes,
	) {
	}

	public function canPublishItem( int $userId, int $postId ): bool {
		return $this->authorization->canEditPost( $userId, $postId );
	}

	/**
	 * @param array{prompt?: string, answerTypePending?: bool} $fields Question publish fields.
	 */
	public function questionBlockReason( array $fields ): ?string {
		if ( ! empty( $fields['answerTypePending'] ) ) {
			return self::REASON_ANSWER_TYPE_MISSING;
		}

		$prompt = trim( (string) ( $fields['prompt'] ?? '' ) );
		if ( '' === $prompt || self::PLACEHOLDER_PROMPT === $prompt ) {
			return self::REASON_QUESTION_TEXT_MISSING;
		}

		return null;
	}

	/**
	 * @param list<array{answerTypePending?: bool}> $questions Questions attached to the quiz.
	 */
	public function quizIncompleteCount( array $questions ): int {
		$incomplete = 0;
		foreach ( $questions as $question ) {
			if ( ! empty( $question['answerTypePending'] ) ) {
				++$incomplete;
			}
		}

		return $incomplete;
	}

	/**
	 * @param list<int> $quizIds Quiz ids.
	 * @return array<int, list<array{id: int, title: string, prompt: string, state: string, answerTypePending: bool}>>
	 */
	public function questionsByQuizIds( array $quizIds ): array {
		return $this->quizzes->publishQuestionsByQuizIds( $quizIds );
	}

	/**
	 * @return array{prompt: string, answerTypePending: bool}
	 */
	public function questionFields( int $questionId ): array {
		$fields = $this->questionFieldsByIds( array( $questionId ) );

		return $fields[ $questionId ] ?? array(
			'prompt'            => '',
			'answerTypePending' => false,
		);
	}

	/**
	 * @param list<int> $questionIds Question ids.
	 * @return array<int, array{prompt: string, answerTypePending: bool}>
	 */
	public function questionFieldsByIds( array $questionIds ): array {
		return $this->quizzes->questionPublishFieldsByIds( $questionIds );
	}

	/**
	 * Publish draft questions that are ready. Unready or forbidden drafts stay draft.
	 *
	 * @param list<array{id: int, title: string, prompt: string, state: string, answerTypePending: bool}> $questions Quiz questions.
	 * @return array{
	 *     published: list<int>,
	 *     skipped: list<array{id: int, type: string, title: string, reason: string}>
	 * }
	 */
	public function publishReadyDraftQuestions( int $userId, array $questions ): array {
		$published = array();
		$skipped   = array();

		foreach ( $questions as $question ) {
			if ( 'draft' !== ( $question['state'] ?? '' ) ) {
				continue;
			}

			$questionId = (int) ( $question['id'] ?? 0 );
			$title      = (string) ( $question['title'] ?? '' );
			if ( $questionId <= 0 ) {
				continue;
			}

			if ( ! $this->canPublishItem( $userId, $questionId ) ) {
				$skipped[] = $this->skipped( $questionId, $title, self::REASON_CANNOT_PUBLISH );
				continue;
			}

			$reason = $this->questionBlockReason( $question );
			if ( null !== $reason ) {
				$skipped[] = $this->skipped( $questionId, $title, $reason );
				continue;
			}

			if ( $this->quizzes->publishQuestion( $questionId ) ) {
				$published[] = $questionId;
			} else {
				$skipped[] = $this->skipped( $questionId, $title, self::REASON_PUBLISH_FAILED );
			}
		}

		return array(
			'published' => $published,
			'skipped'   => $skipped,
		);
	}

	/**
	 * @return array{id: int, type: string, title: string, reason: string}
	 */
	public function skipped( int $id, string $title, string $reason, string $type = 'question' ): array {
		return array(
			'id'     => $id,
			'type'   => $type,
			'title'  => $title,
			'reason' => $reason,
		);
	}
}
