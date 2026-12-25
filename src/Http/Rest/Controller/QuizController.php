<?php
declare(strict_types=1);

namespace MintLMS\Http\Rest\Controller;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Exception\ValidationException;
use MintLMS\Application\Quiz\Dto\CreateQuestionDto;
use MintLMS\Application\Quiz\Dto\CreateQuizDto;
use MintLMS\Application\Quiz\Dto\ReorderQuestionsDto;
use MintLMS\Application\Quiz\Dto\ReorderQuizzesDto;
use MintLMS\Application\Quiz\Dto\SubmitQuizAttemptDto;
use MintLMS\Application\Quiz\Dto\UpdateQuestionDto;
use MintLMS\Application\Quiz\Dto\UpdateQuizDto;
use MintLMS\Application\Quiz\QuestionAnswerCodec;
use MintLMS\Application\Progress\ProgressService;
use MintLMS\Application\Quiz\QuizService;
use MintLMS\Domain\Quiz\QuizQuestion;
use MintLMS\Http\Rest\Response\ApiResponse;
use MintLMS\Infrastructure\Http\RestContentSanitizer;
use MintLMS\Infrastructure\Quiz\WpOptionTextSanitizer;
use MintLMS\Infrastructure\PostType\PostTypes;

final class QuizController {

	private const NAMESPACE = 'mintlms/v1';

	public function __construct(
		private QuizService $quizService,
		private AuthorizationInterface $authorization,
		private ?ProgressService $progressService = null,
	) {
	}

