<?php
declare(strict_types=1);

namespace MintLMS\Tests\Integration\Repository;

use MintLMS\Domain\Lesson\Lesson;
use MintLMS\Infrastructure\Database\Repository\WpPostLessonRepository;
use MintLMS\Infrastructure\PostType\PostTypes;
use MintLMS\Tests\Integration\IntegrationTestCase;

/**
 * @group integration
 */
final class WpPostLessonRepositorySearchTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!post_type_exists(PostTypes::LESSON)) {
            $registrar = new \MintLMS\Infrastructure\PostType\PostTypeRegistrar();
            $registrar->registerPostTypes();
            $registrar->registerStatuses();
        }
    }

    public function test_search_by_title_matches_title_not_content_only(): void
    {
        $repository = new WpPostLessonRepository();
        $now = new \DateTimeImmutable('2026-02-01 12:00:00');
        $token = 'MintTitleOnly' . wp_generate_password(6, false);

        $titleHit = new Lesson(
            0,
            0,
            0,
            $token . ' Visible',
            'title-hit-' . wp_generate_password(4, false),
            'Unrelated body text',
            null,
            null,
            false,
            null,
            0,
            $now,
            $now,
        );

        $contentOnly = new Lesson(
            0,
            0,
            0,
            'Different Heading',
            'content-only-' . wp_generate_password(4, false),
            'Body contains ' . $token . ' only here',
            null,
            null,
            false,
            null,
            0,
            $now,
            $now,
        );

        $savedTitle = $repository->save($titleHit);
        $savedContent = $repository->save($contentOnly);

        try {
            $results = $repository->searchByTitle($token, null, 10);
            $ids = array_map(
                static fn(array $row): int => $row['lesson']->id,
                $results
            );

            $this->assertContains($savedTitle->id, $ids);
            $this->assertNotContains($savedContent->id, $ids);
            $this->assertFalse(
                has_filter('posts_search', [$repository, 'restrictSearchToPostTitle']),
                'posts_search filter must be removed after searchByTitle returns'
            );
        } finally {
            $repository->delete($savedTitle->id);
            $repository->delete($savedContent->id);
        }
    }
}
