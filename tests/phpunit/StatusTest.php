<?php
/**
 * The status header: each line of SPEC F8's table.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.DB.DirectDatabaseQuery

use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Status;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Status::header().
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		Lab::load_rows( array() );
		update_option( 'perfvitals_measuring', '0' );
		update_option( 'perfvitals_paused_day', '' );
		update_option( 'perfvitals_rate', 100 );
		update_option( 'date_format', 'Y-m-d' );
		Lifecycle::update_state(
			array(
				'setup_at'          => time(),
				'table_error'       => null,
				'last_test'         => null,
				'measuring_since'   => null,
				'cleared_at'        => null,
				'failed_job'        => null,
				'daily_finished_at' => null,
				'rowcap_deleted'    => null,
				'google_status'     => null,
				'google_at'         => null,
				'google_error'      => null,
			)
		);
		delete_option( Saved::KEY );
	}

	/**
	 * Connected, with Google's last answer.
	 *
	 * @param int|string  $status Google's last status, or 'error'.
	 * @param int         $hours  How long ago it answered.
	 * @param string|null $error  The error, for 'error'.
	 */
	private function google( $status, int $hours = 0, ?string $error = null ): void {
		Saved::store_key( 'FAKEKEY-perfvitals-0123456789' );
		Lifecycle::update_state( array( 'google_status' => $status, 'google_at' => time() - $hours * HOUR_IN_SECONDS, 'google_error' => $error ) );
	}

	private function on( int $hours = 0 ): void {
		update_option( 'perfvitals_measuring', '1' );
		Lifecycle::update_state( array( 'measuring_since' => time() - $hours * HOUR_IN_SECONDS ) );
	}

	private function row( int $days_ago, int $views = 1 ): array {
		return array( 'days_ago' => $days_ago, 'page_key' => 'home', 'template' => 'front', 'device' => 'phone', 'views' => $views, 'counts' => array( 'l0' => 1 ) );
	}

	public function test_off(): void {
		$h = Status::header();
		$this->assertSame( array( 'grey', 'off', 'Measuring is off.' ), array( $h['colour'], $h['code'], $h['text'] ) );
	}

	public function test_measuring(): void {
		$this->on();
		update_option( 'perfvitals_rate', 48 );
		Lab::load_rows( array( 'daily' => array( $this->row( 0, 1234 ) ) ) );
		$h = Status::header();
		$this->assertSame( 'green', $h['colour'] );
		$this->assertSame( 'measuring', $h['code'] );
		$this->assertSame( 'Measuring 48% of visits. 1,234 measured in the last 28 days.', $h['text'] );
	}

	public function test_table_error_beats_failed_test(): void {
		$this->on();
		Lifecycle::update_state( array( 'table_error' => 'Boom', 'last_test' => array( 'ok' => false, 'code' => '403' ) ) );
		$h = Status::header();
		$this->assertSame( 'red', $h['colour'] );
		$this->assertSame( 'table_error', $h['code'] );
		$this->assertSame( "The plugin's tables could not be created: Boom", $h['text'] );
	}

	public function test_failed_test(): void {
		$this->on();
		Lifecycle::update_state( array( 'last_test' => array( 'ok' => false, 'code' => '403' ) ) );
		$h = Status::header();
		$this->assertSame( 'test_failed', $h['code'] );
		$this->assertSame( "Visitors' browsers can't reach the measurement address (403).", $h['text'] );
		$this->assertStringContainsString( rest_url( 'performant-vitals/v1/collect' ), $h['fix'] );
	}

	public function test_paused_today_only(): void {
		$this->on();
		update_option( 'perfvitals_paused_day', Sampling::today() );
		$this->assertSame( 'paused', Status::header()['code'] );
		update_option( 'perfvitals_paused_day', ( new \DateTimeImmutable( 'yesterday', wp_timezone() ) )->format( 'Y-m-d' ) );
		$this->assertSame( 'measuring', Status::header()['code'] );
	}

	public function test_paused_beats_failed_job(): void {
		$this->on();
		update_option( 'perfvitals_paused_day', Sampling::today() );
		Lifecycle::update_state( array( 'failed_job' => array( 'job' => 'Daily', 'error' => 'x' ) ) );
		$this->assertSame( 'paused', Status::header()['code'] );
	}

	public function test_no_visits_names_the_latest_row_day(): void {
		$this->on( 25 );
		Lab::load_rows( array( 'daily' => array( $this->row( 5 ) ) ) );
		$h = Status::header();
		$this->assertSame( 'no_visits', $h['code'] );
		$this->assertSame( 'amber', $h['colour'] );
		$this->assertSame( 'No visit has been measured since ' . wp_date( 'Y-m-d', time() - 5 * DAY_IN_SECONDS ) . '.', $h['text'] );
		$this->assertStringContainsString( 'perfvitals-config', $h['fix'] );
	}

	public function test_no_visits_with_empty_table_names_the_switch_on_day(): void {
		$this->on( 25 );
		$h = Status::header();
		$this->assertSame( 'no_visits', $h['code'] );
		$this->assertSame( 'No visit has been measured since ' . wp_date( 'Y-m-d', time() - 25 * HOUR_IN_SECONDS ) . '.', $h['text'] );
	}

	public function test_no_visits_waits_24_hours(): void {
		$this->on( 23 );
		$this->assertSame( 'measuring', Status::header()['code'] );
	}

	public function test_no_visits_counts_from_a_clear_and_names_its_date(): void {
		$this->on( 72 );
		Lifecycle::update_state( array( 'cleared_at' => time() - 2 * HOUR_IN_SECONDS ) );
		$this->assertSame( 'measuring', Status::header()['code'] );

		$cleared = time() - 25 * HOUR_IN_SECONDS;
		Lifecycle::update_state( array( 'cleared_at' => $cleared ) );
		$h = Status::header();
		$this->assertSame( 'no_visits', $h['code'] );
		$this->assertSame( 'No visit has been measured since ' . wp_date( 'Y-m-d', $cleared ) . '.', $h['text'] );
	}

	public function test_row_cap(): void {
		Lifecycle::update_state( array( 'rowcap_deleted' => 100 ) );
		$h = Status::header();
		$this->assertSame( 'row_cap', $h['code'] );
		$this->assertSame( 'Older measurements were removed early to stay under 100 rows.', $h['text'] );
	}

	public function test_job_failed(): void {
		Lifecycle::update_state( array( 'failed_job' => array( 'job' => 'Daily', 'error' => 'Out of time', 'time' => time() ) ) );
		$h = Status::header();
		$this->assertSame( 'job_failed', $h['code'] );
		$this->assertSame( 'A background task failed (Daily): Out of time.', $h['text'] );
	}

	public function test_daily_stale_from_finish_and_from_setup(): void {
		Lifecycle::update_state( array( 'daily_finished_at' => time() - 49 * HOUR_IN_SECONDS ) );
		$h = Status::header();
		$this->assertSame( 'daily_stale', $h['code'] );
		$this->assertSame( "The daily tidy-up hasn't run since " . wp_date( 'Y-m-d', time() - 49 * HOUR_IN_SECONDS ) . '.', $h['text'] );

		Lifecycle::update_state( array( 'daily_finished_at' => null, 'setup_at' => time() - 49 * HOUR_IN_SECONDS ) );
		$this->assertSame( 'daily_stale', Status::header()['code'] );
	}

	public function test_query_count_is_three_or_fewer(): void {
		global $wpdb;
		$this->on( 25 );
		wp_cache_delete( 'perfvitals_state', 'options' );
		$before = $wpdb->num_queries;
		Status::header();
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );

		$this->on( 1 );
		wp_cache_delete( 'perfvitals_state', 'options' );
		$before = $wpdb->num_queries;
		Status::header();
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );
	}

	public function test_diagnostics_values_and_order(): void {
		$this->on();
		update_option( 'perfvitals_rate', 48 );
		update_option( 'perfvitals_paused_day', Sampling::today() );
		Lab::load_rows( array( 'daily' => array( $this->row( 0, 10 ), $this->row( 1, 10 ), $this->row( 2, 5 ) ) ) );
		Lifecycle::update_state( array( 'last_test' => array( 'ok' => false, 'code' => '403' ) ) );
		foreach ( array( 'a', 'b' ) as $slug ) {
			\Performant\CoreWebVitalsMonitor\Changes\Log::add( array( 'happened' => gmdate( 'Y-m-d H:i:s' ), 'day' => Sampling::today(), 'kind' => 'updated', 'subject' => 'plugin', 'slug' => $slug, 'name' => $slug ) );
		}
		$d = Status::diagnostics();
		$this->assertSame(
			array( 'Measuring', 'Share of visits measured', 'Paused today', 'Measurement rows', 'Samples in the last 28 days', 'Last Test', 'Changes recorded', 'Google', "Google's last answer", 'Daily tidy-up last finished', 'Weekly summary', 'Last summary sent', 'Weekly Google refresh', 'Jobs', 'Table' ),
			array_keys( $d )
		);
		$this->assertSame( 'on', $d['Measuring'] );
		$this->assertSame( '48%', $d['Share of visits measured'] );
		$this->assertSame( 'yes', $d['Paused today'] );
		$this->assertSame( '3', $d['Measurement rows'] );
		$this->assertSame( '25', $d['Samples in the last 28 days'] );
		$this->assertSame( 'failed (403)', $d['Last Test'] );
		$this->assertSame( '2', $d['Changes recorded'] );
		$this->assertSame( 'ok', $d['Table'] );
		$this->assertSame( 'off', $d['Weekly summary'] );
		$this->assertSame( 'never', $d['Last summary sent'] );
	}

	public function test_diagnostics_name_the_weekly_summary(): void {
		update_option( 'perfvitals_summary', '1' );
		Lifecycle::update_state( array( 'summary_sent_at' => gmmktime( 9, 0, 0, 12, 28, 2026 ) ) );
		$d = Status::diagnostics();
		$this->assertSame( 'on', $d['Weekly summary'] );
		$this->assertSame( '2026-12-28', $d['Last summary sent'] );
		Lifecycle::update_state( array( 'summary_sent_at' => null ) );
		delete_option( 'perfvitals_summary' );
	}

	public function test_diagnostics_name_the_weekly_google_refresh_and_never_the_key(): void {
		$key = 'FAKEKEY-perfvitals-status-0123456789';
		update_option( 'perfvitals_crux_key', $key, false );
		$this->assertSame( 'off', Status::diagnostics()['Weekly Google refresh'] );
		update_option( 'perfvitals_crux_weekly', '1', false );
		\Performant\CoreWebVitalsMonitor\Core\Jobs::use_runner( 'wp-cron' );
		\Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly::schedule();
		$d = Status::diagnostics();
		\Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly::unschedule();
		\Performant\CoreWebVitalsMonitor\Core\Jobs::use_runner( null );
		$this->assertSame( 'on', $d['Weekly Google refresh'] );
		$this->assertStringContainsString( 'CruxWeekly: wp-cron, next ' . gmdate( 'Y-m-d', time() + WEEK_IN_SECONDS ), $d['Jobs'] );
		$this->assertStringNotContainsString( $key, (string) wp_json_encode( $d ) );
		delete_option( 'perfvitals_crux_weekly' );
		delete_option( 'perfvitals_crux_key' );
	}

	public function test_google_refused_is_red_with_the_three_fixes(): void {
		$this->google( 403 );
		$h = Status::header();
		$this->assertSame( array( 'red', 'google_refused', 'Google no longer accepts the key.' ), array( $h['colour'], $h['code'], $h['text'] ) );
		$this->assertStringContainsString( 'Copy the whole key', $h['fix'] );
		$this->assertStringContainsString( 'Chrome UX Report API', $h['fix'] );
		$this->assertStringContainsString( 'allow this server', $h['fix'] );
		$this->assertStringNotContainsString( 'FAKEKEY', Status::render() );
	}

	public function test_google_refused_loses_to_table_error_and_beats_failed_test(): void {
		$this->on();
		$this->google( 401 );
		Lifecycle::update_state( array( 'last_test' => array( 'ok' => false, 'code' => '403' ) ) );
		$this->assertSame( 'google_refused', Status::header()['code'] );
		Lifecycle::update_state( array( 'table_error' => 'Boom' ) );
		$this->assertSame( 'table_error', Status::header()['code'] );
	}

	public function test_google_quota_is_amber(): void {
		$this->google( 429 );
		$h = Status::header();
		$this->assertSame( array( 'amber', 'google_busy', "Google's limit for this key is used up for the moment. Try again in a minute." ), array( $h['colour'], $h['code'], $h['text'] ) );
	}

	public function test_google_no_answer_is_amber_with_the_error(): void {
		$this->google( 'error', 1, 'cURL error 28: Operation timed out' );
		$h = Status::header();
		$this->assertSame( array( 'amber', 'google_unreachable', 'Could not reach Google: cURL error 28: Operation timed out' ), array( $h['colour'], $h['code'], $h['text'] ) );
		$this->google( 503 );
		$this->assertSame( 'Could not reach Google: 503', Status::header()['text'] );
	}

	public function test_google_amber_comes_after_row_cap_and_before_failed_job(): void {
		$this->google( 429 );
		Lifecycle::update_state( array( 'failed_job' => array( 'job' => 'Daily', 'error' => 'x', 'time' => time() ) ) );
		$this->assertSame( 'google_busy', Status::header()['code'] );
		Lifecycle::update_state( array( 'rowcap_deleted' => 100 ) );
		$this->assertSame( 'row_cap', Status::header()['code'] );
	}

	public function test_google_amber_goes_after_24_hours(): void {
		$this->google( 429, 25 );
		$this->assertSame( 'off', Status::header()['code'] );
	}

	public function test_google_lines_need_a_key_and_go_with_disconnect(): void {
		$this->google( 403 );
		Saved::disconnect();
		$this->assertSame( 'off', Status::header()['code'] );
		$this->google( 429 );
		Saved::disconnect();
		$this->assertSame( 'off', Status::header()['code'] );
		Lifecycle::update_state( array( 'google_status' => 403, 'google_at' => time() ) );
		$this->assertSame( 'off', Status::header()['code'] );
	}

	public function test_google_success_shows_no_line(): void {
		$this->google( 200 );
		$this->assertSame( 'off', Status::header()['code'] );
		$this->google( 404 );
		$this->assertSame( 'off', Status::header()['code'] );
	}
}
