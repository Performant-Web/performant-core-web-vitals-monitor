<?php
/**
 * Buckets: value to bucket, p75 from counts, rating, shares and formats (SPEC F2).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use InvalidArgumentException;
use Performant\CoreWebVitalsMonitor\Buckets;
use WP_UnitTestCase;

/**
 * Covers every example of SPEC F2 with the counts passed in.
 */
class BucketsTest extends WP_UnitTestCase {

	/**
	 * Twelve counters with the given indexes set.
	 *
	 * @param array<int,int> $set Bucket index => count.
	 * @return int[]
	 */
	private function counts( array $set ): array {
		$counts = array_fill( 0, 12, 0 );
		foreach ( $set as $index => $count ) {
			$counts[ $index ] = $count;
		}
		return $counts;
	}

	public function test_bucket_edges() {
		$this->assertSame( 0, Buckets::bucket( 'cls', 0 ) );
		$this->assertSame( 4, Buckets::bucket( 'lcp', 2500 ) );
		$this->assertSame( 5, Buckets::bucket( 'lcp', 2501 ) );
		$this->assertSame( 11, Buckets::bucket( 'lcp', 90000 ) );
		$this->assertSame( 3, Buckets::bucket( 'inp', 200 ) );
		$this->assertSame( 4, Buckets::bucket( 'cls', 0.1 ) );
		$this->assertSame( 3, Buckets::bucket( 'lcp', 2000 ) );
		$this->assertSame( 6, Buckets::bucket( 'cls', 0.2 ) );
		$this->assertSame( 2, Buckets::bucket( 'cls', 0.04 ) );
	}

	public function test_unknown_metric_throws() {
		$this->expectException( InvalidArgumentException::class );
		Buckets::bucket( 'fid', 1 );
	}

	public function test_lcp_example() {
		$counts = $this->counts(
			array(
				3 => 10,
				4 => 6,
				5 => 4,
			)
		);
		$p75    = Buckets::p75( 'lcp', $counts );
		$this->assertEqualsWithDelta( 2416.7, $p75['value'], 0.05 );
		$this->assertFalse( $p75['open'] );
		$this->assertSame( 20, $p75['n'] );
		$this->assertSame( '2.4 s', Buckets::format( 'lcp', $p75 ) );
		$this->assertSame( 'good', Buckets::rating( 'lcp', $p75 ) );
		$this->assertSame(
			array(
				'good'              => 80,
				'needs-improvement' => 20,
				'poor'              => 0,
			),
			Buckets::shares( 'lcp', $counts )
		);
	}

	public function test_inp_example() {
		$p75 = Buckets::p75(
			'inp',
			$this->counts(
				array(
					1 => 10,
					3 => 15,
					4 => 5,
					7 => 10,
				)
			)
		);
		$this->assertEqualsWithDelta( 250, $p75['value'], 0.001 );
		$this->assertSame( '250 ms', Buckets::format( 'inp', $p75 ) );
		$this->assertSame( 'needs-improvement', Buckets::rating( 'inp', $p75 ) );
	}

	public function test_under_twenty_samples_has_no_figure() {
		$counts = $this->counts( array( 3 => 19 ) );
		$this->assertNull( Buckets::p75( 'lcp', $counts ) );
		$this->assertSame( 'none', Buckets::rating( 'lcp', null ) );
		$this->assertNull( Buckets::shares( 'lcp', $counts ) );
		$this->assertSame( 'Not enough visits yet (19 of 20)', Buckets::not_enough( 19 ) );
		$this->assertSame( 'Not enough visits yet (19 of 20)', Buckets::format( 'lcp', null, 19 ) );
	}

	public function test_exactly_twenty_samples_has_a_figure() {
		$this->assertNotNull( Buckets::p75( 'lcp', $this->counts( array( 3 => 20 ) ) ) );
	}

	public function test_short_counts_array_reads_missing_as_zero() {
		$p75 = Buckets::p75( 'lcp', array( 20 ) );
		$this->assertSame( 20, $p75['n'] );
		$this->assertEqualsWithDelta( 375, $p75['value'], 0.001 );
	}

	public function test_cls_site_20() {
		$p75 = Buckets::p75( 'cls', $this->counts( array( 0 => 25 ) ) );
		$this->assertEqualsWithDelta( 0.0075, $p75['value'], 0.000001 );
		$this->assertSame( '0.01', Buckets::format( 'cls', $p75 ) );
		$this->assertSame( 'good', Buckets::rating( 'cls', $p75 ) );
	}

