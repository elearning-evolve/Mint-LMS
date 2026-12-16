<?php
declare(strict_types=1);

namespace MintLMS\Http\Rest\Controller;

defined( 'ABSPATH' ) || exit;

use MintLMS\Http\Rest\Response\ApiResponse;
use MintLMS\Infrastructure\Capability\ContentOwnership;
use MintLMS\Infrastructure\PostType\PostTypes;

/**
 * Global Mint admin header search (courses, lessons, quizzes, questions, settings pages).
 */
final class AdminSearchController {

	private const NAMESPACE     = 'mintlms/v1';
	private const LIMIT         = 28;
	private const PER_TYPE_LIMIT = 7;

	public function registerRoutes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/admin/search',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => array( $this, 'canManage' ),
				'args'                => array(
					'q' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	public function canManage(): bool {
		return current_user_can( 'edit_mintlms_courses' );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 */
	public function search( \WP_REST_Request $request ): \WP_REST_Response {
		$query = trim( (string) $request->get_param( 'q' ) );
		if ( '' === $query ) {
			return ApiResponse::success( array( 'items' => array() ) );
		}

		$needle = $this->normalize( $query );
		$items  = $this->uniqueItems(
			array_merge(
				$this->staticPages( $needle ),
				$this->contentItems( $query, $needle ),
				$this->courseSettingsWhenAsked( $needle )
			)
		);

		usort(
			$items,
			function ( array $a, array $b ) use ( $needle ): int {
				// Keep types mixed/visible: Course → Settings → Lesson → Quiz → Question.
				$typeOrder = array(
					'page'            => 0,
					'course'          => 1,
					'course_settings' => 2,
					'lesson'          => 3,
					'quiz'            => 4,
					'question'        => 5,
				);
				$ta = $typeOrder[ (string) ( $a['type'] ?? '' ) ] ?? 9;
				$tb = $typeOrder[ (string) ( $b['type'] ?? '' ) ] ?? 9;
				if ( $ta !== $tb ) {
					return $ta <=> $tb;
				}

				$scoreA = $this->rankScore( $a, $needle );
				$scoreB = $this->rankScore( $b, $needle );
				if ( $scoreA !== $scoreB ) {
					return $scoreB <=> $scoreA;
				}

				return strcasecmp( (string) ( $a['title'] ?? '' ), (string) ( $b['title'] ?? '' ) );
			}
		);

		$items = array_slice( $items, 0, self::LIMIT );

		return ApiResponse::success( array( 'items' => $items ) );
	}

	/**
	 * @return list<array{id:int,title:string,page:string,type:string,url:string}>
	 */
	private function staticPages( string $needle ): array {
		$pages = array(
			array(
				'title'    => __( 'Dashboard', 'mint-lms' ),
				'page'     => __( 'Dashboard', 'mint-lms' ),
				'type'     => 'page',
				'url'      => admin_url( 'admin.php?page=mint-lms' ),
				'keywords' => array( 'dashboard', 'overview' ),
			),
			array(
				'title'    => __( 'Courses', 'mint-lms' ),
				'page'     => __( 'Courses', 'mint-lms' ),
				'type'     => 'page',
				'url'      => PostTypes::listUrl( PostTypes::COURSE ),
				'keywords' => array( 'courses', 'course' ),
			),
			array(
				'title'    => __( 'Lessons', 'mint-lms' ),
				'page'     => __( 'Lessons', 'mint-lms' ),
				'type'     => 'page',
				'url'      => PostTypes::listUrl( PostTypes::LESSON ),
				'keywords' => array( 'lessons', 'lesson' ),
			),
			array(
				'title'    => __( 'Quizzes', 'mint-lms' ),
				'page'     => __( 'Quizzes', 'mint-lms' ),
				'type'     => 'page',
				'url'      => PostTypes::listUrl( PostTypes::QUIZ ),
				'keywords' => array( 'quizzes', 'quiz' ),
			),
			array(
				'title'    => __( 'Questions', 'mint-lms' ),
				'page'     => __( 'Questions', 'mint-lms' ),
				'type'     => 'page',
				'url'      => PostTypes::listUrl( PostTypes::QUESTION ),
				'keywords' => array( 'questions', 'question' ),
			),
			array(
				'title'    => __( 'Settings', 'mint-lms' ),
				'page'     => __( 'Settings', 'mint-lms' ),
				'type'     => 'page',
				'url'      => admin_url( 'admin.php?page=mint-lms-settings' ),
				'keywords' => array( 'settings', 'setting', 'course settings', 'course setting' ),
			),
			array(
				'title'    => __( 'Course settings', 'mint-lms' ),
				'page'     => __( 'Settings', 'mint-lms' ),
				'type'     => 'page',
				'url'      => admin_url( 'admin.php?page=mint-lms-settings' ),
				'keywords' => array( 'course settings', 'course setting', 'settings', 'setting' ),
			),
			array(
				'title'    => __( 'Reports', 'mint-lms' ),
				'page'     => __( 'Reports', 'mint-lms' ),
				'type'     => 'page',
				'url'      => admin_url( 'admin.php?page=mint-lms-reports' ),
				'keywords' => array( 'reports', 'report' ),
			),
			array(
				'title'    => __( 'AI Assistant', 'mint-lms' ),
				'page'     => __( 'AI Assistant', 'mint-lms' ),
				'type'     => 'page',
				'url'      => admin_url( 'admin.php?page=mint-lms-ai-assistant' ),
				'keywords' => array( 'ai', 'assistant', 'ai assistant' ),
			),
		);

		$items = array();
		foreach ( $pages as $page ) {
			$haystacks = array_merge(
				array( $this->normalize( $page['title'] ) ),
				array_map( array( $this, 'normalize' ), $page['keywords'] )
			);
			$matched   = false;
			foreach ( $haystacks as $haystack ) {
				if ( $this->matchesNeedle( $haystack, $needle ) ) {
					$matched = true;
					break;
				}
			}
			if ( ! $matched ) {
				continue;
			}
			$items[] = array(
				'id'    => 0,
				'title' => $page['title'],
				'page'  => $page['page'],
				'type'  => $page['type'],
				'url'   => $page['url'],
			);
		}

		return $items;
	}

	/**
	 * @return list<array{id:int,title:string,page:string,type:string,url:string}>
	 */
	private function contentItems( string $query, string $needle ): array {
		$items = array();

		foreach (
			array(
				PostTypes::COURSE,
				PostTypes::LESSON,
				PostTypes::QUIZ,
				PostTypes::QUESTION,
			) as $postType
		) {
			foreach ( $this->queryType( $postType, $query, $needle ) as $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Typing "setting(s)" / "course setting" lists Course settings for recent courses.
	 *
	 * @return list<array{id:int,title:string,page:string,type:string,url:string}>
	 */
	private function courseSettingsWhenAsked( string $needle ): array {
		$settingsStems = array( 'setting', 'settings', 'course setting', 'course settings' );
		$isSettingsQuery = false;
		foreach ( $settingsStems as $stem ) {
			if ( str_starts_with( $stem, $needle ) || str_starts_with( $needle, $stem ) ) {
				$isSettingsQuery = true;
				break;
			}
		}
		if ( ! $isSettingsQuery ) {
			return array();
		}

		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return array();
		}

		$sql = "SELECT ID, post_title
			FROM {$wpdb->posts}
			WHERE post_type = %s
				AND post_status IN ('publish', 'draft', 'private', %s)";

		$params = array(
			PostTypes::COURSE,
			PostTypes::STATUS_ARCHIVED,
		);

		if ( ContentOwnership::currentUserMustOwnContent() ) {
			$userId = get_current_user_id();
			if ( $userId > 0 ) {
				$sql     .= ' AND post_author = %d';
				$params[] = $userId;
			}
		}

		$sql     .= ' ORDER BY post_modified DESC LIMIT %d';
		$params[] = self::PER_TYPE_LIMIT;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Admin typeahead; args built above.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ) );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$items = array();
		foreach ( $rows as $row ) {
			$postId = (int) ( $row->ID ?? 0 );
			$title  = trim( (string) ( $row->post_title ?? '' ) );
			if ( $postId <= 0 ) {
				continue;
			}
			if ( '' === $title ) {
				$title = __( '(no title)', 'mint-lms' );
			}
			$items[] = array(
				'id'    => $postId,
				'title' => $title,
				'page'  => __( 'Course settings', 'mint-lms' ),
				'type'  => 'course_settings',
				'url'   => admin_url( 'admin.php?page=mint-lms-builder&course_id=' . $postId . '&view=settings' ),
			);
		}

		return $items;
	}

	/**
	 * @param list<array{id:int,title:string,page:string,type:string,url:string}> $items Items.
	 * @return list<array{id:int,title:string,page:string,type:string,url:string}>
	 */
	private function uniqueItems( array $items ): array {
		$seen   = array();
		$unique = array();
		foreach ( $items as $item ) {
			$key = (string) ( $item['type'] ?? '' ) . ':' . (string) ( $item['id'] ?? 0 ) . ':' . (string) ( $item['url'] ?? '' );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$unique[]     = $item;
		}

		return $unique;
	}

	/**
	 * Balanced fetch per CPT so one type (e.g. questions) cannot hide courses/lessons/quizzes.
	 *
	 * @return list<array{id:int,title:string,page:string,type:string,url:string}>
	 */
	private function queryType( string $postType, string $query, string $needle ): array {
		global $wpdb;

		if ( ! $wpdb instanceof \wpdb ) {
			return array();
		}

		$like = '%' . $wpdb->esc_like( $query ) . '%';

		$sql = "SELECT ID, post_title, post_type, post_content
			FROM {$wpdb->posts}
			WHERE post_type = %s
				AND post_status IN ('publish', 'draft', 'private', %s)
				AND post_title LIKE %s";

		$params = array(
			$postType,
			PostTypes::STATUS_ARCHIVED,
			$like,
		);

		if ( ContentOwnership::currentUserMustOwnContent() ) {
			$userId = get_current_user_id();
			if ( $userId > 0 ) {
				$sql     .= ' AND post_author = %d';
				$params[] = $userId;
			}
		}

		$sql     .= ' ORDER BY post_title ASC LIMIT %d';
		$params[] = self::PER_TYPE_LIMIT * 3;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Admin typeahead; args built above.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ) );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$items = array();
		foreach ( $rows as $row ) {
			$postId = (int) ( $row->ID ?? 0 );
			$title  = trim( (string) ( $row->post_title ?? '' ) );

			if ( $postId <= 0 ) {
				continue;
			}

			if ( PostTypes::LESSON === $postType && PostTypes::isDisposableHostLesson( $postId ) ) {
				continue;
			}

			if ( PostTypes::QUESTION === $postType ) {
				$title = PostTypes::questionContentsTitle(
					$postId,
					is_string( $row->post_content ?? null ) ? (string) $row->post_content : ''
				);
			}

			if ( ! $this->matchesNeedle( $this->normalize( $title ), $needle ) && ! $this->containsNeedle( $this->normalize( $title ), $needle ) ) {
				continue;
			}

			if ( '' === $title ) {
				$title = __( '(no title)', 'mint-lms' );
			}

			foreach ( $this->mapContentResult( $postId, $postType, $title ) as $item ) {
				$items[] = $item;
			}

			// Course maps to 2 rows (Course + Course settings); cap by mapped rows.
			if ( count( $items ) >= self::PER_TYPE_LIMIT * ( PostTypes::COURSE === $postType ? 2 : 1 ) ) {
				break;
			}
		}

		return $items;
	}

