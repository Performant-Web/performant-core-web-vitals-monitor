<?php
/**
 * The daily job: the rate rule, then the tidy steps (SPEC F3).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Jobs;

use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Store;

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
		if ( Lifecycle::dormant() ) {
			return false; // The network was cleaned: nothing of ours is left to work on.
		}
		Sampling::apply_rate();

		$steps = array_values( self::$steps ?? self::tidy_steps() );
		$from  = (int) ( Lifecycle::state()['daily_step'] ?? 0 );
		foreach ( array_slice( $steps, $from, null, true ) as $i => $step ) {
			if ( call_user_func( $step, $deadline ) ) {
				Lifecycle::update_state( array( 'daily_step' => $i ) );
				return true;
			}
		}

		$state = Lifecycle::state();
		Lifecycle::update_state(
			array(
				'daily_finished_at' => time(),
				'daily_step'        => null,
				'daily_folded'      => null,
				'daily_deleted'     => null,
				'daily_capped'      => null,
				'rowcap_deleted'    => empty( $state['daily_capped'] ) ? null : $state['rowcap_deleted'] ?? null,
			)
		);
		Events::record(
			'daily',
			array(
				'rate'    => Sampling::rate(),
				'folded'  => (int) ( $state['daily_folded'] ?? 0 ),
				'deleted' => (int) ( $state['daily_deleted'] ?? 0 ),
				'changes' => 0,
			)
		);
		return false;
	}

	/**
	 * The tidy steps in SPEC F3's order: fold, retention, row cap, change sweep, change log trim.
	 *
	 * @return callable[]
	 */
	private static function tidy_steps(): array {
		return array(
			array( self::class, 'fold_step' ),
			array( self::class, 'retention_step' ),
			array( self::class, 'row_cap_step' ),
			array( Record::class, 'sweep_step' ),
			array( Log::class, 'trim' ),
		);
	}

	/**
	 * Today's date in site time.
	 */
	private static function today(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'today', wp_timezone() );
	}

	/**
	 * Add to a count kept in the run state for the cycle's finish entry.
	 *
	 * @param string $key   State key.
	 * @param int    $count Rows to add.
	 */
	private static function add_count( string $key, int $count ): void {
		if ( $count > 0 ) {
			Lifecycle::update_state( array( $key => (int) ( Lifecycle::state()[ $key ] ?? 0 ) + $count ) );
		}
	}

	/**
	 * Fold the lowest-ranked pages of days over the page limit into `other`.
	 *
	 * @param float $deadline When to stop.
	 * @return bool Whether more is left.
	 */
	public static function fold_step( float $deadline ): bool {
		$max_keys = max( 1, (int) apply_filters( 'perfvitals_max_pages_per_day', 1000 ) );
		$today    = self::today()->format( 'Y-m-d' );
		$day      = Store::day_to_fold( $today, $max_keys );
		if ( null === $day ) {
			return false;
		}
		$more = Store::fold( $day, $max_keys, $deadline );
		self::add_count( 'daily_folded', Store::rows_changed() );
		return $more || null !== Store::day_to_fold( $today, $max_keys );
	}

	/**
	 * Delete rows past the retention time.
	 *
	 * @return bool Whether more is left.
	 */
	public static function retention_step(): bool {
		$keep    = max( 56, (int) apply_filters( 'perfvitals_keep_days', 90 ) );
		$limit   = 1000;
		$deleted = Store::delete_before( self::today()->modify( "-{$keep} days" )->format( 'Y-m-d' ), $limit );
		self::add_count( 'daily_deleted', $deleted );
		return $deleted >= $limit;
	}

	/**
	 * Keep the table under the row cap by deleting the oldest day's rows.
	 *
	 * @return bool Whether more is left.
	 */
	public static function row_cap_step(): bool {
		$cap = max( 1, (int) apply_filters( 'perfvitals_max_rows', 200000 ) );
		if ( Store::count_rows() <= $cap ) {
			return false;
		}
		$deleted = Store::delete_oldest_day( 1000 );
		if ( $deleted > 0 ) {
			self::add_count( 'daily_deleted', $deleted );
			Lifecycle::update_state(
				array(
					'rowcap_deleted' => $cap,
					'daily_capped'   => true,
				)
			);
		}
		return $deleted > 0 && Store::count_rows() > $cap;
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
