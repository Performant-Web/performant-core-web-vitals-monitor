<?php
/**
 * The one-off job that runs the F5 comparison (SPEC F5).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Jobs;

use Performant\CoreWebVitalsMonitor\Changes\Recorder;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;

/**
 * Started by the four hooks and by the daily sweep; the only place the comparison runs.
 */
final class Record {

	const NAME = 'record';

	/**
	 * Register the job with the runner. Adds actions only.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'run' ),
				'on_failure' => static function ( string $error ): void {
					Daily::note_failure( 'Record', $error );
				},
				'on_success' => static function (): void {
					Daily::clear_failure( 'Record' );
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
		$found = Recorder::compare();
		if ( $found > 0 ) {
			Events::record( 'changes', array( 'found' => $found ) );
		}
		return false;
	}

	/**
	 * The sweep's step: start a run, without a note.
	 */
	public static function sweep_step(): bool {
		Jobs::start( self::NAME );
		return false;
	}
}
