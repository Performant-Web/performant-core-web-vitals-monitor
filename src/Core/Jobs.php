<?php
/**
 * The background job runner (CORE C5): Action Scheduler when it is loaded, otherwise WP-Cron.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Core;

use Throwable;

/**
 * Registers jobs, schedules them, runs them under a time limit and a per-job lock, and records a failure.
 * Knows nothing about vitals. Registering a job only adds actions: nothing is scheduled or queried on a page view.
 */
final class Jobs {

	const OPTION       = 'perfvitals_jobs';
	const LOCK_PREFIX  = 'perfvitals_joblock_';
	const HOOK_PREFIX  = 'perfvitals_job_';
	const GROUP        = 'perfvitals';
	const DEFAULT_TIME = 20;
	const LOCK_GRACE   = 60;

	/**
	 * Registered jobs by name.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static $jobs = array();

	/**
	 * A runner forced by tests: 'wp-cron', 'action-scheduler' or null.
	 *
	 * @var string|null
	 */
	private static $forced = null;

	/**
	 * Intervals asked for in this request, so the schedule exists before its first event does.
	 *
	 * @var int[]
	 */
	private static $intervals = array();

	/**
	 * Register a job.
	 *
	 * @param string              $name Short name: letters, digits and underscores.
	 * @param array<string,mixed> $args callback( float $deadline ): bool (true when more work is left), time_limit
	 *                                  (seconds, default 20), on_failure( string $error ), on_success().
	 */
	public static function register( string $name, array $args ): void {
		if ( isset( self::$jobs[ $name ]['handler'] ) ) {
			remove_action( self::hook( $name ), self::$jobs[ $name ]['handler'] );
			remove_action( self::hook( $name, true ), self::$jobs[ $name ]['handler'] );
		}
		$handler = static function () use ( $name ): void {
			self::run( $name );
		};
		add_action( self::hook( $name ), $handler );
		add_action( self::hook( $name, true ), $handler );

		self::$jobs[ $name ] = array(
			'callback'   => $args['callback'] ?? null,
			'time_limit' => max( 1, (int) ( $args['time_limit'] ?? self::DEFAULT_TIME ) ),
			'on_failure' => $args['on_failure'] ?? null,
			'on_success' => $args['on_success'] ?? null,
			'handler'    => $handler,
		);
		add_filter( 'cron_schedules', array( self::class, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval -- Intervals come from our own schedules.
	}

	/**
	 * Choose the runner, for tests only.
	 *
	 * @internal
	 * @param string|null $runner 'wp-cron', 'action-scheduler' or null for automatic.
	 */
	public static function use_runner( ?string $runner ): void {
		self::$forced = $runner;
	}

	/**
	 * Schedule one run now, unless one is already pending.
	 *
	 * @param string $name Job name.
	 */
	public static function start( string $name ): bool {
		$hook = self::hook( $name );
		if ( self::pending( $hook ) ) {
			return false;
		}
		return self::schedule_single( $hook );
	}

	/**
	 * Add a recurring schedule, unless one exists.
	 *
	 * @param string $name    Job name.
	 * @param int    $seconds Interval.
	 */
	public static function every( string $name, int $seconds ): bool {
		$hook = self::hook( $name, true );
		if ( $seconds < 1 || self::pending( $hook ) ) {
			return false;
		}
		if ( 'action-scheduler' === self::runner() ) {
			return 0 !== as_schedule_recurring_action( time() + $seconds, $seconds, $hook, array(), self::GROUP, true );
		}
		self::$intervals[] = $seconds;
		return false !== wp_schedule_event( time() + $seconds, 'perfvitals_every_' . $seconds, $hook );
	}

	/**
	 * Add a recurring daily schedule, first at the next occurrence of a site-time hour, unless one exists.
	 *
	 * @param string $name                 Job name.
	 * @param int    $seconds_after_midnight Time of day in the site's time zone.
	 */
	public static function daily_at( string $name, int $seconds_after_midnight ): bool {
		$hook = self::hook( $name, true );
		if ( self::pending( $hook ) ) {
			return false;
		}
		$seconds = max( 0, min( 86399, $seconds_after_midnight ) );
		$now     = new \DateTimeImmutable( 'now', wp_timezone() );
		$at      = $now->setTime( intdiv( $seconds, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 );
		if ( $at <= $now ) {
			$at = $at->modify( '+1 day' )->setTime( intdiv( $seconds, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 );
		}
		$first = $at->getTimestamp();
		if ( 'action-scheduler' === self::runner() ) {
			return 0 !== as_schedule_recurring_action( $first, DAY_IN_SECONDS, $hook, array(), self::GROUP, true );
		}
		return false !== wp_schedule_event( $first, 'daily', $hook );
	}

	/**
	 * Remove every pending and recurring run of a job.
	 *
	 * @param string $name Job name.
	 */
	public static function cancel( string $name ): void {
		foreach ( array( self::hook( $name ), self::hook( $name, true ) ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
			if ( self::as_ready() ) {
				as_unschedule_all_actions( $hook, array(), self::GROUP );
			}
		}
	}

	/**
	 * Remove every schedule of every job hook of ours, whichever runner holds it.
	 */
	public static function unschedule_all(): void {
		$hooks = array();
		foreach ( array_keys( self::$jobs ) as $name ) {
			$hooks[] = self::hook( $name );
			$hooks[] = self::hook( $name, true );
		}
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				$hooks[] = (string) $hook;
			}
		}
		if ( self::as_ready() ) {
			$query = array(
				'group'    => self::GROUP,
				'per_page' => -1,
				'status'   => 'pending',
			);
			foreach ( as_get_scheduled_actions( $query ) as $action ) {
				$hooks[] = $action->get_hook();
			}
		}
		foreach ( array_unique( $hooks ) as $hook ) {
			if ( 0 !== strpos( $hook, self::HOOK_PREFIX ) ) {
				continue;
			}
			wp_clear_scheduled_hook( $hook );
			if ( self::as_ready() ) {
				as_unschedule_all_actions( $hook, array(), self::GROUP );
			}
		}
	}

	/**
	 * Forget Action Scheduler's record of our group: its finished and canceled runs, their log lines and the
	 * group row. Action Scheduler keeps them after unscheduling, so without this uninstall leaves rows of ours.
	 * Direct queries: Action Scheduler has no API to delete a group, and may not be loaded at uninstall.
	 */
	public static function forget_group(): void {
		global $wpdb;
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The tables are Action Scheduler's, by name.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) !== $groups ) {
			return;
		}
		$group = $wpdb->get_var( $wpdb->prepare( 'SELECT group_id FROM %i WHERE slug = %s', $groups, self::GROUP ) );
		if ( null === $group ) {
			return;
		}
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		$logs    = $wpdb->prefix . 'actionscheduler_logs';
		$wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l INNER JOIN %i a ON a.action_id = l.action_id WHERE a.group_id = %d', $logs, $actions, $group ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE group_id = %d', $actions, $group ) );
		$wpdb->delete( $groups, array( 'group_id' => (int) $group ) );
		// phpcs:enable
	}

