<?php
declare(strict_types=1);

namespace MintLMS\Frontend;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Exception\ForbiddenException;

/**
 * Presentation-edge copy for student UI. Application keeps stable English keys;
 * this class maps them (and count-derived labels) into mint-lms gettext strings.
 */
final class StudentCopy {

	/**
	 * Translate known lock / access messages.
	 */
	public static function lockMessage( string $reason, string $rawMessage = '' ): string {
		$rawMessage = trim( $rawMessage );

		switch ( $reason ) {
			case ForbiddenException::REASON_ENROLLMENT:
				return __( 'Enroll in this course to access this lesson.', 'mint-lms' );
			case ForbiddenException::REASON_PROGRESSION:
				return __( 'Finish the previous lesson first.', 'mint-lms' );
			case ForbiddenException::REASON_EXPIRED:
				return __( 'Your access to this course has expired.', 'mint-lms' );
			case ForbiddenException::REASON_CLOSED:
				return __( 'You can no longer open lessons in this course.', 'mint-lms' );
			case ForbiddenException::REASON_UNAVAILABLE:
				if ( 'This course has not opened yet.' === $rawMessage ) {
					return __( 'This course has not opened yet.', 'mint-lms' );
				}
				if ( 'This course has closed.' === $rawMessage || 'This course is no longer available.' === $rawMessage ) {
					return __( 'You can no longer open lessons in this course.', 'mint-lms' );
				}

				return __( 'This lesson is not available.', 'mint-lms' );
			case ForbiddenException::REASON_DRIP:
				if ( 1 === preg_match( '/^opens_at:(\d+)$/', $rawMessage, $matches ) ) {
					return self::opensOnLabel( (int) $matches[1] );
				}

				return __( 'This lesson is not available yet.', 'mint-lms' );
			default:
				return '' !== $rawMessage
					? $rawMessage
					: __( 'This lesson is part of a course that requires enrollment. Enroll to unlock all lessons.', 'mint-lms' );
		}
	}

	/**
	 * Localize curriculum outline labels built as stable English in Application.
	 *
	 * @param list<array<string, mixed>> $outline
	 * @return list<array<string, mixed>>
	 */
	public static function localizeContentOutline( array $outline ): array {
		$localized = array();

		foreach ( $outline as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}

			$lessons = array();
			foreach ( $section['lessons'] ?? array() as $lesson ) {
				if ( ! is_array( $lesson ) ) {
					continue;
				}

				$quizzes = array();
				foreach ( $lesson['quizzes'] ?? array() as $quiz ) {
					if ( ! is_array( $quiz ) ) {
						continue;
					}

					$questions = array();
					foreach ( $quiz['questions'] ?? array() as $question ) {
						if ( ! is_array( $question ) ) {
							continue;
						}

						$text = trim( wp_strip_all_tags( (string) ( $question['text'] ?? '' ) ) );
						if ( '' === $text || 'Untitled question' === $text ) {
							$text = __( 'Untitled question', 'mint-lms' );
						}

						$questionRow = array(
							'id'   => (int) ( $question['id'] ?? 0 ),
							'text' => $text,
						);
						if ( array_key_exists( 'isDraft', $question ) ) {
							$questionRow['isDraft'] = ! empty( $question['isDraft'] );
						}
						$questions[] = $questionRow;
					}

					$questionCount = count( $questions );
					if ( 0 === $questionCount && isset( $quiz['questionCount'] ) ) {
						$questionCount = max( 0, (int) $quiz['questionCount'] );
					}

					$title = trim( (string) ( $quiz['title'] ?? '' ) );
					if ( '' === $title || 'Quiz' === $title ) {
						$title = __( 'Quiz', 'mint-lms' );
					}

					$quizRow = array(
						'id'            => (int) ( $quiz['id'] ?? 0 ),
						'title'         => $title,
						'meta'          => self::questionsMeta( $questionCount ),
						'questionCount' => $questionCount,
						'questions'     => $questions,
					);
					if ( array_key_exists( 'isDraft', $quiz ) ) {
						$quizRow['isDraft'] = ! empty( $quiz['isDraft'] );
					}
					if ( array_key_exists( 'draftQuestionCount', $quiz ) ) {
						$quizRow['draftQuestionCount'] = max( 0, (int) $quiz['draftQuestionCount'] );
					}
					$quizzes[] = $quizRow;
				}

				$lessonRow = array(
					'id'         => (int) ( $lesson['id'] ?? 0 ),
					'title'      => (string) ( $lesson['title'] ?? '' ),
					'meta'       => self::quizzesMeta( count( $quizzes ) ),
					'accessible' => ! empty( $lesson['accessible'] ),
					'quizzes'    => $quizzes,
				);
				if ( array_key_exists( 'isDraft', $lesson ) ) {
					$lessonRow['isDraft'] = ! empty( $lesson['isDraft'] );
				}
				if ( array_key_exists( 'isPreview', $lesson ) ) {
					$lessonRow['isPreview'] = ! empty( $lesson['isPreview'] );
				}
				if ( array_key_exists( 'lockMessage', $lesson ) && is_string( $lesson['lockMessage'] ) && '' !== $lesson['lockMessage'] ) {
					$reason                   = is_string( $lesson['lockReason'] ?? null ) ? (string) $lesson['lockReason'] : ForbiddenException::REASON_DRIP;
					$lessonRow['lockMessage'] = self::lockMessage( $reason, $lesson['lockMessage'] );
				}
				$lessons[] = $lessonRow;
			}

			$localized[] = array(
				'id'      => (int) ( $section['id'] ?? 0 ),
				'title'   => (string) ( $section['title'] ?? '' ),
				'meta'    => self::lessonsMeta( count( $lessons ) ),
				'lessons' => $lessons,
			);
		}

