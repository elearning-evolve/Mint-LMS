<?php
declare(strict_types=1);

/**
 * PHPUnit bootstrap — stub minimal WordPress APIs for unit/architecture tests.
 *
 * @package MintLMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/../vendor/autoload.php';
$mintlms_test_prefixed = __DIR__ . '/../vendor-prefixed/autoload.php';
if ( is_readable( $mintlms_test_prefixed ) ) {
	require_once $mintlms_test_prefixed;
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * @param string $hook_name Filter name.
	 * @param mixed  $value     Unfiltered value.
	 * @param mixed  ...$args   Extra args.
	 * @return mixed
	 */
	function apply_filters( $hook_name, $value, ...$args ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$callbacks = $GLOBALS['mintlms_test_filters'][ $hook_name ] ?? array();
		foreach ( $callbacks as $callback ) {
			$value = $callback( $value, ...$args );
		}

		return $value;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * @param callable $callback Callback.
	 */
	function add_filter( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $priority, $accepted_args );
		$GLOBALS['mintlms_test_filters'][ $hook_name ][] = $callback;

		return true;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook_name, ...$args ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$callbacks = $GLOBALS['mintlms_test_actions'][ $hook_name ] ?? array();
		foreach ( $callbacks as $callback ) {
			$callback( ...$args );
		}
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * @param callable $callback Callback.
	 */
	function add_action( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $priority, $accepted_args );
		$GLOBALS['mintlms_test_actions'][ $hook_name ][] = $callback;

		return true;
	}
}

if ( ! function_exists( 'has_action' ) ) {
	/**
	 * @param string        $hook_name Hook name.
	 * @param callable|false $callback Optional callback.
	 * @return int|false
	 */
	function has_action( $hook_name, $callback = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $callback );
		$callbacks = $GLOBALS['mintlms_test_actions'][ $hook_name ] ?? array();

		return empty( $callbacks ) ? false : 10;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
		/** @var string */
		private $code;

		/** @var string */
		private $message;

		/** @var mixed */
		private $data;

		/**
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Error data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * @param mixed $thing Value.
	 */
	function is_wp_error( $thing ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * @param mixed $default Default value.
	 * @return mixed
	 */
	function get_option( $option, $default = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		if ( isset( $GLOBALS['mintlms_test_options'][ $option ] ) ) {
			return $GLOBALS['mintlms_test_options'][ $option ];
		}

		if ( 'date_format' === $option ) {
			return 'F j, Y';
		}

		if ( 'time_format' === $option ) {
			return 'g:i A';
		}

		return $default;
	}

	/**
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param bool   $single  Whether to return a single value.
	 * @return mixed
	 */
	function get_user_meta( $user_id, $key = '', $single = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$store = $GLOBALS['mintlms_test_user_meta'][ (int) $user_id ][ (string) $key ] ?? '';
		if ( $single ) {
			return $store;
		}

		return '' === $store ? array() : array( $store );
	}

	/**
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Meta value.
	 */
	function update_user_meta( $user_id, $key, $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$GLOBALS['mintlms_test_user_meta'][ (int) $user_id ][ (string) $key ] = $value;

		return true;
	}

	/**
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 */
	function delete_user_meta( $user_id, $key ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $GLOBALS['mintlms_test_user_meta'][ (int) $user_id ][ (string) $key ] );

		return true;
	}

	/**
	 * @param int    $user_id User ID.
	 * @param string $cap     Capability.
	 */
	function user_can( $user_id, $cap ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$caps = $GLOBALS['mintlms_test_user_caps'][ (int) $user_id ] ?? array();

		return in_array( (string) $cap, $caps, true );
	}

	function wp_timezone() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return new DateTimeZone( 'UTC' );
	}
}

if ( ! function_exists( 'add_option' ) ) {
	/**
	 * @param mixed $value    Option value.
	 * @param mixed $deprecated Deprecated.
	 * @param mixed $autoload Autoload flag.
	 */
	function add_option( $option, $value = '', $deprecated = '', $autoload = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $deprecated, $autoload );
		if ( isset( $GLOBALS['mintlms_test_options'][ $option ] ) ) {
			return false;
		}

		$GLOBALS['mintlms_test_options'][ $option ] = $value;

		return true;
	}
}

