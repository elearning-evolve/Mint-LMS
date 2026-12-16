<?php
declare(strict_types=1);

namespace MintLMS\Application\Course\Dto;

defined( 'ABSPATH' ) || exit;

final readonly class CourseStructureLessonDto {

	public function __construct(
		public int $id,
		public int $sectionId,
		public string $title,
		public string $slug,
		public string $content,
		public ?string $videoUrl,
		public ?int $attachmentId,
		public bool $isPreview,
		public ?int $availableAfterDays,
		public bool $isDripLocked,
		public ?string $dripMessage,
		public int $sortOrder,
		public string $createdAt,
		public string $updatedAt,
		public ?int $featuredImageId = null,
		public string $featuredImageUrl = '',
		/** @var string|null One of ForbiddenException::REASON_* when locked. */
		public ?string $lockReason = null,
		/** True when the lesson has a published quiz with published questions (student player). */
		public bool $hasQuiz = false,
		/** Primary published quiz id for curriculum nest links (0 when none). */
		public int $primaryQuizId = 0,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'id'                 => $this->id,
			'sectionId'          => $this->sectionId,
			'title'              => $this->title,
			'slug'               => $this->slug,
			'content'            => $this->content,
			'videoUrl'           => $this->videoUrl,
			'attachmentId'       => $this->attachmentId,
			'featuredImageId'    => $this->featuredImageId,
			'featuredImageUrl'   => $this->featuredImageUrl,
			'isPreview'          => $this->isPreview,
			'availableAfterDays' => $this->availableAfterDays,
			'isDripLocked'       => $this->isDripLocked,
			'dripMessage'        => $this->dripMessage,
			'lockReason'         => $this->lockReason,
			'hasQuiz'            => $this->hasQuiz,
			'primaryQuizId'      => $this->primaryQuizId,
			'sortOrder'          => $this->sortOrder,
			'createdAt'          => $this->createdAt,
			'updatedAt'          => $this->updatedAt,
		);
	}
}
