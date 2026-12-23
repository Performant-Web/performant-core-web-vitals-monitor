<?php
/**
 * Vitals lab scenario (SPEC §12, F6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// As change-worse, with a second change 8 days ago.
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
		array( 'days_ago' => 8, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'seo/seo.php', 'name' => 'SEO', 'from_text' => '1.0', 'to_text' => '2.0' ),
	),
);
