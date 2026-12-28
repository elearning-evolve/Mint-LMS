<?php
declare(strict_types=1);

namespace MintLMS\Domain\Lesson;

defined( 'ABSPATH' ) || exit;

interface LessonRepositoryInterface {

	public function findById( int $id ): ?Lesson;

	public function findBySlugAndCourseId( string $slug, int $courseId ): ?Lesson;

	/**
	 * @return list<Lesson>
	 */
	public function findBySectionId( int $sectionId, bool $publishedOnly = false ): array;

	/**
	 * Lessons in a section, including lessons in trash.
	 *
	 * @return list<Lesson>
	 */
	public function findBySectionIdIncludingTrash( int $sectionId ): array;

	/**
	 * Lessons for a course bucket (sectionId 0 = ungrouped on the course).
	 *
	 * @return list<Lesson>
	 */
	public function findByCourseIdAndSectionId( int $courseId, int $sectionId, bool $publishedOnly = false ): array;

	public function save( Lesson $lesson ): Lesson;

	public function delete( int $id ): bool;

	/**
	 * Soft-delete (WordPress trash) when the storage layer supports it.
	 */
	public function trash( int $id ): bool;

	public function deleteBySectionId( int $sectionId ): void;

	/**
	 * @param list<int> $lessonIds Ordered lesson IDs for the section.
	 */
	public function reorder( int $sectionId, array $lessonIds ): void;

	/**
	 * Next sort order within a section bucket.
	 * Pass $courseId when sectionId is 0 so library lessons are not mixed in.
	 */
	public function nextSortOrder( int $sectionId, ?int $courseId = null ): int;

	/**
	 * Title-only lesson search (never matches content or excerpt).
	 *
	 * @return list<array{lesson: Lesson, status: string}>
	 */
	public function searchByTitle( string $query, ?int $courseId = null, int $limit = 10 ): array;

	/**
	 * Publication state for editor draft notices.
	 *
	 * @return 'published'|'draft'|'other'
	 */
	public function publicationState( int $id ): string;

	/**
	 * Publication states for every lesson on a course.
	 *
	 * @return array<int, 'published'|'draft'|'other'> Lesson id => state.
	 */
	public function publicationStatesByCourseId( int $courseId ): array;

	/**
	 * Legacy empty host lesson used only to attach a quiz/question.
	 */
	public function isDisposableHost( int $lessonId ): bool;

	/**
	 * Lessons attached to a course, with publication state. One query.
	 *
	 * @return list<array{id: int, title: string, authorId: int, state: 'published'|'draft'|'other'}>
	 */
	public function outlineByCourseId( int $courseId ): array;

	/**
	 * Publish a draft lesson. Archived, trashed, and non-lesson posts are left unchanged.
	 */
	public function publishDraft( int $lessonId ): bool;

	/**
	 * WordPress post status, or empty when the lesson is missing.
	 */
	public function postStatus( int $lessonId ): string;

	/**
	 * Set a published lesson back to draft. Other statuses are left unchanged.
	 */
	public function unpublishToDraft( int $lessonId ): bool;

	/**
	 * Restore a trashed lesson as a draft. Course and lesson-group links stay as stored.
	 */
	public function restoreToDraft( int $lessonId ): bool;

	/**
	 * Remember that AI attached this lesson to a course, so undo can detach it.
	 */
	public function markAiCourseAttach( int $lessonId ): void;

	public function wasAiCourseAttach( int $lessonId ): bool;

	public function clearAiCourseAttach( int $lessonId ): void;
}
