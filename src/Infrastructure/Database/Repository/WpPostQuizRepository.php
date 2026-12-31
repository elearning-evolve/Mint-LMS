<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Database\Repository;

defined( 'ABSPATH' ) || exit;

use MintLMS\Domain\Quiz\EssayGradingMode;
use MintLMS\Domain\Quiz\Quiz;
use MintLMS\Domain\Quiz\QuizAttempt;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Domain\Quiz\QuizRepositoryInterface;
use MintLMS\Infrastructure\Database\Schema;
use MintLMS\Infrastructure\PostType\PostTypes;

/**
 * CPT-backed quiz repository (mint-quiz + mint-question + question_data + junction).
 */
final class WpPostQuizRepository implements QuizRepositoryInterface {

	private const PROMPT_TITLE_LIMIT = 200;

	public function __construct(
		private \wpdb $wpdb,
	) {
	}

	public function findById( int $id ): ?Quiz {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || PostTypes::QUIZ !== $post->post_type ) {
			return null;
		}

		return $this->mapPostToQuiz( $post );
	}

	public function findByLessonId( int $lessonId, bool $publishedOnly = false ): ?Quiz {
		$quizzes = $this->findAllByLessonId( $lessonId, $publishedOnly );

		return $quizzes[0] ?? null;
	}

	public function findAllByLessonId( int $lessonId, bool $publishedOnly = false ): array {
		$query = new \WP_Query(
			array(
				'post_type'              => PostTypes::QUIZ,
				'post_status'            => $publishedOnly
					? 'publish'
					: array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'orderby'                => 'meta_value_num',
				'meta_key'               => PostTypes::META_SORT_ORDER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ordered lesson quizzes.
				'order'                  => 'ASC',
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Lesson-scoped quiz lookup.
					array(
						'key'     => PostTypes::META_LESSON_ID,
						'value'   => $lessonId,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$quizzes = array();

		foreach ( $query->posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$quizzes[] = $this->mapPostToQuiz( $post );
			}
		}

		return $quizzes;
	}

	public function nextQuizSortOrderForLesson( int $lessonId ): int {
		$max = -1;

		foreach ( $this->findAllByLessonId( $lessonId ) as $quiz ) {
			if ( $quiz->sortOrder > $max ) {
				$max = $quiz->sortOrder;
			}
		}

		return $max + 1;
	}

	public function findQuestionsByQuizId( int $quizId, bool $publishedOnly = false ): array {
		$wpdb     = $this->wpdb;
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$data     = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );
		$posts    = $wpdb->posts;

		if ( $publishedOnly ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID AS id, j.quiz_id, qd.question_type AS type, p.post_title, p.post_content,
						qd.options_json, qd.option_media_json, qd.correct_answer, qd.points, j.sort_order
					FROM %i j
					INNER JOIN %i p ON p.ID = j.question_id AND p.post_type = %s AND p.post_status = 'publish'
					INNER JOIN %i qd ON qd.post_id = j.question_id
					WHERE j.quiz_id = %d
					ORDER BY j.sort_order ASC, j.question_id ASC",
					$junction,
					$posts,
					PostTypes::QUESTION,
					$data,
					$quizId
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID AS id, j.quiz_id, qd.question_type AS type, p.post_title, p.post_content,
						qd.options_json, qd.option_media_json, qd.correct_answer, qd.points, j.sort_order
					FROM %i j
					INNER JOIN %i p ON p.ID = j.question_id AND p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft')
					INNER JOIN %i qd ON qd.post_id = j.question_id
					WHERE j.quiz_id = %d
					ORDER BY j.sort_order ASC, j.question_id ASC",
					$junction,
					$posts,
					PostTypes::QUESTION,
					$data,
					$quizId
				)
			);
		}

		$questions = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$questions[] = $this->mapRowToQuestion( $row );
			}
		}

		return $questions;
	}

	public function findQuestionById( int $questionId ): ?QuizQuestion {
		$wpdb     = $this->wpdb;
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$data     = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );
		$posts    = $wpdb->posts;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT p.ID AS id, j.quiz_id, qd.question_type AS type, p.post_title, p.post_content,
					qd.options_json, qd.option_media_json, qd.correct_answer, qd.points, j.sort_order
				FROM %i qd
				INNER JOIN %i p ON p.ID = qd.post_id AND p.post_type = %s AND p.post_status != 'trash'
				LEFT JOIN %i j ON j.question_id = qd.post_id
				WHERE qd.post_id = %d
				ORDER BY j.sort_order ASC, j.id ASC
				LIMIT 1",
				$data,
				$posts,
				PostTypes::QUESTION,
				$junction,
				$questionId
			)
		);

		if ( null === $row ) {
			return null;
		}

		return $this->mapRowToQuestion( $row );
	}

	public function findQuestionQuizId( int $questionId ): ?int {
		$wpdb     = $this->wpdb;
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$posts    = $wpdb->posts;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$quizId = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT j.quiz_id FROM %i j
				INNER JOIN %i p ON p.ID = j.question_id AND p.post_type = %s
				WHERE j.question_id = %d
				ORDER BY j.id ASC
				LIMIT 1',
				$junction,
				$posts,
				PostTypes::QUESTION,
				$questionId
			)
		);

		$id = (int) $quizId;

		return $id > 0 ? $id : null;
	}

	public function saveQuiz( Quiz $quiz ): Quiz {
		$postarr = array(
			'post_type'  => PostTypes::QUIZ,
			'post_title' => $quiz->title,
		);

		if ( 0 === $quiz->id ) {
			// New quizzes start as draft; author publishes via Live / publish endpoint.
			$postarr['post_status'] = 'draft';
			$postId                 = wp_insert_post( $postarr, true );

			if ( is_wp_error( $postId ) ) {
				throw new \RuntimeException( 'Failed to insert quiz: ' . esc_html( $postId->get_error_message() ) );
			}

			$this->updateQuizMeta( (int) $postId, $quiz );

			return new Quiz(
				(int) $postId,
				$quiz->lessonId,
				$quiz->courseId,
				$quiz->title,
				$quiz->passPercent,
				$quiz->sortOrder,
			);
		}

		$existing = get_post( $quiz->id );

		if ( ! $existing instanceof \WP_Post || PostTypes::QUIZ !== $existing->post_type ) {
			throw new \RuntimeException( 'Quiz post not found.' );
		}

		$postarr['ID'] = $quiz->id;
		$result        = wp_update_post( $postarr, true );

		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( 'Failed to update quiz: ' . esc_html( $result->get_error_message() ) );
		}

		$this->updateQuizMeta( $quiz->id, $quiz );

		return $quiz;
	}

	public function updateQuestionPoints( int $questionId, int $points ): void {
		if ( $questionId <= 0 ) {
			return;
		}

		$wpdb = $this->wpdb;
		$data = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$data,
			array(
				'points'     => max( 0, $points ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'post_id' => $questionId ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	public function saveQuestion( QuizQuestion $question ): QuizQuestion {
		$wpdb        = $this->wpdb;
		$postFields  = $this->postFieldsForQuestion( $question );
		$optionsJson = wp_json_encode( $question->options );
		$optionsJson = is_string( $optionsJson ) ? $optionsJson : '[]';
		$mediaJson   = wp_json_encode( $this->alignedOptionMedia( $question ) );
		$mediaJson   = is_string( $mediaJson ) ? $mediaJson : '[]';
		$now         = current_time( 'mysql' );
		$dataTable   = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );
		$junction    = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		if ( 0 === $question->id ) {
			$postId = wp_insert_post(
				array(
					'post_type'    => PostTypes::QUESTION,
					'post_status'  => 'draft',
					'post_title'   => $postFields['title'],
					'post_content' => $postFields['content'],
				),
				true
			);

			if ( is_wp_error( $postId ) ) {
				throw new \RuntimeException( 'Failed to insert question: ' . esc_html( $postId->get_error_message() ) );
			}

			$postId = (int) $postId;
			PostTypes::syncQuestionAdminTitle( $postId );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$inserted = $wpdb->insert(
				$dataTable,
				array(
					'post_id'           => $postId,
					'question_type'     => $question->type,
					'options_json'      => $optionsJson,
					'option_media_json' => $mediaJson,
					'correct_answer'    => $question->correctAnswer,
					'points'            => 1,
					'created_at'        => $now,
					'updated_at'        => $now,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);

			if ( false === $inserted ) {
				wp_delete_post( $postId, true );
				throw new \RuntimeException( 'Failed to insert question data.' );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$linked = $wpdb->insert(
				$junction,
				array(
					'quiz_id'     => $question->quizId,
					'question_id' => $postId,
					'sort_order'  => $question->sortOrder,
				),
				array( '%d', '%d', '%d' )
			);

			if ( false === $linked ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rollback orphan CPT row after failed junction insert.
				$wpdb->delete( $dataTable, array( 'post_id' => $postId ), array( '%d' ) );
				wp_delete_post( $postId, true );
				throw new \RuntimeException( 'Failed to link question to quiz.' );
			}

			return new QuizQuestion(
				$postId,
				$question->quizId,
				$question->type,
				$question->prompt,
				$question->options,
				$question->correctAnswer,
				$question->sortOrder,
				$question->points,
				$question->gradingMode,
				$question->submitMethod,
				$this->alignedOptionMedia( $question ),
			);
		}

		$existing = get_post( $question->id );

		if ( ! $existing instanceof \WP_Post || PostTypes::QUESTION !== $existing->post_type ) {
			throw new \RuntimeException( 'Question post not found.' );
		}

		$result = wp_update_post(
			array(
				'ID'           => $question->id,
				'post_title'   => $postFields['title'],
				'post_content' => $postFields['content'],
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( 'Failed to update question: ' . esc_html( $result->get_error_message() ) );
		}

		PostTypes::syncQuestionAdminTitle( $question->id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$dataTable,
			array(
				'question_type'     => $question->type,
				'options_json'      => $optionsJson,
				'option_media_json' => $mediaJson,
				'correct_answer'    => $question->correctAnswer,
				'updated_at'        => $now,
			),
			array( 'post_id' => $question->id ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			throw new \RuntimeException( 'Failed to update question data.' );
		}

		// No row yet (orphan / race): insert question_data.
		if ( 0 === $updated ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT post_id FROM %i WHERE post_id = %d',
					$dataTable,
					$question->id
				)
			);

			if ( null === $exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$dataTable,
					array(
						'post_id'           => $question->id,
						'question_type'     => $question->type,
						'options_json'      => $optionsJson,
						'option_media_json' => $mediaJson,
						'correct_answer'    => $question->correctAnswer,
						'points'            => 1,
						'created_at'        => $now,
						'updated_at'        => $now,
					),
					array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
				);
			}
		}

		$this->upsertJunction( $question->quizId, $question->id, $question->sortOrder );

		return $question;
	}

	public function deleteQuiz( int $id ): bool {
		$wpdb = $this->wpdb;
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || PostTypes::QUIZ !== $post->post_type ) {
			return false;
		}

		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$questionIds = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT question_id FROM %i WHERE quiz_id = %d',
				$junction,
				$id
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $junction, array( 'quiz_id' => $id ), array( '%d' ) );

		if ( is_array( $questionIds ) ) {
			foreach ( $questionIds as $questionId ) {
				$this->deleteOrphanQuestion( (int) $questionId );
			}
		}

		$attemptsTable = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $attemptsTable, array( 'quiz_id' => $id ), array( '%d' ) );

		$deleted = wp_delete_post( $id, true );

		return $deleted instanceof \WP_Post;
	}

	public function trashQuiz( int $id ): bool {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || PostTypes::QUIZ !== $post->post_type ) {
			return false;
		}

		if ( 'trash' === $post->post_status ) {
			return true;
		}

		$result = wp_trash_post( $id );

		return $result instanceof \WP_Post;
	}

	public function deleteAttemptsByQuizId( int $quizId ): void {
		$wpdb = $this->wpdb;
		if ( $quizId <= 0 ) {
			return;
		}
		$attemptsTable = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $attemptsTable, array( 'quiz_id' => $quizId ), array( '%d' ) );
	}

	public function deleteQuestion( int $id ): bool {
		$wpdb = $this->wpdb;
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || PostTypes::QUESTION !== $post->post_type ) {
			return false;
		}

		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$data     = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $junction, array( 'question_id' => $id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $data, array( 'post_id' => $id ), array( '%d' ) );

		$deleted = wp_delete_post( $id, true );

		return $deleted instanceof \WP_Post;
	}

	public function trashQuestion( int $id ): bool {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || PostTypes::QUESTION !== $post->post_type ) {
			return false;
		}

		if ( 'trash' === $post->post_status ) {
			return true;
		}

		// Keep junction rows so restore can reattach the question to its quiz.
		$result = wp_trash_post( $id );

		return $result instanceof \WP_Post;
	}

	public function deleteQuestionsByQuizId( int $quizId ): void {
		$wpdb     = $this->wpdb;
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$questionIds = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT question_id FROM %i WHERE quiz_id = %d',
				$junction,
				$quizId
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $junction, array( 'quiz_id' => $quizId ), array( '%d' ) );

		if ( is_array( $questionIds ) ) {
			foreach ( $questionIds as $questionId ) {
				$this->deleteOrphanQuestion( (int) $questionId );
			}
		}
	}

	public function deleteByLessonId( int $lessonId ): void {
		foreach ( $this->findAllByLessonId( $lessonId ) as $quiz ) {
			$this->deleteQuiz( $quiz->id );
		}
	}

	public function nextQuestionSortOrder( int $quizId ): int {
		$wpdb     = $this->wpdb;
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$max = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT MAX(sort_order) FROM %i WHERE quiz_id = %d',
				$junction,
				$quizId
			)
		);

		if ( null === $max || '' === $max ) {
			return 0;
		}

		return (int) $max + 1;
	}

	public function saveAttempt( QuizAttempt $attempt ): QuizAttempt {
		$wpdb        = $this->wpdb;
		$table       = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );
		$answersJson = wp_json_encode( $attempt->answers );
		$answersJson = is_string( $answersJson ) ? $answersJson : '{}';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			array(
				'user_id'            => $attempt->userId,
				'quiz_id'            => $attempt->quizId,
				'score_percent'      => $attempt->scorePercent,
				'passed'             => $attempt->passed ? 1 : 0,
				'answers_json'       => $answersJson,
				'time_spent_seconds' => max( 0, $attempt->timeSpentSeconds ),
				'completed_at'       => $attempt->completedAt->format( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%d', '%f', '%d', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			throw new \RuntimeException( 'Failed to insert quiz attempt.' );
		}

		return new QuizAttempt(
			(int) $wpdb->insert_id,
			$attempt->userId,
			$attempt->quizId,
			$attempt->scorePercent,
			$attempt->passed,
			$attempt->answers,
			$attempt->completedAt,
			$attempt->timeSpentSeconds,
		);
	}

	public function findAttemptById( int $attemptId ): ?QuizAttempt {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, user_id, quiz_id, score_percent, passed, answers_json, time_spent_seconds, completed_at
				FROM %i
				WHERE id = %d
				LIMIT 1',
				$table,
				$attemptId
			)
		);

		return null !== $row ? $this->mapRowToAttempt( $row ) : null;
	}

	public function updateAttemptScore( int $attemptId, float $scorePercent, bool $passed ): void {
		if ( $attemptId <= 0 ) {
			return;
		}

		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'score_percent' => $scorePercent,
				'passed'        => $passed ? 1 : 0,
			),
			array( 'id' => $attemptId ),
			array( '%f', '%d' ),
			array( '%d' )
		);
	}

	public function countAttemptsByQuizAndUser( int $quizId, int $userId ): int {
		if ( $quizId <= 0 || $userId <= 0 ) {
			return 0;
		}

		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE quiz_id = %d AND user_id = %d',
				$table,
				$quizId,
				$userId
			)
		);
	}

	public function countAttemptsByQuizId( int $quizId ): int {
		if ( $quizId <= 0 ) {
			return 0;
		}

		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE quiz_id = %d',
				$table,
				$quizId
			)
		);
	}

	public function findAttemptsByQuizId( int $quizId ): array {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, user_id, quiz_id, score_percent, passed, answers_json, time_spent_seconds, completed_at
				FROM %i
				WHERE quiz_id = %d
				ORDER BY completed_at DESC',
				$table,
				$quizId
			)
		);

		$attempts = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$attempts[] = $this->mapRowToAttempt( $row );
			}
		}

		return $attempts;
	}

	public function findBestPassedAttempt( int $userId, int $quizId ): ?QuizAttempt {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, user_id, quiz_id, score_percent, passed, answers_json, time_spent_seconds, completed_at
				FROM %i
				WHERE user_id = %d AND quiz_id = %d AND passed = 1
				ORDER BY score_percent DESC, completed_at DESC
				LIMIT 1',
				$table,
				$userId,
				$quizId
			)
		);

		if ( null === $row ) {
			return null;
		}

		return $this->mapRowToAttempt( $row );
	}

	public function findLatestAttempt( int $userId, int $quizId ): ?QuizAttempt {
		$wpdb  = $this->wpdb;
		$table = Schema::validateTable( Schema::quizAttemptsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, user_id, quiz_id, score_percent, passed, answers_json, time_spent_seconds, completed_at
				FROM %i
				WHERE user_id = %d AND quiz_id = %d
				ORDER BY completed_at DESC, id DESC
				LIMIT 1',
				$table,
				$userId,
				$quizId
			)
		);

		if ( null === $row ) {
			return null;
		}

		return $this->mapRowToAttempt( $row );
	}

	public function hasPassed( int $userId, int $quizId ): bool {
		return null !== $this->findBestPassedAttempt( $userId, $quizId );
	}

	/**
	 * @param list<int> $quizIds
	 */
	public function reorderQuizzes( int $lessonId, array $quizIds ): void {
		foreach ( $quizIds as $index => $quizId ) {
			$post = get_post( (int) $quizId );

			if ( ! $post instanceof \WP_Post || PostTypes::QUIZ !== $post->post_type ) {
				continue;
			}

			$storedLessonId = (int) get_post_meta( $post->ID, PostTypes::META_LESSON_ID, true );

			if ( $storedLessonId !== $lessonId ) {
				continue;
			}

			update_post_meta( $post->ID, PostTypes::META_SORT_ORDER, (int) $index );
		}
	}

	/**
	 * @param list<int> $questionIds
	 */
	public function reorderQuestions( int $quizId, array $questionIds ): void {
		$wpdb     = $this->wpdb;
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		foreach ( $questionIds as $index => $questionId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$junction,
				array( 'sort_order' => (int) $index ),
				array(
					'quiz_id'     => $quizId,
					'question_id' => (int) $questionId,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
		}
	}

	private function updateQuizMeta( int $postId, Quiz $quiz ): void {
		update_post_meta( $postId, PostTypes::META_LESSON_ID, $quiz->lessonId );
		update_post_meta( $postId, PostTypes::META_COURSE_ID, $quiz->courseId );
		update_post_meta( $postId, PostTypes::META_PASS_PERCENT, $quiz->passPercent );
		update_post_meta( $postId, PostTypes::META_SORT_ORDER, $quiz->sortOrder );
	}

	/**
	 * LearnDash-style split: post_title = admin label (displayTitle), post_content = student prompt.
	 *
	 * @return array{title: string, content: string}
	 */
	private function postFieldsForQuestion( QuizQuestion $question ): array {
		$prompt     = (string) $question->prompt;
		$adminTitle = $this->adminTitleFromSettings( $question->id );

		if ( '' === $adminTitle && $question->id > 0 ) {
			$existing = get_post( $question->id );
			if ( $existing instanceof \WP_Post && PostTypes::QUESTION === $existing->post_type ) {
				$existingTitle   = trim( (string) $existing->post_title );
				$existingContent = trim( (string) $existing->post_content );
				// Keep an existing admin title when the body already lives in post_content.
				if ( '' !== $existingContent && '' !== $existingTitle ) {
					$adminTitle = $existingTitle;
				}
			}
		}

		if ( '' === $adminTitle ) {
			$adminTitle = __( 'New Question', 'mint-lms' );
		}

		if ( strlen( $adminTitle ) > self::PROMPT_TITLE_LIMIT ) {
			$trimmed    = wp_trim_words( $adminTitle, 20, '…' );
			$adminTitle = '' !== $trimmed ? $trimmed : substr( $adminTitle, 0, self::PROMPT_TITLE_LIMIT );
		}

		return array(
			'title'   => $adminTitle,
			'content' => $prompt,
		);
	}

	private function adminTitleFromSettings( int $questionId ): string {
		if ( $questionId <= 0 ) {
			return '';
		}

		$raw = get_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, true );
		if ( ! is_array( $raw ) ) {
			return '';
		}

		return sanitize_text_field( (string) ( $raw['displayTitle'] ?? '' ) );
	}

	/**
	 * Student-facing body only. Never fall back to post_title (admin label).
	 * Placeholder "New Question" is treated as empty so WP/Mint stay in sync.
	 */
	private function resolvePrompt( string $postContent ): string {
		$content = trim( $postContent );

		if ( '' === $content || 'New Question' === $content ) {
			return '';
		}

		return $postContent;
	}

	private function upsertJunction( int $quizId, int $questionId, int $sortOrder ): void {
		$wpdb     = $this->wpdb;
		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		// Prefer reassigning by question_id so a question stays on exactly one quiz.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$existingId = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE question_id = %d ORDER BY id ASC LIMIT 1',
				$junction,
				$questionId
			)
		);

		if ( null !== $existingId && '' !== $existingId ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$junction,
				array(
					'quiz_id'    => $quizId,
					'sort_order' => $sortOrder,
				),
				array( 'id' => (int) $existingId ),
				array( '%d', '%d' ),
				array( '%d' )
			);

			// Drop any duplicate links for this question.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE question_id = %d AND id <> %d',
					$junction,
					$questionId,
					(int) $existingId
				)
			);

			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$junction,
			array(
				'quiz_id'     => $quizId,
				'question_id' => $questionId,
				'sort_order'  => $sortOrder,
			),
			array( '%d', '%d', '%d' )
		);
	}

	/**
	 * Delete a question post if it is no longer linked to any quiz.
	 */
	private function deleteOrphanQuestion( int $questionId ): void {
		$wpdb = $this->wpdb;
		if ( $questionId <= 0 ) {
			return;
		}

		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$remaining = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE question_id = %d',
				$junction,
				$questionId
			)
		);

		if ( $remaining > 0 ) {
			return;
		}

		$data = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $data, array( 'post_id' => $questionId ), array( '%d' ) );
		wp_delete_post( $questionId, true );
	}

	private function mapPostToQuiz( \WP_Post $post ): Quiz {
		$rawPass     = get_post_meta( $post->ID, PostTypes::META_PASS_PERCENT, true );
		$passPercent = ( '' === $rawPass || false === $rawPass )
			? 80
			: max( 0, min( 100, (int) $rawPass ) );

		return new Quiz(
			(int) $post->ID,
			(int) get_post_meta( $post->ID, PostTypes::META_LESSON_ID, true ),
			(int) get_post_meta( $post->ID, PostTypes::META_COURSE_ID, true ),
			(string) $post->post_title,
			$passPercent,
			(int) get_post_meta( $post->ID, PostTypes::META_SORT_ORDER, true ),
		);
	}

	private function mapRowToQuestion( object $row ): QuizQuestion {
		$decoded = json_decode( (string) ( $row->options_json ?? '[]' ), true );
		$options = is_array( $decoded ) ? array_values( array_map( 'strval', $decoded ) ) : array();
		$media   = $this->decodeOptionMedia( (string) ( $row->option_media_json ?? '' ), count( $options ) );
		$prompt  = $this->resolvePrompt( (string) ( $row->post_content ?? '' ) );

		$questionId = (int) $row->id;
		$points     = isset( $row->points ) ? max( 0, (int) $row->points ) : 1;
		$settings   = $this->readQuestionSettingsMeta( $questionId );
		if ( isset( $settings['points'] ) ) {
			$points = max( 0, (int) $settings['points'] );
		}

		return new QuizQuestion(
			$questionId,
			(int) ( $row->quiz_id ?? 0 ),
			(string) $row->type,
			$prompt,
			$options,
			(string) $row->correct_answer,
			(int) $row->sort_order,
			$points,
			EssayGradingMode::normalize( (string) ( $settings['gradingMode'] ?? EssayGradingMode::NOT_GRADED_NO_POINTS ) ),
			in_array( (string) ( $settings['submitMethod'] ?? '' ), array( 'Text Box', 'Upload' ), true )
				? (string) $settings['submitMethod']
				: 'Text Box',
			$media,
		);
	}

	/**
	 * @return list<int|null>
	 */
	private function alignedOptionMedia( QuizQuestion $question ): array {
		$media = array();
		foreach ( $question->options as $index => $option ) {
			$id      = isset( $question->optionMedia[ $index ] ) ? (int) $question->optionMedia[ $index ] : 0;
			$media[] = $id > 0 ? $id : null;
			unset( $option );
		}

		return $media;
	}

	/**
	 * @return list<int|null>
	 */
	private function decodeOptionMedia( string $json, int $count ): array {
		$decoded = json_decode( $json, true );
		$media   = array();

		for ( $index = 0; $index < $count; $index++ ) {
			$id      = is_array( $decoded ) && isset( $decoded[ $index ] ) ? (int) $decoded[ $index ] : 0;
			$media[] = $id > 0 ? $id : null;
		}

		return $media;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function readQuestionSettingsMeta( int $questionId ): array {
		if ( $questionId <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}

		$raw = get_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, true );

		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * @return 'published'|'draft'|'other'
	 */
	public function quizPublicationState( int $quizId ): string {
		return $this->publicationStateForType( $quizId, PostTypes::QUIZ );
	}

	/**
	 * @return 'published'|'draft'|'other'
	 */
	public function questionPublicationState( int $questionId ): string {
		return $this->publicationStateForType( $questionId, PostTypes::QUESTION );
	}

	/**
	 * @param list<int> $lessonIds Lesson ids.
	 * @return array<int, list<array{id: int, lessonId: int, title: string, authorId: int, state: 'published'|'draft'|'other'}>>
	 */
	public function outlineQuizzesByLessonIds( array $lessonIds ): array {
		$lessonIds = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $lessonIds ),
					static fn( int $lessonId ): bool => $lessonId > 0
				)
			)
		);

		if ( array() === $lessonIds ) {
			return array();
		}

		$query = new \WP_Query(
			array(
				'post_type'              => PostTypes::QUIZ,
				'post_status'            => array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'orderby'                => 'meta_value_num',
				'meta_key'               => PostTypes::META_SORT_ORDER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ordered course quizzes.
				'order'                  => 'ASC',
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Batch lesson quiz lookup.
					array(
						'key'     => PostTypes::META_LESSON_ID,
						'value'   => $lessonIds,
						'compare' => 'IN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$grouped = array();
		foreach ( $lessonIds as $lessonId ) {
			$grouped[ $lessonId ] = array();
		}

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$lessonId = (int) get_post_meta( $post->ID, PostTypes::META_LESSON_ID, true );
			if ( $lessonId <= 0 || ! isset( $grouped[ $lessonId ] ) ) {
				continue;
			}

			$state = 'other';
			if ( 'publish' === $post->post_status ) {
				$state = 'published';
			} elseif ( 'draft' === $post->post_status ) {
				$state = 'draft';
			}

			$grouped[ $lessonId ][] = array(
				'id'       => (int) $post->ID,
				'lessonId' => $lessonId,
				'title'    => (string) $post->post_title,
				'authorId' => (int) $post->post_author,
				'state'    => $state,
			);
		}

		return $grouped;
	}

	/**
	 * @param list<int> $quizIds Quiz ids.
	 * @return array<int, array{published: int, draft: int}>
	 */
	public function questionCountsByQuizIds( array $quizIds ): array {
		$quizIds = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $quizIds ),
					static fn( int $quizId ): bool => $quizId > 0
				)
			)
		);

		$counts = array();
		foreach ( $quizIds as $quizId ) {
			$counts[ $quizId ] = array(
				'published' => 0,
				'draft'     => 0,
			);
		}

		if ( array() === $quizIds ) {
			return $counts;
		}

		$wpdb         = $this->wpdb;
		$junction     = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$posts        = $wpdb->posts;
		$placeholders = implode( ', ', array_fill( 0, count( $quizIds ), '%d' ) );
		$query_args   = array_merge( array( $junction, $posts, PostTypes::QUESTION ), $quizIds );

		$sql = 'SELECT j.quiz_id, p.post_status, COUNT(*) AS total
			FROM %i j
			INNER JOIN %i p ON p.ID = j.question_id AND p.post_type = %s
			WHERE j.quiz_id IN (' . $placeholders . ') AND p.post_status IN (\'publish\', \'draft\')
			GROUP BY j.quiz_id, p.post_status';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Batch count; IN list is generated %d placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$query_args ) );

		if ( ! is_array( $rows ) ) {
			return $counts;
		}

		foreach ( $rows as $row ) {
			$quizId = (int) ( $row->quiz_id ?? 0 );
			if ( ! isset( $counts[ $quizId ] ) ) {
				continue;
			}
			$status = (string) ( $row->post_status ?? '' );
			$total  = (int) ( $row->total ?? 0 );
			if ( 'publish' === $status ) {
				$counts[ $quizId ]['published'] = $total;
			} elseif ( 'draft' === $status ) {
				$counts[ $quizId ]['draft'] = $total;
			}
		}

		return $counts;
	}

	/**
	 * @param list<int> $quizIds Quiz ids.
	 * @return array<int, list<array{id: int, text: string, authorId: int, state: 'published'|'draft'|'other'}>>
	 */
	public function outlineQuestionsByQuizIds( array $quizIds ): array {
		$quizIds = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $quizIds ),
					static fn( int $quizId ): bool => $quizId > 0
				)
			)
		);

		$grouped = array();
		foreach ( $quizIds as $quizId ) {
			$grouped[ $quizId ] = array();
		}

		if ( array() === $quizIds ) {
			return $grouped;
		}

		$wpdb         = $this->wpdb;
		$junction     = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$posts        = $wpdb->posts;
		$placeholders = implode( ', ', array_fill( 0, count( $quizIds ), '%d' ) );
		$query_args   = array_merge( array( $junction, $posts, PostTypes::QUESTION ), $quizIds );

		$sql = 'SELECT j.quiz_id, p.ID AS id, p.post_title, p.post_content, p.post_status, p.post_author
			FROM %i j
			INNER JOIN %i p ON p.ID = j.question_id AND p.post_type = %s
			WHERE j.quiz_id IN (' . $placeholders . ') AND p.post_status IN (\'publish\', \'draft\')
			ORDER BY j.sort_order ASC, j.question_id ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Batch outline titles; IN list is generated %d placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$query_args ) );

		if ( ! is_array( $rows ) ) {
			return $grouped;
		}

		foreach ( $rows as $row ) {
			$quizId = (int) ( $row->quiz_id ?? 0 );
			if ( ! isset( $grouped[ $quizId ] ) ) {
				continue;
			}

			$status = (string) ( $row->post_status ?? '' );
			$state  = 'other';
			if ( 'publish' === $status ) {
				$state = 'published';
			} elseif ( 'draft' === $status ) {
				$state = 'draft';
			}

			$text = trim( (string) ( $row->post_title ?? '' ) );
			if ( '' === $text ) {
				$text = (string) ( $row->post_content ?? '' );
			}

			$grouped[ $quizId ][] = array(
				'id'       => (int) ( $row->id ?? 0 ),
				'text'     => $text,
				'authorId' => (int) ( $row->post_author ?? 0 ),
				'state'    => $state,
			);
		}

		return $grouped;
	}

	/**
	 * @return 'published'|'draft'|'other'
	 */
	private function publicationStateForType( int $id, string $postType ): string {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || $postType !== $post->post_type ) {
			return 'other';
		}

		if ( 'publish' === $post->post_status ) {
			return 'published';
		}

		if ( 'draft' === $post->post_status ) {
			return 'draft';
		}

		return 'other';
	}

	public function isQuestionShell( int $quizId ): bool {
		if ( $quizId <= 0 ) {
			return false;
		}

		return (bool) get_post_meta( $quizId, PostTypes::META_QUESTION_SHELL, true );
	}

	public function markQuestionShell( int $quizId ): void {
		if ( $quizId <= 0 ) {
			return;
		}

		update_post_meta( $quizId, PostTypes::META_QUESTION_SHELL, 1 );
	}

	public function clearQuestionShell( int $quizId ): void {
		if ( $quizId <= 0 ) {
			return;
		}

		delete_post_meta( $quizId, PostTypes::META_QUESTION_SHELL );
	}

	public function isQuizPublished( int $quizId ): bool {
		return 'published' === $this->quizPublicationState( $quizId );
	}

	public function isQuestionPublished( int $questionId ): bool {
		return 'published' === $this->questionPublicationState( $questionId );
	}

	public function publishQuiz( int $quizId ): bool {
		return $this->publishDraftPost( $quizId, PostTypes::QUIZ );
	}

	public function publishQuestion( int $questionId ): bool {
		return $this->publishDraftPost( $questionId, PostTypes::QUESTION );
	}

	public function quizPostStatus( int $quizId ): string {
		return $this->postStatusForType( $quizId, PostTypes::QUIZ );
	}

	public function questionPostStatus( int $questionId ): string {
		return $this->postStatusForType( $questionId, PostTypes::QUESTION );
	}

	public function unpublishQuiz( int $quizId ): bool {
		return $this->setPostStatus( $quizId, PostTypes::QUIZ, 'publish', 'draft' );
	}

	public function unpublishQuestion( int $questionId ): bool {
		return $this->setPostStatus( $questionId, PostTypes::QUESTION, 'publish', 'draft' );
	}

	public function restoreQuiz( int $quizId ): bool {
		return $this->restorePostToDraft( $quizId, PostTypes::QUIZ );
	}

	public function restoreQuestion( int $questionId ): bool {
		return $this->restorePostToDraft( $questionId, PostTypes::QUESTION );
	}

	public function markTrashedBy( int $postId, string $marker ): void {
		if ( $postId <= 0 || '' === $marker ) {
			return;
		}

		update_post_meta( $postId, PostTypes::META_TRASHED_BY, $marker );
	}

	public function clearTrashedBy( int $postId ): void {
		if ( $postId <= 0 ) {
			return;
		}

		delete_post_meta( $postId, PostTypes::META_TRASHED_BY );
	}

	public function findTrashedByMarker( string $marker ): array {
		if ( '' === $marker ) {
			return array();
		}

		$query = new \WP_Query(
			array(
				'post_type'              => array( PostTypes::QUIZ, PostTypes::QUESTION ),
				'post_status'            => 'trash',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Parent-trash restore lookup.
					array(
						'key'   => PostTypes::META_TRASHED_BY,
						'value' => $marker,
					),
				),
			)
		);

		$found = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			if ( PostTypes::QUIZ === $post->post_type ) {
				$found[] = array(
					'type' => 'quiz',
					'id'   => (int) $post->ID,
				);
			} elseif ( PostTypes::QUESTION === $post->post_type ) {
				$found[] = array(
					'type' => 'question',
					'id'   => (int) $post->ID,
				);
			}
		}

		return $found;
	}

	/**
	 * @param list<int> $questionIds Question ids.
	 * @return array<int, array{prompt: string, answerTypePending: bool}>
	 */
	public function questionPublishFieldsByIds( array $questionIds ): array {
		$questionIds = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $questionIds ),
					static fn( int $questionId ): bool => $questionId > 0
				)
			)
		);

		$fields = array();
		foreach ( $questionIds as $questionId ) {
			$fields[ $questionId ] = array(
				'prompt'            => '',
				'answerTypePending' => false,
			);
		}

		if ( array() === $questionIds ) {
			return $fields;
		}

		$wpdb         = $this->wpdb;
		$posts        = $wpdb->posts;
		$placeholders = implode( ', ', array_fill( 0, count( $questionIds ), '%d' ) );
		$query_args   = array_merge( array( $posts, PostTypes::QUESTION ), $questionIds );

		$sql = 'SELECT ID, post_content
			FROM %i
			WHERE post_type = %s AND ID IN (' . $placeholders . ')';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Batch publish fields; IN list is generated %d placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$query_args ) );

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$questionId = (int) ( $row->ID ?? 0 );
				if ( ! isset( $fields[ $questionId ] ) ) {
					continue;
				}
				$fields[ $questionId ]['prompt'] = trim( wp_strip_all_tags( (string) ( $row->post_content ?? '' ) ) );
			}
		}

		update_meta_cache( 'post', $questionIds );
		foreach ( $questionIds as $questionId ) {
			$settings                                   = get_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, true );
			$fields[ $questionId ]['answerTypePending'] = is_array( $settings ) && ! empty( $settings['answerTypePending'] );
		}

		return $fields;
	}

	/**
	 * @param list<int> $quizIds Quiz ids.
	 * @return array<int, list<array{id: int, title: string, prompt: string, state: string, answerTypePending: bool}>>
	 */
	public function publishQuestionsByQuizIds( array $quizIds ): array {
		$quizIds = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $quizIds ),
					static fn( int $quizId ): bool => $quizId > 0
				)
			)
		);

		$grouped = array();
		foreach ( $quizIds as $quizId ) {
			$grouped[ $quizId ] = array();
		}

		if ( array() === $quizIds ) {
			return $grouped;
		}

		$wpdb         = $this->wpdb;
		$junction     = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$posts        = $wpdb->posts;
		$placeholders = implode( ', ', array_fill( 0, count( $quizIds ), '%d' ) );
		$query_args   = array_merge( array( $junction, $posts, PostTypes::QUESTION ), $quizIds );

		$sql = 'SELECT j.quiz_id, p.ID AS id, p.post_title, p.post_content, p.post_status
			FROM %i j
			INNER JOIN %i p ON p.ID = j.question_id AND p.post_type = %s
			WHERE j.quiz_id IN (' . $placeholders . ') AND p.post_status NOT IN (\'trash\', \'auto-draft\')
			ORDER BY j.sort_order ASC, j.question_id ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Batch publish questions; IN list is generated %d placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$query_args ) );

		if ( ! is_array( $rows ) ) {
			return $grouped;
		}

		$questionIds = array();
		foreach ( $rows as $row ) {
			$questionId = (int) ( $row->id ?? 0 );
			if ( $questionId > 0 ) {
				$questionIds[] = $questionId;
			}
		}

		$fields = $this->questionPublishFieldsByIds( $questionIds );

		foreach ( $rows as $row ) {
			$quizId     = (int) ( $row->quiz_id ?? 0 );
			$questionId = (int) ( $row->id ?? 0 );
			if ( $questionId <= 0 || ! isset( $grouped[ $quizId ] ) ) {
				continue;
			}

			$status = (string) ( $row->post_status ?? '' );
			$state  = 'other';
			if ( 'publish' === $status ) {
				$state = 'published';
			} elseif ( 'draft' === $status ) {
				$state = 'draft';
			}

			$title = trim( (string) ( $row->post_title ?? '' ) );
			if ( '' === $title ) {
				$title = (string) ( $row->post_content ?? '' );
			}

			$grouped[ $quizId ][] = array(
				'id'                => $questionId,
				'title'             => $title,
				'prompt'            => (string) ( $fields[ $questionId ]['prompt'] ?? '' ),
				'state'             => $state,
				'answerTypePending' => ! empty( $fields[ $questionId ]['answerTypePending'] ),
			);
		}

		return $grouped;
	}

	private function publishDraftPost( int $postId, string $postType ): bool {
		return $this->setPostStatus( $postId, $postType, 'draft', 'publish' );
	}

	private function postStatusForType( int $postId, string $postType ): string {
		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post || $postType !== $post->post_type ) {
			return '';
		}

		return (string) $post->post_status;
	}

	private function setPostStatus( int $postId, string $postType, string $from, string $to ): bool {
		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post || $postType !== $post->post_type || $from !== $post->post_status ) {
			return false;
		}

		$result = wp_update_post(
			array(
				'ID'          => $postId,
				'post_status' => $to,
			),
			true
		);

		return ! is_wp_error( $result );
	}

	private function restorePostToDraft( int $postId, string $postType ): bool {
		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post || $postType !== $post->post_type || 'trash' !== $post->post_status ) {
			return false;
		}

		$restored = wp_untrash_post( $postId );
		if ( ! $restored instanceof \WP_Post ) {
			return false;
		}

		if ( 'draft' === $restored->post_status ) {
			return true;
		}

		$result = wp_update_post(
			array(
				'ID'          => $postId,
				'post_status' => 'draft',
			),
			true
		);

		return ! is_wp_error( $result );
	}

	private function mapRowToAttempt( object $row ): QuizAttempt {
		$decoded = json_decode( (string) ( $row->answers_json ?? '{}' ), true );
		$answers = array();

		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $questionId => $answer ) {
				$answers[ (int) $questionId ] = (string) $answer;
			}
		}

		return new QuizAttempt(
			(int) $row->id,
			(int) $row->user_id,
			(int) $row->quiz_id,
			(float) $row->score_percent,
			(bool) (int) $row->passed,
			$answers,
			new \DateTimeImmutable( (string) $row->completed_at ),
			max( 0, (int) ( $row->time_spent_seconds ?? 0 ) ),
		);
	}
}
