<?php
declare(strict_types=1);

namespace MintLMS\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Architecture boundaries for Domain / Application / Http.
 *
 * Note: until 1.0.536, Composer autoload of src/Api/V1/functions.php used
 * `defined( 'ABSPATH' ) || exit`, so `composer arch` often exited 0 without
 * running these tests. After that guard was fixed, these known legacy
 * violations surfaced. They are allowlisted so CI stays honest about *new*
 * debt; remove entries as files are cleaned up.
 *
 * `defined( 'ABSPATH' ) || exit` is allowed in every plugin PHP file (wp.org
 * direct-access guard). It is not treated as WordPress API coupling.
 */
final class LayerBoundaryTest extends TestCase
{
    private const PURE_DIRS = ['Domain', 'Application'];

    private const FORBIDDEN_PATTERNS = [
        '/\$wpdb\b/'                        => '$wpdb',
        '/\bwp_[a-z_]+\s*\(/'               => 'wp_* function',
        '/\b(get|update|add|delete)_option\s*\(/' => '*_option()',
        '/\b(add|do)_action\s*\(/'          => 'add_action/do_action',
        '/\b(add|apply)_filters?\s*\(/'     => 'add_filter/apply_filters',
        '/\bcurrent_user_can\s*\(/'         => 'current_user_can()',
        '/\bget_current_user_id\s*\(/'      => 'get_current_user_id()',
        '/\b(esc_html|esc_attr|esc_url)\s*\(/' => 'esc_* function',
        '/\bsanitize_[a-z_]+\s*\(/'         => 'sanitize_* function',
        '/\bis_admin\s*\(/'                 => 'is_admin()',
        '/\bWP_[A-Z][A-Za-z_]*/'            => 'WP_* class',
        '/\b__\s*\(\s*[\'"]/'               => '__() translation',
        '/\b_n\s*\(/'                       => '_n() translation',
        '/\bget_userdata\s*\(/'             => 'get_userdata()',
        '/\besc_html__\s*\(/'               => 'esc_html__()',
        '/\bplugin_dir_(path|url)\s*\(/'    => 'plugin_dir_*',
    ];

    /**
     * Application must not read or write post status/meta directly.
     *
     * @var array<string, string>
     */
    private const APPLICATION_POST_API_PATTERNS = [
        '/\bget_post_status\s*\(/'   => 'get_post_status',
        '/\bget_post_meta\s*\(/'     => 'get_post_meta',
        '/\bupdate_post_meta\s*\(/'  => 'update_post_meta',
        '/\bdelete_post_meta\s*\(/'  => 'delete_post_meta',
    ];

    /**
     * Existing Application files that already call post meta APIs.
     * Count cannot grow: a new file or a new function on these files fails.
     *
     * @var list<string>
     */
    private const KNOWN_APPLICATION_POST_API = [
        'tests/Architecture/../../src/Application/Progress/ProgressService.php:get_post_meta',
        'tests/Architecture/../../src/Application/Progress/ProgressService.php:update_post_meta',
    ];

    /**
     * Legacy WP coupling already present when arch tests started actually running.
     * Paths are relative to the repo root (same format as failure messages).
     *
     * @var list<string>
     */
    private const KNOWN_PURE_LAYER_VIOLATIONS = [
        'tests/Architecture/../../src/Application/Quiz/QuizService.php uses __() translation',
        'tests/Architecture/../../src/Application/Lesson/LessonService.php uses __() translation',
        'tests/Architecture/../../src/Application/Enrollment/EnrollmentService.php uses WP_* class',
        'tests/Architecture/../../src/Application/Enrollment/EnrollmentService.php uses __() translation',
        'tests/Architecture/../../src/Application/Enrollment/EnrollmentService.php uses get_userdata()',
        'tests/Architecture/../../src/Application/Admin/SampleCourseSeeder.php uses $wpdb',
        'tests/Architecture/../../src/Application/Admin/SampleCourseSeeder.php uses __() translation',
        'tests/Architecture/../../src/Application/Admin/SampleCourseSeeder.php uses esc_html__()',
        'tests/Architecture/../../src/Application/Admin/CreatorDashboardService.php uses __() translation',
        'tests/Architecture/../../src/Application/Ai/AiDraftContentService.php uses wp_* function',
        'tests/Architecture/../../src/Application/Student/StudentExperienceService.php uses wp_* function',
        'tests/Architecture/../../src/Application/Student/StudentExperienceService.php uses WP_* class',
        'tests/Architecture/../../src/Application/Student/StudentExperienceService.php uses __() translation',
        'tests/Architecture/../../src/Application/Student/StudentExperienceService.php uses get_userdata()',
        'tests/Architecture/../../src/Application/Progress/ProgressService.php uses add_action/do_action',
        'tests/Architecture/../../src/Application/Progress/ProgressService.php uses sanitize_* function',
    ];

