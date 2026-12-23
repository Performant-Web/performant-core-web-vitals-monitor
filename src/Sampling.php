<?php
/**
 * Whether measuring is on now, and at what rate (SPEC F1, F2, F3).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * Readers only: the pause and rate rules come with F3. All options are autoloaded (0 queries).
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
}
