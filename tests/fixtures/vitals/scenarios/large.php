<?php
/**
 * Vitals lab scenario `large` (SPEC §10, §12): 180,000 measurement rows over 90 days and 2,000 changes.
 *
 * The rows are generated, not listed, so the 180,000 of them never sit in memory at once.
 * Every row carries all five metrics (LCP, INP, CLS, TTFB, FCP), so each screen and chart draws them all.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// Day d (0 to 89 days ago), keys post:1 to post:1000 over templates single:t1 to single:t20 (50 keys each),
// both devices; 5 views and, for each metric, 5 samples in bucket (n + d) mod 12, so every rating occurs.
// The metrics are LCP (l), INP (i), CLS (c), TTFB (b) and FCP (f): the five the v0.3 screens draw.
$daily = static function (): Generator {
	for ( $d = 0; $d < 90; $d++ ) {
		for ( $n = 1; $n <= 1000; $n++ ) {
			$bucket = ( $n + $d ) % 12;
			foreach ( array( 'phone', 'desktop' ) as $device ) {
				yield array(
					'days_ago' => $d,
					'page_key' => 'post:' . $n,
					'template' => 'single:t' . ( ( ( $n - 1 ) % 20 ) + 1 ),
					'device'   => $device,
					'views'    => 5,
					'counts'   => array(
						'l' . $bucket => 5,
						'i' . $bucket => 5,
						'c' . $bucket => 5,
						'b' . $bucket => 5,
						'f' . $bucket => 5,
					),
				);
			}
		}
	}
};

// Five plugin updates on each of the last 400 days (0 to 399 days ago).
$changes = static function (): Generator {
	for ( $d = 0; $d < 400; $d++ ) {
		for ( $p = 1; $p <= 5; $p++ ) {
			yield array(
				'days_ago'  => $d,
				'kind'      => 'updated',
				'subject'   => 'plugin',
				'slug'      => 'p' . $p . '/p' . $p . '.php',
				'name'      => 'Plugin ' . $p,
				'from_text' => '1.0',
				'to_text'   => '1.1',
				'found'     => 0,
			);
		}
	}
};

return array(
	'daily'   => $daily(),
	'changes' => $changes(),
);
