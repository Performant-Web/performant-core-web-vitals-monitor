<?php
/**
 * Whether measuring is on now, and at what rate (SPEC F1, F2, F3).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use Performant\CoreWebVitalsMonitor\Core\Events;

/**
 * Readers (all options autoloaded, 0 queries), and F3's pause rule and rate rule.
 */
final class Sampling {

	/**
	 * Measuring is switched on and not paused today.
	 */
	public static function is_measuring(): bool {
		return '1' === (string) get_option( 'perfvitals_measuring', '0' ) && ! self::is_paused();
	}

	/**
	 * Paused for today.
	 */
	public static function is_paused(): bool {
		$day = get_option( 'perfvitals_paused_day', '' );
		return is_string( $day ) && '' !== $day && self::today() === $day;
	}

	/**
	 * Share of visits measured, 1 to 100 (100 when not a number).
	 */
	public static function rate(): int {
		$rate = get_option( 'perfvitals_rate', 100 );
		if ( ! is_numeric( $rate ) ) {
			return 100;
		}
		return max( 1, min( 100, (int) $rate ) );
	}

	/**
	 * Today in the site's time zone (SPEC §8: a day).
	 */
	public static function today(): string {
		return (string) wp_date( 'Y-m-d' );
	}

	/**
	 * Visits a day the site aims to measure at most (SPEC F3): 5,000, never under 100.
	 */
	public static function target(): int {
		return max( 100, (int) apply_filters( 'perfvitals_daily_target', 5000 ) );
	}

	/**
	 * The pause rule: at twice the target for today, stop measuring until midnight.
	 *
	 * @return bool Whether this call paused measuring.
	 */
	public static function pause_check(): bool {
		if ( self::is_paused() ) {
			return false;
		}
		$views  = Store::views_on( self::today() );
		$target = self::target();
		if ( $views < 2 * $target ) {
			return false;
		}
		update_option( 'perfvitals_paused_day', self::today(), true );
		Events::record(
			'paused',
			array(
				'views'  => $views,
				'target' => $target,
			)
		);
		return true;
	}

	/**
	 * The rate rule: once a day, set the rate from yesterday's visits. Does nothing when it already ran today.
	 */
	public static function apply_rate(): void {
		$today = self::today();
		if ( ( Lifecycle::state()['rate_day'] ?? '' ) === $today ) {
			return;
		}
		$yesterday = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
		$views     = Store::views_on( $yesterday );
		if ( $views > 0 ) {
			$rate = (int) floor( self::rate() * self::target() / $views );
			update_option( 'perfvitals_rate', min( 100, max( 1, $rate ) ), true );
		}
		Lifecycle::update_state( array( 'rate_day' => $today ) );
	}
}
