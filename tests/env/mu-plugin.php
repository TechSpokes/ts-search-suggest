<?php
/**
 * Test-only controls. Never ship this file.
 * Changing the nonce lifetime changes the tick, so every earlier nonce expires at once.
 */
add_filter(
	'nonce_life',
	static function ( $life ) {
		$override = (int) get_option( 'ts_test_nonce_life' );
		return $override > 0 ? $override : $life;
	}
);
