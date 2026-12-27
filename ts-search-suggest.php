<?php
/**
 * Plugin Name:         Search Suggest by TechSpokes
 * Plugin URI:          https://github.com/TechSpokes/ts-search-suggest.git
 * Description:         Adds auto-suggest functionality to WordPress website search form.
 * Version:             2.0.0
 * Requires at least:   7.1
 * Requires PHP:        8.3
 * Author:              TechSpokes
 * Author URI:          https://www.techspokes.com
 * License:             GPL v3 or later
 * License URI:         https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:          https://www.techspokes.com
 * Text Domain:         ts-search-suggest
 * Domain Path:         /languages
 * Requires Plugins:
 */

// do not load this file directly
defined( 'ABSPATH' ) or die( sprintf( 'Please do not load %s directly', __FILE__ ) );

/*
 * The header above is the only place that states the version and the minimums.
 * WordPress checks the minimums on activation and update. Files replaced by other
 * means skip that check, so stop here, before any class is loaded. Keep this file
 * readable by old PHP versions.
 */
$ts_search_suggest_header = get_file_data( __FILE__, array(
	'version' => 'Version',
	'wp'      => 'Requires at least',
	'php'     => 'Requires PHP',
) );
// Read the core file's value, which other plugins do not rewrite, and ignore -beta or -RC.
$ts_search_suggest_wp = function_exists( 'wp_get_wp_version' ) ? wp_get_wp_version() : $GLOBALS['wp_version'];
if (
	version_compare( PHP_VERSION, $ts_search_suggest_header['php'], '<' )
	|| version_compare( strtok( $ts_search_suggest_wp, '-' ), $ts_search_suggest_header['wp'], '<' )
) {
	$ts_search_suggest_notice = function () use ( $ts_search_suggest_header ) {
		if ( current_user_can( 'activate_plugins' ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( sprintf(
					/* translators: 1: WordPress version, 2: PHP version */
					__( 'Search Suggest needs WordPress %1$s and PHP %2$s or newer. Search works without suggestions until you upgrade.', 'ts-search-suggest' ),
					$ts_search_suggest_header['wp'],
					$ts_search_suggest_header['php']
				) )
			);
		}
	};
	add_action( 'admin_notices', $ts_search_suggest_notice );
	add_action( 'network_admin_notices', $ts_search_suggest_notice );

	return;
}

define( 'TS_SEARCH_SUGGEST_VERSION', $ts_search_suggest_header['version'] );

// load namespace
require_once( dirname( __FILE__ ) . '/autoload.php' );

// load plugin text domain
add_action( 'init', function () {

	load_plugin_textdomain(
		'ts-search-suggest',
		false,
		basename( dirname( __FILE__ ) . '/languages' )
	);
});

// load the plugin
add_action( 'plugins_loaded', array( 'TechSpokes\SearchSuggest\Core', 'getInstance' ), 10, 0 );