    /** @var list<string> */
    private const KNOWN_APPLICATION_INFRA_IMPORTS = [
        'SampleCourseSeeder.php imports MintLMS\Infrastructure',
    ];

    /** @var list<string> */
    private const KNOWN_CONTROLLER_PERSISTENCE = [
        'ContentPostListController.php uses $wpdb directly',
        'AdminSearchController.php uses $wpdb directly',
    ];

    /** Application must not call get_post_status or post meta APIs, beyond the frozen allowlist. */
    public function test_application_does_not_call_post_status_or_meta_apis(): void
    {
        $violations = [];

        foreach ($this->phpFilesIn(__DIR__ . '/../../src/Application') as $file) {
            $contents = (string) file_get_contents($file);
            $relative = str_replace(dirname(__DIR__, 2) . '/', '', $file);

            foreach (self::APPLICATION_POST_API_PATTERNS as $pattern => $label) {
                if (!preg_match($pattern, $contents)) {
                    continue;
                }

                $entry = $relative . ':' . $label;
                if (in_array($entry, self::KNOWN_APPLICATION_POST_API, true)) {
                    continue;
                }

                $violations[] = $entry;
            }
        }

        $quizService = (string) file_get_contents(__DIR__ . '/../../src/Application/Quiz/QuizService.php');
        $this->assertDoesNotMatchRegularExpression('/\bget_post_status\s*\(/', $quizService);
        $this->assertDoesNotMatchRegularExpression('/\bfunction_exists\s*\(/', $quizService);

        $this->assertSame([], $violations, "Application post API boundary violated:\n" . implode("\n", $violations));
    }

    /** Domain and Application must contain zero WordPress symbols (beyond allowlist). */
    public function test_pure_layers_contain_no_wordpress_code(): void
    {
        $violations = [];

        foreach (self::PURE_DIRS as $dir) {
            foreach ($this->phpFilesIn(__DIR__ . '/../../src/' . $dir) as $file) {
                $contents = file_get_contents($file);

                foreach (self::FORBIDDEN_PATTERNS as $pattern => $label) {
                    if (preg_match($pattern, $contents)) {
                        $violations[] = sprintf(
                            '%s uses %s',
                            str_replace(dirname(__DIR__, 2) . '/', '', $file),
                            $label
                        );
                    }
                }
            }
        }

        $new = array_values(array_diff($violations, self::KNOWN_PURE_LAYER_VIOLATIONS));

        $this->assertSame([], $new, sprintf(
            "Layer boundary violated. Domain and Application must never touch WordPress.\n" .
            "Move this into src/Infrastructure/ behind an interface.\n\n%s",
            implode("\n", $new)
        ));
    }

