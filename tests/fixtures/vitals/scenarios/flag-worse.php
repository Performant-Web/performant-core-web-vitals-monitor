<?php
/**
 * Vitals lab scenario (SPEC §12, F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// One template: LCP p75 1,875 (good) in the previous 28 days, 3,375 (needs improvement) in this window.
return array(
	'daily' => array(
		array( 'days_ago' => 40, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 70 ) ),
		array( 'days_ago' => 5, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l6' => 70 ) ),
	),
);
