<?php
declare(strict_types=1);

namespace MintLMS\Application\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Quiz\QuestionAnswerCodec;

/**
 * Maps AI true/false input onto Mint's statement model.
 * Options are statements; correct_answer is the encoded list of statements that are true.
 */
final class TrueFalseDraft {

	/**
	 * @param array<string, mixed> $input AI question payload.
	 * @return array{options: list<string>, correct: list<string>}
	 */
	public static function shape( array $input, string $prompt, int $questionIndex = 0, bool $standalone = false, string $questionPath = '' ): array {
		$statements = self::statementsFromInput( $input, $questionIndex, $standalone, $questionPath );

		if ( array() === $statements && ! self::optionsAreClassicChoice( $input ) ) {
			$statements = self::statementsFromOptions( $input, $questionIndex, $standalone, $questionPath );
		}

		if ( array() === $statements ) {
			$text = trim( $prompt );
			if ( '' === $text ) {
				return array(
					'options' => array(),
					'correct' => array(),
				);
			}
			if ( self::isReservedName( $text ) ) {
				throw new ValidationException(
					filter_var( self::fieldPath( $questionIndex, $standalone, $questionPath, 'prompt' ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) . " cannot be 'True' or 'False'; write the statement itself.",
					array( 'prompt' => 'reserved' )
				);
			}

			if ( array_key_exists( 'is_true', $input ) ) {
				$isTrue = self::isTrueFlag( $input['is_true'] );
			} else {
				$raw    = strtolower( trim( (string) ( $input['correct_answer'] ?? $input['correctAnswer'] ?? '' ) ) );
				$isTrue = in_array( $raw, array( 'true', '1', 'yes' ), true );
			}
			$statements[] = array(
				'text'    => $text,
				'is_true' => $isTrue,
			);
		}

		$options = array();
		$correct = array();
		foreach ( $statements as $statement ) {
			$options[] = $statement['text'];
			if ( $statement['is_true'] ) {
				$correct[] = $statement['text'];
			}
		}

		return array(
			'options' => $options,
			'correct' => $correct,
		);
	}

	/**
	 * @param list<string> $options Stored statement texts.
	 * @return list<array{text: string, is_true: bool}>
	 */
	public static function statementsFromStored( array $options, string $correctAnswer ): array {
		$true = QuestionAnswerCodec::decodeMulti( $correctAnswer );
		$out  = array();

		foreach ( $options as $option ) {
			$text  = (string) $option;
			$out[] = array(
				'text'    => $text,
				'is_true' => in_array( $text, $true, true ),
			);
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $input AI question payload.
	 * @return list<array{text: string, is_true: bool}>
	 */
	private static function statementsFromInput( array $input, int $questionIndex, bool $standalone, string $questionPath ): array {
		if ( ! isset( $input['statements'] ) || ! is_array( $input['statements'] ) || array() === $input['statements'] ) {
			return array();
		}

		$out = array();
		foreach ( $input['statements'] as $index => $row ) {
			if ( ! is_array( $row ) ) {
				throw new ValidationException(
					filter_var( self::indexedPath( $questionIndex, $standalone, $questionPath, 'statements', (int) $index ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) . ' must be an object with text and is_true',
					array( 'statements' => 'invalid' )
				);
			}

			$text = trim( (string) ( $row['text'] ?? '' ) );
			if ( '' === $text ) {
				throw new ValidationException(
					filter_var( self::indexedPath( $questionIndex, $standalone, $questionPath, 'statements', (int) $index ) . '.text', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) . ' is required',
					array( 'statements' => 'required' )
				);
			}
			if ( self::isReservedName( $text ) ) {
				throw new ValidationException(
					filter_var( self::indexedPath( $questionIndex, $standalone, $questionPath, 'statements', (int) $index ) . '.text', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) . " cannot be 'True' or 'False'; write the statement itself.",
					array( 'statements' => 'reserved' )
				);
			}

			$out[] = array(
				'text'    => $text,
				'is_true' => self::isTrueFlag( $row['is_true'] ?? false ),
			);
		}

		return $out;
	}

	/**
	 * Re-read a normalized true/false question whose options are already statements.
	 *
	 * @param array<string, mixed> $input AI question payload.
	 * @return list<array{text: string, is_true: bool}>
	 */
	private static function statementsFromOptions( array $input, int $questionIndex, bool $standalone, string $questionPath ): array {
		if ( ! isset( $input['options'] ) || ! is_array( $input['options'] ) || array() === $input['options'] ) {
			return array();
		}

		$true = array();
		$raw  = $input['correct_answer'] ?? $input['correctAnswer'] ?? array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $item ) {
				if ( is_scalar( $item ) ) {
					$true[] = trim( (string) $item );
				}
			}
		} elseif ( is_string( $raw ) ) {
			$true = QuestionAnswerCodec::decodeMulti( $raw );
		}

		$out = array();
		foreach ( $input['options'] as $index => $option ) {
			$text = trim( (string) $option );
			if ( '' === $text ) {
				throw new ValidationException(
					filter_var( self::indexedPath( $questionIndex, $standalone, $questionPath, 'options', (int) $index ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) . ' cannot be empty',
					array( 'options' => 'empty' )
				);
			}
			if ( self::isReservedName( $text ) ) {
				throw new ValidationException(
					filter_var( self::indexedPath( $questionIndex, $standalone, $questionPath, 'options', (int) $index ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) . " cannot be 'True' or 'False'; write the statement itself.",
					array( 'options' => 'reserved' )
				);
			}

			$out[] = array(
				'text'    => $text,
				'is_true' => in_array( $text, $true, true ),
			);
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $input AI question payload.
	 */
	private static function optionsAreClassicChoice( array $input ): bool {
		if ( ! isset( $input['options'] ) || ! is_array( $input['options'] ) || 2 !== count( $input['options'] ) ) {
			return false;
		}

		$labels = array();
		foreach ( $input['options'] as $option ) {
			$labels[] = strtolower( trim( (string) $option ) );
		}
		sort( $labels, SORT_STRING );

		return array( 'false', 'true' ) === $labels;
	}

	private static function isReservedName( string $text ): bool {
		$normalized = strtolower( trim( $text ) );

		return 'true' === $normalized || 'false' === $normalized;
	}

	private static function fieldPath( int $questionIndex, bool $standalone, string $questionPath, string $field ): string {
		if ( $standalone ) {
			return $field;
		}

		return self::questionPrefix( $questionIndex, $questionPath ) . '.' . $field;
	}

	private static function indexedPath( int $questionIndex, bool $standalone, string $questionPath, string $field, int $index ): string {
		if ( $standalone ) {
			return $field . '[' . $index . ']';
		}

		return self::questionPrefix( $questionIndex, $questionPath ) . '.' . $field . '[' . $index . ']';
	}

	private static function questionPrefix( int $questionIndex, string $questionPath ): string {
		if ( '' !== $questionPath ) {
			return $questionPath;
		}

		return 'questions[' . (int) $questionIndex . ']';
	}

	public static function statementIsTrue( mixed $value ): bool {
		return self::isTrueFlag( $value );
	}

	private static function isTrueFlag( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return 1 === (int) $value;
		}

		$raw = strtolower( trim( (string) $value ) );

		return in_array( $raw, array( 'true', '1', 'yes' ), true );
	}
}
