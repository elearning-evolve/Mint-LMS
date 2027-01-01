<?php
/**
 * Fail when student canvas sanitizing removes Alpine bindings from student templates.
 *
 * Unit tests stub wp_kses, so this runner defines a sanitizer that drops attributes
 * missing from the student canvas allowlist, then calls OutputKses::studentCanvas().
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

if ( ! function_exists( 'wp_kses_allowed_html' ) ) {
	/**
	 * Post tags that student templates use, without Alpine attributes.
	 *
	 * @param string $context Allowlist context.
	 * @return array<string, array<string, bool>>
	 */
	function wp_kses_allowed_html( $context = 'post' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $context );
		$tags    = array(
			'a',
			'b',
			'i',
			'small',
			'code',
			'sup',
			'sub',
			'time',
			'abbr',
			'mark',
			'div',
			'span',
			'p',
			'strong',
			'em',
		);
		$allowed = array();
		foreach ( $tags as $tag ) {
			$allowed[ $tag ] = array();
		}

		return $allowed;
	}
}

if ( ! function_exists( 'wp_kses' ) ) {
	/**
	 * Drop tags and attributes that are not on the allowlist.
	 *
	 * @param string               $content HTML.
	 * @param array<string, mixed> $allowed Allowed tags.
	 */
	function wp_kses( $content, $allowed ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$normalized = array();
		foreach ( $allowed as $tag => $attrs ) {
			$normalized[ strtolower( (string) $tag ) ] = is_array( $attrs ) ? $attrs : array();
		}

		$html   = (string) $content;
		$out    = '';
		$length = strlen( $html );
		$offset = 0;

		while ( $offset < $length ) {
			$start = strpos( $html, '<', $offset );
			if ( false === $start ) {
				$out .= substr( $html, $offset );
				break;
			}

			$out .= substr( $html, $offset, $start - $offset );
			$end  = mintlms_student_canvas_tag_end( $html, $start );
			if ( null === $end ) {
				$out .= substr( $html, $start );
				break;
			}

			$raw = substr( $html, $start, $end - $start + 1 );
			$out .= mintlms_student_canvas_sanitize_tag( $raw, $normalized );
			$offset = $end + 1;
		}

		return $out;
	}
}

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

/**
 * @param array<string, array<string, mixed>> $allowed Allowed tags.
 */
function mintlms_student_canvas_sanitize_tag( string $raw, array $allowed ): string {
	if ( ! preg_match( '/^<\/?([a-zA-Z][\w:-]*)\b([\s\S]*)>$/', $raw, $match ) ) {
		return $raw;
	}

	$tag = strtolower( $match[1] );
	if ( ! isset( $allowed[ $tag ] ) ) {
		return '';
	}
	if ( str_starts_with( $raw, '</' ) ) {
		return '</' . $tag . '>';
	}

	$kept = array();
	if ( preg_match_all( '/([^\s=]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $match[2], $attrs, PREG_SET_ORDER ) ) {
		foreach ( $attrs as $attr ) {
			$name = strtolower( $attr[1] );
			if ( '' === $name || '/' === $name ) {
				continue;
			}
			if ( empty( $allowed[ $tag ][ $name ] ) ) {
				continue;
			}
			$kept[] = isset( $attr[2] ) ? $name . '=' . $attr[2] : $name;
		}
	}

	$self = str_ends_with( rtrim( $match[2] ), '/' ) ? ' /' : '';

	return '<' . $tag . ( array() === $kept ? '' : ' ' . implode( ' ', $kept ) ) . $self . '>';
}

function mintlms_student_canvas_tag_end( string $html, int $start ): ?int {
	$quote  = '';
	$length = strlen( $html );
	for ( $i = $start + 1; $i < $length; $i++ ) {
		$char = $html[ $i ];
		if ( '' !== $quote ) {
			if ( $char === $quote ) {
				$quote = '';
			}
			continue;
		}
		if ( '"' === $char || "'" === $char ) {
			$quote = $char;
			continue;
		}
		if ( '>' === $char ) {
			return $i;
		}
	}

	return null;
}

/**
 * @return list<string>
 */
function mintlms_student_canvas_bindings( string $html ): array {
	$found  = array();
	$length = strlen( $html );
	$offset = 0;

	while ( $offset < $length ) {
		$start = strpos( $html, '<', $offset );
		if ( false === $start ) {
			break;
		}
		$end = mintlms_student_canvas_tag_end( $html, $start );
		if ( null === $end ) {
			break;
		}
		$raw    = substr( $html, $start, $end - $start + 1 );
		$offset = $end + 1;
		if ( ! preg_match( '/^<([a-zA-Z][\w:-]*)\b([\s\S]*)>$/', $raw, $tag ) ) {
			continue;
		}
		if ( ! preg_match_all( '/([^\s\/>=]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $tag[2], $attrs ) ) {
			continue;
		}
		foreach ( $attrs[1] as $name ) {
			$name = strtolower( $name );
			if ( ! preg_match( '/^(?:x-[\w:.-]+|@[\w:.-]+|:[\w:.-]+)$/', $name ) ) {
				continue;
			}
			$found[] = strtolower( $tag[1] ) . '[' . $name . ']';
		}
	}

	return $found;
}

$root  = dirname( __DIR__, 2 ) . '/templates/student';
$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root ) );
$failed = array();

foreach ( $files as $file ) {
	if ( ! $file instanceof SplFileInfo || 'php' !== $file->getExtension() ) {
		continue;
	}

	$source = (string) file_get_contents( $file->getPathname() );
	$markup = (string) preg_replace( '/<\?(?:php|=)?[\s\S]*?\?>/', '', $source );
	$before = mintlms_student_canvas_bindings( $markup );
	$after  = mintlms_student_canvas_bindings( \MintLMS\Infrastructure\Security\OutputKses::studentCanvas( $markup ) );

	$beforeCount = array_count_values( $before );
	$afterCount  = array_count_values( $after );
	foreach ( $beforeCount as $binding => $count ) {
		$kept = $afterCount[ $binding ] ?? 0;
		if ( $kept < $count ) {
			$failed[] = $file->getFilename() . ' lost ' . $binding . ' (' . $kept . '/' . $count . ')';
		}
	}
}

if ( array() !== $failed ) {
	fwrite( STDERR, implode( "\n", $failed ) . "\n" );
	exit( 1 );
}

echo "student canvas alpine bindings kept\n";