if ( ! function_exists( 'dbDelta' ) ) {
	/**
	 * @param string $queries Schema SQL.
	 * @return array<int, string>
	 */
	function dbDelta( $queries = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$GLOBALS['mintlms_test_dbdelta'][] = (string) $queries;

		return array();
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * @param mixed $value    Option value.
	 * @param mixed $autoload Autoload flag.
	 */
	function update_option( $option, $value, $autoload = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $autoload );
		$GLOBALS['mintlms_test_options'][ $option ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $option ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $GLOBALS['mintlms_test_options'][ $option ] );

		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $transient ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $GLOBALS['mintlms_test_options'][ '_transient_' . $transient ] );
		unset( $GLOBALS['mintlms_test_options'][ '_transient_timeout_' . $transient ] );

		return true;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound,WordPress.WP.I18n.MissingTranslatorsComment
		unset( $domain );
		return (string) $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	/**
	 * @param string $single Singular form.
	 * @param string $plural Plural form.
	 * @param int    $number Count.
	 * @param string $domain Text domain.
	 */
	function _n( $single, $plural, $number, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound,WordPress.WP.I18n.MissingTranslatorsComment
		unset( $domain );
		return 1 === (int) $number ? (string) $single : (string) $plural;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound,WordPress.WP.I18n.MissingTranslatorsComment
		unset( $domain );
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return (string) $url;
	}
}

if ( ! function_exists( 'wp_check_invalid_utf8' ) ) {
	function wp_check_invalid_utf8( $text, $strip = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$text = (string) $text;
		if ( '' !== $text && 1 !== preg_match( '//u', $text ) ) {
			return $strip ? $text : '';
		}

		return $text;
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * @param mixed $maybeint Value to convert.
	 */
	function absint( $maybeint ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return is_string( $str ) ? trim( $str ) : '';
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return is_string( $str ) ? trim( $str ) : '';
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) ?? '' );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $string ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return strip_tags( (string) $string );
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $post_id, $meta_key, $meta_value = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $post_id, $meta_key, $meta_value );
		return true;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $post_id, $key = '', $single = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		if ( isset( $GLOBALS['mintlms_test_post_meta'] ) && is_array( $GLOBALS['mintlms_test_post_meta'] ) ) {
			$value = $GLOBALS['mintlms_test_post_meta'][ (int) $post_id ][ (string) $key ] ?? ( $single ? '' : array() );
			return $value;
		}
		unset( $post_id, $key );
		return $single ? '' : array();
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $post_id, $meta_key, $meta_value, $prev_value = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $prev_value );
		if ( isset( $GLOBALS['mintlms_test_post_meta'] ) && is_array( $GLOBALS['mintlms_test_post_meta'] ) ) {
			$GLOBALS['mintlms_test_post_meta'][ (int) $post_id ][ (string) $meta_key ] = $meta_value;
		}
		return true;
	}
}

if ( ! function_exists( 'get_post_status' ) ) {
	/**
	 * @param int|\WP_Post|null $post Post ID or object.
	 * @return string|false
	 */
	function get_post_status( $post = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		if ( isset( $GLOBALS['mintlms_test_post_status'] ) && is_array( $GLOBALS['mintlms_test_post_status'] ) ) {
			$id = is_numeric( $post ) ? (int) $post : 0;
			if ( isset( $GLOBALS['mintlms_test_post_status'][ $id ] ) ) {
				return (string) $GLOBALS['mintlms_test_post_status'][ $id ];
			}
		}

		return 'publish';
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post = null, $output = OBJECT, $filter = 'raw' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $post, $output, $filter );
		return null;
	}
}

if ( ! function_exists( 'get_post_thumbnail_id' ) ) {
	/**
	 * @param int|\WP_Post|null $post Post ID or object.
	 */
	function get_post_thumbnail_id( $post = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $post );
		return 0;
	}
}

if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	/**
	 * @param int          $attachment_id Attachment ID.
	 * @param string|array $size          Image size.
	 */
	function wp_get_attachment_image_url( $attachment_id, $size = 'thumbnail' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $attachment_id, $size );
		return false;
	}
}

if ( ! function_exists( '_prime_post_caches' ) ) {
	/**
	 * @param list<int> $ids Post IDs.
	 */
	function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $ids, $update_term_cache, $update_meta_cache );
	}
}

