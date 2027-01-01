<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Application;

use MintLMS\Application\Certificate\CertificateDefaults;
use MintLMS\Infrastructure\Database\Migration\Migration_015_CertificateDesigner;
use PHPUnit\Framework\TestCase;

final class CertificateMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['mintlms_test_options'] = array();
        $GLOBALS['mintlms_test_dbdelta'] = array();
    }

    public function test_untouched_default_becomes_classic_design(): void
    {
        $GLOBALS['mintlms_test_options'][ CertificateDefaults::LEGACY_OPTION ] = CertificateDefaults::migrationDefaultTemplate();

        ( new Migration_015_CertificateDesigner() )->up( $this->wpdb() );

        $settings = $GLOBALS['mintlms_test_options'][ CertificateDefaults::OPTION ];
        $this->assertIsArray( $settings );
        $this->assertSame( 'design', $settings['mode'] );
        $this->assertSame( 'classic', $settings['design'] );
        $this->assertStringContainsString( 'mintlms_certificates', (string) ( $GLOBALS['mintlms_test_dbdelta'][0] ?? '' ) );
    }

    public function test_edited_template_is_kept_exactly_in_custom_mode(): void
    {
        $edited = CertificateDefaults::migrationDefaultTemplate() . '<p>Edited by the site owner.</p>';
        $GLOBALS['mintlms_test_options'][ CertificateDefaults::LEGACY_OPTION ] = $edited;

        ( new Migration_015_CertificateDesigner() )->up( $this->wpdb() );

        $settings = $GLOBALS['mintlms_test_options'][ CertificateDefaults::OPTION ];
        $this->assertIsArray( $settings );
        $this->assertSame( 'custom', $settings['mode'] );
        $this->assertSame( $edited, $settings['custom_html'] );
        $this->assertSame( $edited, $GLOBALS['mintlms_test_options'][ CertificateDefaults::LEGACY_OPTION ] );
    }

    public function test_existing_designer_settings_are_not_overwritten(): void
    {
        $existing = CertificateDefaults::settings();
        $existing['title'] = 'Already saved';
        $GLOBALS['mintlms_test_options'][ CertificateDefaults::OPTION ] = $existing;
        $GLOBALS['mintlms_test_options'][ CertificateDefaults::LEGACY_OPTION ] = CertificateDefaults::migrationDefaultTemplate();

        ( new Migration_015_CertificateDesigner() )->up( $this->wpdb() );

        $this->assertSame( $existing, $GLOBALS['mintlms_test_options'][ CertificateDefaults::OPTION ] );
    }

    private function wpdb(): \wpdb
    {
        return new class() extends \wpdb {
            public $prefix = 'wp_';

            public function get_charset_collate(): string
            {
                return '';
            }
        };
    }
}
