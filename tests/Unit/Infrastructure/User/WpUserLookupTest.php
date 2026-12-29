<?php
declare(strict_types=1);

namespace {
	if ( ! function_exists( 'current_user_can' ) ) {
		/**
		 * @param string $capability Capability name.
		 */
		function current_user_can( $capability ): bool {
			return ! empty( $GLOBALS['mintlms_test_caps'][ (string) $capability ] );
		}
	}

	if ( ! function_exists( 'get_role' ) ) {
		/**
		 * @param string $role Role slug.
		 * @return object|null
		 */
		function get_role( $role ) {
			unset( $role );
			return null;
		}
	}

	if ( ! function_exists( 'is_email' ) ) {
		/**
		 * @param string $email Email address.
		 * @return string|false
		 */
		function is_email( $email ) {
			return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? (string) $email : false;
		}
	}

	if ( ! function_exists( 'sanitize_email' ) ) {
		/**
		 * @param string $email Email address.
		 */
		function sanitize_email( $email ): string {
			return (string) $email;
		}
	}

	if ( ! function_exists( 'get_user_by' ) ) {
		/**
		 * @param string $field Field name.
		 * @param string $value Field value.
		 * @return \WP_User|false
		 */
		function get_user_by( $field, $value ) {
			unset( $field, $value );
			return $GLOBALS['mintlms_test_user_by_email'] ?? false;
		}
	}

	if ( ! class_exists( 'WP_User' ) ) {
		class WP_User {
			public int $ID = 0;
			public string $user_email = '';
			public string $display_name = '';
			/** @var list<string> */
			public array $roles = array();
		}
	}

	if ( ! class_exists( 'WP_User_Query' ) ) {
		class WP_User_Query {
			/** @var array<string, mixed> */
			public static array $last_args = array();

			/**
			 * @param array<string, mixed> $args Query args.
			 */
			public function __construct( array $args ) {
				self::$last_args = $args;
			}

			/**
			 * @return list<object>
			 */
			public function get_results(): array {
				return array();
			}

			public function get_total(): int {
				return 0;
			}
		}
	}
}

namespace MintLMS\Tests\Unit\Infrastructure\User {

	use MintLMS\Infrastructure\User\WpUserLookup;
	use PHPUnit\Framework\TestCase;

	final class WpUserLookupTest extends TestCase {

		protected function setUp(): void {
			$GLOBALS['mintlms_test_caps']          = array();
			$GLOBALS['mintlms_test_user_by_email'] = null;
			\WP_User_Query::$last_args             = array();
		}

		public function test_unsearched_enroll_list_is_empty_without_list_users(): void {
			$lookup = new WpUserLookup();
			$result = $lookup->listEnrollCandidates( 1, 100, '' );

			$this->assertSame( array(), $result['users'] );
			$this->assertSame( 0, $result['total'] );
			$this->assertSame( array(), \WP_User_Query::$last_args );
		}

		public function test_unsearched_enroll_list_queries_learner_roles_with_list_users(): void {
			$GLOBALS['mintlms_test_caps']['list_users'] = true;

			$lookup = new WpUserLookup();
			$lookup->listEnrollCandidates( 1, 100, '' );

			$this->assertSame(
				array( 'mintlms_student', 'subscriber' ),
				\WP_User_Query::$last_args['role__in'] ?? null
			);
		}

		public function test_partial_search_omits_email_column_without_list_users(): void {
			$lookup = new WpUserLookup();
			$lookup->listEnrollCandidates( 1, 100, 'ali' );

			$this->assertSame(
				array( 'ID', 'user_login', 'user_nicename', 'display_name' ),
				\WP_User_Query::$last_args['search_columns'] ?? null
			);
		}

		public function test_exact_email_returns_one_learner_without_list_users(): void {
			$user               = new \WP_User();
			$user->ID           = 44;
			$user->user_email   = 'learner@example.com';
			$user->display_name = 'Learner';
			$user->roles        = array( 'subscriber' );
			$GLOBALS['mintlms_test_user_by_email'] = $user;

			$lookup = new WpUserLookup();
			$result = $lookup->listEnrollCandidates( 1, 100, 'learner@example.com' );

			$this->assertSame( array(), \WP_User_Query::$last_args );
			$this->assertCount( 1, $result['users'] );
			$this->assertSame( 44, $result['users'][0]['id'] );
			$this->assertSame( 'learner@example.com', $result['users'][0]['email'] );
		}
	}
}