    /** Domain must not depend on Application, Infrastructure or Http. */
    public function test_domain_does_not_depend_on_outer_layers(): void
    {
        $violations = [];

        foreach ($this->phpFilesIn(__DIR__ . '/../../src/Domain') as $file) {
            $contents = file_get_contents($file);
            foreach (['Application', 'Infrastructure', 'Http', 'Api', 'Frontend'] as $outer) {
                if (preg_match('/use\s+MintLMS\\\\' . $outer . '\\\\/', $contents)) {
                    $violations[] = basename($file) . ' imports MintLMS\\' . $outer;
                }
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /**
     * Fully qualified Infrastructure references in Application, counted per file.
     * A file may not exceed its baseline, and a new file may not appear.
     *
     * @var array<string, int>
     */
    private const KNOWN_APPLICATION_INFRA_FQCN_COUNTS = [
        'StudentExperienceService.php' => 2,
        'LessonService.php'            => 2,
    ];

    /** Application must not add fully qualified Infrastructure references beyond the count baseline. */
    public function test_application_does_not_reference_infrastructure_fqcn(): void
    {
        $violations = [];

        foreach ($this->phpFilesIn(__DIR__ . '/../../src/Application') as $file) {
            $contents = file_get_contents($file);
            if (!is_string($contents)) {
                continue;
            }

            $count = substr_count($contents, '\\MintLMS\\Infrastructure\\');
            if (0 === $count) {
                continue;
            }

            $basename = basename($file);
            $baseline = self::KNOWN_APPLICATION_INFRA_FQCN_COUNTS[$basename] ?? 0;
            if ($count > $baseline) {
                $violations[] = sprintf(
                    '%s has %d \\MintLMS\\Infrastructure\\ references; baseline is %d',
                    $basename,
                    $count,
                    $baseline
                );
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /** Application must not depend on Infrastructure or Http (beyond allowlist). */
    public function test_application_does_not_depend_on_infrastructure(): void
    {
        $violations = [];

        foreach ($this->phpFilesIn(__DIR__ . '/../../src/Application') as $file) {
            $contents = file_get_contents($file);
            foreach (['Infrastructure', 'Http', 'Frontend'] as $outer) {
                if (preg_match('/use\s+MintLMS\\\\' . $outer . '\\\\/', $contents)) {
                    $violations[] = basename($file) . ' imports MintLMS\\' . $outer;
                }
            }
        }

        $new = array_values(array_diff($violations, self::KNOWN_APPLICATION_INFRA_IMPORTS));

        $this->assertSame([], $new, implode("\n", $new));
    }

    /** REST controllers stay thin: no direct repository or $wpdb use (beyond allowlist). */
    public function test_controllers_do_not_touch_persistence(): void
    {
        $violations = [];

        foreach ($this->phpFilesIn(__DIR__ . '/../../src/Http') as $file) {
            $contents = file_get_contents($file);
            if (preg_match('/\$wpdb\b/', $contents)) {
                $violations[] = basename($file) . ' uses $wpdb directly';
            }
            if (preg_match('/use\s+MintLMS\\\\Infrastructure\\\\Database\\\\Repository/', $contents)) {
                $violations[] = basename($file) . ' imports a concrete repository';
            }
        }

        $new = array_values(array_diff($violations, self::KNOWN_CONTROLLER_PERSISTENCE));

        $this->assertSame([], $new, implode("\n", $new));
    }

    /** Every REST route must declare a real permission_callback. */
    public function test_no_open_rest_routes(): void
    {
        $violations = [];

        foreach ($this->phpFilesIn(__DIR__ . '/../../src/Http') as $file) {
            $contents = file_get_contents($file);
            if (str_contains($contents, '__return_true')) {
                $violations[] = basename($file) . ' uses __return_true as a permission_callback';
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /** Only the agreed prefixes appear in table names. */
    public function test_tables_use_the_agreed_prefix(): void
    {
        $violations = [];

        foreach ($this->phpFilesIn(__DIR__ . '/../../src') as $file) {
            $contents = file_get_contents($file);
            if (preg_match('/\$wpdb->prefix\s*\.\s*[\'"](?!mintlms_)/', $contents)) {
                $violations[] = basename($file) . ' builds a table name without the mintlms_ prefix';
            }
        }

        $this->assertSame([], $violations, implode("\n", $violations));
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
