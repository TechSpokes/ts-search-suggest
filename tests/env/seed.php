<?php
// Synthetic content only. Safe to run again: it removes earlier posts first.
foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
	wp_delete_post( $id, true );
}
delete_option( 'ts_search_suggest_excluded_post_types' );
delete_option( 'ts_test_nonce_life' );
update_option( 'ts_search_suggest_suggest_delay', 100 );

foreach ( array( 'author_a', 'author_b' ) as $login ) {
	if ( ! username_exists( $login ) ) {
		wp_insert_user( array( 'user_login' => $login, 'user_pass' => $login, 'role' => 'author', 'user_email' => "$login@example.com" ) );
	}
}

$add = static function ( string $title, array $extra = array() ) {
	wp_insert_post( wp_slash( array_merge( array( 'post_title' => $title, 'post_status' => 'publish', 'post_content' => 'Sample.' ), $extra ) ) );
};
kses_remove_filters();
$add( 'Lighthouse walking tour' );
$add( 'Lagoon swimming guide' );
$add( "Fisherman's wharf notes" );
$add( 'The "hidden" coves' );
$add( 'Back\\slash trails' );
$add( 'Surf &amp; turf dinners' );
$add( 'Kayak <b>rentals</b> (north)' );
$add( 'Encoded &lt;img src=x onerror=window.pwned=1&gt; banner' );
$add( 'Twin title sunset' );
$add( 'Twin title sunset' );
$add( 'Winter sale -50% off' );
$add( 'Secret draft harbor', array( 'post_status' => 'draft' ) );
$add( 'Secret private harbor', array( 'post_status' => 'private' ) );
$add( 'Secret password harbor', array( 'post_password' => 'x' ) );
$add( 'Excludable volcano page', array( 'post_type' => 'page' ) );
