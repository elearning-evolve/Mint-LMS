<?php
declare(strict_types=1);

namespace MintLMS\Application\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Quiz\QuestionAnswerCodec;
use MintLMS\Domain\Quiz\QuizQuestion;

/**
 * Normalizes AI question payloads into the course-builder save shape.
 * Invalid input throws; answer keys and questions are never changed silently.
 */
final class AiQuestionNormalizer {

	/**
	 * @param array<string, mixed> $question AI question payload.
	 * @return array{type: string, prompt: string, options: list<string>, correct_answer: string}
	 */
	public static function normalize( array $question, int $questionIndex, bool $standalone = false ): array {
		$type   = self::normalizeType( $question, $questionIndex, $standalone );
		$prompt = trim( (string) ( $question['prompt'] ?? $question['title'] ?? '' ) );

		if ( QuizQuestion::TYPE_ESSAY === $type ) {
			return array(
				'type'           => $type,
				'prompt'         => $prompt,
				'options'        => array(),
				'correct_answer' => '',
			);
		}

		if ( QuizQuestion::TYPE_TRUE_FALSE === $type ) {
			return self::normalizeTrueFalse( $question, $prompt, $type, $questionIndex, $standalone );
		}

		$options = self::normalizeOptions( $question, $questionIndex, $standalone );
		if ( count( $options ) < 2 ) {
			throw new ValidationException(
				( $standalone ? 'options' : 'questions[' . (int) $questionIndex . '].options' ) . ' must have at least 2 options',
				array( 'options' => 'min' )
			);
		}
		if ( count( $options ) > 6 ) {
			throw new ValidationException(
				( $standalone ? 'options' : 'questions[' . (int) $questionIndex . '].options' ) . ' must have at most 6 options',
				array( 'options' => 'max' )
			);
		}

		if ( QuizQuestion::TYPE_MCQ_MULTI === $type ) {
			$matched = self::matchAnswers( self::answerList( $question ), $options, $questionIndex, $standalone );
			if ( array() === $matched ) {
				throw new ValidationException(
					( $standalone ? 'correct_answer' : 'questions[' . (int) $questionIndex . '].correct_answer' ) . ' must include at least one option',
					array( 'correct_answer' => 'required' )
				);
			}

			return array(
				'type'           => $type,
				'prompt'         => $prompt,
				'options'        => $options,
				'correct_answer' => QuestionAnswerCodec::encodeMulti( $matched ),
			);
		}

		$raw = $question['correct_answer'] ?? $question['correctAnswer'] ?? '';
		if ( is_array( $raw ) ) {
			$first = reset( $raw );
			$raw   = is_scalar( $first ) ? (string) $first : '';
		}
		$matched = self::matchOption( is_scalar( $raw ) ? (string) $raw : '', $options );
		if ( null === $matched ) {
			throw new ValidationException(
				( $standalone ? 'correct_answer' : 'questions[' . (int) $questionIndex . '].correct_answer' ) . ' does not match any option',
				array( 'correct_answer' => 'mismatch' )
			);
		}

		return array(
			'type'           => $type,
			'prompt'         => $prompt,
			'options'        => $options,
			'correct_answer' => $matched,
		);
	}

	/**
	 * @param array<string, mixed> $question AI question payload.
	 */
	private static function normalizeType( array $question, int $questionIndex, bool $standalone ): string {
		$raw = strtolower( trim( (string) ( $question['type'] ?? '' ) ) );
		if ( '' === $raw ) {
			return QuizQuestion::TYPE_MCQ;
		}

		if ( in_array( $raw, AiScope::allowedQuestionTypes(), true ) ) {
			return $raw;
		}

		throw new ValidationException(
			( $standalone ? 'type' : 'questions[' . (int) $questionIndex . '].type' ) . ' must be one of: mcq, mcq_multi, true_false, essay',
			array( 'type' => 'invalid' )
		);
	}

	/**
	 * @param array<string, mixed> $question AI question payload.
	 * @return array{type: string, prompt: string, options: list<string>, correct_answer: string}
	 */
	private static function normalizeTrueFalse( array $question, string $prompt, string $type, int $questionIndex, bool $standalone ): array {
		$shaped = TrueFalseDraft::shape( $question, $prompt, $questionIndex, $standalone );
		$count  = count( $shaped['options'] );

		if ( $count < 1 || $count > 6 ) {
			throw new ValidationException(
				( $standalone ? 'statements' : 'questions[' . (int) $questionIndex . '].statements' ) . ' must contain 1 to 6 statements',
				array( 'statements' => 'invalid' )
			);
		}

		return array(
			'type'           => $type,
			'prompt'         => $prompt,
			'options'        => $shaped['options'],
			'correct_answer' => QuestionAnswerCodec::encodeMulti( $shaped['correct'] ),
		);
	}

	/**
	 * @param array<string, mixed> $question AI question payload.
	 * @return list<string>
	 */
	private static function normalizeOptions( array $question, int $questionIndex, bool $standalone ): array {
		$options = array();
		if ( ! isset( $question['options'] ) || ! is_array( $question['options'] ) ) {
			return $options;
		}

		foreach ( $question['options'] as $index => $option ) {
			$clean = trim( (string) $option );
			if ( '' === $clean ) {
				throw new ValidationException(
					( $standalone ? 'options[' . (int) $index . ']' : 'questions[' . (int) $questionIndex . '].options[' . (int) $index . ']' ) . ' cannot be empty',
					array( 'options' => 'empty' )
				);
			}
			$options[] = $clean;
		}

		return $options;
	}

	/**
	 * @param array<string, mixed> $question AI question payload.
	 * @return list<string>
	 */
	private static function answerList( array $question ): array {
		$raw = $question['correct_answer'] ?? $question['correct_answers'] ?? $question['correctAnswer'] ?? $question['correctAnswers'] ?? array();

		if ( is_array( $raw ) ) {
			$list = array();
			foreach ( $raw as $item ) {
				if ( is_scalar( $item ) ) {
					$list[] = (string) $item;
				}
			}

			return $list;
		}

		if ( is_string( $raw ) ) {
			return QuestionAnswerCodec::decodeMulti( $raw );
		}

		return array();
	}

	/**
	 * @param list<string> $answers Submitted answers.
	 * @param list<string> $options Stored option texts.
	 * @return list<string>
	 */
	private static function matchAnswers( array $answers, array $options, int $questionIndex, bool $standalone ): array {
		$matched = array();
		foreach ( $answers as $index => $answer ) {
			$option = self::matchOption( $answer, $options );
			if ( null === $option ) {
				throw new ValidationException(
					( $standalone ? 'correct_answer[' . (int) $index . ']' : 'questions[' . (int) $questionIndex . '].correct_answer[' . (int) $index . ']' ) . ' does not match any option',
					array( 'correct_answer' => 'mismatch' )
				);
			}
			$matched[] = $option;
		}

		return $matched;
	}

	/**
	 * @param list<string> $options Stored option texts.
	 */
	private static function matchOption( string $answer, array $options ): ?string {
		$needle = strtolower( trim( $answer ) );
		if ( '' === $needle ) {
			return null;
		}

		foreach ( $options as $option ) {
			if ( strtolower( trim( $option ) ) === $needle ) {
				return $option;
			}
		}

		return null;
	}
}
