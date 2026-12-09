<?php
// Prefix-Contract: Jedes globale PHP-Symbol (Funktion/Konstante) des Plugins
// trägt ein aus dem Slug flz_elternsprechtag abgeleitetes Präfix
// (flz_est_ / flzest_ bzw. FLZ_EST_ / FLZEST_), damit es zu keinem
// "Cannot redeclare" mit anderen Plugins oder Themes kommen kann.
// Namespaced Deklarationen (namespace flz_est) und Klassen-Methoden sind
// vom globalen Namensraum ausgeschlossen und daher nicht betroffen.

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
$root = dirname( __DIR__ );
$excluded_dirs = array( '/.git/', '/vendor/', '/lib/', '/tests/' );
$allowed_function_prefixes = array( 'flz_est_', 'flzest_' );
$allowed_constant_prefixes = array( 'FLZ_EST_', 'FLZEST_' );

$skip_tokens = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
$violations = array();

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
);
foreach ( $iterator as $file ) {
	$path = $file->getPathname();
	if ( ! str_ends_with( $path, '.php' ) ) {
		continue;
	}
	$excluded = false;
	foreach ( $excluded_dirs as $excluded_dir ) {
		if ( str_contains( $path, $excluded_dir ) ) {
			$excluded = true;
			break;
		}
	}
	if ( $excluded ) {
		continue;
	}

	$tokens = token_get_all( (string) file_get_contents( $path ) );
	$count = count( $tokens );
	$namespace = '';
	$depth = 0;
	$class_body_depths = array();
	$pending_class = false;

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];
		if ( '{' === $token ) {
			++$depth;
			if ( $pending_class ) {
				$class_body_depths[] = $depth;
				$pending_class = false;
			}
			continue;
		}
		if ( '}' === $token ) {
			if ( $class_body_depths && end( $class_body_depths ) === $depth ) {
				array_pop( $class_body_depths );
			}
			--$depth;
			continue;
		}
		if ( ! is_array( $token ) ) {
			continue;
		}
		if ( T_NAMESPACE === $token[0] ) {
			$namespace = '';
			for ( $j = $i + 1; $j < $count; $j++ ) {
				if ( is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], array( T_STRING, T_NAME_QUALIFIED ), true ) ) {
					$namespace .= $tokens[ $j ][1];
				}
				if ( ';' === $tokens[ $j ] || '{' === $tokens[ $j ] ) {
					break;
				}
			}
			continue;
		}
		if ( in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) ) {
			$prev = $i - 1;
			while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], $skip_tokens, true ) ) {
				--$prev;
			}
			// Foo::class ist kein Klassenkörper.
			if ( ! ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_DOUBLE_COLON === $tokens[ $prev ][0] ) ) {
				$pending_class = true;
			}
			continue;
		}
		if ( '' !== $namespace || $class_body_depths ) {
			continue;
		}
		if ( T_FUNCTION !== $token[0] && T_CONST !== $token[0] ) {
			continue;
		}
		$is_function = T_FUNCTION === $token[0];
		$prev = $i - 1;
		while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], $skip_tokens, true ) ) {
			--$prev;
		}
		// "use function ..." importiert nur ein Symbol.
		if ( $is_function && $prev >= 0 && is_array( $tokens[ $prev ] ) && T_USE === $tokens[ $prev ][0] ) {
			continue;
		}
		for ( $j = $i + 1; $j < $count; $j++ ) {
			if ( is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], $skip_tokens, true ) ) {
				continue;
			}
			if ( '&' === $tokens[ $j ] ) {
				continue;
			}
			// Benannte Deklaration: naechstes Token ist der Symbolname; Closures bleiben unbenannt.
			if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) {
				$name = $tokens[ $j ][1];
				$allowed = $is_function ? $allowed_function_prefixes : $allowed_constant_prefixes;
				$prefixed = false;
				foreach ( $allowed as $prefix ) {
					if ( str_starts_with( $name, $prefix ) ) {
						$prefixed = true;
						break;
					}
				}
				if ( ! $prefixed ) {
					$violations[] = $path . ':' . $token[2] . ' ' . ( $is_function ? 'function' : 'const' ) . ' ' . $name;
				}
			}
			break;
		}
	}
}

if ( $violations ) {
	throw new RuntimeException(
		"Globale PHP-Symbole ohne abgeleitetes Präfix (flz_est_/flzest_ bzw. FLZ_EST_/FLZEST_):\n - "
		. implode( "\n - ", $violations )
	);
}

echo "OK: flz_elternsprechtag function/constant prefix contract smoke test\n";
