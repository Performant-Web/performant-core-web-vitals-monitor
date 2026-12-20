<?php
/**
 * The job runner (CORE C5).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Core;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use WP_UnitTestCase;

/**
 * Covers Jobs.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Calls the job made.
	 *
	 * @var array<int,float>
	 */
	private $calls = array();

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		$this->calls = array();
	}

	public function tear_down() {
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		parent::tear_down();
	}

	private function register( callable $callback, array $extra = array() ): void {
		Jobs::register( 'x', array_merge( array( 'callback' => $callback ), $extra ) );
	}

	/**
	 * Fire the one-off hook the way WP-Cron does: the event is removed first.
	 */
	private function fire(): void {
		wp_clear_scheduled_hook( 'perfvitals_job_x' );
		do_action( 'perfvitals_job_x' );
	}

	private function pending(): int {
		$count = 0;
		foreach ( _get_cron_array() as $events ) {
			$count += isset( $events['perfvitals_job_x'] ) ? count( $events['perfvitals_job_x'] ) : 0;
		}
		return $count;
	}

	public function test_batches_run_to_the_end() {
		$left = 2;
		$this->register(
			function () use ( &$left ) {
				return $left-- > 0;
			}
		);
		$this->assertTrue( Jobs::start( 'x' ) );
		$this->fire();
		$this->assertSame( 1, $this->pending() );
		$this->fire();
		$this->assertSame( 1, $this->pending() );
		$this->fire();
		$this->assertSame( 0, $this->pending() );
	}

	public function test_schedules_do_not_duplicate() {
		$this->register( '__return_false' );
		$this->assertTrue( Jobs::start( 'x' ) );
		$this->assertFalse( Jobs::start( 'x' ) );
		$this->assertSame( 1, $this->pending() );

		$this->assertTrue( Jobs::every( 'x', 900 ) );
		$this->assertFalse( Jobs::every( 'x', 900 ) );
		$event = wp_get_scheduled_event( 'perfvitals_job_x_recurring' );
		$this->assertSame( 900, $event->interval );
		$this->assertSame( 'perfvitals_every_900', $event->schedule );
	}

	public function test_daily_at_uses_the_site_time_zone() {
		update_option( 'timezone_string', 'Europe/Berlin' );
		$this->register( '__return_false' );
		$this->assertTrue( Jobs::daily_at( 'x', 900 ) );
		$time = wp_next_scheduled( 'perfvitals_job_x_recurring' );
		$at   = ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( new \DateTimeZone( 'Europe/Berlin' ) );
		$this->assertSame( '00:15:00', $at->format( 'H:i:s' ) );
		$this->assertGreaterThan( time(), $time );
		$this->assertLessThanOrEqual( time() + 86400 + 3600, $time );
	}

	public function test_cancel_and_unschedule_all() {
		$this->register( '__return_false' );
		Jobs::start( 'x' );
		Jobs::every( 'x', 900 );
		Jobs::cancel( 'x' );
		$this->assertFalse( wp_next_scheduled( 'perfvitals_job_x' ) );
		$this->assertFalse( wp_next_scheduled( 'perfvitals_job_x_recurring' ) );

		Jobs::start( 'x' );
		Jobs::every( 'x', 900 );
		Jobs::unschedule_all();
		$this->assertFalse( wp_next_scheduled( 'perfvitals_job_x' ) );
		$this->assertFalse( wp_next_scheduled( 'perfvitals_job_x_recurring' ) );
	}

	public function test_deadline_is_twenty_seconds_ahead() {
		$deadline = 0.0;
		$this->register(
			function ( $at ) use ( &$deadline ) {
				$deadline = $at;
				return false;
			}
		);
		$this->fire();
		$this->assertEqualsWithDelta( microtime( true ) + 20, $deadline, 1 );
	}

	public function test_lock() {
		$ran = 0;
		$this->register(
			function () use ( &$ran ) {
				++$ran;
				return false;
			}
		);
		update_option( 'perfvitals_joblock_x', time(), false );
		$this->fire();
		$this->assertSame( 0, $ran );

		update_option( 'perfvitals_joblock_x', time() - 81, false );
		$this->fire();
		$this->assertSame( 1, $ran );
		$this->assertFalse( get_option( 'perfvitals_joblock_x', false ) );
	}

	public function test_lock_is_released_after_a_throw() {
		$this->register(
			function () {
				throw new \RuntimeException( 'boom' );
			}
		);
		$this->fire();
		$this->assertFalse( get_option( 'perfvitals_joblock_x', false ) );
	}

	public function test_failure_is_recorded_and_success_clears_it() {
		$fail     = true;
		$message  = '';
		$succeeds = 0;
		$this->register(
			function () use ( &$fail ) {
				if ( $fail ) {
					throw new \RuntimeException( 'boom' );
				}
				return false;
			},
			array(
				'on_failure' => function ( $error ) use ( &$message ) {
					$message = $error;
				},
				'on_success' => function () use ( &$succeeds ) {
					++$succeeds;
				},
			)
		);
		$this->fire();

		$failures = Events::recent( 10, 'failure' );
		$this->assertCount( 1, $failures );
		$this->assertSame( 'job', $failures[0]['type'] );
		$this->assertSame( 'boom', $message );
		$this->assertSame( 'boom', Jobs::status( 'x' )['last_error']['text'] );
		$this->assertSame( 0, $this->pending() );

		$fail = false;
		$this->fire();
		$this->assertNull( Jobs::status( 'x' )['last_error'] );
		$this->assertSame( 1, $succeeds );
	}

	public function test_a_throwing_on_failure_is_contained() {
		$this->register(
			function () {
				throw new \RuntimeException( 'boom' );
			},
			array(
				'on_failure' => function () {
					throw new \RuntimeException( 'handler broke' );
				},
			)
		);
		$this->fire();

		$this->assertFalse( get_option( 'perfvitals_joblock_x', false ) );
		$this->assertSame( 'boom', Jobs::status( 'x' )['last_error']['text'] );
		$messages = wp_list_pluck( Events::recent( 10, 'failure' ), 'message' );
		$this->assertCount( 2, $messages );
		$this->assertContains( 'handler broke', $messages );
	}

	public function test_a_throwing_on_success_is_contained() {
		$this->register(
			'__return_false',
			array(
				'on_success' => function () {
					throw new \RuntimeException( 'after' );
				},
			)
		);
		$this->fire();

		$this->assertFalse( get_option( 'perfvitals_joblock_x', false ) );
		$this->assertNull( Jobs::status( 'x' )['last_error'] );
		$this->assertCount( 1, Events::recent( 10, 'failure' ) );
	}

	public function test_action_scheduler() {
		if ( ! function_exists( 'as_schedule_single_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		Jobs::use_runner( 'action-scheduler' );
		$this->register( '__return_false' );
		$this->assertTrue( Jobs::start( 'x' ) );
		$this->assertFalse( Jobs::start( 'x' ) );
		$query = array(
			'group'    => 'perfvitals',
			'status'   => 'pending',
			'per_page' => -1,
		);
		$this->assertCount( 1, as_get_scheduled_actions( $query ) );
		Jobs::unschedule_all();
		$this->assertCount( 0, as_get_scheduled_actions( $query ) );
	}
}
