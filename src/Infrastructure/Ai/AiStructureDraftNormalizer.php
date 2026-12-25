<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Ai;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Ai\AiDraftContentService;
use MintLMS\Application\Ai\AiQuestionNormalizer;
use MintLMS\Application\Ai\AiScope;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Infrastructure\Quiz\WpOptionTextSanitizer;

/**
 * Validates + strips AI JSON so only Mint LMS hierarchy remains.
 * Does not write to the database.
 */
final class AiStructureDraftNormalizer {

	/**
	 * @param array<string, mixed> $raw
	 * @return array{
	 *   root: string,
	 *   course?: array<string, mixed>,
	 *   lesson?: array<string, mixed>,
	 *   quiz?: array<string, mixed>
	 * }
	 */
	public function normalize( array $raw ): array {
		$this->rejectForbiddenTypes( $raw );

		$root = sanitize_key( (string) ( $raw['root'] ?? '' ) );
		if ( ! AiScope::isAllowedRoot( $root ) ) {
			throw new ValidationException(
				esc_html__( 'AI draft root must be course, lesson, or quiz (Mint LMS only).', 'mint-lms' ),
				array( 'ai' => 'invalid_root' )
			);
		}

		$out = array( 'root' => $root );

		if ( AiScope::ROOT_COURSE === $root ) {
			$out['course'] = $this->normalizeCourse( is_array( $raw['course'] ?? null ) ? $raw['course'] : array() );
		} elseif ( AiScope::ROOT_LESSON === $root ) {
			$out['lesson'] = $this->normalizeLesson( is_array( $raw['lesson'] ?? null ) ? $raw['lesson'] : array(), 'lesson' );
		} else {
			$out['quiz'] = $this->normalizeQuiz( is_array( $raw['quiz'] ?? null ) ? $raw['quiz'] : array(), 'quiz' );
		}

		return $out;
	}

	/**
	 * Plain warnings for keys this ability does not use.
	 *
	 * @param array<string, mixed> $raw Raw ability input.
	 * @return list<string>
	 */
	public function ignoredWarnings( array $raw ): array {
		$warnings = array();
		$this->collectUnknownKeys( $raw, '', array( 'root', 'course', 'lesson', 'quiz' ), $warnings );

		$root = sanitize_key( (string) ( $raw['root'] ?? '' ) );
		if ( AiScope::ROOT_COURSE === $root && isset( $raw['course'] ) && is_array( $raw['course'] ) ) {
			$this->collectCourseWarnings( $raw['course'], 'course', $warnings );
		} elseif ( AiScope::ROOT_LESSON === $root && isset( $raw['lesson'] ) && is_array( $raw['lesson'] ) ) {
			$this->collectLessonWarnings( $raw['lesson'], 'lesson', $warnings );
		} elseif ( AiScope::ROOT_QUIZ === $root && isset( $raw['quiz'] ) && is_array( $raw['quiz'] ) ) {
			$this->collectQuizWarnings( $raw['quiz'], 'quiz', $warnings );
		}

		return $warnings;
	}

	/**
	 * @param array<string, mixed> $node
	 */
	private function rejectForbiddenTypes( array $node ): void {
		$stack = array( $node );
		while ( $stack ) {
			$current = array_pop( $stack );
			if ( ! is_array( $current ) ) {
				continue;
			}
			if ( isset( $current['post_type'] ) ) {
				$type = sanitize_key( (string) $current['post_type'] );
				if ( AiScope::isForbiddenPostType( $type ) || ( '' !== $type && ! AiScope::isAllowedPostType( $type ) ) ) {
					throw new ValidationException(
						esc_html__( 'AI attempted to target a non–Mint LMS content type. Blocked.', 'mint-lms' ),
						array(
							'ai'        => 'out_of_scope',
							'post_type' => esc_html( $type ),
						)
					);
				}
			}
			foreach ( $current as $value ) {
				if ( is_array( $value ) ) {
					$stack[] = $value;
				}
			}
		}
	}

	/**
	 * @param array<string, mixed> $course
	 * @return array{title: string, description: string, lessons: list<array<string, mixed>>, lesson_groups: list<array<string, mixed>>}
	 */
	private function normalizeCourse( array $course ): array {
		$title = AiDraftContentService::cleanTitle( (string) ( $course['title'] ?? '' ), 'course.title' );

		$lessons    = array();
		$lessons_in = $course['lessons'] ?? array();
		if ( is_array( $lessons_in ) ) {
			foreach ( $lessons_in as $index => $lesson ) {
				if ( ! is_array( $lesson ) ) {
					continue;
				}
				$lessons[] = $this->normalizeLesson( $lesson, 'course.lessons[' . (int) $index . ']' );
			}
		}

		$groups_key = array_key_exists( 'lesson_groups', $course ) ? 'lesson_groups' : 'sections';
		$groups_in  = $course[ $groups_key ] ?? array();
		$groups     = array();
		if ( is_array( $groups_in ) ) {
			foreach ( $groups_in as $index => $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$groups[] = $this->normalizeLessonGroup( $group, 'course.' . $groups_key . '[' . (int) $index . ']' );
			}
		}

		return array(
			'title'         => $title,
			'description'   => sanitize_textarea_field( (string) ( $course['description'] ?? '' ) ),
			'lessons'       => $lessons,
			'lesson_groups' => $groups,
		);
	}