	/**
	 * @return list<array{id:int,title:string,page:string,type:string,url:string}>
	 */
	private function mapContentResult( int $postId, string $postType, string $title ): array {
		return match ( $postType ) {
			PostTypes::COURSE => array(
				array(
					'id'    => $postId,
					'title' => $title,
					'page'  => __( 'Course', 'mint-lms' ),
					'type'  => 'course',
					'url'   => admin_url( 'admin.php?page=mint-lms-builder&course_id=' . $postId ),
				),
				array(
					'id'    => $postId,
					'title' => $title,
					'page'  => __( 'Course settings', 'mint-lms' ),
					'type'  => 'course_settings',
					'url'   => admin_url( 'admin.php?page=mint-lms-builder&course_id=' . $postId . '&view=settings' ),
				),
			),
			PostTypes::LESSON => array(
				array(
					'id'    => $postId,
					'title' => $title,
					'page'  => __( 'Lesson', 'mint-lms' ),
					'type'  => 'lesson',
					'url'   => admin_url( 'admin.php?page=mint-lms-lesson-edit&lesson_id=' . $postId ),
				),
			),
			PostTypes::QUIZ => array(
				array(
					'id'    => $postId,
					'title' => $title,
					'page'  => __( 'Quiz', 'mint-lms' ),
					'type'  => 'quiz',
					'url'   => admin_url( 'admin.php?page=mint-lms-edit-quiz&quiz_id=' . $postId ),
				),
			),
			PostTypes::QUESTION => array(
				array(
					'id'    => $postId,
					'title' => $title,
					'page'  => __( 'Question', 'mint-lms' ),
					'type'  => 'question',
					'url'   => admin_url( 'admin.php?page=mint-lms-edit-quiz&question_id=' . $postId ),
				),
			),
			default => array(),
		};
	}

