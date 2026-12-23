<?php
/**
 * Vitals lab scenario (SPEC §12, F6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// As change-worse, with the change 3 days ago: the after range is the 3 days since.
$daily = array();
foreach ( range( 4, 10 ) as $ago ) {
	$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 10 ) );
}
foreach ( range( 0, 2 ) as $ago ) {
	$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l6' => 10 ) );
}
return array(
	'daily'   => $daily,
	'changes' => array(
		array( 'days_ago' => 3, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'shop/shop.php', 'name' => 'Shop', 'from_text' => '1.0', 'to_text' => '2.0' ),
	),
);