	/**
	 * @param array<string, mixed> $group
	 * @return array{title: string, lessons: list<array<string, mixed>>}
	 */
	private function normalizeLessonGroup( array $group, string $path ): array {
		$title      = AiDraftContentService::cleanTitle( (string) ( $group['title'] ?? '' ), $path . '.title' );
		$lessons_in = $group['lessons'] ?? array();
		$lessons    = array();
		if ( is_array( $lessons_in ) ) {
			foreach ( $lessons_in as $index => $lesson ) {
				if ( ! is_array( $lesson ) ) {
					continue;
				}
				$lessons[] = $this->normalizeLesson( $lesson, $path . '.lessons[' . (int) $index . ']' );
			}
		}

		return array(
			'title'   => $title,
			'lessons' => $lessons,
		);
	}

	/**
	 * @param array<string, mixed> $lesson
	 * @return array{title: string, description: string, quizzes: list<array<string, mixed>>}
	 */
	private function normalizeLesson( array $lesson, string $path ): array {
		$title = AiDraftContentService::cleanTitle( (string) ( $lesson['title'] ?? '' ), $path . '.title' );

		$quizzes_in = $lesson['quizzes'] ?? array();
		$quizzes    = array();
		if ( is_array( $quizzes_in ) ) {
			foreach ( $quizzes_in as $index => $quiz ) {
				if ( ! is_array( $quiz ) ) {
					continue;
				}
				$quizzes[] = $this->normalizeQuiz( $quiz, $path . '.quizzes[' . (int) $index . ']' );
			}
		}

		return array(
			'title'       => $title,
			'description' => sanitize_textarea_field( (string) ( $lesson['description'] ?? '' ) ),
			'quizzes'     => $quizzes,
		);
	}

	/**
	 * @param array<string, mixed> $quiz
	 * @return array{title: string, description: string, questions: list<array<string, mixed>>}
	 */
	private function normalizeQuiz( array $quiz, string $path ): array {
		$title = AiDraftContentService::cleanTitle( (string) ( $quiz['title'] ?? '' ), $path . '.title' );

		$questions_in = $quiz['questions'] ?? array();
		$questions    = array();
		if ( is_array( $questions_in ) ) {
			foreach ( $questions_in as $index => $question ) {
				$question_path = $path . '.questions[' . (int) $index . ']';
				if ( ! is_array( $question ) ) {
					throw new ValidationException(
						esc_html( $question_path ) . ' must be an object',
						array( 'questions' => 'invalid' )
					);
				}
				$questions[] = $this->normalizeQuestion( $question, (int) $index, $question_path );
			}
		}

		return array(
			'title'       => $title,
			'description' => sanitize_textarea_field( (string) ( $quiz['description'] ?? '' ) ),
			'questions'   => $questions,
		);
	}

	/**
	 * @param array<string, mixed> $item
	 * @return array{type: string, prompt: string, options: list<string>, correct_answer: string}
	 */
	private function normalizeQuestion( array $item, int $index, string $path ): array {
		$sanitizer      = new WpOptionTextSanitizer();
		$rawPrompt      = (string) ( $item['prompt'] ?? $item['title'] ?? '' );
		$item['type']   = sanitize_key( (string) ( $item['type'] ?? '' ) );
		$item['prompt'] = sanitize_text_field( $rawPrompt );
		unset( $item['option_media'], $item['optionMedia'] );

		if ( isset( $item['options'] ) && is_array( $item['options'] ) ) {
			$options = array();
			foreach ( $item['options'] as $option ) {
				$options[] = $sanitizer->sanitize( (string) $option );
			}
			$item['options'] = $options;
		}

		if ( isset( $item['statements'] ) && is_array( $item['statements'] ) ) {
			$statements = array();
			foreach ( $item['statements'] as $row ) {
				if ( is_array( $row ) ) {
					$row['text']  = $sanitizer->sanitize( (string) ( $row['text'] ?? '' ) );
					$statements[] = $row;
				} else {
					$statements[] = $row;
				}
			}
			$item['statements'] = $statements;
		}

		if (
			'true_false' === $item['type']
			&& ( ! isset( $item['statements'] ) || ! is_array( $item['statements'] ) || array() === $item['statements'] )
			&& ( ! isset( $item['options'] ) || ! is_array( $item['options'] ) || array() === $item['options'] )
		) {
			$item['prompt'] = $sanitizer->sanitize( $rawPrompt );
		}

		if ( isset( $item['correct_answer'] ) && is_array( $item['correct_answer'] ) ) {
			$answers = array();
			foreach ( $item['correct_answer'] as $answer ) {
				$answers[] = $sanitizer->sanitize( (string) $answer );
			}
			$item['correct_answer'] = $answers;
		} elseif ( isset( $item['correct_answer'] ) ) {
			$item['correct_answer'] = $sanitizer->sanitize( (string) $item['correct_answer'] );
		}

		return AiQuestionNormalizer::normalize( $item, $index, false, $path );
	}

