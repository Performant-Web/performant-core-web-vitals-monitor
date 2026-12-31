<?php
/**
 * Stats: figures, flags, overall rating and the lists (SPEC F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use InvalidArgumentException;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Stats;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/vitals/Lab.php';

/**
 * The F4 scenarios and their figures.
 */
class StatsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
	}

	/**
	 * A one-row scenario.
	 *
	 * @param int               $days_ago Age of the row.
	 * @param string            $device   phone or desktop.
	 * @param array<string,int> $counts   Counters.
	 * @param string            $key      Page key.
	 * @return array<string,mixed>
	 */
	private function row( int $days_ago, string $device, array $counts, string $key = 'post:1' ): array {
		return array(
			'days_ago' => $days_ago,
			'page_key' => $key,
			'template' => 'single:post',
			'device'   => $device,
			'counts'   => $counts,
		);
	}

	public function test_site_20(): void {
		Lab::load( 'site-20' );
		$figures = Stats::figures( 'site', '', 28, 'all' );
		$lcp     = $figures['metrics']['lcp'];
		$this->assertSame( 20, $lcp['n'] );
		$this->assertEqualsWithDelta( 2416.7, $lcp['p75']['value'], 0.05 );
		$this->assertSame( 'good', $lcp['rating'] );
		$inp = $figures['metrics']['inp'];
		$this->assertSame( 0, $inp['n'] );
		$this->assertNull( $inp['p75'] );
		$this->assertSame( 'none', $inp['rating'] );
		$this->assertEqualsWithDelta( 0.0075, $figures['metrics']['cls']['p75']['value'], 0.00001 );
		$this->assertSame( 'good', $figures['metrics']['cls']['rating'] );
		$this->assertSame( 'good', $figures['overall'] );
		$this->assertSame( 25, $figures['visits'] );
	}

	public function test_flags(): void {
		Lab::load( 'flag-worse' );
		$lcp = Stats::figures( 'template', 'single:post', 28, 'all' )['metrics']['lcp'];
		$this->assertEqualsWithDelta( 1875, $lcp['previous']['p75']['value'], 0.01 );
		$this->assertSame( 'good', $lcp['previous']['rating'] );
		$this->assertEqualsWithDelta( 3375, $lcp['p75']['value'], 0.01 );
		$this->assertSame( 'needs-improvement', $lcp['rating'] );
		$this->assertSame( 'worse', $lcp['flag'] );

		Lab::load( 'flag-thin' );
		$lcp = Stats::figures( 'page', 'post:1|single:post', 28, 'all' )['metrics']['lcp'];
		$this->assertSame( 'unknown', $lcp['flag'] );
		$this->assertNull( $lcp['p75'] );

		Lab::load( 'flag-same' );
		$lcp = Stats::figures( 'template', 'single:post', 28, 'all' )['metrics']['lcp'];
		$this->assertEqualsWithDelta( 4500, $lcp['previous']['p75']['value'], 0.01 );
		$this->assertEqualsWithDelta( 7000, $lcp['p75']['value'], 0.01 );
		$this->assertSame( 'poor', $lcp['previous']['rating'] );
		$this->assertSame( 'poor', $lcp['rating'] );
		$this->assertSame( 'none', $lcp['flag'] );
	}

	public function test_overall_rating_ignores_ttfb_and_fcp(): void {
		Lab::load_rows( array( 'daily' => array( $this->row( 5, 'phone', array( 'l3' => 20, 'b11' => 20 ) ) ) ) );
		$figures = Stats::figures( 'template', 'single:post', 28, 'all' );
		$this->assertSame( 'good', $figures['overall'] );
		$this->assertSame( 'poor', $figures['metrics']['ttfb']['rating'] );
	}

	public function test_ttfb_flag_worse_leaves_overall_unchanged(): void {
		Lab::load_rows(
			array(
				'daily' => array(
					$this->row( 40, 'phone', array( 'b4' => 70, 'l3' => 70 ) ),
					$this->row( 5, 'phone', array( 'b7' => 70, 'l3' => 70 ) ),
				),
			)
		);
		$figures = Stats::figures( 'template', 'single:post', 28, 'all' );
		$this->assertSame( 'worse', $figures['metrics']['ttfb']['flag'] );
		$this->assertSame( 'good', $figures['overall'] );
	}

	public function test_better_flag(): void {
		Lab::load_rows( array( 'daily' => array( $this->row( 40, 'phone', array( 'l9' => 30 ) ), $this->row( 5, 'phone', array( 'l2' => 30 ) ) ) ) );
		$this->assertSame( 'better', Stats::figures( 'site', '', 28, 'all' )['metrics']['lcp']['flag'] );
	}

	public function test_templates_order(): void {
		Lab::load( 'order' );
		$rows = Stats::templates( 28, 'all' );
		$this->assertSame( array( 90, 40, 500 ), array_column( $rows, 'visits' ) );
		$this->assertSame( array( 'poor', 'poor', 'good' ), array_column( $rows, 'overall' ) );
	}

	public function test_pages_1200(): void {
		Lab::load( 'pages-1200' );
		$rows = Stats::pages( 28, 'all' );
		$this->assertCount( 1000, $rows );
		$keys = array_column( $rows, 'page_key' );
		$this->assertContains( 'post:0000a', $keys );
		$this->assertNotContains( 'post:0999', $keys );
		$this->assertNotContains( 'post:1100', $keys );
		$this->assertSame( 2000, $rows[0]['visits'] );

		$pages = Stats::pages( 28, 'all', 'single:page' );
		$this->assertCount( 200, $pages );

		$this->assertCount( 0, Stats::filter_rating( $rows, 'poor' ) );
		$this->assertCount( 1000, Stats::filter_rating( $rows, 'none' ) );
		$by_visits = Stats::order( array_reverse( $rows ), 'visits' );
		$this->assertSame( 2000, $by_visits[0]['visits'] );
	}

	public function test_device_and_window(): void {
		Lab::load_rows( array( 'daily' => array( $this->row( 2, 'phone', array( 'l3' => 25 ) ), $this->row( 2, 'desktop', array( 'l3' => 30 ) ) ) ) );
		$this->assertSame( 25, Stats::figures( 'site', '', 7, 'phone' )['metrics']['lcp']['n'] );
		$this->assertSame( 30, Stats::figures( 'site', '', 7, 'desktop' )['metrics']['lcp']['n'] );
		$this->assertSame( 55, Stats::figures( 'site', '', 7, 'all' )['metrics']['lcp']['n'] );

		Lab::load_rows( array( 'daily' => array( $this->row( 10, 'phone', array( 'l3' => 25 ) ) ) ) );
		$this->assertSame( array(), Stats::templates( 7, 'all' ) );
		$this->assertSame( array(), Stats::pages( 7, 'all' ) );
		$this->assertCount( 1, Stats::templates( 28, 'all' ) );
		$this->assertCount( 1, Stats::pages( 28, 'all' ) );
	}

	public function test_queries_per_call(): void {
		global $wpdb;
		Lab::load( 'order' );
		$calls = array(
			static fn () => Stats::templates( 28, 'all' ),
			static fn () => Stats::pages( 28, 'all' ),
			static fn () => Stats::figures( 'site', '', 28, 'all' ),
		);
		foreach ( $calls as $call ) {
			$before = $wpdb->num_queries;
			$call();
			$this->assertSame( 2, $wpdb->num_queries - $before );
		}
	}

	public function test_range_reads_make_one_query(): void {
		global $wpdb;
		Lab::load( 'order' );
		$calls = array(
			static fn () => Stats::range_figures( 'site', null, '2020-01-01', '2099-01-01', 'all' ),
			static fn () => Stats::range_templates( '2020-01-01', '2099-01-01', 'all' ),
		);
		foreach ( $calls as $call ) {
			$before = $wpdb->num_queries;
			$call();
			$this->assertSame( 1, $wpdb->num_queries - $before );
		}
	}

	public function test_refuses_unknown_window_and_device(): void {
		$this->expectException( InvalidArgumentException::class );
		Stats::templates( 14, 'all' );
	}

	public function test_refuses_unknown_device(): void {
		$this->expectException( InvalidArgumentException::class );
		Stats::templates( 7, 'tablet' );
	}

	/**
	 * A persistent object cache gives the same figures, and a rate change made through update_option is what is read next.
	 */
	public function test_persistent_object_cache_gives_the_same_figures(): void {
		Lab::load( 'site-20' );
		$without = Stats::figures( 'site', '', 28, 'all' );

		$was = wp_using_ext_object_cache( true );
		try {
			wp_cache_flush();
			Lab::load( 'site-20' );
			$with = Stats::figures( 'site', '', 28, 'all' );
			update_option( 'perfvitals_rate', 48 );
			$rate = \Performant\CoreWebVitalsMonitor\Sampling::rate();
		} finally {
			wp_using_ext_object_cache( $was );
		}

		$this->assertSame( $without, $with );
		$this->assertSame( 48, $rate );
	}
}
