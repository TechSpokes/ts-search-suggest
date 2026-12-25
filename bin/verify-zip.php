<?php
/**
 * Usage: php bin/verify-zip.php <zip>
 * Checks the archive against its digest, its manifest and the checkout.
 */
require __DIR__ . '/metadata.php';

$root    = dirname( __DIR__ );
$path    = $argv[1] ?? fail( 'Give the ZIP path.' );
$version = plugin_metadata( $root )['version'];
$name    = SLUG . "-$version";

basename( $path ) === "$name.zip" || fail( "Expected $name.zip" );
trim( (string) file_get_contents( "$path.sha256" ) ) === hash_file( 'sha256', $path ) . "  $name.zip" || fail( 'Digest mismatch.' );
$manifest = json_decode( (string) file_get_contents( dirname( $path ) . "/$name.manifest.json" ), true );

$zip = new ZipArchive();
true === $zip->open( $path, ZipArchive::RDONLY ) || fail( 'Cannot open the archive.' );
$seen = array();
for ( $i = 0; $i < $zip->numFiles; $i++ ) {
	$entry = $zip->getNameIndex( $i );
	preg_match( '#^ts-search-suggest/(LICENSE|autoload\.php|ts-search-suggest\.php|(src|resources|languages)/[A-Za-z0-9_./-]+)$#', $entry )
		&& ! str_contains( $entry, '..' ) && ! str_contains( $entry, '/.' ) || fail( "Unexpected entry: $entry" );
	$bytes = (string) $zip->getFromIndex( $i );
	$bytes === file_get_contents( "$root/" . substr( $entry, strlen( SLUG ) + 1 ) ) || fail( "Differs from checkout: $entry" );
	$seen[ $entry ] = hash( 'sha256', $bytes );
}
$seen === ( $manifest['files'] ?? null ) && $version === ( $manifest['version'] ?? null ) || fail( 'Manifest mismatch.' );

foreach ( array( 'ts-search-suggest.php', 'autoload.php', 'LICENSE', 'src/Core.php', 'resources/js/search-suggest.js',
	'resources/js/search-suggest.min.js', 'resources/css/search-suggest.css', 'resources/css/search-suggest.min.css' ) as $required ) {
	isset( $seen[ SLUG . "/$required" ] ) || fail( "Missing: $required" );
}
echo 'ZIP OK: ' . count( $seen ) . ' files' . PHP_EOL;
