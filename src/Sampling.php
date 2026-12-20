<?php
/**
 * Readers for measuring, the paused day and the rate (SPEC F3).
 *
 * This class only reads the options. The pause and rate rules that change them come with Jobs\PauseCheck.
 * Every reader uses autoloaded options, so none of them makes a query (SPEC §10).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * Whether measuring is on now, and at what rate.
 */
final class Sampling {

	/** The rate when none is stored or the stored value is not a number. */
	const FULL_RATE = 100;

	/**
	 * Measuring is on and today is not a paused day.
	 *
	 * @return bool
	 */
	public static function is_measuring(): bool {
		return '1' === (string) get_option( 'perfvitals_measuring', '0' ) && ! self::is_paused();
	}

	/**
	 * Measuring was paused today (the option holds today's date).
	 *
	 * @return bool
	 */
	public static function is_paused(): bool {
		return self::today() === (string) get_option( 'perfvitals_paused_day', '' );
	}

	/**
	 * The percentage of page views measured, a whole number from 1 to 100.
	 *
	 * @return int
	 */
	public static function rate(): int {
		$stored = get_option( 'perfvitals_rate', self::FULL_RATE );
		if ( ! is_numeric( $stored ) ) {
			return self::FULL_RATE;
		}
		return max( 1, min( self::FULL_RATE, (int) $stored ) );
	}

	/**
	 * Today's date in the site's time zone, as Y-m-d: the meaning of a "day" in SPEC §8.
	 *
	 * @return string
	 */
	public static function today(): string {
		// wp_date() is typed string|false in the stubs; the format is fixed, so false cannot happen.
		return (string) wp_date( 'Y-m-d' );
	}
}
