<?php
/**
 * Vitals lab scenario (SPEC §12, F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// 20 LCP samples: p75 2,416.7 ms; no INP; 25 CLS samples.
return array(
	'daily' => array(
		array( 'days_ago' => 2, 'page_key' => 'home', 'template' => 'home', 'device' => 'phone', 'views' => 25, 'counts' => array( 'l3' => 10, 'l4' => 6, 'l5' => 4, 'c0' => 25 ) ),
	),
);