	public function test_open_bucket() {
		$counts = $this->counts( array( 11 => 20 ) );
		$p75    = Buckets::p75( 'lcp', $counts );
		$this->assertTrue( $p75['open'] );
		$this->assertSame( 8000.0, (float) $p75['value'] );
		$this->assertSame( 'more than 8.0 s', Buckets::format( 'lcp', $p75 ) );
		$this->assertSame( 'poor', Buckets::rating( 'lcp', $p75 ) );
		$this->assertSame( 'more than 2,000 ms', Buckets::format( 'inp', Buckets::p75( 'inp', $counts ) ) );
		$this->assertSame( 'more than 1.00', Buckets::format( 'cls', Buckets::p75( 'cls', $counts ) ) );
		$this->assertSame( 100, Buckets::shares( 'lcp', $counts )['poor'] );
	}

	public function test_formats_from_flag_scenarios() {
		$value = static fn( float $v ): array => array(
			'value' => $v,
			'open'  => false,
			'n'     => 20,
		);
		$this->assertSame( '4.5 s', Buckets::format( 'lcp', $value( 4500 ) ) );
		$this->assertSame( 'poor', Buckets::rating( 'lcp', $value( 4500 ) ) );
		$this->assertSame( '7.0 s', Buckets::format( 'lcp', $value( 7000 ) ) );
		$this->assertSame( '1.9 s', Buckets::format( 'lcp', $value( 1875 ) ) );
		$this->assertSame( '180 ms', Buckets::format( 'inp', $value( 183 ) ) );
		$this->assertSame( 'needs-improvement', Buckets::rating( 'cls', $value( 0.2 ) ) );
		$this->assertSame( 'good', Buckets::rating( 'inp', $value( 200 ) ) );
	}

	public function test_rate_and_format_googles_bare_p75s_at_each_threshold() {
		$cases = array(
			array( 'lcp', 2500.0, 'good', '2.5 s' ),
			array( 'lcp', 2501.0, 'needs-improvement', '2.5 s' ),
			array( 'lcp', 4000.0, 'needs-improvement', '4.0 s' ),
			array( 'lcp', 4001.0, 'poor', '4.0 s' ),
			array( 'inp', 200.0, 'good', '200 ms' ),
			array( 'inp', 201.0, 'needs-improvement', '200 ms' ),
			array( 'inp', 500.0, 'needs-improvement', '500 ms' ),
			array( 'inp', 501.0, 'poor', '500 ms' ),
			array( 'cls', 0.1, 'good', '0.10' ),
			array( 'cls', 0.11, 'needs-improvement', '0.11' ),
			array( 'cls', 0.25, 'needs-improvement', '0.25' ),
			array( 'cls', 0.26, 'poor', '0.26' ),
		);
		foreach ( $cases as list( $metric, $value, $rating, $text ) ) {
			$this->assertSame( $rating, Buckets::rate_value( $metric, $value ), "$metric $value" );
			$this->assertSame( $text, Buckets::format_value( $metric, $value ), "$metric $value" );
		}
		foreach ( array( 'lcp', 'inp', 'cls' ) as $metric ) {
			$this->assertSame( 'none', Buckets::rate_value( $metric, null ) );
			$this->assertSame( 'no figures', Buckets::format_value( $metric, null ) );
		}
	}

	public function test_ttfb_and_fcp_buckets_and_figures() {
		$this->assertSame( 5, Buckets::bucket( 'ttfb', 800 ) );
		$this->assertSame( 6, Buckets::bucket( 'ttfb', 801 ) );
		$this->assertSame( 11, Buckets::bucket( 'ttfb', 90000 ) );
		$this->assertSame( 3, Buckets::bucket( 'fcp', 1800 ) );
		$this->assertSame( 4, Buckets::bucket( 'fcp', 1801 ) );

		$ttfb = Buckets::p75(
			'ttfb',
			$this->counts(
				array(
					4 => 15,
					5 => 5,
				)
			)
		);
		$this->assertEqualsWithDelta( 600, $ttfb['value'], 0.001 );
		$this->assertSame( '600 ms', Buckets::format( 'ttfb', $ttfb ) );
		$this->assertSame( 'good', Buckets::rating( 'ttfb', $ttfb ) );

		$fcp = Buckets::p75( 'fcp', $this->counts( array( 6 => 20 ) ) );
		$this->assertEqualsWithDelta( 2875, $fcp['value'], 0.001 );
		$this->assertSame( '2.9 s', Buckets::format( 'fcp', $fcp ) );
		$this->assertSame( 'needs-improvement', Buckets::rating( 'fcp', $fcp ) );

		$this->assertNull( Buckets::p75( 'fcp', $this->counts( array( 6 => 19 ) ) ) );
	}
}
