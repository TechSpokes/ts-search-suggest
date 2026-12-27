<?php
/**
 * Shared release metadata. The plugin header is the only source of the version.
 */

const SLUG = 'ts-search-suggest';

/** What ships: these files, and in these directories only matching names. */
const INCLUDE_FILES = array( 'LICENSE', 'autoload.php', SLUG . '.php' );
const INCLUDE_DIRS  = array( 'languages' => '/\.(mo|po|pot|json|l10n\.php)$/', 'resources' => '/\.(css|js)$/', 'src' => '/\.php$/' );

function fail( string $message ): void {
	fwrite( STDERR, $message . PHP_EOL );
	exit( 1 );
}

function header_value( string $source, string $name ): string {
	return preg_match( '/^ \* ' . preg_quote( $name, '/' ) . ':[ \t]*(.*)$/m', $source, $m ) ? trim( $m[1] ) : '';
}

/** @return array{version: string, php: string, wp: string} */
function plugin_metadata( string $root ): array {
	$source = (string) file_get_contents( "$root/" . SLUG . '.php' );
	$meta   = array(
		'version' => header_value( $source, 'Version' ),
		'php'     => header_value( $source, 'Requires PHP' ),
		'wp'      => header_value( $source, 'Requires at least' ),
	);
	if ( ! preg_match( '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/', $meta['version'] ) ) {
		fail( 'The header Version must be X.Y.Z.' );
	}
	return $meta;
}
