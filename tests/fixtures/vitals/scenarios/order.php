<?php
/**
 * Vitals lab scenario (SPEC §12, F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// Three templates: Poor with 40 visits, Poor with 90, Good with 500.
return array(
	'daily' => array(
		array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l9' => 40 ) ),
		array( 'days_ago' => 3, 'page_key' => 'page:2', 'template' => 'single:page', 'device' => 'phone', 'counts' => array( 'l9' => 90 ) ),
		array( 'days_ago' => 3, 'page_key' => 'home', 'template' => 'home', 'device' => 'phone', 'counts' => array( 'l2' => 500 ) ),
	),
);
