<?php
/**
 * Vitals lab scenario for tests/e2e/accuracy.spec.ts: known counts whose p75 the spec works out on its own.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// Two pages on two templates. This window (3 days ago): post:1 on phones has 100 visits of every metric, on desktops 100 LCP visits;
// page:2 has 19 LCP visits (under the 20 needed). The window before (40 days ago): LCP poor and CLS good, so LCP "Improved", CLS "Got worse".
return array(
	'daily' => array(
		array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'views' => 100, 'counts' => array( 'l3' => 60, 'l4' => 25, 'l5' => 15, 'i1' => 50, 'i3' => 30, 'i5' => 20, 'c2' => 70, 'c6' => 30 ) ),
		array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'desktop', 'views' => 100, 'counts' => array( 'l1' => 100 ) ),
		array( 'days_ago' => 3, 'page_key' => 'page:2', 'template' => 'single:page', 'device' => 'phone', 'views' => 19, 'counts' => array( 'l5' => 19 ) ),
		array( 'days_ago' => 40, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'views' => 100, 'counts' => array( 'l8' => 100, 'i1' => 50, 'i3' => 30, 'i5' => 20, 'c0' => 100 ) ),
	),
);
