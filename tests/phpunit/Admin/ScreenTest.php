<?php
/**
 * The screen's Overview and set-up: SPEC F8.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

use Performant\CoreWebVitalsMonitor\Admin\Overview;
use Performant\CoreWebVitalsMonitor\Admin\Screen;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Store;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Server-rendered pieces.
 */
class ScreenTest extends WP_UnitTestCase {

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function overview( string $scenario, array $get = array() ): string {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( $scenario );
		$_GET = $get;
		return Overview::html();
	}

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		update_option( 'perfvitals_measuring', '0' );
	}

	public function test_empty_table_shows_first_text_and_switch() {
		$html = Screen::switch_html();
		$this->assertStringContainsString( 'Nothing is measured yet.', $html );
		$this->assertStringContainsString( 'Measure real visitors', $html );
	}

	public function test_with_a_row_says_measuring_is_off() {
		Store::add_sample( gmdate( 'Y-m-d' ), 'home', 'front', 'phone', array( 'l' => 1 ) );
		$html = Screen::switch_html();
		$this->assertSame( 1, Store::count_rows() );
		$this->assertStringContainsString( 'Measuring is off.', $html );
		$this->assertStringNotContainsString( 'Nothing is measured yet.', $html );
	}

	public function test_a_visit_clears_a_table_error() {
		Lifecycle::update_state( array( 'table_error' => 'boom' ) );
		Screen::prepare();
		$this->assertArrayNotHasKey( 'table_error', Lifecycle::state() );
	}

	public function test_site_20_cards() {
		$html = $this->overview( 'site-20' );
		$this->assertStringContainsString( '2.4 s', $html );
		$this->assertStringContainsString( 'Good', $html );
		$this->assertStringContainsString( 'from 20 measured visits', $html );
		$this->assertStringContainsString( 'Good 80%, Needs improvement 20%, Poor 0%', $html );
		$this->assertStringContainsString( 'Not enough visits yet (0 of 20)', $html );
		$this->assertStringContainsString( '0.01', $html );
	}

	public function test_flag_worse_and_thin() {
		$html = $this->overview( 'flag-worse' );
		$this->assertStringContainsString( '1.9 s → 3.4 s', $html );
		$this->assertStringContainsString( 'Got worse', $html );
		// A thin current window shows the Must never 7 text and no flag (F4); an unknown flag shows a dash.
		$thin = $this->overview( 'flag-thin' );
		$this->assertStringContainsString( 'Not enough visits yet (19 of 20)', $thin );
		$this->assertStringNotContainsString( 'Got worse', $thin );
		Lab::load_rows(
			array(
				'daily' => array(
					array( 'days_ago' => 40, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'views' => 19, 'counts' => array( 'l3' => 19 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
					array( 'days_ago' => 5, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'views' => 20, 'counts' => array( 'l6' => 20 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				),
			)
		);
		$this->assertStringContainsString( '<p>—</p>', Overview::html() );
	}

	public function test_filters_fall_back() {
		$_GET = array(
			'window' => '5',
			'device' => 'tablet',
		);
		$this->assertSame( 28, Overview::window() );
		$this->assertSame( 'all', Overview::device() );
		$html = $this->overview( 'site-20', array( 'device' => 'desktop' ) );
		$this->assertSame( 3, substr_count( $html, 'Not enough visits yet (0 of 20)' ) );
	}

	public function test_empty_states() {
		$none = $this->overview( 'site-20' );
		$this->assertStringContainsString( 'perfvitals-card', $none );
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		$this->assertStringNotContainsString( 'perfvitals-card', Overview::html() );
		update_option( 'perfvitals_measuring', '1' );
		$html = Overview::html();
		$this->assertStringContainsString( 'Waiting for the first visits.', $html );
		$this->assertStringNotContainsString( 'perfvitals-card', $html );
		update_option( 'perfvitals_measuring', '0' );
		Lab::load_rows(
			array(
				'daily' => array(
					array(
						'days_ago' => 10,
						'page_key' => 'home',
						'template' => 'home',
						'device'   => 'phone',
						'views'    => 25,
						'counts'   => array( 'l3' => 25 ),
					),
				),
			)
		);
		$_GET = array( 'window' => '7' );
		$this->assertStringContainsString( 'Measuring is off.', Screen::switch_html() );
		$this->assertSame( 3, substr_count( Overview::html(), 'Not enough visits yet (0 of 20)' ) );
	}

	public function test_overview_query_budget() {
		global $wpdb;
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'site-20' );
		$before = $wpdb->num_queries;
		Overview::html();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}
}
