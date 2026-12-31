<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Infrastructure;

use MintLMS\Infrastructure\Capability\Roles;
use PHPUnit\Framework\TestCase;

final class EssayUploadCapabilityTest extends TestCase {

	public function test_students_can_upload_essays_without_media_library_access(): void {
		$caps = Roles::studentCaps();

		$this->assertTrue( ! empty( $caps[ Roles::CAP_UPLOAD_ESSAY ] ) );
		$this->assertArrayNotHasKey( 'upload_files', $caps );
	}

	public function test_staff_roles_keep_essay_upload_and_media_caps(): void {
		$this->assertTrue( ! empty( Roles::instructorCaps()[ Roles::CAP_UPLOAD_ESSAY ] ) );
		$this->assertTrue( ! empty( Roles::instructorCaps()['upload_files'] ) );
		$this->assertTrue( ! empty( Roles::managerCaps()[ Roles::CAP_UPLOAD_ESSAY ] ) );
		$this->assertTrue( ! empty( Roles::administratorCaps()[ Roles::CAP_UPLOAD_ESSAY ] ) );
	}
}
