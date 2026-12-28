<?php
declare(strict_types=1);

namespace {
	if ( ! defined( 'MINTLMS_URL' ) ) {
		define( 'MINTLMS_URL', 'https://example.test/wp-content/plugins/mint-lms/' );
	}

	if ( ! defined( 'MINTLMS_VERSION' ) ) {
		define( 'MINTLMS_VERSION', '1.1.156' );
	}

	if ( ! function_exists( 'wp_unslash' ) ) {
		/**
		 * @param mixed $value Value to unslash.
		 * @return mixed
		 */
		function wp_unslash( $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			return $value;
		}
	}

	if ( ! function_exists( 'get_current_screen' ) ) {
		/**
		 * @return object|null
		 */
		function get_current_screen() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			return $GLOBALS['mintlms_test_screen'] ?? null;
		}
	}

	if ( ! function_exists( 'admin_url' ) ) {
		/**
		 * @param string $path Path relative to wp-admin.
		 */
		function admin_url( $path = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
		}
	}

	if ( ! function_exists( 'wp_create_nonce' ) ) {
		/**
		 * @param int|string $action Nonce action.
		 */
		function wp_create_nonce( $action = -1 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			$GLOBALS['mintlms_test_nonce_actions'][] = (string) $action;
			return 'nonce-' . (string) $action;
		}
	}

	if ( ! function_exists( 'wp_nonce_url' ) ) {
		/**
		 * WordPress returns an HTML-escaped URL. The localized builder URLs must not use this.
		 *
		 * @param string     $actionurl URL to add nonce action.
		 * @param int|string $action    Nonce action name.
		 * @param string     $name      Nonce name.
		 */
		function wp_nonce_url( $actionurl, $action = -1, $name = '_wpnonce' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			$actionurl = str_replace( '&amp;', '&', (string) $actionurl );
			return esc_html( add_query_arg( $name, wp_create_nonce( $action ), $actionurl ) );
		}
	}

	if ( ! function_exists( 'wp_enqueue_script' ) ) {
		/**
		 * @param mixed ...$args Unused enqueue args.
		 */
		function wp_enqueue_script( ...$args ): void { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			unset( $args );
		}
	}

	if ( ! function_exists( 'wp_localize_script' ) ) {
		/**
		 * @param string               $handle      Script handle.
		 * @param string               $object_name JS object name.
		 * @param array<string, mixed> $l10n        Data for JS.
		 */
		function wp_localize_script( $handle, $object_name, $l10n ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			$GLOBALS['mintlms_test_localized'] = array(
				'handle'      => (string) $handle,
				'object_name' => (string) $object_name,
				'l10n'        => $l10n,
			);
			return true;
		}
	}
}

namespace MintLMS\Tests\Unit\Infrastructure\Admin {

	use MintLMS\Infrastructure\Admin\NativeEditorSaveGuard;
	use MintLMS\Infrastructure\PostType\PostTypes;
	use PHPUnit\Framework\TestCase;

	final class NativeEditorSaveGuardTest extends TestCase
	{
		protected function setUp(): void
		{
			$GLOBALS['mintlms_test_screen']        = (object) array( 'post_type' => PostTypes::QUIZ );
			$GLOBALS['mintlms_test_nonce_actions'] = array();
			$GLOBALS['mintlms_test_localized']     = array();
			$_GET                                  = array();
			unset( $_COOKIE[ \MintLMS\Infrastructure\Admin\MintBuilderReturnContext::COOKIE_NAME ] );
		}

		public function test_localized_builder_urls_keep_raw_query_parameters(): void
		{
			( new NativeEditorSaveGuard() )->enqueueBlockEditorGuard();

			$l10n = $GLOBALS['mintlms_test_localized']['l10n'] ?? array();
			$this->assertIsArray( $l10n );
			$this->assertArrayHasKey( 'builderUrls', $l10n );

			$urls = $l10n['builderUrls'];
			$this->assertIsArray( $urls );

			$quizUrl     = (string) ( $urls[ PostTypes::QUIZ ] ?? '' );
			$questionUrl = (string) ( $urls[ PostTypes::QUESTION ] ?? '' );

			$this->assertStringNotContainsString( '&amp;', $quizUrl );
			$this->assertStringNotContainsString( '&amp;', $questionUrl );

			$quizQuery = $this->queryAfterId( $quizUrl, '529' );
			$this->assertSame( '529', $quizQuery['quiz_id'] ?? null );
			$this->assertSame( 'nonce-mintlms_builder_edit_quiz', $quizQuery['_wpnonce'] ?? null );
			$this->assertArrayNotHasKey( 'amp;quiz_id', $quizQuery );
			$this->assertArrayNotHasKey( 'amp;_wpnonce', $quizQuery );

			$questionQuery = $this->queryAfterId( $questionUrl, '586' );
			$this->assertSame( '586', $questionQuery['question_id'] ?? null );
			$this->assertSame( 'nonce-mintlms_builder_ensure_question', $questionQuery['_wpnonce'] ?? null );
			$this->assertArrayNotHasKey( 'amp;question_id', $questionQuery );
			$this->assertArrayNotHasKey( 'amp;_wpnonce', $questionQuery );

			$this->assertContains( 'mintlms_builder_edit_quiz', $GLOBALS['mintlms_test_nonce_actions'] );
			$this->assertContains( 'mintlms_builder_ensure_question', $GLOBALS['mintlms_test_nonce_actions'] );
		}

		/**
		 * @return array<string, string>
		 */
		private function queryAfterId( string $template, string $id ): array
		{
			$url   = str_replace( '__ID__', $id, $template );
			$query = array();
			parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

			$normalized = array();
			foreach ( $query as $key => $value ) {
				$normalized[ (string) $key ] = (string) $value;
			}

			return $normalized;
		}
	}
}
