<?php
/**
 * Usage: php bin/build-zip.php [output-directory]
 * Writes a reproducible ZIP, its SHA-256 and a file manifest. Allowlist only.
 */
require __DIR__ . '/metadata.php';

const INCLUDE_FILES = array( 'LICENSE', 'autoload.php', 'ts-search-suggest.php' );
const INCLUDE_DIRS  = array( 'languages' => '/\.(mo|po|pot|json|l10n\.php)$/', 'resources' => '/\.(css|js)$/', 'src' => '/\.php$/' );

$root    = dirname( __DIR__ );
$out     = $argv[1] ?? "$root/dist";
$version = plugin_metadata( $root )['version'];
$name    = SLUG . "-$version";

// Every entry gets the commit time, so two builds of one commit are identical.
putenv( 'TZ=UTC' );
date_default_timezone_set( 'UTC' );
$time = (int) shell_exec( 'git -C ' . escapeshellarg( $root ) . ' log -1 --format=%ct' );
if ( $time <= 0 ) {
	fail( 'Build from a Git checkout.' );
}

$files = INCLUDE_FILES;
foreach ( INCLUDE_DIRS as $dir => $pattern ) {
	if ( ! is_dir( "$root/$dir" ) ) {
		continue;
	}
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$dir", FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( $file->isLink() || ! preg_match( $pattern, $file->getFilename() ) || str_starts_with( $file->getFilename(), '.' ) ) {
			fail( 'Unexpected file in ' . $dir . ': ' . $file->getPathname() );
		}
		$files[] = str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	}
}
sort( $files, SORT_STRING );

is_dir( $out ) || mkdir( $out, 0755, true );
$path = "$out/$name.zip";
file_exists( $path ) && unlink( $path );

$zip = new ZipArchive();
true === $zip->open( $path, ZipArchive::CREATE ) || fail( "Cannot create $path" );
$manifest = array();
foreach ( $files as $file ) {
	$bytes = file_get_contents( "$root/$file" );
	$entry = SLUG . "/$file";
	$zip->addFromString( $entry, $bytes );
	$zip->setMtimeName( $entry, $time );
	$zip->setExternalAttributesName( $entry, ZipArchive::OPSYS_UNIX, 0100644 << 16 );
	$manifest[ $entry ] = hash( 'sha256', $bytes );
}
$zip->close() || fail( 'Cannot write the archive.' );

file_put_contents( "$path.sha256", hash_file( 'sha256', $path ) . "  $name.zip\n" );
file_put_contents(
	"$out/$name.manifest.json",
	json_encode( array( 'artifact' => "$name.zip", 'version' => $version, 'files' => $manifest ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n"
);
echo "$path" . PHP_EOL;