	public function registerRoutes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/quizzes',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'listByCourse' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createForCourse' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => $this->createQuizArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/questions',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createQuestionForCourse' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/quiz',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getByLesson' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => $this->createQuizArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'canReadQuiz' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => $this->updateQuizArgs(),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/attach',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'attach' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => array(
						'lesson_id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/detach',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'detach' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/questions/(?P<id>\d+)/attach',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'attachQuestion' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => array(
						'quiz_id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/questions/(?P<id>\d+)/detach',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'detachQuestion' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/quizzes/reorder',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reorderQuizzes' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => $this->reorderArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions/reorder',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reorderQuestions' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => $this->reorderArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'addQuestion' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => $this->questionArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions/(?P<question_id>\d+)',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'updateQuestion' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => $this->questionArgs( false ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'deleteQuestion' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/start',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'startAttempt' ),
					'permission_callback' => array( $this, 'canWritePublishedQuiz' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/attempt',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'submitAttempt' ),
					'permission_callback' => array( $this, 'canWritePublishedQuiz' ),
					'args'                => $this->attemptArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/preview-grade',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'previewGrade' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
					'args'                => $this->attemptArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/attempts',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getAttempts' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/reset-attempts',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resetAttempts' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quizzes/(?P<id>\d+)/questions/(?P<question_id>\d+)/essay-upload',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'uploadEssay' ),
					'permission_callback' => array( $this, 'canWritePublishedQuiz' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/essays',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'listEssays' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/essays/(?P<id>\d+)/grade',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'gradeEssay' ),
					'permission_callback' => array( $this, 'canManageCourses' ),
					'args'                => array(
						'points' => array(
							'required' => true,
							'type'     => 'number',
						),
					),
				),
			)
		);
	}

	public function canManageCourses(): bool {
		$userId = $this->authorization->getCurrentUserId();

		return $userId > 0 && $this->authorization->canCreateCourse( $userId );
	}

	/**
	 * Learner quiz/progress routes: capability check, not merely logged in.
	 *
	 * Preview lessons stay open to logged-in readers who do not yet have the Student role.
	 *
	 * @param \WP_REST_Request|null $request Current request, when WordPress passes it.
	 */
	public function canTrackProgress( $request = null ): bool {
		$userId = $this->authorization->getCurrentUserId();
		if ( $userId <= 0 ) {
			return false;
		}

		if ( user_can( $userId, 'take_mintlms_courses' )
			|| user_can( $userId, 'edit_mintlms_courses' )
			|| user_can( $userId, 'manage_mintlms' ) ) {
			return true;
		}

		return user_can( $userId, 'read' ) && $this->requestTargetsPreviewLesson( $request );
	}

	/**
	 * Attempt, timer start, and essay upload require a published quiz.
	 */
	public function canWritePublishedQuiz( \WP_REST_Request $request ): bool {
		if ( ! $this->canTrackProgress( $request ) ) {
			return false;
		}

		$quizId = (int) $request->get_param( 'id' );
		if ( $quizId <= 0 ) {
			return false;
		}

		return 'publish' === get_post_status( $quizId );
	}

	/**
	 * @param \WP_REST_Request|null $request Current request, when WordPress passes it.
	 */
	public function canReadQuiz( $request = null ): bool {
		return $this->canManageCourses() || $this->canTrackProgress( $request );
	}

	/**
	 * @param \WP_REST_Request|null $request Current request.
	 */
	private function requestTargetsPreviewLesson( $request ): bool {
		if ( ! $request instanceof \WP_REST_Request ) {
			return false;
		}

		$quizId = (int) $request->get_param( 'id' );
		if ( $quizId <= 0 ) {
			return false;
		}

		$lessonId = (int) get_post_meta( $quizId, PostTypes::META_LESSON_ID, true );

		return $lessonId > 0 && (bool) get_post_meta( $lessonId, PostTypes::META_IS_PREVIEW, true );
	}

	public function listByCourse( \WP_REST_Request $request ): \WP_REST_Response {
		$courseId = (int) $request->get_param( 'id' );

		if ( $courseId <= 0 ) {
			return ApiResponse::error( 'validation_error', 'Invalid course id.', 400 );
		}

		$userId = $this->authorization->getCurrentUserId();
		$course = get_post( $courseId );
		if ( ! $course instanceof \WP_Post || PostTypes::COURSE !== $course->post_type ) {
			return ApiResponse::error( 'not_found', 'Course not found.', 404 );
		}

		if ( ! $this->authorization->canEditCourse( $userId, (int) $course->post_author ) ) {
			return ApiResponse::error( 'forbidden', 'You cannot manage quizzes for this course.', 403 );
		}

		$query = new \WP_Query(
			array(
				'post_type'              => PostTypes::QUIZ,
				'post_status'            => array( 'publish', 'draft', 'private' ),
				'posts_per_page'         => 200,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Course-scoped quiz list for builder sidebar.
					array(
						'key'     => PostTypes::META_COURSE_ID,
						'value'   => $courseId,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$items = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$lessonId = (int) get_post_meta( $post->ID, PostTypes::META_LESSON_ID, true );

			// Host lesson already in trash: hide from this GET list. Do not write on a read request.
			if ( $lessonId > 0 ) {
				$lessonPost = get_post( $lessonId );
				if ( $lessonPost instanceof \WP_Post && PostTypes::LESSON === $lessonPost->post_type && 'trash' === $lessonPost->post_status ) {
					continue;
				}
				// Quiz may already have been trashed earlier in this loop.
				if ( 'trash' === get_post_status( $post->ID ) ) {
					continue;
				}
			}

			$sectionId      = $lessonId > 0 ? (int) get_post_meta( $lessonId, PostTypes::META_SECTION_ID, true ) : 0;
			$lessonCourseId = $lessonId > 0 ? (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true ) : 0;
			// Disposable host lessons (courseId 0) are not part of the course tree.
			$linked        = $lessonId > 0 && $lessonCourseId > 0;
			$questionShell = (bool) get_post_meta( $post->ID, PostTypes::META_QUESTION_SHELL, true );

			$items[] = array(
				'id'             => (int) $post->ID,
				'title'          => '' !== $post->post_title ? $post->post_title : __( 'New Quiz', 'mint-lms' ),
				'lessonId'       => $lessonId,
				'lessonTitle'    => $linked ? (string) get_the_title( $lessonId ) : '',
				'sectionId'      => $linked ? $sectionId : 0,
				'courseId'       => $courseId,
				'sortOrder'      => (int) get_post_meta( $post->ID, PostTypes::META_SORT_ORDER, true ),
				'linked'         => $linked,
				'disposableHost' => PostTypes::isDisposableHostLesson( $lessonId ),
				'questionShell'  => $questionShell,
			);
		}

		return ApiResponse::success( array( 'items' => $items ) );
	}

	public function createForCourse( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$courseId = (int) $request->get_param( 'id' );

			$dto = new CreateQuizDto(
				(string) ( $request->get_param( 'title' ) ?? __( 'New Quiz', 'mint-lms' ) ),
				(int) ( $request->get_param( 'pass_percent' ) ?? 80 ),
				is_array( $request->get_param( 'questions' ) ) ? $request->get_param( 'questions' ) : null,
			);

			$quiz = $this->quizService->createForCourse( $courseId, $dto, $userId );
			$this->stampDefaultQuizSettings( (int) $quiz->id );

			return ApiResponse::success( $this->quizPayload( $quiz ), 201 );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function createQuestionForCourse( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$courseId = (int) $request->get_param( 'id' );

			$result     = $this->quizService->createQuestionForCourse( $courseId, $userId );
			$questionId = (int) $result['questionId'];
			$quizId     = (int) $result['quiz']->id;
			update_post_meta( $quizId, PostTypes::META_QUESTION_SHELL, 1 );
			$this->stampDefaultQuizSettings( $quizId );
			$this->saveQuestionSettings(
				$questionId,
				array(
					'displayTitle'      => 'New Question',
					'answerTypePending' => false,
					'allowHtml'         => array( false, false ),
				)
			);

			$quiz = $this->quizService->get( $quizId, $userId );

			return ApiResponse::success(
				array(
					'quiz'       => $this->quizPayload( $quiz ),
					'questionId' => $questionId,
				),
				201
			);
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function getByLesson( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$lessonId = (int) $request->get_param( 'id' );
			$quiz     = $this->quizService->getByLessonId( $lessonId, $userId );

			if ( null === $quiz ) {
				return ApiResponse::success( null );
			}

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function create( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$lessonId = (int) $request->get_param( 'id' );

			$dto = new CreateQuizDto(
				(string) $request->get_param( 'title' ),
				(int) ( $request->get_param( 'pass_percent' ) ?? 80 ),
				is_array( $request->get_param( 'questions' ) ) ? $request->get_param( 'questions' ) : null,
			);

			$quiz = $this->quizService->create( $lessonId, $dto, $userId );
			$this->stampDefaultQuizSettings( (int) $quiz->id );

			return ApiResponse::success( $this->quizPayload( $quiz ), 201 );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function get( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId     = $this->authorization->getCurrentUserId();
			$id         = (int) $request->get_param( 'id' );
			$forStudent = ! $this->canManageCourses();

			$quiz = $this->quizService->get( $id, $userId, $forStudent );

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function update( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$id     = (int) $request->get_param( 'id' );

			$dto = new UpdateQuizDto(
				$request->offsetExists( 'title' ) ? (string) $request->get_param( 'title' ) : null,
				$request->offsetExists( 'pass_percent' ) ? (int) $request->get_param( 'pass_percent' ) : null,
			);

			$quiz = $this->quizService->update( $id, $dto, $userId );

			if ( $request->offsetExists( 'settings' ) && is_array( $request->get_param( 'settings' ) ) ) {
				$this->saveQuizSettings( $quiz->id, $request->get_param( 'settings' ) );
			}

			if ( $request->offsetExists( 'featured_image_id' ) ) {
				$this->saveQuizFeaturedImage( $quiz->id, (int) $request->get_param( 'featured_image_id' ) );
			}

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function attach( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$quizId = (int) $request->get_param( 'id' );

			// JSON body + query/body params — never rely on offsetExists for lesson_id.
			$json     = $request->get_json_params();
			$lessonId = absint( $request->get_param( 'lesson_id' ) );
			if ( $lessonId <= 0 && is_array( $json ) ) {
				$lessonId = absint( $json['lesson_id'] ?? 0 );
			}

			if ( $lessonId <= 0 ) {
				return ApiResponse::error( 'validation_error', __( 'Pick a lesson to attach this quiz to.', 'mint-lms' ), 400 );
			}

			$quiz = $this->quizService->attachToLesson( $quizId, $lessonId, $userId );

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function detach( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$quizId = (int) $request->get_param( 'id' );

			$quiz = $this->quizService->detachFromLesson( $quizId, $userId );

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function reorderQuizzes( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$lessonId = (int) $request->get_param( 'id' );
			$ids      = $request->get_param( 'ids' );

			$dto = new ReorderQuizzesDto( is_array( $ids ) ? array_map( 'intval', $ids ) : array() );

			$this->quizService->reorderQuizzes( $lessonId, $dto, $userId );

			return ApiResponse::success( null, 204 );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function reorderQuestions( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$quizId = (int) $request->get_param( 'id' );
			$ids    = $request->get_param( 'ids' );

			$dto = new ReorderQuestionsDto( is_array( $ids ) ? array_map( 'intval', $ids ) : array() );

			$this->quizService->reorderQuestions( $quizId, $dto, $userId );

			return ApiResponse::success( null, 204 );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function attachQuestion( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId     = $this->authorization->getCurrentUserId();
			$questionId = (int) $request->get_param( 'id' );
			$quizId     = (int) $request->get_param( 'quiz_id' );

			$quiz = $this->quizService->attachQuestionToQuiz( $questionId, $quizId, $userId );

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function detachQuestion( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId     = $this->authorization->getCurrentUserId();
			$questionId = (int) $request->get_param( 'id' );

			$quiz = $this->quizService->detachQuestionFromQuiz( $questionId, $userId );

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function delete( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$id     = (int) $request->get_param( 'id' );

			$this->quizService->delete( $id, $userId );

			return ApiResponse::success( null, 204 );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function addQuestion( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$id     = (int) $request->get_param( 'id' );

			$dto = $this->questionDtoFromRequest( $request );

			$quiz = $this->quizService->addQuestion( $id, $dto, $userId );

			if ( $request->offsetExists( 'featured_image_id' ) ) {
				$questions = $quiz->questions;
				$last      = end( $questions );
				if ( $last instanceof \MintLMS\Application\Quiz\Dto\QuizQuestionDto && $last->id > 0 ) {
					$this->saveQuestionFeaturedImage( $last->id, (int) $request->get_param( 'featured_image_id' ) );
					if ( $request->offsetExists( 'settings' ) && is_array( $request->get_param( 'settings' ) ) ) {
						$this->saveQuestionSettings( $last->id, $request->get_param( 'settings' ) );
					}
				}
			} elseif ( $request->offsetExists( 'settings' ) && is_array( $request->get_param( 'settings' ) ) ) {
				$questions = $quiz->questions;
				$last      = end( $questions );
				if ( $last instanceof \MintLMS\Application\Quiz\Dto\QuizQuestionDto && $last->id > 0 ) {
					$this->saveQuestionSettings( $last->id, $request->get_param( 'settings' ) );
				}
			}
			$questions = $quiz->questions;
			$last      = end( $questions );
			if ( $last instanceof \MintLMS\Application\Quiz\Dto\QuizQuestionDto && $last->id > 0 ) {
				$this->rememberOptionImageOnly( $last->id, $request );
			}

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function updateQuestion( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId     = $this->authorization->getCurrentUserId();
			$quizId     = (int) $request->get_param( 'id' );
			$questionId = (int) $request->get_param( 'question_id' );

			$correctAnswer = null;
			if ( $request->offsetExists( 'correct_answer' ) ) {
				$rawCorrect    = $request->get_param( 'correct_answer' );
				$correctAnswer = is_array( $rawCorrect )
					? QuestionAnswerCodec::encodeMulti( $this->sanitizeOptionTexts( $rawCorrect ) )
					: ( new WpOptionTextSanitizer() )->sanitize( (string) $rawCorrect );
			}

			$dto = new UpdateQuestionDto(
				$request->offsetExists( 'type' ) ? (string) $request->get_param( 'type' ) : null,
				$request->offsetExists( 'prompt' ) ? (string) $request->get_param( 'prompt' ) : null,
				$request->offsetExists( 'options' ) && is_array( $request->get_param( 'options' ) )
					? $this->sanitizeOptionTexts( $request->get_param( 'options' ) )
					: null,
				$correctAnswer,
				$request->offsetExists( 'option_media' ) && is_array( $request->get_param( 'option_media' ) )
					? $this->sanitizeOptionMedia( $request->get_param( 'option_media' ) )
					: null,
			);

			$quiz = $this->quizService->updateQuestion( $quizId, $questionId, $dto, $userId );

			if ( $request->offsetExists( 'featured_image_id' ) ) {
				$this->saveQuestionFeaturedImage( $questionId, (int) $request->get_param( 'featured_image_id' ) );
			}

			if ( $request->offsetExists( 'settings' ) && is_array( $request->get_param( 'settings' ) ) ) {
				$this->saveQuestionSettings( $questionId, $request->get_param( 'settings' ) );
			}
			$this->rememberOptionImageOnly( $questionId, $request );

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function deleteQuestion( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId     = $this->authorization->getCurrentUserId();
			$quizId     = (int) $request->get_param( 'id' );
			$questionId = (int) $request->get_param( 'question_id' );

			$quiz = $this->quizService->deleteQuestion( $quizId, $questionId, $userId );

			return ApiResponse::success( $this->quizPayload( $quiz ) );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function startAttempt( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$id     = (int) $request->get_param( 'id' );
			$timer  = $this->quizService->startTimedAttempt( $id, $userId, $this->readQuizSettings( $id ), $this->wantsDraftPreview( $request ) );

			return ApiResponse::success(
				null === $timer
					? array( 'timed' => false )
					: array_merge( array( 'timed' => true ), $timer )
			);
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function submitAttempt( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId  = $this->authorization->getCurrentUserId();
			$id      = (int) $request->get_param( 'id' );
			$dto     = new SubmitQuizAttemptDto( $this->answersFromRequest( $request ) );
			$attempt = $this->quizService->submitAttempt( $id, $dto, $userId, $this->readQuizSettings( $id ), $this->wantsDraftPreview( $request ) );

			if ( $attempt->passed && null !== $this->progressService ) {
				try {
					$quiz = $this->quizService->get( $id, $userId, true );
					if ( $quiz->lessonId > 0 ) {
						$this->progressService->tryAutoCompleteLesson(
							$userId,
							$quiz->lessonId,
							$quiz->courseId > 0 ? $quiz->courseId : null,
							$this->wantsDraftPreview( $request )
						);
					}
				} catch ( NotFoundException | ForbiddenException ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Auto-complete is best-effort after a successful submit.
				}
			}

			return ApiResponse::success( $attempt->toArray() );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function uploadEssay( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId     = $this->authorization->getCurrentUserId();
			$quizId     = (int) $request->get_param( 'id' );
			$questionId = (int) $request->get_param( 'question_id' );
			$files      = $request->get_file_params();
			$file       = is_array( $files['file'] ?? null ) ? $files['file'] : array();
			if ( array() === $file ) {
				return ApiResponse::error( 'validation_error', __( 'Choose a file to upload.', 'mint-lms' ), 400 );
			}

			$this->quizService->assertCanUploadEssay( $quizId, $questionId, $userId, $this->wantsDraftPreview( $request ) );

			if ( ! function_exists( 'media_handle_upload' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}

			// Bridge REST multipart into $_FILES for media_handle_upload().
			$_FILES['file'] = $file; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			$attachmentId = media_handle_upload( 'file', 0 );
			if ( is_wp_error( $attachmentId ) ) {
				return ApiResponse::error( 'validation_error', $attachmentId->get_error_message(), 400 );
			}

			$attachmentId = (int) $attachmentId;
			$encoded      = $this->quizService->encodeEssayUploadAnswer( $attachmentId );
			$url          = wp_get_attachment_url( $attachmentId );
			$attachedFile = get_attached_file( $attachmentId );
			$nameSource   = ( is_string( $attachedFile ) && '' !== $attachedFile )
				? $attachedFile
				: ( is_string( $url ) ? $url : '' );
			$name         = basename( $nameSource );

			return ApiResponse::success(
				array(
					'answer'         => $encoded['answer'],
					'attachmentId'   => $attachmentId,
					'attachmentUrl'  => is_string( $url ) ? $url : '',
					'attachmentName' => $name,
				)
			);
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function listEssays( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$status = $request->get_param( 'status' );
			$status = is_string( $status ) ? sanitize_key( $status ) : null;
			if ( null !== $status && ! in_array( $status, array( 'pending', 'graded' ), true ) ) {
				$status = null;
			}
			$quizId = absint( $request->get_param( 'quiz_id' ) );
			$rows   = $this->quizService->listEssaySubmissions(
				$userId,
				$status,
				$quizId > 0 ? $quizId : null
			);

			foreach ( $rows as $index => $row ) {
				$attachmentId = (int) ( $row['attachmentId'] ?? 0 );
				if ( $attachmentId > 0 ) {
					$url                             = wp_get_attachment_url( $attachmentId );
					$rows[ $index ]['attachmentUrl'] = is_string( $url ) ? $url : null;
				}
			}

			return ApiResponse::success( $rows );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function gradeEssay( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$id     = (int) $request->get_param( 'id' );
			$points = (float) $request->get_param( 'points' );
			$row    = $this->quizService->gradeEssaySubmission( $id, $points, $userId );

			return ApiResponse::success( $row );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function previewGrade( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$id     = (int) $request->get_param( 'id' );
			$dto    = new SubmitQuizAttemptDto( $this->answersFromRequest( $request ) );
			$grade  = $this->quizService->previewGrade( $id, $dto, $userId );

			return ApiResponse::success( $grade->toArray() );
		} catch ( ValidationException $exception ) {
			return ApiResponse::error( 'validation_error', $exception->getMessage(), 400, $exception->errors() );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function getAttempts( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$id       = (int) $request->get_param( 'id' );
			$attempts = $this->quizService->getAttempts( $id, $userId );

			return ApiResponse::success(
				array_map(
					static fn( $attempt ): array => $attempt->toArray(),
					$attempts
				)
			);
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function resetAttempts( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId = $this->authorization->getCurrentUserId();
			$id     = (int) $request->get_param( 'id' );
			$this->quizService->resetAttempts( $id, $userId );

			return ApiResponse::success( array( 'reset' => true ) );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function createQuizArgs(): array {
		return array(
			'title'        => array(
				'type'              => 'string',
				'required'          => false,
				'default'           => 'New Quiz',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'pass_percent' => array(
				'type'              => 'integer',
				'default'           => 80,
				'sanitize_callback' => 'absint',
			),
			'questions'    => array(
				'type' => 'array',
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function updateQuizArgs(): array {
		return array(
			'title'             => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'pass_percent'      => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'featured_image_id' => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'settings'          => array(
				'type' => 'object',
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function reorderArgs(): array {
		return array(
			'ids' => array(
				'type'              => 'array',
				'required'          => true,
				'validate_callback' => static function ( mixed $value ): bool {
					if ( ! is_array( $value ) ) {
						return false;
					}

					foreach ( $value as $id ) {
						if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
							return false;
						}
					}

					return true;
				},
				'sanitize_callback' => static function ( mixed $value ): array {
					if ( ! is_array( $value ) ) {
						return array();
					}

					return array_map( 'absint', $value );
				},
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function questionArgs( bool $requireAll = true ): array {
		$args = array(
			'type'           => array(
				'type'              => 'string',
				'required'          => $requireAll,
				'sanitize_callback' => 'sanitize_key',
				'validate_callback' => static function ( mixed $value ): bool {
					return in_array( (string) $value, QuizQuestion::types(), true );
				},
			),
			'prompt'         => array(
				'type'              => 'string',
				'required'          => $requireAll,
				'sanitize_callback' => array( RestContentSanitizer::class, 'richText' ),
			),
			'options'        => array(
				'type'     => 'array',
				'required' => false,
			),
			'option_media'   => array(
				'type'     => 'array',
				'required' => false,
			),
			'correct_answer' => array(
				'required' => $requireAll,
			),
		);

		return $args;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function attemptArgs(): array {
		return array(
			'answers' => array(
				'type'     => 'object',
				'required' => true,
			),
		);
	}

	/**
	 * @return array<int, string>
	 */
	private function answersFromRequest( \WP_REST_Request $request ): array {
		$raw     = $request->get_param( 'answers' );
		$answers = array();

		if ( ! is_array( $raw ) ) {
			return $answers;
		}

		foreach ( $raw as $questionId => $answer ) {
			if ( is_array( $answer ) ) {
				$answers[ (int) $questionId ] = QuestionAnswerCodec::encodeMulti( array_map( 'strval', $answer ) );
			} else {
				$answers[ (int) $questionId ] = (string) $answer;
			}
		}

		return $answers;
	}

	private function questionDtoFromRequest( \WP_REST_Request $request ): CreateQuestionDto {
		$options    = $request->get_param( 'options' );
		$type       = (string) $request->get_param( 'type' );
		$opts       = is_array( $options ) ? $this->sanitizeOptionTexts( $options ) : array();
		$rawCorrect = $request->get_param( 'correct_answer' );
		$correctIn  = is_array( $rawCorrect )
			? $this->sanitizeOptionTexts( $rawCorrect )
			: ( new WpOptionTextSanitizer() )->sanitize( (string) $rawCorrect );
		// Labels for image-only options are filled in QuizService before matching.
		$correct = is_array( $correctIn ) ? QuestionAnswerCodec::encodeMulti( $correctIn ) : (string) $correctIn;
		$media   = $request->get_param( 'option_media' );

		return new CreateQuestionDto(
			$type,
			(string) $request->get_param( 'prompt' ),
			$opts,
			$correct,
			is_array( $media ) ? $this->sanitizeOptionMedia( $media ) : null,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function quizPayload( \MintLMS\Application\Quiz\Dto\QuizDto $quiz ): array {
		$data                     = $quiz->toArray();
		$data['settings']         = $this->readQuizSettings( $quiz->id );
		$data['featuredImageId']  = null;
		$data['featuredImageUrl'] = '';
		$data['status']           = $this->mintPostStatus( (string) get_post_status( $quiz->id ) );
		$lessonId                 = (int) $quiz->lessonId;
		$lessonCourseId           = $lessonId > 0 ? (int) get_post_meta( $lessonId, PostTypes::META_COURSE_ID, true ) : 0;
		$data['linked']           = $lessonId > 0 && $lessonCourseId > 0;
		$data['disposableHost']   = PostTypes::isDisposableHostLesson( $lessonId );
		$data['questionShell']    = (bool) get_post_meta( $quiz->id, PostTypes::META_QUESTION_SHELL, true );

		$thumbId = (int) get_post_thumbnail_id( $quiz->id );
		if ( $thumbId > 0 ) {
			$data['featuredImageId']  = $thumbId;
			$url                      = wp_get_attachment_image_url( $thumbId, 'large' );
			$data['featuredImageUrl'] = is_string( $url ) ? $url : '';
		}

		if ( isset( $data['questions'] ) && is_array( $data['questions'] ) ) {
			foreach ( $data['questions'] as $index => $question ) {
				if ( ! is_array( $question ) || empty( $question['id'] ) ) {
					continue;
				}
				$questionId                                      = (int) $question['id'];
				$qThumbId                                        = (int) get_post_thumbnail_id( $questionId );
				$data['questions'][ $index ]['featuredImageId']  = $qThumbId > 0 ? $qThumbId : null;
				$data['questions'][ $index ]['featuredImageUrl'] = '';
				$data['questions'][ $index ]['status']           = $this->mintPostStatus( (string) get_post_status( $questionId ) );
				if ( $qThumbId > 0 ) {
					$qUrl = wp_get_attachment_image_url( $qThumbId, 'large' );
					$data['questions'][ $index ]['featuredImageUrl'] = is_string( $qUrl ) ? $qUrl : '';
				}
				$data['questions'][ $index ]['settings'] = $this->readQuestionSettings( $questionId );
			}
		}

		return $this->attachOptionMediaUrls( $data );
	}

	/**
	 * @param mixed $options Raw option values.
	 * @return list<string>
	 */
	private function sanitizeOptionTexts( mixed $options ): array {
		if ( ! is_array( $options ) ) {
			return array();
		}

		$sanitizer = new WpOptionTextSanitizer();
		$clean     = array();
		foreach ( $options as $option ) {
			$clean[] = $sanitizer->sanitize( (string) $option );
		}

		return $clean;
	}

	/**
	 * @param mixed $media Raw option media IDs.
	 * @return list<int|null>
	 */
	private function sanitizeOptionMedia( mixed $media ): array {
		if ( ! is_array( $media ) ) {
			return array();
		}

		$clean = array();
		foreach ( $media as $id ) {
			$value   = absint( $id );
			$clean[] = $value > 0 ? $value : null;
		}

		return $clean;
	}

	/**
	 * @param array<string, mixed> $data Quiz payload.
	 * @return array<string, mixed>
	 */
	private function attachOptionMediaUrls( array $data ): array {
		if ( ! isset( $data['questions'] ) || ! is_array( $data['questions'] ) ) {
			return $data;
		}

		$ids = array();
		foreach ( $data['questions'] as $question ) {
			if ( ! is_array( $question ) || ! isset( $question['optionMedia'] ) || ! is_array( $question['optionMedia'] ) ) {
				continue;
			}
			foreach ( $question['optionMedia'] as $mediaId ) {
				$id = absint( $mediaId );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
		}

		$ids = array_values( array_unique( $ids ) );
		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		foreach ( $data['questions'] as $index => $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}
			$media  = isset( $question['optionMedia'] ) && is_array( $question['optionMedia'] ) ? $question['optionMedia'] : array();
			$urls   = array();
			$alts   = array();
			$titles = array();
			foreach ( $media as $mediaId ) {
				$id     = absint( $mediaId );
				$url    = $id > 0 ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
				$urls[] = is_string( $url ) ? $url : '';
				$alt    = '';
				$title  = '';
				if ( $id > 0 ) {
					$storedAlt = get_post_meta( $id, '_wp_attachment_image_alt', true );
					$alt       = is_string( $storedAlt ) ? trim( $storedAlt ) : '';
					$post      = get_post( $id );
					$title     = $post instanceof \WP_Post ? trim( (string) $post->post_title ) : '';
				}
				$alts[]   = $alt;
				$titles[] = $title;
			}
			$data['questions'][ $index ]['optionMediaUrls']   = $urls;
			$data['questions'][ $index ]['optionMediaAlts']   = $alts;
			$data['questions'][ $index ]['optionMediaTitles'] = $titles;
		}

		return $data;
	}

	private function wantsDraftPreview( \WP_REST_Request $request ): bool {
		$value = $request->get_param( 'mint_draft_preview' );

		return true === $value || 1 === $value || '1' === $value || 'true' === $value;
	}

	private function mintPostStatus( string $wpStatus ): string {
		return match ( $wpStatus ) {
			'publish' => 'published',
			'private', PostTypes::STATUS_ARCHIVED => 'archived',
			'trash'   => 'trashed',
			default   => 'draft',
		};
	}

	/**
	 * @return array<string, mixed>
	 */
	private function defaultQuizSettings(): array {
		return array(
			'restrictRetakes'            => false,
			'retriesAllowed'             => 0,
			'retriesApplicableTo'        => 'all',
			'questionCompletion'         => false,
			'timeLimitEnabled'           => false,
			'timeLimitHours'             => '00',
			'timeLimitMinutes'           => '00',
			'timeLimitSeconds'           => '00',
			'quizSavingEnabled'          => false,
			'quizSavingIntervalSeconds'  => 20,
			'releaseSchedule'            => 'immediately',
			'releaseDaysAfterEnrollment' => 0,
			'releaseMonth'               => '',
			'releaseDay'                 => '',
			'releaseYear'                => '',
			'releaseHour'                => '',
			'releaseMinute'              => '',
			'releaseDate'                => '',
			'externalQuiz'               => false,
			'prerequisiteQuizId'         => 0,
			'allowedRegisteredOnly'      => false,
			'certificate'                => 'none',
			'materialsEnabled'           => false,
			'materialsContent'           => '',
			'autostart'                  => false,
			'questionDisplay'            => 'one',
			'resultsMode'                => 'end',
			'displayBackButton'          => false,
			'questionOverview'           => false,
			'quizSummary'                => false,
			'skipQuestion'               => false,
			'customOrdering'             => false,
			'sortByCategory'             => false,
			'randomizeOrder'             => false,
			'randomizeMode'              => 'all',
			'randomizeCount'             => 0,
			'customElements'             => false,
			'showPointValue'             => false,
			'showCategory'               => false,
			'showPosition'               => false,
			'showNumbering'              => false,
			'numberAnswers'              => false,
			'randomizeAnswers'           => false,
			'showQuizTitle'              => true,
			'resultMessagesEnabled'      => false,
			'resultMessages'             => array(),
			'restartButton'              => true,
			'customResults'              => true,
			'showAverageScore'           => false,
			'showCategoryScore'          => false,
			'showOverallScore'           => true,
			'showCorrectCount'           => true,
			'showTimeSpent'              => true,
			'customAnswerFeedback'       => true,
			'correctIncorrectMessages'   => true,
			'correctIncorrectMarks'      => true,
			'viewQuestionsButton'        => true,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function readQuizSettings( int $quizId ): array {
		$raw = get_post_meta( $quizId, PostTypes::META_QUIZ_SETTINGS, true );
		if ( ! is_array( $raw ) ) {
			return $this->defaultQuizSettings();
		}

		return array_merge( $this->defaultQuizSettings(), $raw );
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function saveQuizSettings( int $quizId, array $settings ): void {
		$defaults = $this->defaultQuizSettings();
		$schedule = sanitize_key( (string) ( $settings['releaseSchedule'] ?? 'immediately' ) );
		if ( ! in_array( $schedule, array( 'immediately', 'enrollment', 'specific_date' ), true ) ) {
			$schedule = 'immediately';
		}

		$month = preg_replace( '/\D+/', '', (string) ( $settings['releaseMonth'] ?? '' ) );
		$month = is_string( $month ) ? substr( $month, 0, 2 ) : '';
		if ( '' !== $month ) {
			$monthNum = max( 1, min( 12, (int) $month ) );
			$month    = str_pad( (string) $monthNum, 2, '0', STR_PAD_LEFT );
		}

		$day = preg_replace( '/\D+/', '', (string) ( $settings['releaseDay'] ?? '' ) );
		$day = is_string( $day ) ? substr( $day, 0, 2 ) : '';
		if ( '' !== $day ) {
			$dayNum = max( 1, min( 31, (int) $day ) );
			$day    = str_pad( (string) $dayNum, 2, '0', STR_PAD_LEFT );
		}

		$year = preg_replace( '/\D+/', '', (string) ( $settings['releaseYear'] ?? '' ) );
		$year = is_string( $year ) ? substr( $year, 0, 4 ) : '';

		$clean = array(
			'restrictRetakes'            => ! empty( $settings['restrictRetakes'] ),
			'retriesAllowed'             => absint( $settings['retriesAllowed'] ?? 0 ),
			'retriesApplicableTo'        => sanitize_key( (string) ( $settings['retriesApplicableTo'] ?? 'all' ) ),
			'questionCompletion'         => ! empty( $settings['questionCompletion'] ),
			'timeLimitEnabled'           => ! empty( $settings['timeLimitEnabled'] ),
			'timeLimitHours'             => $this->sanitizeTimePart( $settings['timeLimitHours'] ?? '00' ),
			'timeLimitMinutes'           => $this->sanitizeTimePart( $settings['timeLimitMinutes'] ?? '00' ),
			'timeLimitSeconds'           => $this->sanitizeTimePart( $settings['timeLimitSeconds'] ?? '00' ),
			'quizSavingEnabled'          => ! empty( $settings['quizSavingEnabled'] ),
			'quizSavingIntervalSeconds'  => max( 5, absint( $settings['quizSavingIntervalSeconds'] ?? 20 ) ),
			'releaseSchedule'            => $schedule,
			'releaseDaysAfterEnrollment' => absint( $settings['releaseDaysAfterEnrollment'] ?? 0 ),
			'releaseMonth'               => $month,
			'releaseDay'                 => $day,
			'releaseYear'                => $year,
			'releaseHour'                => '' === trim( (string) ( $settings['releaseHour'] ?? '' ) )
				? ''
				: $this->sanitizeTimePart( $settings['releaseHour'] ),
			'releaseMinute'              => '' === trim( (string) ( $settings['releaseMinute'] ?? '' ) )
				? ''
				: $this->sanitizeTimePart( $settings['releaseMinute'] ),
			'releaseDate'                => sanitize_text_field( (string) ( $settings['releaseDate'] ?? '' ) ),
			'externalQuiz'               => ! empty( $settings['externalQuiz'] ),
			'prerequisiteQuizId'         => absint( $settings['prerequisiteQuizId'] ?? 0 ),
			'allowedRegisteredOnly'      => ! empty( $settings['allowedRegisteredOnly'] ),
			'certificate'                => sanitize_key( (string) ( $settings['certificate'] ?? 'none' ) ),
			'materialsEnabled'           => ! empty( $settings['materialsEnabled'] ),
			'materialsContent'           => wp_kses_post( (string) ( $settings['materialsContent'] ?? '' ) ),
			'autostart'                  => ! empty( $settings['autostart'] ),
			'questionDisplay'            => sanitize_key( (string) ( $settings['questionDisplay'] ?? 'one' ) ),
			'resultsMode'                => sanitize_key( (string) ( $settings['resultsMode'] ?? 'end' ) ),
			'displayBackButton'          => ! empty( $settings['displayBackButton'] ),
			'questionOverview'           => ! empty( $settings['questionOverview'] ),
			'quizSummary'                => ! empty( $settings['quizSummary'] ),
			'skipQuestion'               => ! empty( $settings['skipQuestion'] ),
			'customOrdering'             => ! empty( $settings['customOrdering'] ),
			'sortByCategory'             => ! empty( $settings['sortByCategory'] ),
			'randomizeOrder'             => ! empty( $settings['randomizeOrder'] ),
			'randomizeMode'              => sanitize_key( (string) ( $settings['randomizeMode'] ?? 'all' ) ),
			'randomizeCount'             => absint( $settings['randomizeCount'] ?? 0 ),
			'customElements'             => ! empty( $settings['customElements'] ),
			'showPointValue'             => ! empty( $settings['showPointValue'] ),
			'showCategory'               => ! empty( $settings['showCategory'] ),
			'showPosition'               => ! empty( $settings['showPosition'] ),
			'showNumbering'              => ! empty( $settings['showNumbering'] ),
			'numberAnswers'              => ! empty( $settings['numberAnswers'] ),
			'randomizeAnswers'           => ! empty( $settings['randomizeAnswers'] ),
			'showQuizTitle'              => ! empty( $settings['showQuizTitle'] ),
			'resultMessagesEnabled'      => ! empty( $settings['resultMessagesEnabled'] ),
			'resultMessages'             => $this->sanitizeQuizResultMessages( $settings['resultMessages'] ?? array() ),
			'restartButton'              => ! empty( $settings['restartButton'] ),
			'customResults'              => ! empty( $settings['customResults'] ),
			'showAverageScore'           => ! empty( $settings['showAverageScore'] ),
			'showCategoryScore'          => ! empty( $settings['showCategoryScore'] ),
			'showOverallScore'           => ! empty( $settings['showOverallScore'] ),
			'showCorrectCount'           => ! empty( $settings['showCorrectCount'] ),
			'showTimeSpent'              => ! empty( $settings['showTimeSpent'] ),
			'customAnswerFeedback'       => ! empty( $settings['customAnswerFeedback'] ),
			'correctIncorrectMessages'   => ! empty( $settings['correctIncorrectMessages'] ),
			'correctIncorrectMarks'      => ! empty( $settings['correctIncorrectMarks'] ),
			'viewQuestionsButton'        => ! empty( $settings['viewQuestionsButton'] ),
		);

		if ( ! in_array( $clean['retriesApplicableTo'], array( 'all' ), true ) ) {
			$clean['retriesApplicableTo'] = 'all';
		}
		if ( ! in_array( $clean['certificate'], array( 'none', 'default' ), true ) ) {
			$clean['certificate'] = 'none';
		}
		if ( ! in_array( $clean['questionDisplay'], array( 'one', 'all' ), true ) ) {
			$clean['questionDisplay'] = 'one';
		}
		if ( ! in_array( $clean['resultsMode'], array( 'end', 'each' ), true ) ) {
			$clean['resultsMode'] = 'end';
		}
		if ( ! in_array( $clean['randomizeMode'], array( 'all', 'subset' ), true ) ) {
			$clean['randomizeMode'] = 'all';
		}

		update_post_meta( $quizId, PostTypes::META_QUIZ_SETTINGS, array_merge( $defaults, $clean ) );
	}

	private function stampDefaultQuizSettings( int $quizId ): void {
		if ( $quizId <= 0 ) {
			return;
		}

		$existing = get_post_meta( $quizId, PostTypes::META_QUIZ_SETTINGS, true );
		if ( is_array( $existing ) ) {
			return;
		}

		$this->saveQuizSettings( $quizId, $this->defaultQuizSettings() );
	}

	/**
	 * Persist score thresholds + message HTML only. Collapse/editor UI state is client-side.
	 *
	 * @param mixed $messages Raw messages from request.
	 * @return list<array{from:int,message:string}>
	 */
	private function sanitizeQuizResultMessages( mixed $messages ): array {
		if ( ! is_array( $messages ) ) {
			return array();
		}
		$out = array();
		foreach ( $messages as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = array(
				'from'    => absint( $row['from'] ?? 0 ),
				'message' => wp_kses_post( (string) ( $row['message'] ?? '' ) ),
			);
		}
		return $out;
	}

	private function sanitizeTimePart( mixed $value ): string {
		$digits = preg_replace( '/\D+/', '', (string) $value );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '00';
		}

		return str_pad( substr( $digits, 0, 2 ), 2, '0', STR_PAD_LEFT );
	}

	private function saveQuizFeaturedImage( int $quizId, int $attachmentId ): void {
		if ( $attachmentId <= 0 ) {
			delete_post_thumbnail( $quizId );
			return;
		}

		if ( 'attachment' !== get_post_type( $attachmentId ) ) {
			return;
		}

		set_post_thumbnail( $quizId, $attachmentId );
	}

	private function saveQuestionFeaturedImage( int $questionId, int $attachmentId ): void {
		if ( $questionId <= 0 ) {
			return;
		}

		if ( $attachmentId <= 0 ) {
			delete_post_thumbnail( $questionId );
			return;
		}

		if ( 'attachment' !== get_post_type( $attachmentId ) ) {
			return;
		}

		set_post_thumbnail( $questionId, $attachmentId );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function defaultQuestionSettings(): array {
		return array(
			'freePreview'       => false,
			'attachmentId'      => 0,
			'attachmentName'    => '',
			'attachmentUrl'     => '',
			'allowHtml'         => array(),
			'submitMethod'      => 'Text Box',
			'gradingMode'       => 'Not Graded, No Points Awarded',
			'points'            => 1,
			'extraTf'           => array(),
			'displayTitle'      => '',
			'answerTypePending' => false,
			'optionImageOnly'   => array(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function readQuestionSettings( int $questionId ): array {
		$raw = get_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, true );
		if ( ! is_array( $raw ) ) {
			return $this->defaultQuestionSettings();
		}

		$settings                      = array_merge( $this->defaultQuestionSettings(), $raw );
		$settings['freePreview']       = ! empty( $settings['freePreview'] );
		$settings['attachmentId']      = absint( $settings['attachmentId'] ?? 0 );
		$settings['attachmentName']    = sanitize_text_field( (string) ( $settings['attachmentName'] ?? '' ) );
		$settings['attachmentUrl']     = esc_url_raw( (string) ( $settings['attachmentUrl'] ?? '' ) );
		$settings['allowHtml']         = isset( $settings['allowHtml'] ) && is_array( $settings['allowHtml'] )
			? array_map( static fn( $v ): bool => (bool) $v, array_values( $settings['allowHtml'] ) )
			: array();
		$settings['submitMethod']      = in_array( (string) ( $settings['submitMethod'] ?? '' ), array( 'Text Box', 'Upload' ), true )
			? (string) $settings['submitMethod']
			: 'Text Box';
		$allowedGrading                = array(
			'-- Select --',
			'Not Graded, No Points Awarded',
			'Not Graded, Full Points Awarded',
			'Graded, Full Points Awarded',
		);
		$settings['gradingMode']       = in_array( (string) ( $settings['gradingMode'] ?? '' ), $allowedGrading, true )
			? (string) $settings['gradingMode']
			: 'Not Graded, No Points Awarded';
		$settings['points']            = max( 0, absint( $settings['points'] ?? 1 ) );
		$settings['extraTf']           = $this->sanitizeExtraTfList( $settings['extraTf'] ?? array() );
		$settings['displayTitle']      = sanitize_text_field( (string) ( $settings['displayTitle'] ?? '' ) );
		$settings['answerTypePending'] = ! empty( $settings['answerTypePending'] );
		$settings['optionImageOnly']   = isset( $settings['optionImageOnly'] ) && is_array( $settings['optionImageOnly'] )
			? array_map( static fn( $v ): bool => (bool) $v, array_values( $settings['optionImageOnly'] ) )
			: array();

		return $settings;
	}

	/**
	 * @param mixed $extraTf
	 * @return list<array<string, mixed>>
	 */
	private function sanitizeExtraTfList( mixed $extraTf ): array {
		if ( ! is_array( $extraTf ) ) {
			return array();
		}

		$clean = array();
		foreach ( $extraTf as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$answer = (string) ( $item['correctAnswer'] ?? '' );
			if ( ! in_array( $answer, array( 'true', 'false', '' ), true ) ) {
				$answer = '';
			}
			$rowId   = absint( $item['id'] ?? 0 );
			$clean[] = array(
				'id'             => $rowId > 0 ? $rowId : null,
				'prompt'         => RestContentSanitizer::richText( (string) ( $item['prompt'] ?? '' ) ),
				'correctAnswer'  => $answer,
				'freePreview'    => ! empty( $item['freePreview'] ),
				'attachmentId'   => absint( $item['attachmentId'] ?? 0 ),
				'attachmentName' => sanitize_text_field( (string) ( $item['attachmentName'] ?? '' ) ),
				'attachmentUrl'  => esc_url_raw( (string) ( $item['attachmentUrl'] ?? '' ) ),
			);
		}

		return $clean;
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function saveQuestionSettings( int $questionId, array $settings ): void {
		if ( $questionId <= 0 ) {
			return;
		}

		$clean = $this->readQuestionSettings( $questionId );
		if ( array_key_exists( 'freePreview', $settings ) ) {
			$clean['freePreview'] = ! empty( $settings['freePreview'] );
		}
		if ( array_key_exists( 'attachmentId', $settings ) ) {
			$clean['attachmentId'] = absint( $settings['attachmentId'] );
		}
		if ( array_key_exists( 'attachmentName', $settings ) ) {
			$clean['attachmentName'] = sanitize_text_field( (string) $settings['attachmentName'] );
		}
		if ( array_key_exists( 'attachmentUrl', $settings ) ) {
			$clean['attachmentUrl'] = esc_url_raw( (string) $settings['attachmentUrl'] );
		}
		if ( array_key_exists( 'allowHtml', $settings ) && is_array( $settings['allowHtml'] ) ) {
			$clean['allowHtml'] = array_map( static fn( $v ): bool => (bool) $v, array_values( $settings['allowHtml'] ) );
		}
		if ( array_key_exists( 'submitMethod', $settings ) ) {
			$method                = (string) $settings['submitMethod'];
			$clean['submitMethod'] = in_array( $method, array( 'Text Box', 'Upload' ), true ) ? $method : 'Text Box';
		}
		if ( array_key_exists( 'gradingMode', $settings ) ) {
			$mode                 = (string) $settings['gradingMode'];
			$allowed              = array(
				'-- Select --',
				'Not Graded, No Points Awarded',
				'Not Graded, Full Points Awarded',
				'Graded, Full Points Awarded',
			);
			$clean['gradingMode'] = in_array( $mode, $allowed, true ) ? $mode : $clean['gradingMode'];
		}
		if ( array_key_exists( 'points', $settings ) ) {
			$clean['points'] = max( 0, absint( $settings['points'] ) );
			$this->quizService->syncQuestionPoints( $questionId, $clean['points'] );
		}
		if ( array_key_exists( 'extraTf', $settings ) ) {
			$clean['extraTf'] = $this->sanitizeExtraTfList( $settings['extraTf'] );
		}
		if ( array_key_exists( 'displayTitle', $settings ) ) {
			$clean['displayTitle'] = sanitize_text_field( (string) $settings['displayTitle'] );
		}
		if ( array_key_exists( 'answerTypePending', $settings ) ) {
			$clean['answerTypePending'] = ! empty( $settings['answerTypePending'] );
		}
		if ( array_key_exists( 'optionImageOnly', $settings ) && is_array( $settings['optionImageOnly'] ) ) {
			$clean['optionImageOnly'] = array_map( static fn( $v ): bool => (bool) $v, array_values( $settings['optionImageOnly'] ) );
		}

		update_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, $clean );

		if ( array_key_exists( 'displayTitle', $settings ) ) {
			PostTypes::syncQuestionAdminTitle( $questionId );
		}
	}

	/**
	 * Remember which options were saved with an image and no typed text.
	 */
	private function rememberOptionImageOnly( int $questionId, \WP_REST_Request $request ): void {
		if ( $questionId <= 0 || ! $request->offsetExists( 'options' ) || ! is_array( $request->get_param( 'options' ) ) ) {
			return;
		}

		$options = $this->sanitizeOptionTexts( $request->get_param( 'options' ) );
		$media   = $request->offsetExists( 'option_media' ) && is_array( $request->get_param( 'option_media' ) )
			? $this->sanitizeOptionMedia( $request->get_param( 'option_media' ) )
			: array();
		$flags   = array();
		foreach ( $options as $index => $option ) {
			$mediaId = isset( $media[ $index ] ) ? (int) $media[ $index ] : 0;
			$flags[] = '' === trim( $option ) && $mediaId > 0;
		}

		$clean                    = $this->readQuestionSettings( $questionId );
		$clean['optionImageOnly'] = $flags;
		update_post_meta( $questionId, PostTypes::META_QUESTION_SETTINGS, $clean );
	}
}