	/**
	 * Where a job stands.
	 *
	 * @param string $name Job name.
	 * @return array{scheduled:int|null,runner:string,last_run:int|null,last_error:array<string,mixed>|null}
	 */
	public static function status( string $name ): array {
		$next = array();
		foreach ( array( self::hook( $name ), self::hook( $name, true ) ) as $hook ) {
			$time = wp_next_scheduled( $hook );
			if ( $time ) {
				$next[] = (int) $time;
			}
			if ( self::as_ready() ) {
				$time = as_next_scheduled_action( $hook, null, self::GROUP );
				if ( is_int( $time ) ) {
					$next[] = $time;
				}
			}
		}
		$saved = self::saved();
		return array(
			'scheduled'  => $next ? min( $next ) : null,
			'runner'     => self::runner(),
			'last_run'   => $saved[ $name ]['last_run'] ?? null,
			'last_error' => $saved[ $name ]['last_error'] ?? null,
		);
	}

	/**
	 * Add the WP-Cron intervals of our recurring events: perfvitals_every_<seconds>.
	 *
	 * @param array<string,mixed> $schedules Known schedules.
	 * @return array<string,mixed>
	 */
	public static function cron_schedules( $schedules ) {
		$schedules = (array) $schedules;
		foreach ( self::$intervals as $seconds ) {
			$schedules[ 'perfvitals_every_' . $seconds ] = array(
				'interval' => $seconds,
				'display'  => sprintf( 'Every %d seconds', $seconds ),
			);
		}
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( (array) $events as $hook => $entries ) {
				if ( 0 !== strpos( (string) $hook, self::HOOK_PREFIX ) ) {
					continue;
				}
				foreach ( (array) $entries as $entry ) {
					$schedule = (string) $entry['schedule'];
					if ( preg_match( '/^perfvitals_every_(\d+)$/', $schedule, $match ) ) {
						$schedules[ $schedule ] = array(
							'interval' => (int) $match[1],
							/* translators: %d: seconds */
							'display'  => sprintf( 'Every %d seconds', (int) $match[1] ),
						);
					}
				}
			}
		}
		return $schedules;
	}

	/**
	 * Run a job once: lock, call, record, and schedule the next batch when there is more.
	 *
	 * @param string $name Job name.
	 */
	private static function run( string $name ): void {
		$job = self::$jobs[ $name ] ?? null;
		if ( null === $job || ! is_callable( $job['callback'] ) || ! self::lock( $name, (int) $job['time_limit'] ) ) {
			return;
		}
		try {
			$more = self::attempt( $name, $job );
		} finally {
			delete_option( self::LOCK_PREFIX . $name );
		}
		if ( $more ) {
			self::schedule_single( self::hook( $name ) );
		}
	}

	/**
	 * The callback, its record and its hooks. Returns whether more work is left.
	 *
	 * @param string              $name Job name.
	 * @param array<string,mixed> $job  The registered job.
	 */
	private static function attempt( string $name, array $job ): bool {
		try {
			$more = (bool) call_user_func( $job['callback'], microtime( true ) + $job['time_limit'] );
		} catch ( Throwable $e ) {
			self::fail( $name, $e->getMessage(), $job['on_failure'] );
			return false;
		}
		self::save( $name, null );
		self::contained( $name, $job['on_success'], array() );
		return $more;
	}

	/**
	 * Record a run's error and tell the job's failure hook. The hook's own throw is contained too.
	 *
	 * @param string $name       Job name.
	 * @param string $error      The error text.
	 * @param mixed  $on_failure The job's failure hook, or null.
	 */
	private static function fail( string $name, string $error, $on_failure ): void {
		Events::failure( 'job', $error, array( 'object' => $name ) );
		self::save( $name, $error );
		self::contained( $name, $on_failure, array( $error ) );
	}

	/**
	 * Call a job hook from the runner. A throw is recorded once and never escapes a run (CORE C5).
	 *
	 * @param string  $name     Job name.
	 * @param mixed   $callback The hook, or null.
	 * @param mixed[] $args     Its arguments.
	 */
	private static function contained( string $name, $callback, array $args ): void {
		if ( ! is_callable( $callback ) ) {
			return;
		}
		try {
			call_user_func_array( $callback, $args );
		} catch ( Throwable $e ) {
			Events::failure( 'job', $e->getMessage(), array( 'object' => $name ) );
		}
	}

	/**
	 * Take the job's lock. A lock younger than the time limit plus a minute is a run still going.
	 *
	 * @param string $name       Job name.
	 * @param int    $time_limit Seconds.
	 */
	private static function lock( string $name, int $time_limit ): bool {
		$option = self::LOCK_PREFIX . $name;
		if ( add_option( $option, time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( $option, 0 ) < $time_limit + self::LOCK_GRACE ) {
			return false;
		}
		update_option( $option, time(), false );
		return true;
	}

	/**
	 * Remember the end of a run.
	 *
	 * @param string      $name  Job name.
	 * @param string|null $error The error, or null for success.
	 */
	private static function save( string $name, ?string $error ): void {
		$saved          = self::saved();
		$saved[ $name ] = array(
			'last_run'   => time(),
			'last_error' => null === $error ? null : array(
				'text' => $error,
				'time' => time(),
			),
		);
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, wp_json_encode( $saved ), '', false );
		} else {
			update_option( self::OPTION, wp_json_encode( $saved ), false );
		}
	}

	/**
	 * The stored per-job records.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function saved(): array {
		$saved = json_decode( (string) get_option( self::OPTION, '{}' ), true );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Schedule a one-off run now on the current runner.
	 *
	 * @param string $hook Hook name.
	 */
	private static function schedule_single( string $hook ): bool {
		if ( 'action-scheduler' === self::runner() ) {
			return 0 !== as_schedule_single_action( time(), $hook, array(), self::GROUP, true );
		}
		return true === wp_schedule_single_event( time(), $hook );
	}

	/**
	 * Whether either runner holds a run of this hook.
	 *
	 * @param string $hook Hook name.
	 */
	private static function pending( string $hook ): bool {
		if ( false !== wp_next_scheduled( $hook ) ) {
			return true;
		}
		return self::as_ready() && as_has_scheduled_action( $hook, null, self::GROUP );
	}

	/**
	 * The runner for a new schedule.
	 */
	private static function runner(): string {
		if ( null !== self::$forced ) {
			return self::$forced;
		}
		return self::as_ready() ? 'action-scheduler' : 'wp-cron';
	}

	/**
	 * Whether Action Scheduler is loaded and ready.
	 */
	private static function as_ready(): bool {
		return function_exists( 'as_schedule_single_action' ) && did_action( 'action_scheduler_init' ) > 0;
	}

	/**
	 * A job's hook name.
	 *
	 * @param string $name      Job name.
	 * @param bool   $recurring The recurring hook rather than the one-off.
	 */
	private static function hook( string $name, bool $recurring = false ): string {
		return self::HOOK_PREFIX . $name . ( $recurring ? '_recurring' : '' );
	}
}
