<?php
declare(strict_types=1);

namespace MintLMS\Tests\Unit\Rest {

	use MintLMS\Http\Rest\Controller\EnrollmentController;
	use PHPUnit\Framework\TestCase;
	use ReflectionMethod;
	use WP_User;

	final class EnrollmentResponseEmailTest extends TestCase {

		protected function tearDown(): void {
			unset( $GLOBALS['mintlms_test_caps'] );
			parent::tearDown();
		}

		public function test_enroll_response_hides_another_users_email_without_list_users(): void {
			$GLOBALS['mintlms_test_caps'] = array();

			$this->assertSame( '', $this->responseEmail( 5, 9, 'learner@example.com' ) );
		}

		public function test_enroll_response_shows_email_for_list_users(): void {
			$GLOBALS['mintlms_test_caps'] = array( 'list_users' => true );

			$this->assertSame( 'learner@example.com', $this->responseEmail( 5, 9, 'learner@example.com' ) );
		}

		public function test_enroll_response_shows_email_for_self(): void {
			$GLOBALS['mintlms_test_caps'] = array();

			$this->assertSame( 'learner@example.com', $this->responseEmail( 9, 9, 'learner@example.com' ) );
		}

		private function responseEmail( int $actorUserId, int $targetUserId, string $email ): string {
			$controller = ( new \ReflectionClass( EnrollmentController::class ) )->newInstanceWithoutConstructor();
			$user               = new WP_User();
			$user->ID           = $targetUserId;
			$user->user_email   = $email;
			$user->display_name = 'Learner';

			$method = new ReflectionMethod( EnrollmentController::class, 'enrollResponseEmail' );
			$method->setAccessible( true );

			return (string) $method->invoke( $controller, $actorUserId, $targetUserId, $user );
		}
	}
}
