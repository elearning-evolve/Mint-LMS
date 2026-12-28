<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Infrastructure\WooCommerce\EnrollmentBridge;
use PHPUnit\Framework\TestCase;

final class WooCommerceMissingCourseTest extends TestCase
{
	public function test_purchase_of_a_missing_course_is_skipped(): void
	{
		$bridge = new EnrollmentBridge();

		$this->assertNull( $bridge->enrollUser( 5, 999999, 9001, 44 ) );
	}
}
