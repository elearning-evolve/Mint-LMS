<?php
declare(strict_types=1);

namespace MintLMS\Http\Rest\Controller;

defined( 'ABSPATH' ) || exit;

use MintLMS\Application\Contract\AuthorizationInterface;
use MintLMS\Application\Exception\ForbiddenException;
use MintLMS\Application\Exception\NotFoundException;
use MintLMS\Application\Progress\ProgressService;
use MintLMS\Application\Progress\VideoWatchNonce;
use MintLMS\Http\Rest\Response\ApiResponse;
use MintLMS\Infrastructure\PostType\PostTypes;

final class ProgressController {

	private const NAMESPACE = 'mintlms/v1';

	public function __construct(
		private ProgressService $progressService,
		private AuthorizationInterface $authorization,
	) {
	}

	public function registerRoutes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/complete',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'complete' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'uncomplete' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/video-watched',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'videoWatched' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
					'args'                => array(
						'course_id'   => array(
							'required'          => false,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'watch_nonce' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/auto-complete',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'autoComplete' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/progress',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getCourseProgress' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/review',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getCourseReview' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'saveCourseReview' ),
					'permission_callback' => array( $this, 'canTrackProgress' ),
					'args'                => array(
						'rating' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'text'   => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Progress routes require a learner or course-editor capability.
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

		if ( ! user_can( $userId, 'read' ) || ! $request instanceof \WP_REST_Request ) {
			return false;
		}

		// Course progress is enrollment-checked in the service. Preview lessons stay readable before the Student role exists.
		if ( str_contains( (string) $request->get_route(), '/progress' ) ) {
			return true;
		}

		$lessonId = (int) $request->get_param( 'id' );

		return $lessonId > 0 && (bool) get_post_meta( $lessonId, PostTypes::META_IS_PREVIEW, true );
	}

	public function complete( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$lessonId = (int) $request->get_param( 'id' );
			$courseId = $this->nullableInt( $request->get_param( 'course_id' ) );

			$result = $this->progressService->completeLesson( $userId, $lessonId, $courseId, true, $this->wantsDraftPreview( $request ) );

			return ApiResponse::success(
				array(
					'lesson_id'             => $lessonId,
					'was_newly_completed'   => $result->wasNewlyCompleted,
					'course_just_completed' => $result->courseJustCompleted,
					'progress'              => $result->summary->pctComplete,
				)
			);
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function videoWatched( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$lessonId = (int) $request->get_param( 'id' );
			$courseId = $this->nullableInt( $request->get_param( 'course_id' ) );
			$nonce    = (string) $request->get_param( 'watch_nonce' );

			// Lesson-scoped nonce from the player page — blocks bare REST attestation.
			if ( ! wp_verify_nonce( $nonce, VideoWatchNonce::action( $lessonId ) ) ) {
				return ApiResponse::error( 'forbidden', 'Invalid video watch nonce.', 403 );
			}

			$result = $this->progressService->markVideoWatched( $userId, $lessonId, $courseId, $this->wantsDraftPreview( $request ) );

			return ApiResponse::success(
				array(
					'lesson_id'             => $lessonId,
					'video_watched'         => true,
					'was_newly_completed'   => null !== $result && $result->wasNewlyCompleted,
					'course_just_completed' => null !== $result && $result->courseJustCompleted,
					'progress'              => null !== $result ? $result->summary->pctComplete : null,
				)
			);
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function autoComplete( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$lessonId = (int) $request->get_param( 'id' );
			$courseId = $this->nullableInt( $request->get_param( 'course_id' ) );

			$result = $this->progressService->tryAutoCompleteLesson( $userId, $lessonId, $courseId, $this->wantsDraftPreview( $request ) );

			return ApiResponse::success(
				array(
					'lesson_id'             => $lessonId,
					'was_newly_completed'   => null !== $result && $result->wasNewlyCompleted,
					'course_just_completed' => null !== $result && $result->courseJustCompleted,
					'progress'              => null !== $result ? $result->summary->pctComplete : null,
				)
			);
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function uncomplete( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$lessonId = (int) $request->get_param( 'id' );
			$courseId = $this->nullableInt( $request->get_param( 'course_id' ) );

			$this->progressService->uncompleteLesson( $userId, $lessonId, $courseId, $this->wantsDraftPreview( $request ) );

			return ApiResponse::success( null, 204 );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function getCourseProgress( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$courseId = (int) $request->get_param( 'id' );

			$progress = $this->progressService->getProgressForUser( $userId, $courseId );

			return ApiResponse::success( $progress->toArray() );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	public function getCourseReview( \WP_REST_Request $request ): \WP_REST_Response {
		$userId   = $this->authorization->getCurrentUserId();
		$courseId = (int) $request->get_param( 'id' );
		$review   = $this->progressService->getCourseReview( $userId, $courseId );

		return ApiResponse::success( $review );
	}

	public function saveCourseReview( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$userId   = $this->authorization->getCurrentUserId();
			$courseId = (int) $request->get_param( 'id' );
			$rating   = (int) $request->get_param( 'rating' );
			$text     = (string) $request->get_param( 'text' );

			$review = $this->progressService->saveCourseReview( $userId, $courseId, $rating, $text );

			return ApiResponse::success( $review );
		} catch ( NotFoundException $exception ) {
			return ApiResponse::error( 'not_found', $exception->getMessage(), 404 );
		} catch ( ForbiddenException $exception ) {
			return ApiResponse::error( 'forbidden', $exception->getMessage(), 403 );
		}
	}

	private function wantsDraftPreview( \WP_REST_Request $request ): bool {
		$value = $request->get_param( 'mint_draft_preview' );

		return true === $value || 1 === $value || '1' === $value || 'true' === $value;
	}

	private function nullableInt( mixed $value ): ?int {
		if ( null === $value || '' === $value ) {
			return null;
		}

		return (int) $value;
	}
}
