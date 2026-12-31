<?php
/**
 * The Overview's timeline: SPEC F6.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Admin\Timeline;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/../fixtures/vitals/Lab.php';

/**
 * Five charts, gaps under 20 samples, labels, device and budget.
 */
class TimelineTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
	}

	private function row( int $ago, int $n, string $device = 'phone' ): array {
		return array( 'days_ago' => $ago, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => $device, 'counts' => array( 'l3' => $n ) );
	}

	/**
	 * The LCP chart's SVG.
	 *
	 * @param string $html The timeline.
	 */
	private function lcp( string $html ): string {
		preg_match_all( '#<svg.*?</svg>#s', $html, $m );
		return $m[0][0];
	}

	public function test_change_worse_draws_five_charts_with_one_mark(): void {
		Lab::load( 'change-worse' );
		$html = Timeline::render( 'all' );
		$this->assertSame( 5, substr_count( $html, '<svg' ) );
		$this->assertSame( 5, substr_count( $html, 'role="img"' ) );
		preg_match_all( '#<svg.*?</svg>#s', $html, $m );
		foreach ( $m[0] as $svg ) {
			$this->assertSame( 1, substr_count( $svg, 'perfvitals-mark' ) );
		}
		foreach ( array( 3, 4 ) as $i ) {
			$this->assertStringContainsString( 'Last 7 days: Not enough visits yet (0 of 20).', $m[0][ $i ] );
		}
		$text = Log::text( Log::rows_between( '2000-01-01', '2100-01-01' )[0] );
		$this->assertStringContainsString( '<title>', $html );
		$this->assertStringContainsString( esc_html( $text ), $html );
		foreach ( array( '<script', '<style', '<link' ) as $tag ) {
			$this->assertStringNotContainsString( $tag, $html );
		}
	}

	public function test_a_day_under_20_samples_is_a_gap(): void {
		// Windows ending 11, 10 and 9 days ago hold 20, 19 and 20 samples.
		Lab::load_rows( array( 'daily' => array( $this->row( 17, 1 ), $this->row( 12, 19 ), $this->row( 9, 1 ) ) ) );
		$svg = $this->lcp( Timeline::render( 'all' ) );
		preg_match( '#<path[^>]* d="([^"]*)"#', $svg, $m );
		$this->assertMatchesRegularExpression( '/[ML]628 /', $m[1] );
		$this->assertDoesNotMatchRegularExpression( '/[ML]636 /', $m[1] );
		$this->assertMatchesRegularExpression( '/M644 /', $m[1] );
	}

	public function test_label_names_figure_and_changes(): void {
		Lab::load( 'change-worse' );
		$html = Timeline::render( 'all' );
		$this->assertStringContainsString( 'Last 7 days: 3.4 s, Needs improvement', $html );
		$this->assertStringContainsString( '1 day with changes', $html );
	}

	public function test_thin_last_week_says_not_enough(): void {
		Lab::load_rows( array( 'daily' => array( $this->row( 0, 5 ) ) ) );
		$this->assertStringContainsString( 'Not enough visits yet (5 of 20)', Timeline::render( 'all' ) );
		$this->assertStringContainsString( '0 days with changes', Timeline::render( 'all' ) );
	}

	public function test_device_and_budget(): void {
		global $wpdb;
		Lab::load_rows( array( 'daily' => array( $this->row( 0, 25, 'phone' ), $this->row( 0, 5, 'desktop' ) ) ) );
		$this->assertStringContainsString( 'Not enough visits yet (5 of 20)', Timeline::render( 'desktop' ) );
		$this->assertStringContainsString( 'Last 7 days: 1.9 s', Timeline::render( 'phone' ) );
		$before = $wpdb->num_queries;
		Timeline::render( 'all' );
		$this->assertSame( 2, $wpdb->num_queries - $before );
	}
}