if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $user_id ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $user_id );
		return false;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * @param string $capability Capability name.
	 */
	function current_user_can( $capability ): bool { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return ! empty( $GLOBALS['mintlms_test_caps'][ (string) $capability ] );
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
		public int $ID            = 0;
		public string $user_email = '';
		public string $display_name = '';
		public string $user_login = '';
		public string $first_name = '';
		/** @var list<string> */
		public array $roles = array();
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	function wp_get_current_user() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$user               = new WP_User();
		$user->display_name = 'Student';
		$user->user_login   = 'student';
		$user->first_name   = 'Student';

		return $user;
	}
}

if ( ! function_exists( 'wp_date' ) ) {
	/**
	 * @param string $format Date format.
	 */
	function wp_date( $format, $timestamp = null, $timezone = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $timezone );
		$timestamp = null === $timestamp ? time() : (int) $timestamp;

		return gmdate( (string) $format, $timestamp );
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * @param string $path Optional path relative to home.
	 */
	function home_url( $path = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$path = is_string( $path ) ? $path : '';

		return 'http://example.com' . ( '' === $path || str_starts_with( $path, '/' ) ? $path : '/' . $path );
	}
}

if ( ! function_exists( 'site_url' ) ) {
	/**
	 * @param string $path Optional path relative to site.
	 */
	function site_url( $path = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$path = is_string( $path ) ? $path : '';

		return 'http://example.com' . ( '' === $path || str_starts_with( $path, '/' ) ? $path : '/' . $path );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	/**
	 * @param string $data HTML.
	 */
	function wp_kses_post( $data ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return (string) $data;
	}
}

if ( ! function_exists( 'wp_kses' ) ) {
	/**
	 * @param string               $content HTML.
	 * @param array<string, mixed> $allowed Allowed tags.
	 */
	function wp_kses( $content, $allowed ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $allowed );
		return (string) $content;
	}
}

