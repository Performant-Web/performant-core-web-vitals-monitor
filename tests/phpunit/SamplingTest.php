<?php
/**
 * Sampling: whether measuring is on now, and the rate (SPEC F1, F2).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Sampling;
use WP_UnitTestCase;

/**
 * Readers only.
 */
class SamplingTest extends WP_UnitTestCase {

	public function test_switch_and_pause() {
		update_option( 'perfvitals_measuring', '0' );
		update_option( 'perfvitals_paused_day', '' );
		$this->assertFalse( Sampling::is_measuring() );

		update_option( 'perfvitals_measuring', '1' );
		$this->assertTrue( Sampling::is_measuring() );
		$this->assertFalse( Sampling::is_paused() );

		update_option( 'perfvitals_paused_day', Sampling::today() );
		$this->assertTrue( Sampling::is_paused() );
		$this->assertFalse( Sampling::is_measuring() );

		update_option( 'perfvitals_paused_day', wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) );
		$this->assertTrue( Sampling::is_measuring() );
	}

	public function test_rate_is_clamped() {
		foreach ( array(
			'48'  => 48,
			'0'   => 1,
			'250' => 100,
			'x'   => 100,
		) as $stored => $expected ) {
			update_option( 'perfvitals_rate', $stored );
			$this->assertSame( $expected, Sampling::rate(), "rate for '$stored'" );
		}
	}

	public function test_readers_make_no_query() {
		global $wpdb;
		update_option( 'perfvitals_measuring', '1' );
		update_option( 'perfvitals_paused_day', '' );
		update_option( 'perfvitals_rate', '48' );
		Sampling::rate();
		$before = $wpdb->num_queries;
		Sampling::is_measuring();
		Sampling::is_paused();
		Sampling::rate();
		Sampling::today();
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
