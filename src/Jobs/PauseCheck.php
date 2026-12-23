<?php
/**
 * The pause check: every 15 minutes while measuring is on (SPEC F3).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Jobs;

use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;

/**
 * Applies the pause rule. Reads and writes nothing when measuring is off.
 */
final class PauseCheck {

	const NAME     = 'pause_check';
	const INTERVAL = 900;

	/**
	 * Register the job with the runner. Adds actions only.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'run' ),
				'on_failure' => static function ( string $error ): void {
					Daily::note_failure( 'PauseCheck', $error );
				},
				'on_success' => static function (): void {
					Daily::clear_failure( 'PauseCheck' );
				},
			)
		);
	}

	/**
	 * One run. Never more work to do.
	 */
	public static function run(): bool {
		if ( Lifecycle::dormant() ) {
			return false;
		}
		if ( '1' === (string) get_option( 'perfvitals_measuring', '0' ) ) {
			Sampling::pause_check();
		}
		return false;
	}

	/**
	 * Start the 15-minute schedule (the switch calls this).
	 */
	public static function schedule(): void {
		self::register();
		Jobs::every( self::NAME, self::INTERVAL );
	}

	/**
	 * Stop the schedule (the switch calls this).
	 */
	public static function unschedule(): void {
		Jobs::cancel( self::NAME );
	}
}
