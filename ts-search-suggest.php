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
 * WordPress checks the two headers above on activation and update. Files replaced by
 * other means skip that check, so stop here, before any class is loaded. Keep this
 * file readable by old PHP versions.
 */
// Read the core file's value, which other plugins do not rewrite, and ignore -beta or -RC.
$ts_search_suggest_wp = function_exists( 'wp_get_wp_version' ) ? wp_get_wp_version() : $GLOBALS['wp_version'];
if ( version_compare( PHP_VERSION, '8.3', '<' ) || version_compare( strtok( $ts_search_suggest_wp, '-' ), '7.1', '<' ) ) {
	$ts_search_suggest_notice = function () {
		if ( current_user_can( 'activate_plugins' ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Search Suggest needs WordPress 7.1 and PHP 8.3 or newer. Search works without suggestions until you upgrade or install version 1.0.4.', 'ts-search-suggest' )
			);
		}
	};
	add_action( 'admin_notices', $ts_search_suggest_notice );
	add_action( 'network_admin_notices', $ts_search_suggest_notice );

	return;
}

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
