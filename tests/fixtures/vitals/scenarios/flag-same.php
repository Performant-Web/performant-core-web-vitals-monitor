<?php
/**
 * Vitals lab scenario (SPEC §12, F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// Poor before (4,500) and poor now (7,000): no flag.
return array(
	'daily' => array(
		array( 'days_ago' => 40, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l7' => 20, 'l8' => 20 ) ),
		array( 'days_ago' => 5, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l9' => 20, 'l10' => 20 ) ),
	),
);
