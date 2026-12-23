<?php
/**
 * Tests for the F3 jobs.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Jobs;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Jobs\Daily;
use Performant\CoreWebVitalsMonitor\Jobs\PauseCheck;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use WP_UnitTestCase;

/**
 * The rate rule and the daily job (SPEC F3).
 */
class DailyTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::install();
		Lifecycle::update_state(
			array(
				'rate_day'   => null,
				'daily_step' => null,
				'failed_job' => null,
			)
		);
		delete_option( Events::OPTION );
		Daily::use_steps( null );
	}

	public function tear_down() {
		Daily::use_steps( null );
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		parent::tear_down();
	}

	private function row( string $day, int $views ): array {
		return array(
			'day'      => $day,
			'page_key' => 'p',
			'template' => 't',
			'device'   => 'phone',
			'views'    => $views,
		);
	}

	private function yesterday( int $views ): void {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		$day   = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE day = %s", $day ) ); // phpcs:ignore
		if ( $views > 0 ) {
			$wpdb->insert( $table, $this->row( $day, $views ) ); // phpcs:ignore
		}
	}

	private function rate_after( int $rate, int $views ): int {
		update_option( 'perfvitals_rate', $rate );
		Lifecycle::update_state( array( 'rate_day' => null ) );
		$this->yesterday( $views );
		Daily::run();
		return Sampling::rate();
	}

	public function test_rate_rule() {
		$this->assertSame( 48, $this->rate_after( 100, 10400 ) );
		$this->assertSame( 100, $this->rate_after( 48, 1200 ) );
		$this->assertSame( 48, $this->rate_after( 48, 0 ) );
		$this->assertSame( 1, $this->rate_after( 1, 900000 ) );
	}

	public function test_second_run_same_day_leaves_the_rate() {
		$this->assertSame( 48, $this->rate_after( 100, 10400 ) );
		$this->yesterday( 100000 );
		Daily::run();
		$this->assertSame( 48, Sampling::rate() );
	}

	public function test_finished_run_records_and_stays_small() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertFalse( Daily::run() );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertNotEmpty( Lifecycle::state()['daily_finished_at'] );
		$this->assertCount( 1, Events::recent( 50, 'event' ) );
	}

	public function test_a_step_with_more_resumes_without_reapplying_the_rate() {
		$calls = 0;
		Daily::use_steps(
			array(
				static function () use ( &$calls ) {
					return 1 === ++$calls;
				},
			)
		);
		update_option( 'perfvitals_rate', 100 );
		$this->yesterday( 10400 );
		$this->assertTrue( Daily::run() );
		$this->assertSame( 0, Lifecycle::state()['daily_step'] );
		$this->assertCount( 0, Events::recent( 50, 'event' ) );
		$this->yesterday( 100000 );
		$this->assertFalse( Daily::run() );
		$this->assertSame( 48, Sampling::rate() );
		$this->assertArrayNotHasKey( 'daily_step', Lifecycle::state() );
		$this->assertCount( 1, Events::recent( 50, 'event' ) );
	}

	public function test_failure_is_kept_then_cleared() {
		Daily::register();
		$throw = true;
		Daily::use_steps(
			array(
				static function () use ( &$throw ) {
					if ( $throw ) {
						throw new \RuntimeException( 'boom' );
					}
					return false;
				},
			)
		);
		do_action( 'perfvitals_job_daily' );
		$this->assertSame( 'Daily', Lifecycle::state()['failed_job']['job'] );
		$throw = false;
		do_action( 'perfvitals_job_daily' );
		$this->assertArrayNotHasKey( 'failed_job', Lifecycle::state() );
	}

	public function test_activation_schedules_daily_and_pause_check_only_when_measuring() {
		Jobs::unschedule_all();
		update_option( 'perfvitals_measuring', '0' );
		Lifecycle::activate();
		$next = Jobs::status( 'daily' )['scheduled'];
		$this->assertNotNull( $next );
		$this->assertSame( '00:15', wp_date( 'H:i', $next ) );
		$this->assertNull( Jobs::status( 'pause_check' )['scheduled'] );

		Jobs::unschedule_all();
		update_option( 'perfvitals_measuring', '1' );
		Lifecycle::activate();
		$this->assertNotNull( Jobs::status( 'pause_check' )['scheduled'] );
		$schedule = wp_get_scheduled_event( 'perfvitals_job_pause_check_recurring' );
		$this->assertSame( 900, $schedule->interval );
	}
}
