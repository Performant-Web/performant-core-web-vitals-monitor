<?php
/**
 * The daily job: the rate rule, then the tidy steps (SPEC F3).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Jobs;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;

/**
 * Runs once a day after 00:15 site time. Each step is a callable( float $deadline ): bool that returns true
 * when it has more to do; the run then asks for another and resumes at that step. The tidy issue adds the steps.
 */
final class Daily {

	const NAME = 'daily';

	/**
	 * Steps set by tests; null means the real list.
	 *
	 * @var callable[]|null
	 */
	private static $steps = null;

	/**
	 * Register the job with the runner. Adds actions only.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'run' ),
				'time_limit' => 20,
				'on_failure' => static function ( string $error ): void {
					self::note_failure( 'Daily', $error );
				},
				'on_success' => static function (): void {
					self::clear_failure( 'Daily' );
				},
			)
		);
	}

	/**
	 * Start the daily schedule, first at 00:15 site time.
	 */
	public static function schedule(): void {
		self::register();
		Jobs::daily_at( self::NAME, 15 * MINUTE_IN_SECONDS );
	}

	/**
	 * Replace the step list, for tests only.
	 *
	 * @internal
	 * @param callable[]|null $steps Steps, or null for the real list.
	 */
	public static function use_steps( ?array $steps ): void {
		self::$steps = $steps;
	}

	/**
	 * One run.
	 *
	 * @param float $deadline When to stop, as a microtime.
	 * @return bool Whether more work is left.
	 */
	public static function run( float $deadline = 0.0 ): bool {
		Sampling::apply_rate();

		$steps = array_values( self::$steps ?? array() );
		$from  = (int) ( Lifecycle::state()['daily_step'] ?? 0 );
		foreach ( array_slice( $steps, $from, null, true ) as $i => $step ) {
			if ( call_user_func( $step, $deadline ) ) {
				Lifecycle::update_state( array( 'daily_step' => $i ) );
				return true;
			}
		}

		Lifecycle::update_state(
			array(
				'daily_finished_at' => time(),
				'daily_step'        => null,
			)
		);
		Events::record(
			'daily',
			array(
				'rate'    => Sampling::rate(),
				'folded'  => 0,
				'deleted' => 0,
				'changes' => 0,
			)
		);
		return false;
	}

	/**
	 * Remember the last failed job (SPEC F8).
	 *
	 * @param string $job   PauseCheck or Daily.
	 * @param string $error What went wrong.
	 */
	public static function note_failure( string $job, string $error ): void {
		Lifecycle::update_state(
			array(
				'failed_job' => array(
					'job'   => $job,
					'error' => $error,
					'time'  => time(),
				),
			)
		);
	}

	/**
	 * Forget the failure when it names this job.
	 *
	 * @param string $job PauseCheck or Daily.
	 */
	public static function clear_failure( string $job ): void {
		$failed = Lifecycle::state()['failed_job'] ?? null;
		if ( is_array( $failed ) && ( $failed['job'] ?? '' ) === $job ) {
			Lifecycle::update_state( array( 'failed_job' => null ) );
		}
	}
}
