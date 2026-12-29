<?php
declare(strict_types=1);

namespace MintLMS\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Static AI boundary checks for src/Application/Ai and src/Infrastructure/Ai.
 */
final class AiBoundaryTest extends TestCase
{
    /**
     * @var array<string, string>
     */
    private const FORBIDDEN_PATTERNS = [
        '/\bupdate_option\s*\(/' => 'update_option',
        '/\bdelete_option\s*\(/' => 'delete_option',
        '/\bwp_delete_post\s*\(/' => 'wp_delete_post',
        '/\bwp_trash_post\s*\(/' => 'wp_trash_post',
        '/\bwp_publish_post\s*\(/' => 'wp_publish_post',
        '/\bswitch_theme\s*\(/' => 'switch_theme',
        '/\bactivate_plugin\s*\(/' => 'activate_plugin',
        '/\bdeactivate_plugins\s*\(/' => 'deactivate_plugins',
        '/\bfile_put_contents\s*\(/' => 'file_put_contents',
        '/\bwp_remote_[a-z_]+\s*\(/' => 'wp_remote_*',
        '/\bwp_set_current_user\s*\(/' => 'wp_set_current_user',
        '/\$wpdb->(insert|update|delete|query|replace)\s*\(/' => 'direct $wpdb write',
        '/\b(echo|print)\b/' => 'echo/print',
        '/\b(exit|die)\b/' => 'exit/die',
    ];

    /**
     * Explicit exceptions. Each entry is "relative-path:label".
     *
     * @var list<string>
     */
    private const ALLOWLIST = [
        // WordPress direct-access guard. Same allowance as LayerBoundaryTest.
        'src/Application/Ai/AiDraftContentService.php:exit/die',
        'src/Application/Ai/AiReadContentService.php:exit/die',
        'src/Application/Ai/TrueFalseDraft.php:exit/die',
        'src/Application/Ai/AiQuestionNormalizer.php:exit/die',
        'src/Application/Ai/AiScope.php:exit/die',
        'src/Infrastructure/Ai/AiAbilitiesRegistrar.php:exit/die',
        'src/Infrastructure/Ai/AiStructureDraftNormalizer.php:exit/die',
        'src/Infrastructure/Ai/McpAdapterNotice.php:exit/die',
        'src/Infrastructure/Ai/WpAiPublishedEditGate.php:exit/die',
        // McpAdapterNotice prints the Mint plugin-row admin notice. Abilities must not echo.
        'src/Infrastructure/Ai/McpAdapterNotice.php:echo/print',
    ];

    public function test_ai_directories_avoid_forbidden_side_effects(): void
    {
        $violations = [];
        $root = dirname(__DIR__, 2);

        foreach (['src/Application/Ai', 'src/Infrastructure/Ai'] as $dir) {
            foreach ($this->phpFilesIn($root . '/' . $dir) as $file) {
                $contents = (string) file_get_contents($file);
                $relative = str_replace($root . '/', '', $file);

                foreach (self::FORBIDDEN_PATTERNS as $pattern => $label) {
                    if (!preg_match($pattern, $contents)) {
                        continue;
                    }

                    $entry = $relative . ':' . $label;
                    if (in_array($entry, self::ALLOWLIST, true) && $this->allowlistStillSafe($relative, $label, $contents)) {
                        continue;
                    }

                    $violations[] = $entry;
                }
            }
        }

        $this->assertSame([], $violations, "AI boundary violated:\n" . implode("\n", $violations));
    }

    public function test_registered_ability_names_use_the_mint_lms_namespace(): void
    {
        $file = dirname(__DIR__, 2) . '/src/Infrastructure/Ai/AiAbilitiesRegistrar.php';
        $contents = (string) file_get_contents($file);

        preg_match_all("/\\\$this->registerAbility\(\s*'([^']+)'/", $contents, $matches);
        $names = $matches[1];

        $this->assertNotSame([], $names, 'No ability names found in AiAbilitiesRegistrar.');

        $bad = [];
        foreach ($names as $name) {
            if (!str_starts_with($name, 'mint-lms/')) {
                $bad[] = $name;
            }
        }

        $this->assertSame([], $bad, 'Ability names must start with mint-lms/: ' . implode(', ', $bad));
        $this->assertStringContainsString("public const CATEGORY = 'mint-lms';", $contents);
        $this->assertStringContainsString("'category'            => self::CATEGORY,", $contents);

        preg_match_all("/wp_register_ability\(\s*'([^']+)'/", $contents, $literalMatches);
        foreach ($literalMatches[1] as $literalName) {
            $this->assertStringStartsWith('mint-lms/', $literalName);
        }
    }

    public function test_mint_repositories_reject_non_mint_post_types_in_find_by_id(): void
    {
        $root = dirname(__DIR__, 2);
        $checks = [
            'src/Infrastructure/Database/Repository/WpPostCourseRepository.php' => 'PostTypes::COURSE !== $post->post_type',
            'src/Infrastructure/Database/Repository/WpPostLessonRepository.php' => 'PostTypes::LESSON !== $post->post_type',
            'src/Infrastructure/Database/Repository/WpPostQuizRepository.php' => 'PostTypes::QUIZ !== $post->post_type',
        ];

        foreach ($checks as $relative => $needle) {
            $contents = (string) file_get_contents($root . '/' . $relative);
            $this->assertStringContainsString($needle, $contents, $relative . ' findById must enforce post_type');
        }

        $quizRepo = (string) file_get_contents($root . '/src/Infrastructure/Database/Repository/WpPostQuizRepository.php');
        $this->assertStringContainsString('p.post_type = %s', $quizRepo);
        $this->assertStringContainsString('PostTypes::QUESTION', $quizRepo);
    }

    /**
     * Allowlisted exit is only the ABSPATH guard. Allowlisted echo is only the plugin-row notice.
     */
    private function allowlistStillSafe(string $relative, string $label, string $contents): bool
    {
        if ('exit/die' === $label) {
            $withoutGuard = preg_replace("/defined\(\s*'ABSPATH'\s*\)\s*\|\|\s*exit;/", '', $contents);

            return is_string($withoutGuard) && !preg_match('/\b(exit|die)\b/', $withoutGuard);
        }

        if ('echo/print' === $label) {
            return 'src/Infrastructure/Ai/McpAdapterNotice.php' === $relative
                && !preg_match('/\bprint\b/', $contents);
        }

        return false;
    }

    /** @return iterable<string> */
    private function phpFilesIn(string $dir): iterable
    {
        if (!is_dir($dir)) {
            return [];
        }

        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));

        foreach ($it as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }
}
