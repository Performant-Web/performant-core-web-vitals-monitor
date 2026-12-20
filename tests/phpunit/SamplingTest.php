<?php
/**
 * Sampling: the readers for measuring, pause and rate (SPEC F3).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Sampling;
use WP_UnitTestCase;

/**
 * Covers the acceptance criteria of issue #9 for Sampling's readers.
 */
class SamplingTest extends WP_UnitTestCase {

	/**
	 * Measuring on, not paused, rate 100 as after activation.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'perfvitals_measuring', '1', true );
		update_option( 'perfvitals_paused_day', '', true );
		update_option( 'perfvitals_rate', 100, true );
	}

	/**
	 * Measuring is off when its option is '0'.
	 */
	public function test_measuring_off_when_option_is_zero(): void {
		update_option( 'perfvitals_measuring', '0', true );
		$this->assertFalse( Sampling::is_measuring() );
	}

	/**
	 * Measuring is on when the option is '1' and no pause day is set.
	 */
	public function test_measuring_on_when_not_paused(): void {
		$this->assertTrue( Sampling::is_measuring() );
		$this->assertFalse( Sampling::is_paused() );
	}

	/**
	 * A pause for today stops measuring and reports paused.
	 */
	public function test_pause_today_stops_measuring(): void {
		update_option( 'perfvitals_paused_day', Sampling::today(), true );
		$this->assertTrue( Sampling::is_paused() );
		$this->assertFalse( Sampling::is_measuring() );
	}

	/**
	 * A pause from yesterday has ended by itself: measuring is on again.
	 */
	public function test_pause_from_yesterday_has_ended(): void {
		update_option( 'perfvitals_paused_day', gmdate( 'Y-m-d', strtotime( '-1 day' ) ), true );
		$this->assertFalse( Sampling::is_paused() );
		$this->assertTrue( Sampling::is_measuring() );
	}

	/**
	 * Today is the site's date, not UTC's.
	 */
	public function test_today_is_the_site_date(): void {
		$this->assertSame( wp_date( 'Y-m-d' ), Sampling::today() );
	}

	/**
	 * The rate is a whole number from 1 to 100; anything else is 100 or the nearest bound.
	 *
	 * @dataProvider rate_examples
	 *
	 * @param mixed $stored   Stored option value.
	 * @param int   $expected Expected rate.
	 */
	public function test_rate_is_clamped( $stored, int $expected ): void {
		update_option( 'perfvitals_rate', $stored, true );
		$this->assertSame( $expected, Sampling::rate() );
	}

	/**
	 * Examples from issue #9.
	 *
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public function rate_examples(): array {
		return array(
			'48 stays'    => array( '48', 48 ),
			'zero is one' => array( '0', 1 ),
			'250 is 100'  => array( '250', 100 ),
			'text is 100' => array( 'x', 100 ),
		);
	}

	/**
	 * Reading the state makes no query once the autoloaded options are loaded.
	 */
	public function test_readers_make_no_queries(): void {
		global $wpdb;
		// Prime the option cache, as a front-end request has it already.
		Sampling::is_measuring();
		Sampling::rate();

		$before = $wpdb->num_queries;
		Sampling::is_measuring();
		Sampling::is_paused();
		Sampling::rate();
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
