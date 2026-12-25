<?php
/**
 * Usage: php bin/check-metadata.php [--tag=vX.Y.Z]
 * With --tag the changelog entry must also be dated and the tag must match.
 */
require __DIR__ . '/metadata.php';

$root = dirname( __DIR__ );
$meta = plugin_metadata( $root );
$tag  = getopt( '', array( 'tag:' ) )['tag'] ?? null;

$core = (string) file_get_contents( "$root/src/Core.php" );
if ( ! preg_match( "/const VERSION = '([^']+)';/", $core, $m ) || $m[1] !== $meta['version'] ) {
	fail( "Core::VERSION does not match header version {$meta['version']}." );
}

$changelog = (string) file_get_contents( "$root/CHANGELOG.md" );
if ( ! preg_match( '/^## (\d+\.\d+\.\d+) - (\S+)$/m', $changelog, $m ) || $m[1] !== $meta['version'] ) {
	fail( "The first CHANGELOG.md entry must be '## {$meta['version']} - <date or unreleased>'." );
}

if ( null !== $tag ) {
	if ( $tag !== "v{$meta['version']}" ) {
		fail( "Tag $tag does not match header version {$meta['version']}." );
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $m[2] ) ) {
		fail( 'Date the changelog entry before releasing (YYYY-MM-DD).' );
	}
}

echo "Metadata OK: {$meta['version']}, WordPress {$meta['wp']}+, PHP {$meta['php']}+" . PHP_EOL;
