<?php
declare(strict_types=1);

namespace MintLMS\Http\Rest\Controller;

defined( 'ABSPATH' ) || exit;

use MintLMS\Http\Rest\Response\ApiResponse;
use MintLMS\Infrastructure\Capability\ContentOwnership;
use MintLMS\Infrastructure\Database\Schema;
use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Infrastructure\PostType\QuestionLinkResolver;
use MintLMS\Infrastructure\PostType\QuizLinkResolver;

/**
 * Admin list API for lesson / quiz / question CPT screens (A8 / A9 / A10).
 */
final class ContentPostListController {

	private const NAMESPACE = 'mintlms/v1';

	public function registerRoutes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/content/(?P<type>lessons|quizzes|questions)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list' ),
				'permission_callback' => array( $this, 'canManage' ),
				'args'                => $this->listArgs(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/content/(?P<type>lessons|quizzes|questions)/(?P<id>\d+)/trash',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'trash' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/content/(?P<type>lessons|quizzes|questions)/(?P<id>\d+)/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'restore' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/content/(?P<type>lessons|quizzes|questions)/(?P<id>\d+)/publish',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'publish' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/content/(?P<type>lessons|quizzes|questions)/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete' ),
				'permission_callback' => array( $this, 'canManage' ),
			)
		);
	}

	public function canManage(): bool {
		return current_user_can( 'edit_mintlms_courses' );
	}

	/**
	 * @param \WP_REST_Request $request
	 */
	public function list( \WP_REST_Request $request ): \WP_REST_Response {
		$type     = (string) $request['type'];
		$postType = $this->postTypeFor( $type );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$perPage  = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$search   = trim( (string) $request->get_param( 'search' ) );
		$status   = (string) $request->get_param( 'status' );

		$queryArgs = ContentOwnership::applyAuthorRestriction(
			array(
				'post_type'              => $postType,
				'post_status'            => $this->wpStatusesForFilter( $status ),
				'posts_per_page'         => $perPage,
				'paged'                  => $page,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => false,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		if ( '' !== $search ) {
			$queryArgs['s'] = $search;
		}

		$query = new \WP_Query( $queryArgs );
		$items = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$items[] = $this->serialize( $post, $type );
		}

		$counts = $this->statusTotals( $postType );

		return ApiResponse::success(
			array(
				'items'          => $items,
				'total'          => (int) $query->found_posts,
				'trashTotal'     => $counts['trashTotal'],
				'allTotal'       => $counts['allTotal'],
				'publishedTotal' => $counts['publishedTotal'],
				'draftTotal'     => $counts['draftTotal'],
				'archivedTotal'  => $counts['archivedTotal'],
			)
		);
	}

	/**
	 * @return array{allTotal: int, publishedTotal: int, draftTotal: int, archivedTotal: int, trashTotal: int}
	 */
	private function statusTotals( string $postType ): array {
		$base = ContentOwnership::applyAuthorRestriction(
			array(
				'post_type'              => $postType,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$all       = new \WP_Query(
			array_merge(
				$base,
				array( 'post_status' => $this->wpStatusesForFilter( 'all' ) )
			)
		);
		$published = new \WP_Query(
			array_merge(
				$base,
				array( 'post_status' => $this->wpStatusesForFilter( 'published' ) )
			)
		);
		$draft     = new \WP_Query(
			array_merge(
				$base,
				array( 'post_status' => $this->wpStatusesForFilter( 'draft' ) )
			)
		);
		$archived  = new \WP_Query(
			array_merge(
				$base,
				array( 'post_status' => $this->wpStatusesForFilter( 'archived' ) )
			)
		);
		$trash     = new \WP_Query(
			array_merge(
				$base,
				array( 'post_status' => 'trash' )
			)
		);

		return array(
			'allTotal'       => (int) $all->found_posts,
			'publishedTotal' => (int) $published->found_posts,
			'draftTotal'     => (int) $draft->found_posts,
			'archivedTotal'  => (int) $archived->found_posts,
			'trashTotal'     => (int) $trash->found_posts,
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 */
	public function publish( \WP_REST_Request $request ): \WP_REST_Response {
		$post = $this->findOwnedPost( $request );
		if ( $post instanceof \WP_REST_Response ) {
			return $post;
		}

		$type = (string) $request['type'];
		if ( 'quizzes' === $type ) {
			$quizGate = $this->assertQuizReadyToPublish( (int) $post->ID );
			if ( $quizGate instanceof \WP_REST_Response ) {
				return $quizGate;
			}
		}
		if ( 'questions' === $type ) {
			$questionGate = $this->assertQuestionReadyToPublish( (int) $post->ID );
			if ( $questionGate instanceof \WP_REST_Response ) {
				return $questionGate;
			}
		}

		if ( 'publish' !== $post->post_status ) {
			$result = wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				return ApiResponse::error( 'publish_failed', __( 'Could not publish this.', 'mint-lms' ), 500 );
			}
		}

		$fresh = get_post( $post->ID );
		if ( ! $fresh instanceof \WP_Post ) {
			return ApiResponse::error( 'not_found', __( 'Not found.', 'mint-lms' ), 404 );
		}

		return ApiResponse::success( $this->serialize( $fresh, $type ) );
	}

	/**
	 * Question Publish requires student-facing body text (not empty / not the placeholder).
	 */
	private function assertQuestionReadyToPublish( int $questionId ): ?\WP_REST_Response {
		$post = get_post( $questionId );
		if ( ! $post instanceof \WP_Post ) {
			return ApiResponse::error( 'not_found', __( 'Not found.', 'mint-lms' ), 404 );
		}

		$settings = get_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, true );
		$pending  = is_array( $settings ) && ! empty( $settings['answerTypePending'] );
		if ( $pending ) {
			return ApiResponse::error(
				'question_incomplete',
				__( 'Choose an answer type first', 'mint-lms' ),
				400
			);
		}

		$prompt = trim( wp_strip_all_tags( (string) $post->post_content ) );
		if ( '' === $prompt || 'New Question' === $prompt ) {
			return ApiResponse::error(
				'question_incomplete',
				__( 'Write your question', 'mint-lms' ),
				400
			);
		}

		return null;
	}

	/**
	 * Quiz publish gate (Mint): empty quizzes may publish.
	 * Attached questions that still need an answer type must be fixed first.
	 * Question text can be finished later — publishing the quiz is not a per-question copy check.
	 */
	private function assertQuizReadyToPublish( int $quizId ): ?\WP_REST_Response {
		global $wpdb;

		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );
		$posts    = $wpdb->posts;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Junction read for publish gate.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS id, p.post_status
				FROM %i j
				INNER JOIN %i p ON p.ID = j.question_id AND p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft')
				WHERE j.quiz_id = %d
				ORDER BY j.sort_order ASC, j.question_id ASC",
				$junction,
				$posts,
				PostTypes::QUESTION,
				$quizId
			)
		);

		if ( ! is_array( $rows ) || array() === $rows ) {
			return null;
		}

		$incomplete  = 0;
		$readyDrafts = array();

		foreach ( $rows as $row ) {
			$questionId = (int) ( $row->id ?? 0 );
			$status     = (string) ( $row->post_status ?? 'draft' );
			$settings   = get_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, true );
			$pending    = is_array( $settings ) && ! empty( $settings['answerTypePending'] );

			if ( $pending ) {
				++$incomplete;
				continue;
			}

			if ( 'publish' !== $status && $questionId > 0 ) {
				$readyDrafts[] = $questionId;
			}
		}

		if ( $incomplete > 0 ) {
			return ApiResponse::error(
				'quiz_incomplete',
				sprintf(
					/* translators: %d: number of questions */
					_n(
						'Choose an answer type for %d incomplete question before publishing.',
						'Choose an answer type for %d incomplete questions before publishing.',
						$incomplete,
						'mint-lms'
					),
					$incomplete
				),
				400,
				array( 'incomplete' => $incomplete )
			);
		}

		// Typed draft questions go live with the quiz.
		foreach ( $readyDrafts as $questionId ) {
			if ( ! current_user_can( 'edit_post', $questionId ) ) {
				return ApiResponse::error( 'forbidden', __( 'Forbidden.', 'mint-lms' ), 403 );
			}
		}

		foreach ( $readyDrafts as $questionId ) {
			wp_update_post(
				array(
					'ID'          => $questionId,
					'post_status' => 'publish',
				)
			);
		}

		return null;
	}

	/**
	 * @param \WP_REST_Request $request
	 */
	public function trash( \WP_REST_Request $request ): \WP_REST_Response {
		$post = $this->findOwnedPost( $request );
		if ( $post instanceof \WP_REST_Response ) {
			return $post;
		}

		$type = (string) $request['type'];
		if ( 'lessons' === $type ) {
			if ( ! $this->trashLessonCascade( (int) $post->ID ) ) {
				return ApiResponse::error( 'forbidden', __( 'Forbidden.', 'mint-lms' ), 403 );
			}
		} elseif ( 'quizzes' === $type ) {
			if ( ! $this->trashQuizCascade( (int) $post->ID ) ) {
				return ApiResponse::error( 'forbidden', __( 'Forbidden.', 'mint-lms' ), 403 );
			}
		} else {
			$result = wp_trash_post( $post->ID );
			if ( ! $result ) {
				return ApiResponse::error( 'trash_failed', __( 'Could not move to trash.', 'mint-lms' ), 500 );
			}
		}

		$fresh = get_post( $post->ID );
		if ( ! $fresh instanceof \WP_Post ) {
			return ApiResponse::error( 'trash_failed', __( 'Could not move to trash.', 'mint-lms' ), 500 );
		}

		return ApiResponse::success( $this->serialize( $fresh, $type ) );
	}

	/**
	 * @param \WP_REST_Request $request
	 */
	public function restore( \WP_REST_Request $request ): \WP_REST_Response {
		$post = $this->findOwnedPost( $request, true );
		if ( $post instanceof \WP_REST_Response ) {
			return $post;
		}

		$result = wp_untrash_post( $post->ID );
		if ( ! $result ) {
			return ApiResponse::error( 'restore_failed', __( 'Could not restore.', 'mint-lms' ), 500 );
		}

		return ApiResponse::success( $this->serialize( get_post( $post->ID ), (string) $request['type'] ) );
	}

	/**
	 * @param \WP_REST_Request $request
	 */
	public function delete( \WP_REST_Request $request ): \WP_REST_Response {
		$post = $this->findOwnedPost( $request, true );
		if ( $post instanceof \WP_REST_Response ) {
			return $post;
		}

		$result = wp_delete_post( $post->ID, true );
		if ( ! $result ) {
			return ApiResponse::error( 'delete_failed', __( 'Could not delete permanently.', 'mint-lms' ), 500 );
		}

		return ApiResponse::success( array( 'id' => (int) $post->ID ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function listArgs(): array {
		return array(
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 20,
			),
			'search'   => array(
				'type'    => 'string',
				'default' => '',
			),
			'status'   => array(
				'type'    => 'string',
				'default' => 'all',
				'enum'    => array( 'all', 'published', 'draft', 'archived', 'trashed' ),
			),
		);
	}

	private function postTypeFor( string $type ): string {
		return match ( $type ) {
			'quizzes'   => PostTypes::QUIZ,
			'questions' => PostTypes::QUESTION,
			default     => PostTypes::LESSON,
		};
	}

	/**
	 * @return list<string>
	 */
	private function wpStatusesForFilter( string $status ): array {
		return match ( $status ) {
			'published' => array( 'publish' ),
			'draft'     => array( 'draft' ),
			'archived'  => array( 'private', PostTypes::STATUS_ARCHIVED ),
			'trashed'   => array( 'trash' ),
			default     => array( 'publish', 'draft', 'private', PostTypes::STATUS_ARCHIVED ),
		};
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_Post|\WP_REST_Response
	 */
	private function findOwnedPost( \WP_REST_Request $request, bool $allowTrash = false ): \WP_Post|\WP_REST_Response {
		$type     = (string) $request['type'];
		$postType = $this->postTypeFor( $type );
		$id       = (int) $request['id'];
		$post     = get_post( $id );

		if ( ! $post instanceof \WP_Post || $post->post_type !== $postType ) {
			return ApiResponse::error( 'not_found', __( 'Not found.', 'mint-lms' ), 404 );
		}

		if ( ! $allowTrash && 'trash' === $post->post_status ) {
			return ApiResponse::error( 'not_found', __( 'Not found.', 'mint-lms' ), 404 );
		}

		if ( ! current_user_can( 'delete_post', $post->ID ) && ! current_user_can( 'edit_post', $post->ID ) ) {
			return ApiResponse::error( 'forbidden', __( 'Forbidden.', 'mint-lms' ), 403 );
		}

		return $post;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function serialize( \WP_Post $post, string $type ): array {
		$author = get_userdata( (int) $post->post_author );
		$status = $this->mintStatus( $post->post_status );

		$quizId = 0;

		if ( 'quizzes' === $type ) {
			$links    = ( new QuizLinkResolver() )->readForList( (int) $post->ID );
			$courseId = $links['courseId'];
			$lessonId = $links['lessonId'];
			$quizId   = (int) $post->ID;
		} elseif ( 'questions' === $type ) {
			$links    = ( new QuestionLinkResolver() )->readForList( (int) $post->ID );
			$courseId = $links['courseId'];
			$lessonId = $links['lessonId'];
			$quizId   = $links['quizId'];
		} else {
			$courseId = (int) get_post_meta( $post->ID, PostTypes::META_COURSE_ID, true );
			$lessonId = (int) $post->ID;
		}

		$modified = get_post_modified_time( 'c', true, $post );
		if ( ! is_string( $modified ) || '' === $modified ) {
			$created  = get_post_time( 'c', true, $post );
			$modified = is_string( $created ) && '' !== $created ? $created : '';
		}

		$title = $post->post_title;
		if ( 'questions' === $type ) {
			// Admin label (displayTitle), never the student prompt body. Do not write on this GET list.
			$title = PostTypes::questionContentsTitle(
				(int) $post->ID,
				is_string( $post->post_content ) ? $post->post_content : ''
			);
		}

		$sectionId         = 0;
		$disposableHost    = false;
		$questionType      = '';
		$answerTypePending = false;
		if ( 'lessons' === $type ) {
			$sectionId      = (int) get_post_meta( $post->ID, PostTypes::META_SECTION_ID, true );
			$disposableHost = PostTypes::isDisposableHostLesson( (int) $post->ID );
		} elseif ( 'quizzes' === $type ) {
			$disposableHost = $lessonId > 0 && PostTypes::isDisposableHostLesson( $lessonId );
		} elseif ( 'questions' === $type ) {
			$shell             = (int) get_post_meta( $quizId, PostTypes::META_QUESTION_SHELL, true );
			$disposableHost    = $shell > 0 || ( $lessonId > 0 && PostTypes::isDisposableHostLesson( $lessonId ) );
			$questionType      = $this->questionTypeForPost( (int) $post->ID );
			$settings          = get_post_meta( $post->ID, PostTypes::META_QUESTION_SETTINGS, true );
			$answerTypePending = is_array( $settings ) && ! empty( $settings['answerTypePending'] );
		}

		$courseTitle  = $this->postTitleForId( $courseId );
		$lessonTitle  = ( 'lessons' === $type ) ? ( '' !== $title ? $title : __( '(no title)', 'mint-lms' ) ) : $this->postTitleForId( $lessonId );
		$quizTitle    = ( 'quizzes' === $type ) ? ( '' !== $title ? $title : __( '(no title)', 'mint-lms' ) ) : $this->postTitleForId( $quizId );
		$sectionTitle = ( 'lessons' === $type ) ? $this->sectionTitleForId( $sectionId ) : '';

		return array(
			'id'                => (int) $post->ID,
			'title'             => '' !== $title ? $title : __( '(no title)', 'mint-lms' ),
			'authorName'        => $author instanceof \WP_User ? $author->display_name : '—',
			'status'            => $status,
			'date'              => $this->formatListDate( $modified ),
			'updatedAt'         => $modified,
			'courseId'          => $courseId,
			'sectionId'         => $sectionId,
			'lessonId'          => $lessonId,
			'quizId'            => $quizId,
			'courseTitle'       => $courseTitle,
			'sectionTitle'      => $sectionTitle,
			'lessonTitle'       => $lessonTitle,
			'quizTitle'         => $quizTitle,
			'disposableHost'    => $disposableHost,
			'questionType'      => $questionType,
			'answerTypePending' => $answerTypePending,
		);
	}

	private function postTitleForId( int $postId ): string {
		if ( $postId <= 0 ) {
			return '';
		}
		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}
		$title = trim( (string) $post->post_title );
		return '' !== $title ? $title : __( '(no title)', 'mint-lms' );
	}

	private function sectionTitleForId( int $sectionId ): string {
		if ( $sectionId <= 0 ) {
			return '';
		}
		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return '';
		}
		$table = Schema::validateTable( Schema::sectionsTable( $wpdb->prefix ), $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; list serialize.
		$title = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT title FROM %i WHERE id = %d',
				$table,
				$sectionId
			)
		);
		return is_string( $title ) ? trim( $title ) : '';
	}

	private function questionTypeForPost( int $postId ): string {
		if ( $postId <= 0 ) {
			return '';
		}

		global $wpdb;
		$table = Schema::validateTable( Schema::questionDataTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped list serialize.
		$type = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT question_type FROM %i WHERE post_id = %d',
				$table,
				$postId
			)
		);

		return is_string( $type ) ? $type : '';
	}

	private function mintStatus( string $wpStatus ): string {
		return match ( $wpStatus ) {
			'publish'                   => 'published',
			'draft'                     => 'draft',
			'private', PostTypes::STATUS_ARCHIVED => 'archived',
			'trash'                     => 'trashed',
			default                     => 'draft',
		};
	}

	private function formatListDate( string $iso ): string {
		if ( '' === $iso ) {
			return '—';
		}

		$ts = strtotime( $iso );
		if ( false === $ts ) {
			return '—';
		}

		return wp_date( 'M j, Y', $ts );
	}

	/**
	 * Trash a lesson and nested quizzes/questions (junction rows kept for restore).
	 */
	private function trashLessonCascade( int $lessonId ): bool {
		$query = new \WP_Query(
			array(
				'post_type'              => PostTypes::QUIZ,
				'post_status'            => array( 'publish', 'draft', 'private', PostTypes::STATUS_ARCHIVED ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => PostTypes::META_LESSON_ID,
						'value'   => $lessonId,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $query->posts as $quizId ) {
			if ( ! $this->canTrashQuizCascade( (int) $quizId ) ) {
				return false;
			}
		}

		foreach ( $query->posts as $quizId ) {
			if ( ! $this->trashQuizCascade( (int) $quizId ) ) {
				return false;
			}
		}

		wp_trash_post( $lessonId );

		return true;
	}

	/**
	 * Trash a quiz and its questions without removing junction links.
	 */
	private function trashQuizCascade( int $quizId ): bool {
		if ( ! $this->canTrashQuizCascade( $quizId ) ) {
			return false;
		}

		foreach ( $this->questionIdsForQuiz( $quizId ) as $questionId ) {
			$post = get_post( $questionId );
			if ( $post instanceof \WP_Post && PostTypes::QUESTION === $post->post_type && 'trash' !== $post->post_status ) {
				wp_trash_post( $questionId );
			}
		}

		wp_trash_post( $quizId );

		return true;
	}

	private function canTrashQuizCascade( int $quizId ): bool {
		if ( $quizId <= 0 || ! current_user_can( 'delete_post', $quizId ) ) {
			return false;
		}

		foreach ( $this->questionIdsForQuiz( $quizId ) as $questionId ) {
			$post = get_post( $questionId );
			if ( ! $post instanceof \WP_Post || PostTypes::QUESTION !== $post->post_type || 'trash' === $post->post_status ) {
				continue;
			}

			if ( ! current_user_can( 'delete_post', $questionId ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return list<int>
	 */
	private function questionIdsForQuiz( int $quizId ): array {
		global $wpdb;

		$junction = Schema::validateTable( Schema::quizQuestionsTable( $wpdb->prefix ), $wpdb->prefix );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom LMS table; request-scoped.
		$questionIds = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT question_id FROM %i WHERE quiz_id = %d',
				$junction,
				$quizId
			)
		);

		if ( ! is_array( $questionIds ) ) {
			return array();
		}

		return array_map( 'intval', $questionIds );
	}
}