if ( ! function_exists( 'wp_kses_allowed_html' ) ) {
	/**
	 * @param string $context Context.
	 * @return array<string, array<string, bool>>
	 */
	function wp_kses_allowed_html( $context = 'post' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $context );
		return array(
			'a'    => array(
				'href' => true,
			),
			'span' => array(),
		);
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	/**
	 * @param int|\WP_Post|null $post Post ID or object.
	 * @return string|false
	 */
	function get_permalink( $post = 0 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $post );

		return false;
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	/**
	 * Minimal query-arg helper for unit tests (not a full WP port).
	 *
	 * @param string|array<string, mixed> $key   Key or map of args.
	 * @param string                      $value Value when $key is a string.
	 * @param string|null                 $url   Base URL.
	 */
	function add_query_arg( $key, $value = '', $url = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		if ( null === $url ) {
			$url = home_url( '/' );
		}

		$args = is_array( $key ) ? $key : array( (string) $key => $value );
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) ) {
			$parts = array();
		}

		$query = array();
		if ( ! empty( $parts['query'] ) && is_string( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}

		foreach ( $args as $arg_key => $arg_value ) {
			$query[ (string) $arg_key ] = $arg_value;
		}

		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '';
		$host   = $parts['host'] ?? '';
		$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path   = $parts['path'] ?? '';
		$built  = $scheme . $host . $port . $path;
		$qs     = http_build_query( $query );

		return '' === $qs ? $built : $built . '?' . $qs;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * @param string $url       URL.
	 * @param int    $component Component.
	 * @return mixed
	 */
	function wp_parse_url( $url, $component = -1 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return parse_url( (string) $url, $component );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * @param mixed $data    Data to encode.
	 * @param int   $options JSON options.
	 * @return string|false
	 */
	function wp_json_encode( $data, $options = 0 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return json_encode( $data, $options ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}
}

if ( ! function_exists( 'wp_next_scheduled' ) ) {
	/**
	 * @param string            $hook Hook name.
	 * @param array<int, mixed> $args Event args.
	 * @return int|false
	 */
	function wp_next_scheduled( $hook, $args = array() ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$key = $hook . ':' . wp_json_encode( $args );

		return isset( $GLOBALS['mintlms_test_scheduled'][ $key ] ) ? (int) $GLOBALS['mintlms_test_scheduled'][ $key ] : false;
	}
}

if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	/**
	 * @param int               $timestamp Unix time.
	 * @param string            $hook      Hook name.
	 * @param array<int, mixed> $args      Event args.
	 */
	function wp_schedule_single_event( $timestamp, $hook, $args = array() ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$key = $hook . ':' . wp_json_encode( $args );
		$GLOBALS['mintlms_test_scheduled'][ $key ] = (int) $timestamp;
		$GLOBALS['mintlms_test_schedule_calls'][]  = array(
			'hook' => $hook,
			'args' => $args,
		);

		return true;
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * Minimal REST request for unit tests.
	 */
	class WP_REST_Request { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
		/** @var array<string, mixed> */
		private $params = array();

		/**
		 * @param string $key   Parameter name.
		 * @param mixed  $value Parameter value.
		 */
		public function set_param( $key, $value ) {
			$this->params[ (string) $key ] = $value;
		}

		/**
		 * @param string $key Parameter name.
		 * @return mixed
		 */
		public function get_param( $key ) {
			return $this->params[ (string) $key ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * Minimal REST response for unit tests.
	 */
	class WP_REST_Response { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
		/** @var mixed */
		private $data;

		/** @var int */
		private $status;

		/**
		 * @param mixed $data   Response body.
		 * @param int   $status HTTP status.
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = (int) $status;
		}

		/**
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}

		public function get_status(): int {
			return $this->status;
		}
	}
}

if ( ! class_exists( 'WP_Post' ) ) {
	/**
	 * Minimal post object for unit tests.
	 */
	class WP_Post { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
		/** @var int */
		public $ID = 0;

		/** @var string */
		public $post_type = '';
	}
}

if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

if ( ! class_exists( 'wpdb' ) ) {
	/**
	 * Minimal $wpdb stand-in for unit tests.
	 */
	class wpdb { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
		/** @var string */
		public $prefix = 'wp_';

		/** @var string */
		public $posts = 'wp_posts';

		/** @var string */
		public $postmeta = 'wp_postmeta';
	}
}

if ( ! class_exists( 'WP_Query' ) ) {
	/**
	 * Minimal query stand-in for unit tests.
	 */
	class WP_Query { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
		/** @var int */
		public $found_posts = 2;

		/**
		 * @param array<string, mixed> $args Query args.
		 */
		public function __construct( $args = array() ) {
			unset( $args );
			if ( ! isset( $GLOBALS['mintlms_test_wp_query_count'] ) ) {
				$GLOBALS['mintlms_test_wp_query_count'] = 0;
			}
			++$GLOBALS['mintlms_test_wp_query_count'];
		}
	}
}

if ( ! function_exists( '_doing_it_wrong' ) ) {
	/**
	 * @param string $function Function name.
	 * @param string $message  Message.
	 * @param string $version  Version.
	 */
	function _doing_it_wrong( $function, $message, $version ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $function, $message, $version );
	}
}

if ( ! function_exists( 'wp_kses_uri_attributes' ) ) {
	/**
	 * @return list<string>
	 */
	function wp_kses_uri_attributes() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return array( 'href', 'src' );
	}
}

if ( ! function_exists( 'wp_has_noncharacters' ) ) {
	/**
	 * @param string $text Text to check.
	 */
	function wp_has_noncharacters( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $text );
		return false;
	}
}

$mintlms_wp_includes = dirname( __DIR__, 4 ) . '/wp-includes';
$mintlms_html_api    = $mintlms_wp_includes . '/html-api';
if ( ! class_exists( 'WP_HTML_Tag_Processor' ) && is_readable( $mintlms_html_api . '/class-wp-html-tag-processor.php' ) ) {
	require_once $mintlms_wp_includes . '/class-wp-token-map.php';
	require_once $mintlms_html_api . '/html5-named-character-references.php';
	require_once $mintlms_html_api . '/class-wp-html-attribute-token.php';
	require_once $mintlms_html_api . '/class-wp-html-span.php';
	require_once $mintlms_html_api . '/class-wp-html-text-replacement.php';
	require_once $mintlms_html_api . '/class-wp-html-decoder.php';
	require_once $mintlms_html_api . '/class-wp-html-tag-processor.php';
}
unset( $mintlms_html_api, $mintlms_wp_includes );
