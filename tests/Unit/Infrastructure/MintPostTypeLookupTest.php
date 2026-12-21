<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Infrastructure\Database\Repository\WpPostCourseRepository;
use MintLMS\Infrastructure\Database\Repository\WpPostLessonRepository;
use PHPUnit\Framework\TestCase;

/**
 * Unit bootstrap get_post() returns null, so these checks prove a missing id
 * is not mapped. Wrong post_type cannot be injected without the WP test library.
 */
final class MintPostTypeLookupTest extends TestCase
{
    public function test_course_find_by_id_returns_null_when_post_is_missing(): void
    {
        $repository = new WpPostCourseRepository();

        $this->assertNull($repository->findById(999));
    }

    public function test_lesson_find_by_id_returns_null_when_post_is_missing(): void
    {
        $repository = new WpPostLessonRepository();

        $this->assertNull($repository->findById(999));
    }
}
