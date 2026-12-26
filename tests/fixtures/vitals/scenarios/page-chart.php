<?php
/**
 * Vitals lab scenario (SPEC §12 v0.2, F9).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// 90 days of post:5 on desktop: 10 LCP samples a day, all in l3; no INP or CLS.
$daily = array();
for ( $ago = 0; $ago < 90; $ago++ ) {
	$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:5', 'template' => 'single:post', 'device' => 'desktop', 'views' => 10, 'counts' => array( 'l3' => 10 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
}
return array( 'daily' => $daily );
