<?php
/**
 * Test-only: makes the collect route answer 403 (tests/e2e/screen.spec.ts loads it).
 * tests/ never ships (.distignore).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		if ( '/performant-vitals/v1/collect' === $request->get_route() ) {
			return new WP_Error( 'blocked', 'Blocked', array( 'status' => 403 ) );
		}
		return $result;
	},
	10,
	3
);
