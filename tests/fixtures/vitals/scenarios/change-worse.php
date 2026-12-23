<?php
/**
 * Vitals lab scenario (SPEC §12, F6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// One change 10 days ago; 10 LCP samples a day in l3 for the 7 days before and in l6 for the 7 days after.
$daily = array();
foreach ( range( 11, 17 ) as $ago ) {
	$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 10 ) );
}
foreach ( range( 3, 9 ) as $ago ) {
	$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l6' => 10 ) );
}
return array(
	'daily'   => $daily,
	'changes' => array(
		array( 'days_ago' => 10, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'shop/shop.php', 'name' => 'Shop', 'from_text' => '1.0', 'to_text' => '2.0' ),
	),
);