	/**
	 * @param array{id?:int,title?:string,page?:string,type?:string,url?:string} $item Item.
	 */
	private function rankScore( array $item, string $needle ): int {
		$title = $this->normalize( (string) ( $item['title'] ?? '' ) );
		$page  = $this->normalize( (string) ( $item['page'] ?? '' ) );

		if ( str_starts_with( $title, $needle ) ) {
			return 300;
		}
		if ( $this->matchesNeedle( $title, $needle ) ) {
			return 200;
		}
		if ( $this->containsNeedle( $title, $needle ) ) {
			return 100;
		}
		if ( $this->matchesNeedle( $page, $needle ) || $this->containsNeedle( $page, $needle ) ) {
			return 80;
		}

		return 0;
	}

	private function normalize( string $value ): string {
		return function_exists( 'mb_strtolower' )
			? mb_strtolower( $value, 'UTF-8' )
			: strtolower( $value );
	}

	private function matchesNeedle( string $haystack, string $needle ): bool {
		if ( '' === $needle || '' === $haystack ) {
			return false;
		}

		if ( str_starts_with( $haystack, $needle ) ) {
			return true;
		}

		// Word-start match: "Final Exam" matches "e" / "exam".
		return (bool) preg_match( '/(?:^|[\s\-_\/.])' . preg_quote( $needle, '/' ) . '/u', $haystack );
	}

	private function containsNeedle( string $haystack, string $needle ): bool {
		if ( '' === $needle || '' === $haystack ) {
			return false;
		}

		return function_exists( 'mb_strpos' )
			? false !== mb_strpos( $haystack, $needle, 0, 'UTF-8' )
			: false !== strpos( $haystack, $needle );
	}
}
