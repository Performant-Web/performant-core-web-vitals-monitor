<?php
/**
 * Vitals lab scenario (SPEC §12, F6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// One change 10 days ago; LCP: 70 samples before, 5 after; CLS: 10 before, 19 after.
$daily = array();
foreach ( range( 11, 17 ) as $ago ) {
	$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 10 ) );
}
$daily[] = array( 'days_ago' => 9, 'page_key' => 'post:2', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l6' => 5, 'c0' => 19 ) );
$daily[] = array( 'days_ago' => 12, 'page_key' => 'post:2', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'c0' => 10 ) );
return array(
	'daily'   => $daily,
	'changes' => array(
		array( 'days_ago' => 10, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'shop/shop.php', 'name' => 'Shop', 'from_text' => '1.0', 'to_text' => '2.0' ),
	),
);
