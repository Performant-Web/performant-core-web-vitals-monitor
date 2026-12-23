<?php
/**
 * The screen's Overview and set-up: SPEC F8.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

use Performant\CoreWebVitalsMonitor\Admin\Screen;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Store;
use WP_UnitTestCase;

/**
 * Server-rendered pieces.
 */
class ScreenTest extends WP_UnitTestCase {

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
}
