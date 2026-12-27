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
	$bytes = (string) $zip->getFromIndex( $i );
	$bytes === file_get_contents( "$root/" . substr( $entry, strlen( SLUG ) + 1 ) ) || fail( "Differs from checkout: $entry" );
	$seen[ $entry ] = hash( 'sha256', $bytes );
}
$seen === ( $manifest['files'] ?? null ) && $version === ( $manifest['version'] ?? null ) || fail( 'Manifest mismatch.' );

// Git says what belongs in the archive: every committed file that ships, and nothing else.
$expected = array();
foreach ( array_filter( explode( "\n", (string) shell_exec( 'git -C ' . escapeshellarg( $root ) . ' ls-files' ) ) ) as $file ) {
	$pattern = INCLUDE_DIRS[ strstr( $file, '/', true ) ?: '' ] ?? null;
	if ( in_array( $file, INCLUDE_FILES, true ) || ( null !== $pattern && preg_match( $pattern, $file ) ) ) {
		$expected[] = SLUG . "/$file";
	}
}
$found = array_keys( $seen );
sort( $expected, SORT_STRING );
sort( $found, SORT_STRING );
$expected === $found || fail( 'Archive and repository differ: ' . join( ', ', array_merge( array_diff( $expected, $found ), array_diff( $found, $expected ) ) ) );
echo 'ZIP OK: ' . count( $seen ) . ' files' . PHP_EOL;