	/**
	 * @param array<string, mixed> $course
	 * @param list<string>         $warnings
	 */
	private function collectCourseWarnings( array $course, string $path, array &$warnings ): void {
		$this->collectUnknownKeys( $course, $path, array( 'title', 'description', 'lessons', 'lesson_groups', 'sections' ), $warnings );

		$lessons_in = $course['lessons'] ?? array();
		if ( is_array( $lessons_in ) ) {
			foreach ( $lessons_in as $lesson_index => $lesson ) {
				if ( ! is_array( $lesson ) ) {
					continue;
				}
				$this->collectLessonWarnings( $lesson, $path . '.lessons[' . (int) $lesson_index . ']', $warnings );
			}
		}

		$groups_key = array_key_exists( 'lesson_groups', $course ) ? 'lesson_groups' : 'sections';
		$groups_in  = $course[ $groups_key ] ?? array();
		if ( ! is_array( $groups_in ) ) {
			return;
		}

		foreach ( $groups_in as $index => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$group_path = $path . '.' . $groups_key . '[' . (int) $index . ']';
			$this->collectUnknownKeys( $group, $group_path, array( 'title', 'lessons' ), $warnings );
			$lessons_in = $group['lessons'] ?? array();
			if ( ! is_array( $lessons_in ) ) {
				continue;
			}
			foreach ( $lessons_in as $lesson_index => $lesson ) {
				if ( ! is_array( $lesson ) ) {
					continue;
				}
				$this->collectLessonWarnings( $lesson, $group_path . '.lessons[' . (int) $lesson_index . ']', $warnings );
			}
		}
	}

	/**
	 * @param array<string, mixed> $lesson
	 * @param list<string>         $warnings
	 */
	private function collectLessonWarnings( array $lesson, string $path, array &$warnings ): void {
		$this->collectUnknownKeys( $lesson, $path, array( 'title', 'description', 'quizzes' ), $warnings );
		$quizzes_in = $lesson['quizzes'] ?? array();
		if ( ! is_array( $quizzes_in ) ) {
			return;
		}
		foreach ( $quizzes_in as $index => $quiz ) {
			if ( ! is_array( $quiz ) ) {
				continue;
			}
			$this->collectQuizWarnings( $quiz, $path . '.quizzes[' . (int) $index . ']', $warnings );
		}
	}

	/**
	 * @param array<string, mixed> $quiz
	 * @param list<string>         $warnings
	 */
	private function collectQuizWarnings( array $quiz, string $path, array &$warnings ): void {
		$this->collectUnknownKeys( $quiz, $path, array( 'title', 'description', 'questions' ), $warnings );
		$questions_in = $quiz['questions'] ?? array();
		if ( ! is_array( $questions_in ) ) {
			return;
		}
		foreach ( $questions_in as $index => $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}
			$question_path = $path . '.questions[' . (int) $index . ']';
			$this->collectUnknownKeys(
				$question,
				$question_path,
				array(
					'type',
					'prompt',
					'title',
					'options',
					'statements',
					'correct_answer',
					'correctAnswer',
					'correct_answers',
					'correctAnswers',
					'is_true',
				),
				$warnings
			);
			$statements = $question['statements'] ?? array();
			if ( ! is_array( $statements ) ) {
				continue;
			}
			foreach ( $statements as $statement_index => $statement ) {
				if ( ! is_array( $statement ) ) {
					continue;
				}
				$this->collectUnknownKeys(
					$statement,
					$question_path . '.statements[' . (int) $statement_index . ']',
					array( 'text', 'is_true' ),
					$warnings
				);
			}
		}
	}

	/**
	 * @param array<string, mixed> $node
	 * @param list<string>         $known
	 * @param list<string>         $warnings
	 */
	private function collectUnknownKeys( array $node, string $path, array $known, array &$warnings ): void {
		foreach ( $node as $key => $value ) {
			unset( $value );
			$key = (string) $key;
			if ( in_array( $key, $known, true ) ) {
				continue;
			}
			$full = '' === $path ? $key : $path . '.' . $key;
			if ( 'status' === $key ) {
				$warnings[] = sprintf(
					/* translators: %s: ignored field path, for example course.status */
					__( '%s was ignored: AI content is always created as draft.', 'mint-lms' ),
					$full
				);
				continue;
			}
			$warnings[] = sprintf(
				/* translators: %s: ignored field path, for example course.lesons */
				__( '%s was ignored.', 'mint-lms' ),
				$full
			);
		}
	}
}
