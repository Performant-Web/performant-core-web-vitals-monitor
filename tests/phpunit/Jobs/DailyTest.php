<?php
/**
 * Tests for the F3 jobs.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Jobs;

use Performant\CoreWebVitalsMonitor\Changes\Log;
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
		// The sweep starts Record, which makes WordPress write its cron option: that one is not ours.
		$this->assertLessThanOrEqual( 11, $wpdb->num_queries - $before );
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

	public function test_a_cycle_trims_the_change_log() {
		$old = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-401 days' )->format( 'Y-m-d' );
		Log::add(
			array(
				'happened' => $old . ' 12:00:00',
				'day'      => $old,
				'kind'     => 'note',
				'subject'  => 'note',
				'name'     => 'old',
			)
		);
		$guard = 0;
		while ( Daily::run( microtime( true ) + 20 ) && ++$guard < 20 ) {
			continue;
		}
		$this->assertSame( array(), Log::between( $old, $old ) );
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
		$this->assertSame( '00:15', ( new \DateTimeImmutable( '@' . $next ) )->setTimezone( wp_timezone() )->format( 'H:i' ) );
		$this->assertNull( Jobs::status( 'pause_check' )['scheduled'] );

		Jobs::unschedule_all();
		update_option( 'perfvitals_measuring', '1' );
		Lifecycle::activate();
		$this->assertNotNull( Jobs::status( 'pause_check' )['scheduled'] );
		$schedule = wp_get_scheduled_event( 'perfvitals_job_pause_check_recurring' );
		$this->assertSame( 900, $schedule->interval );
	}

	private function table(): string {
		return Lifecycle::table( 'daily' );
	}

	private function day_ago( int $days ): string {
		return ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( "-{$days} days" )->format( 'Y-m-d' );
	}

	private function put( string $day, string $key, string $template, int $views, int $l0 = 0, string $device = 'phone' ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'day'      => $day,
				'page_key' => $key,
				'template' => $template,
				'device'   => $device,
				'views'    => $views,
				'l0'       => $l0,
			)
		);
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$this->table()}" ); // phpcs:ignore WordPress.DB
		Lifecycle::update_state( array( 'rowcap_deleted' => null ) );
	}

	private function finish(): void {
		$guard = 0;
		while ( Daily::run() && ++$guard < 50 ) {
			continue;
		}
	}

	private function count_of( string $where = '1=1' ): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()} WHERE {$where}" ); // phpcs:ignore WordPress.DB
	}

	private function totals( string $day ): array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT SUM(views) v, SUM(l0) l FROM {$this->table()} WHERE day = %s", $day ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public function test_fold_keeps_the_top_thousand_and_the_totals() {
		global $wpdb;
		$this->clear();
		$day = $this->day_ago( 1 );
		for ( $n = 0; $n < 1000; $n++ ) {
			$this->put( $day, sprintf( 'k%04d', $n ), 'single:post', 5, 1 );
		}
		$this->put( $day, 'z1', 'single:post', 4, 2 );
		$this->put( $day, 'z2', 'single:post', 3, 3 );
		$this->put( $day, 'z3', 'single:page', 2, 4 );
		$before = $this->totals( $day );
		$this->finish();
		$this->assertSame( 1002, $this->count_of( $wpdb->prepare( 'day = %s', $day ) ) );
		$this->assertSame( 0, $this->count_of( "page_key LIKE 'z%'" ) );
		$post = $wpdb->get_row( "SELECT views, l0 FROM {$this->table()} WHERE page_key = 'other' AND template = 'single:post'", ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( '7', '5' ), array_values( $post ) );
		$page = $wpdb->get_row( "SELECT views FROM {$this->table()} WHERE page_key = 'other' AND template = 'single:page'", ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertSame( '2', $page['views'] );
		$this->assertSame( $before, $this->totals( $day ) );
		$this->finish();
		$this->assertSame( $before, $this->totals( $day ) );
		$this->assertSame( 1002, $this->count_of() );
	}

	public function test_exactly_the_limit_folds_nothing() {
		$this->clear();
		$day = $this->day_ago( 1 );
		for ( $n = 0; $n < 1000; $n++ ) {
			$this->put( $day, sprintf( 'k%04d', $n ), 't', 1 );
		}
		$this->put( $day, 'other', 't', 9 );
		$this->finish();
		$this->assertSame( 1001, $this->count_of() );
	}

	public function test_retention_keeps_ninety_days_and_floors_the_filter_at_56() {
		$this->clear();
		$this->put( $this->day_ago( 91 ), 'a', 't', 1 );
		$this->put( $this->day_ago( 90 ), 'b', 't', 1 );
		$this->finish();
		$this->assertSame( 1, $this->count_of() );
		$this->assertSame( 1, $this->count_of( "page_key = 'b'" ) );

		$this->put( $this->day_ago( 57 ), 'c', 't', 1 );
		$this->put( $this->day_ago( 56 ), 'd', 't', 1 );
		add_filter( 'perfvitals_keep_days', static fn () => 10 );
		$this->finish();
		remove_all_filters( 'perfvitals_keep_days' );
		$this->assertSame( 0, $this->count_of( "page_key = 'c'" ) );
		$this->assertSame( 1, $this->count_of( "page_key = 'd'" ) );
	}

	public function test_row_cap_deletes_the_oldest_day_and_sets_then_clears_the_flag() {
		$this->clear();
		foreach ( array( 3, 2, 1 ) as $ago ) {
			for ( $n = 0; $n < 50; $n++ ) {
				$this->put( $this->day_ago( $ago ), "k{$n}", 't', 1 );
			}
		}
		add_filter( 'perfvitals_max_rows', static fn () => 100 );
		$this->finish();
		$this->assertSame( 100, $this->count_of() );
		$this->assertSame( 0, $this->count_of( $GLOBALS['wpdb']->prepare( 'day = %s', $this->day_ago( 3 ) ) ) );
		$this->assertSame( 100, Lifecycle::state()['rowcap_deleted'] );
		$this->finish();
		remove_all_filters( 'perfvitals_max_rows' );
		$this->assertArrayNotHasKey( 'rowcap_deleted', Lifecycle::state() );
	}

	public function test_event_carries_folded_and_deleted_and_nothing_to_do_is_cheap() {
		global $wpdb;
		$this->clear();
		$this->put( $this->day_ago( 100 ), 'a', 't', 1 );
		$this->finish();
		$event = Events::recent( 50, 'event' )[0];
		$this->assertSame( 1, $event['data']['deleted'] );
		$this->assertSame( 0, $event['data']['folded'] );
		$before = $wpdb->num_queries;
		$this->assertFalse( Daily::run() );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}
}
