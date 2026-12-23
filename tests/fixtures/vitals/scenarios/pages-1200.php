<?php
/**
 * Vitals lab scenario (SPEC §12, F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// 1,200 page keys in this window, 200 of them single:page. Views fall by one per place; the 1,000th and
// 1,001st places tie, and the 1,001st has the key that sorts first.
$rows = array();
for ( $r = 0; $r < 1200; $r++ ) {
	$views = $r < 1000 ? 2000 - $r : ( 1000 === $r ? 1001 : 1000 - ( $r - 1001 ) );
	$key   = 1000 === $r ? 'post:0000a' : sprintf( 'post:%04d', $r );
	$rows[] = array(
		'days_ago' => 3,
		'page_key' => $key,
		'template' => 0 === $r % 6 ? 'single:page' : 'single:post',
		'device'   => 'phone',
		'views'    => $views,
		'counts'   => array( 'l2' => 1 ),
	);
}
return array( 'daily' => $rows );
