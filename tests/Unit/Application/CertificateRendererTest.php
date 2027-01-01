<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Certificate\CertificateDefaults;
use MintLMS\Infrastructure\Certificate\CertificateRenderer;
use PHPUnit\Framework\TestCase;

final class CertificateRendererTest extends TestCase
{
    /**
     * @dataProvider designs
     */
    public function test_each_design_renders_student_fields(string $design): void
    {
        $renderer = new CertificateRenderer(dirname(__DIR__, 3) . '/');
        $settings = CertificateDefaults::settings();
        $settings['design'] = $design;
        $settings['title'] = 'Certificate of Completion';
        $settings['signed_by'] = 'Jordan Hale';

        $html = $renderer->render(
            $settings,
            array(
                'student_name' => 'Alex Rivera',
                'course_name' => 'Sample Course',
                'completion_date' => 'January 1, 2027',
                'certificate_id' => 'ABC123',
            )
        );

        $this->assertStringContainsString('mint-cert--' . $design, $html);
        $this->assertStringContainsString('Alex Rivera', $html);
        $this->assertStringContainsString('Sample Course', $html);
        $this->assertStringContainsString('January 1, 2027', $html);
        $this->assertStringContainsString('ABC123', $html);
        $this->assertStringContainsString('Jordan Hale', $html);
        $this->assertStringNotContainsString('display:flex', $html);
        $this->assertStringNotContainsString('display:grid', $html);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function designs(): array
    {
        return array(
            array('classic'),
            array('modern'),
            array('minimal'),
            array('bold'),
        );
    }
}
