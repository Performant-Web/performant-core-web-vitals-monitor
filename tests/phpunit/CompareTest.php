<?php
/**
 * Compare: F6's results, texts and template list.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Compare;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/vitals/Lab.php';

/**
 * The F6 scenarios.
 */
class CompareTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
	}

	private function day( int $ago ): string {
		return ( new DateTimeImmutable( Sampling::today(), wp_timezone() ) )->modify( "-{$ago} days" )->format( 'Y-m-d' );
	}

	public function test_change_worse(): void {
		Lab::load( 'change-worse' );
		$r = Compare::for_day( $this->day( 10 ), 'all' );
		$this->assertSame( 'worse', $r['result'] );
		$this->assertSame( 'Worse after: LCP 1.9 s → 3.4 s', $r['text'] );
		$this->assertSame( 'Measured in the 7 days before and the 7 days after.', $r['measured'] );
		$this->assertSame( array( 'Post: LCP 1.9 s → 3.4 s, got worse' ), $r['templates'] );
		$this->assertSame( array(), $r['others'] );
	}

	public function test_change_recent(): void {
		Lab::load( 'change-recent' );
		$r = Compare::for_day( $this->day( 3 ), 'all' );
		$this->assertSame( 3, $r['k'] );
		$this->assertStringContainsString( 'the 3 days after', $r['measured'] );
		$this->assertSame( 'worse', $r['result'] );
	}

	public function test_change_thin(): void {
		Lab::load( 'change-thin' );
		$r = Compare::for_day( $this->day( 10 ), 'all' );
		$this->assertSame( 'no-data', $r['result'] );
		$this->assertSame( 'Not enough visits to compare (before: 70, after: 19; 20 are needed)', $r['text'] );
	}

	public function test_change_today_is_too_soon(): void {
		Lab::load( 'change-worse' );
		$r = Compare::for_day( $this->day( 0 ), 'all' );
		$this->assertSame( 'too-soon', $r['result'] );
		$this->assertSame( 'Too soon to compare', $r['text'] );
		$this->assertSame( '', $r['measured'] );
		$this->assertSame( array(), $r['templates'] );
	}

	public function test_change_pair(): void {
		Lab::load( 'change-pair' );
		$first  = Compare::for_day( $this->day( 10 ), 'all' );
		$second = Compare::for_day( $this->day( 8 ), 'all' );
		$fmt    = (string) get_option( 'date_format' );
		$this->assertSame( array( wp_date( $fmt, strtotime( $this->day( 8 ) . ' 12:00' ) ) ), $first['others'] );
		$this->assertSame( array( wp_date( $fmt, strtotime( $this->day( 10 ) . ' 12:00' ) ) ), $second['others'] );
		$this->assertStringContainsString( $first['others'][0], $first['others_text'] );
	}

	/**
	 * Seed 10 samples a day before and after a change 10 days ago.
	 *
	 * @param string $before Counter before.
	 * @param string $after  Counter after.
	 */
	private function seed( string $before, string $after ): void {
		$daily = array();
		foreach ( range( 11, 17 ) as $ago ) {
			$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( $before => 10 ) );
		}
		foreach ( range( 3, 9 ) as $ago ) {
			$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( $after => 10 ) );
		}
		Lab::load_rows( array( 'daily' => $daily, 'changes' => array( array( 'days_ago' => 10, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'a/a.php', 'name' => 'A' ) ) ) );
	}

	public function test_steady(): void {
		$this->seed( 'l3', 'l3' );
		$r = Compare::for_day( $this->day( 10 ), 'all' );
		$this->assertSame( 'steady', $r['result'] );
		$this->assertSame( 'No change in rating: LCP 1.9 s → 1.9 s', $r['text'] );
		$this->assertSame( array( 'No template changed rating.' ), $r['templates'] );
	}

	public function test_better(): void {
		$this->seed( 'l6', 'l3' );
		$r = Compare::for_day( $this->day( 10 ), 'all' );
		$this->assertSame( 'better', $r['result'] );
		$this->assertSame( 'Better after: LCP 3.4 s → 1.9 s', $r['text'] );
		$this->assertSame( array( 'Post: LCP 3.4 s → 1.9 s, improved' ), $r['templates'] );
	}

	public function test_ttfb_alone_can_make_it_worse(): void {
		$days = array();
		foreach ( range( 1, 7 ) as $ago ) {
			$days[ 10 + $ago ] = array( 'b4' => 10 );
			$days[ 10 - $ago ] = array( 'b7' => 10 );
		}
		$this->seed_days( $days, array( 10 ) );
		$r = Compare::for_day( $this->day( 10 ), 'all' );
		$this->assertSame( 'worse', $r['result'] );
		$this->assertSame( 'Worse after: TTFB 550 ms → 1,150 ms', $r['text'] );
	}

	/**
	 * Daily rows for post:1 on a phone, and change days, relative to today.
	 *
	 * @param array<int,array<string,int>> $days    Days ago to counts.
	 * @param int[]                        $changes Days ago with a change.
	 */
	private function seed_days( array $days, array $changes ): void {
		$daily = array();
		foreach ( $days as $ago => $counts ) {
			$daily[] = array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => $counts );
		}
		$log = array();
		foreach ( $changes as $ago ) {
			$log[] = array( 'days_ago' => $ago, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => "a{$ago}/a.php", 'name' => "A{$ago}" );
		}
		Lab::load_rows( array( 'daily' => $daily, 'changes' => $log ) );
	}

	/**
	 * Before is D−7 to D−1 and after D+1 to D+7, both ends included: slow days just
	 * outside them, and on D itself, must not count, and 20 samples (10 on each edge
	 * day) are enough to compare.
	 */
	public function test_ranges_stop_at_their_edges(): void {
		$slow = array( 'l6' => 100 );
		$fast = array( 'l3' => 10 );
		$this->seed_days( array( 18 => $slow, 17 => $fast, 11 => $fast, 10 => $slow, 9 => $fast, 3 => $fast, 2 => $slow ), array( 10 ) );
		$r = Compare::for_day( $this->day( 10 ), 'all' );
		$this->assertSame( 'steady', $r['result'], $r['text'] );
		$this->assertSame( 'No change in rating: LCP 1.9 s → 1.9 s', $r['text'] );
		$this->assertSame( 20, $r['metrics']['before']['lcp']['n'] );
		$this->assertSame( 20, $r['metrics']['after']['lcp']['n'] );
	}

	public function test_other_changes_are_the_seven_days_either_side(): void {
		$this->seed_days( array(), array( 18, 17, 10, 3, 2 ) );
		$r   = Compare::for_day( $this->day( 10 ), 'all' );
		$fmt = (string) get_option( 'date_format' );
		$this->assertSame(
			array( wp_date( $fmt, strtotime( $this->day( 17 ) . ' 12:00' ) ), wp_date( $fmt, strtotime( $this->day( 3 ) . ' 12:00' ) ) ),
			$r['others']
		);
	}

	public function test_for_days_equals_for_day_in_three_queries() {
		global $wpdb;
		foreach ( array( 'change-worse', 'change-pair' ) as $scenario ) {
			Lab::load( $scenario );
			$days = array_column( \Performant\CoreWebVitalsMonitor\Changes\Log::days( 1 ), 'day' );
			$this->assertNotEmpty( $days );
			$expected = array();
			foreach ( $days as $day ) {
				$expected[ $day ] = Compare::for_day( $day, 'all' );
			}
			$before = $wpdb->num_queries;
			$got    = Compare::for_days( $days, 'all' );
			$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );
			$this->assertSame( $expected, $got, $scenario );
		}
	}
}
