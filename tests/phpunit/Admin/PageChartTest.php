<?php
/**
 * One page's chart page: SPEC F9.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB

use Performant\CoreWebVitalsMonitor\Admin\PageChart;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/../fixtures/vitals/Lab.php';

/**
 * Chart, empty states, marks, device, deleted post, missing table, budget.
 */
class PageChartTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		Lab::load( 'page-chart' );
	}

	private function html( string $key = 'post:5', string $device = 'desktop' ): string {
		return PageChart::html( $key, 'single:post', $device );
	}

	public function test_lcp_chart_has_89_points_and_others_are_thin(): void {
		foreach ( array( 'desktop', 'all' ) as $device ) {
			$html = $this->html( 'post:5', $device );
			preg_match_all( '#<svg.*?</svg>#s', $html, $m );
			$this->assertCount( 3, $m[0] );
			preg_match( '#<path[^>]* d="([^"]*)"#', $m[0][0], $p );
			$this->assertSame( 89, substr_count( $p[1], 'M' ) + substr_count( $p[1], 'L' ) );
			$this->assertStringContainsString( '1.9 s', $m[0][0] );
			$this->assertStringNotContainsString( '<path', $m[0][1] );
			$this->assertSame( 2, substr_count( $html, '<p>Not enough visits yet (0 of 20)</p>' ) );
		}
	}

	public function test_one_change_gives_one_mark_per_chart_and_nothing_loads(): void {
		Lab::load_rows(
			array(
				'daily'   => ( require dirname( __DIR__ ) . '/../fixtures/vitals/scenarios/page-chart.php' )['daily'],
				'changes' => array( array( 'days_ago' => 30, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'shop/shop.php', 'name' => 'Shop', 'from_text' => '1.0', 'to_text' => '2.0' ) ),
			)
		);
		$html = $this->html();
		preg_match_all( '#<svg.*?</svg>#s', $html, $m );
		foreach ( $m[0] as $svg ) {
			$this->assertSame( 1, substr_count( $svg, 'perfvitals-mark' ) );
		}
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<link', $html );
		$this->assertStringContainsString( esc_html( "Changes marked here are the site's, not only this page's." ), $html );
	}

	public function test_other_device_reads_thin_not_empty(): void {
		$html = $this->html( 'post:5', 'phone' );
		$this->assertSame( 3, substr_count( $html, '<p>Not enough visits yet (0 of 20)</p>' ) );
		$this->assertStringNotContainsString( 'Nothing was measured for this page', $html );
	}

	public function test_unknown_and_bad_keys_are_empty(): void {
		foreach ( array( 'post:999', 'Bad Key' ) as $key ) {
			$html = $this->html( $key );
			$this->assertStringContainsString( 'Nothing was measured for this page in the last 90 days.', $html );
			$this->assertStringNotContainsString( '<svg', $html );
		}
	}

	public function test_deleted_post_name(): void {
		$this->assertStringContainsString( '(deleted) post:5', $this->html() );
	}

	public function test_missing_table_draws_nothing(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE ' . Lifecycle::table( 'daily' ) );
		ob_start();
		$html = $this->html();
		$this->assertSame( '', ob_get_clean() );
		$this->assertStringNotContainsString( '<svg', $html );
		Lifecycle::install();
	}

	public function test_budget(): void {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->html();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}
}