		return $localized;
	}

	/**
	 * Site date and time for a drip unlock, in the site timezone.
	 */
	public static function opensOnLabel( int $timestamp ): string {
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$dateFmt  = (string) get_option( 'date_format', 'F j, Y' );
		$timeFmt  = (string) get_option( 'time_format', 'g:i A' );
		$date     = function_exists( 'wp_date' ) ? (string) wp_date( $dateFmt, $timestamp, $timezone ) : gmdate( $dateFmt, $timestamp );
		$time     = function_exists( 'wp_date' ) ? (string) wp_date( $timeFmt, $timestamp, $timezone ) : gmdate( $timeFmt, $timestamp );

		return sprintf(
			/* translators: 1: site date, 2: site time */
			__( 'Opens on %1$s at %2$s', 'mint-lms' ),
			$date,
			$time
		);
	}

	public static function lessonsMeta( int $count ): string {
		if ( 1 === $count ) {
			return __( '1 lesson', 'mint-lms' );
		}

		return sprintf(
			/* translators: %d: lesson count */
			__( '%d lessons', 'mint-lms' ),
			$count
		);
	}

	public static function quizzesMeta( int $count ): string {
		if ( 0 === $count ) {
			return __( 'No quiz yet', 'mint-lms' );
		}

		if ( 1 === $count ) {
			return __( '1 quiz', 'mint-lms' );
		}

		return sprintf(
			/* translators: %d: quiz count */
			__( '%d quizzes', 'mint-lms' ),
			$count
		);
	}

	/**
	 * Whether the course content table starts fully expanded.
	 */
	public static function courseContentExpandAll(): bool {
		return (bool) apply_filters( 'mintlms_course_content_expand_all', false );
	}

	/**
	 * Editor draft notice. Each combination is one translatable sentence.
	 */
	public static function editorDraftNotice( int $draftLessons, int $draftQuizzes, int $draftQuestions = 0 ): string {
		$hasLessons   = $draftLessons > 0;
		$hasQuizzes   = $draftQuizzes > 0;
		$hasQuestions = $draftQuestions > 0;
		$totalDrafts  = max( 0, $draftLessons ) + max( 0, $draftQuizzes ) + max( 0, $draftQuestions );

		if ( $hasLessons && ! $hasQuizzes && ! $hasQuestions ) {
			if ( 1 === $totalDrafts ) {
				return sprintf(
					/* translators: %d: draft lesson count */
					__( '%d draft lesson. Students will see it after you publish it.', 'mint-lms' ),
					$draftLessons
				);
			}

			return sprintf(
				/* translators: %d: draft lesson count */
				_n(
					'%d draft lesson. Students will see them after you publish them.',
					'%d draft lessons. Students will see them after you publish them.',
					$draftLessons,
					'mint-lms'
				),
				$draftLessons
			);
		}

		if ( ! $hasLessons && $hasQuizzes && ! $hasQuestions ) {
			if ( 1 === $totalDrafts ) {
				return sprintf(
					/* translators: %d: draft quiz count */
					__( '%d draft quiz. Students will see it after you publish it.', 'mint-lms' ),
					$draftQuizzes
				);
			}

			return sprintf(
				/* translators: %d: draft quiz count */
				_n(
					'%d draft quiz. Students will see them after you publish them.',
					'%d draft quizzes. Students will see them after you publish them.',
					$draftQuizzes,
					'mint-lms'
				),
				$draftQuizzes
			);
		}

		if ( ! $hasLessons && ! $hasQuizzes && $hasQuestions ) {
			if ( 1 === $totalDrafts ) {
				return sprintf(
					/* translators: %d: draft question count */
					__( '%d draft question. Students will see it after you publish it.', 'mint-lms' ),
					$draftQuestions
				);
			}

			return sprintf(
				/* translators: %d: draft question count */
				_n(
					'%d draft question. Students will see them after you publish them.',
					'%d draft questions. Students will see them after you publish them.',
					$draftQuestions,
					'mint-lms'
				),
				$draftQuestions
			);
		}

		$lessonPhrase   = $hasLessons ? self::draftLessonPhrase( $draftLessons ) : '';
		$quizPhrase     = $hasQuizzes ? self::draftQuizPhrase( $draftQuizzes ) : '';
		$questionPhrase = $hasQuestions ? self::draftQuestionPhrase( $draftQuestions ) : '';

		if ( $hasLessons && $hasQuizzes && ! $hasQuestions ) {
			return sprintf(
				/* translators: 1: draft lesson phrase, 2: draft quiz phrase */
				__( '%1$s and %2$s. Students will see them after you publish them.', 'mint-lms' ),
				$lessonPhrase,
				$quizPhrase
			);
		}

		if ( $hasLessons && ! $hasQuizzes && $hasQuestions ) {
			return sprintf(
				/* translators: 1: draft lesson phrase, 2: draft question phrase */
				__( '%1$s and %2$s. Students will see them after you publish them.', 'mint-lms' ),
				$lessonPhrase,
				$questionPhrase
			);
		}

		if ( ! $hasLessons && $hasQuizzes && $hasQuestions ) {
			return sprintf(
				/* translators: 1: draft quiz phrase, 2: draft question phrase */
				__( '%1$s and %2$s. Students will see them after you publish them.', 'mint-lms' ),
				$quizPhrase,
				$questionPhrase
			);
		}

		if ( $hasLessons && $hasQuizzes && $hasQuestions ) {
			return sprintf(
				/* translators: 1: draft lesson phrase, 2: draft quiz phrase, 3: draft question phrase */
				__( '%1$s, %2$s and %3$s. Students will see them after you publish them.', 'mint-lms' ),
				$lessonPhrase,
				$quizPhrase,
				$questionPhrase
			);
		}

		return '';
	}

	private static function draftLessonPhrase( int $count ): string {
		return sprintf(
			/* translators: %d: draft lesson count */
			_n( '%d draft lesson', '%d draft lessons', $count, 'mint-lms' ),
			$count
		);
	}

	private static function draftQuizPhrase( int $count ): string {
		return sprintf(
			/* translators: %d: draft quiz count */
			_n( '%d draft quiz', '%d draft quizzes', $count, 'mint-lms' ),
			$count
		);
	}

	private static function draftQuestionPhrase( int $count ): string {
		return sprintf(
			/* translators: %d: draft question count */
			_n( '%d draft question', '%d draft questions', $count, 'mint-lms' ),
			$count
		);
	}

	public static function questionsMeta( int $count ): string {
		if ( 1 === $count ) {
			return __( '1 question', 'mint-lms' );
		}

		return sprintf(
			/* translators: %d: question count */
			__( '%d questions', 'mint-lms' ),
			$count
		);
	}
}
