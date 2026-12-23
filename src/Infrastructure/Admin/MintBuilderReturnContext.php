<?php
declare(strict_types=1);

namespace MintLMS\Infrastructure\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Carry Mint builder library chrome (from / origin) through the native WP editor round-trip.
 *
 * Builder → post.php?mint_from=&mint_origin= (+ cookie backup) → Open in Mint → mint-lms-edit-quiz.
 */
final class MintBuilderReturnContext {

	public const COOKIE_NAME = 'mintlms_builder_return';

	/**
	 * @return list<string>
	 */
	public static function allowedFrom(): array {
		return array( 'lessons', 'quizzes', 'questions' );
	}

	/**
	 * @return list<string>
	 */
	public static function allowedOrigin(): array {
		return array( 'lesson', 'quiz', 'question', 'builder' );
	}

	public static function sanitizeFrom( string $raw ): string {
		$key = sanitize_key( $raw );
		return in_array( $key, self::allowedFrom(), true ) ? $key : '';
	}

	public static function sanitizeOrigin( string $raw ): string {
		$key = sanitize_key( $raw );
		return in_array( $key, self::allowedOrigin(), true ) ? $key : '';
	}

	/**
	 * Read return chrome from the current request (WP edit or mint-lms-edit-quiz).
	 *
	 * @param int $postId Quiz or question post ID for cookie fallback.
	 * @return array{from:string,origin:string}
	 */
	public static function read( int $postId = 0 ): array {
		$from   = '';
		$origin = '';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only return chrome on authorized admin screens.
		if ( isset( $_GET['mint_from'] ) ) {
			$from = self::sanitizeFrom( sanitize_text_field( wp_unslash( $_GET['mint_from'] ) ) );
		} elseif ( isset( $_GET['from'] ) ) {
			$from = self::sanitizeFrom( sanitize_text_field( wp_unslash( $_GET['from'] ) ) );
		}

		if ( isset( $_GET['mint_origin'] ) ) {
			$origin = self::sanitizeOrigin( sanitize_text_field( wp_unslash( $_GET['mint_origin'] ) ) );
		} elseif ( isset( $_GET['origin'] ) ) {
			$origin = self::sanitizeOrigin( sanitize_text_field( wp_unslash( $_GET['origin'] ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ( '' === $from || '' === $origin ) && $postId > 0 ) {
			$cookie = self::readCookie( $postId );
			if ( '' === $from && '' !== $cookie['from'] ) {
				$from = $cookie['from'];
			}
			if ( '' === $origin && '' !== $cookie['origin'] ) {
				$origin = $cookie['origin'];
			}
		}

		return array(
			'from'   => $from,
			'origin' => $origin,
		);
	}

	/**
	 * Append mint_from / mint_origin (and plain from / origin for the resolver) to a builder URL.
	 */
	public static function appendToUrl( string $url, string $from = '', string $origin = '' ): string {
		$from   = self::sanitizeFrom( $from );
		$origin = self::sanitizeOrigin( $origin );
		if ( '' === $from && '' === $origin ) {
			return $url;
		}

		$args = array();
		if ( '' !== $from ) {
			$args['mint_from'] = $from;
			$args['from']      = $from;
		}
		if ( '' !== $origin ) {
			$args['mint_origin'] = $origin;
			$args['origin']      = $origin;
		}

		return add_query_arg( $args, $url );
	}

	/**
	 * Cookie payload: "{postId}|{from}|{origin}".
	 *
	 * @return array{from:string,origin:string}
	 */
	private static function readCookie( int $postId ): array {
		$empty = array(
			'from'   => '',
			'origin' => '',
		);

		if ( $postId <= 0 || ! isset( $_COOKIE[ self::COOKIE_NAME ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
			return $empty;
		}

		$raw   = sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE_NAME ] ) );
		$parts = explode( '|', $raw );
		if ( count( $parts ) < 2 ) {
			return $empty;
		}

		$cookiePostId = absint( $parts[0] );
		if ( $cookiePostId !== $postId ) {
			return $empty;
		}

		return array(
			'from'   => self::sanitizeFrom( (string) ( $parts[1] ?? '' ) ),
			'origin' => self::sanitizeOrigin( (string) ( $parts[2] ?? '' ) ),
		);
	}
}
