<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Infrastructure\Security\OutputKses;
use PHPUnit\Framework\TestCase;

final class OutputKsesTest extends TestCase
{
	public function test_same_site_links_with_and_without_www_stay_in_the_same_tab(): void {
		$bare = OutputKses::studentRichText( '<p><a href="https://example.com/lesson">Lesson</a></p>' );
		$www  = OutputKses::studentRichText( '<p><a href="https://www.example.com/lesson">Lesson</a></p>' );

		$this->assertStringNotContainsString( 'target="_blank"', $bare );
		$this->assertStringNotContainsString( 'mint-ext-link', $bare );
		$this->assertStringNotContainsString( 'target="_blank"', $www );
		$this->assertStringNotContainsString( 'mint-ext-link', $www );
	}

	public function test_other_domain_links_open_in_a_new_tab(): void {
		$html = OutputKses::studentRichText( '<p><a href="https://other.test/page">Other</a></p>' );

		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $html );
		$this->assertStringContainsString( 'mint-ext-link', $html );
		$this->assertStringContainsString( 'aria-describedby="mint-lms-ext-link-note"', $html );
		$this->assertStringNotContainsString( 'mint-sr-only', $html );
		$this->assertStringNotContainsString( '(opens in a new tab)', $html );
	}

	public function test_student_rich_text_does_not_use_domdocument(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 3 ) . '/src/Infrastructure/Security/OutputKses.php' );

		$this->assertStringNotContainsString( 'DOMDocument', $source );
		$this->assertStringContainsString( 'WP_HTML_Tag_Processor', $source );

		$html = OutputKses::studentRichText( '<p><a href="https://other.test/page">Other</a></p>' );
		$this->assertStringContainsString( 'mint-ext-link', $html );
	}
}
