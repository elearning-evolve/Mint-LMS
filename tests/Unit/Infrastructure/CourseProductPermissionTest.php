<?php
declare(strict_types=1);

namespace {
	if ( ! function_exists( 'user_can' ) ) {
		/**
		 * @param int    $userId     User ID.
		 * @param string $capability Capability name.
		 * @param mixed  ...$args    Extra capability args.
		 */
		function user_can( $userId, $capability, ...$args ): bool { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			unset( $args );
			$caps = $GLOBALS['mintlms_test_user_caps'][ (int) $userId ] ?? array();

			return ! empty( $caps[ (string) $capability ] );
		}
	}
}

namespace MintLMS\Tests\Unit\Infrastructure {

use MintLMS\Domain\Course\CourseRepositoryInterface;
use MintLMS\Infrastructure\WooCommerce\CourseProductSync;
use MintLMS\Infrastructure\WooCommerce\ProductMeta;
use PHPUnit\Framework\TestCase;

final class CourseProductPermissionTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['mintlms_test_user_caps'] );
		parent::tearDown();
	}

	public function test_course_editor_without_product_caps_cannot_create_a_product(): void {
		$GLOBALS['mintlms_test_user_caps'][5] = array(
			'edit_mintlms_courses' => true,
		);

		$sync = $this->sync();

		$this->assertFalse( $sync->actorCanWriteCourseProduct( 5, 0 ) );
	}

	public function test_product_editor_can_create_a_published_product(): void {
		$GLOBALS['mintlms_test_user_caps'][1] = array(
			'edit_products'    => true,
			'publish_products' => true,
		);

		$sync = $this->sync();

		$this->assertTrue( $sync->actorCanWriteCourseProduct( 1, 0 ) );
	}

	public function test_updating_a_linked_product_requires_edit_product(): void {
		$GLOBALS['mintlms_test_user_caps'][5] = array(
			'edit_mintlms_courses' => true,
			'edit_products'        => true,
			'publish_products'     => true,
		);
		$GLOBALS['mintlms_test_user_caps'][1] = array(
			'edit_product' => true,
		);

		$sync = $this->sync();

		$this->assertFalse( $sync->actorCanWriteCourseProduct( 5, 44 ) );
		$this->assertTrue( $sync->actorCanWriteCourseProduct( 1, 44 ) );
	}

	private function sync(): CourseProductSync {
		$courses = $this->createMock( CourseRepositoryInterface::class );

		return new CourseProductSync( $courses, new ProductMeta() );
	}
}

}
