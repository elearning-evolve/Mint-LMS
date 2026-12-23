<?php
declare(strict_types=1);

namespace MintLMS\Application\Contract;

defined( 'ABSPATH' ) || exit;

interface AuthorizationInterface {

	public function getCurrentUserId(): int;

	public function canCreateCourse( int $userId ): bool;

	public function canEditCourse( int $userId, int $authorId ): bool;

	public function canDeleteCourse( int $userId, int $authorId ): bool;

	public function canViewCourse( int $userId, int $authorId ): bool;

	public function canPublishCourse( int $userId, int $authorId ): bool;

	public function canListCourses( int $userId ): bool;

	public function canViewAllCourses( int $userId ): bool;

	/**
	 * Same scope as courses: Manager/Admin see all Mint content; Instructor sees own.
	 */
	public function canViewAllContent( int $userId ): bool;

	/**
	 * True when $userId is the post_author of the given content post (lesson/quiz/question CPT).
	 */
	public function ownsPost( int $userId, int $postId ): bool;

	/**
	 * Same check the single-item publish uses: edit_post on that post.
	 */
	public function canEditPost( int $userId, int $postId ): bool;

	public function canEnrollStudents( int $userId ): bool;
}
