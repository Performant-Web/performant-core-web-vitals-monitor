<?php
/**
 * The weekly refresh of Google's figures for the site (SPEC F15).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Jobs;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;
use WP_UnitTestCase;

/**
 * A run is Refresh, and only while connected, on and not refused.
 */
class CruxWeeklyTest extends WP_UnitTestCase {

	const KEY = 'FAKEKEY-perfvitals-weekly-0123456789';

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::install();
		Events::uninstall();
		Saved::disconnect();
		update_option( 'home', 'https://site.example/blog' );
		update_option( CruxWeekly::OPTION, '1', false );
		CruxLab::reset();
		CruxLab::install();
		CruxLab::use( array( 'ok-history' ) );
	}

	public function tear_down() {
		CruxLab::uninstall();
		CruxLab::reset();
		CruxWeekly::unschedule();
		Jobs::use_runner( null );
		parent::tear_down();
	}

	public function test_connected_and_on_makes_exactly_refreshs_two_calls_and_saves_the_figures(): void {
		Saved::store_key( self::KEY );

		CruxWeekly::run();

		$calls = CruxLab::calls();
		$this->assertCount( 2, $calls );
		foreach ( $calls as $call ) {
			$this->assertSame( 'chromeuxreport.googleapis.com', wp_parse_url( $call['url'], PHP_URL_HOST ) );
			$this->assertStringEndsWith( 'records:queryHistoryRecord', (string) wp_parse_url( $call['url'], PHP_URL_PATH ) );
			$this->assertSame( array( 'origin', 'formFactor', 'metrics' ), array_keys( $call['body'] ) );
			$this->assertSame( 'https://site.example', $call['body']['origin'] );
		}
		$this->assertSame( array( 'PHONE', 'DESKTOP' ), array( $calls[0]['body']['formFactor'], $calls[1]['body']['formFactor'] ) );
		$this->assertSame( array( 'phone', 'desktop' ), array_keys( Saved::origin() ) );
		$this->assertSame( 'crux_weekly', Events::recent( 1, 'event' )[0]['type'] );
		$this->assertKeyInNoEntry();
	}

	public function test_off_makes_no_call(): void {
		Saved::store_key( self::KEY );
		update_option( CruxWeekly::OPTION, '0', false );

		CruxWeekly::run();

		$this->assertSame( array(), CruxLab::calls() );
	}

	public function test_not_connected_makes_no_call(): void {
		CruxWeekly::run();

		$this->assertSame( array(), CruxLab::calls() );
		// Without the check, Refresh would still log a no_key event: the run must leave no trace at all.
		$this->assertSame( array(), Events::recent( 100 ) );
	}

	/**
	 * Google's 400, 401 and 403 are F8's red line: asking again changes nothing.
	 *
	 * @dataProvider refused
	 * @param int $status Google's last answer.
	 */
	public function test_after_google_refused_the_key_makes_no_call_and_notes_the_skip( int $status ): void {
		Saved::store_key( self::KEY );
		Lifecycle::update_state( array( 'google_status' => $status ) );

		CruxWeekly::run();

		$this->assertSame( array(), CruxLab::calls() );
		$entry = Events::recent( 1, 'event' )[0];
		$this->assertSame( 'crux_weekly', $entry['type'] );
		$this->assertSame( 'Weekly refresh skipped: Google refused the key', $entry['data']['result'] );
		$this->assertKeyInNoEntry();
	}

	public static function refused(): array {
		return array( array( 400 ), array( 401 ), array( 403 ) );
	}

	public function test_a_busy_google_is_not_retried_and_the_key_is_in_no_entry(): void {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'quota' ) );

		$this->assertFalse( CruxWeekly::run() );

		$this->assertCount( 1, CruxLab::calls() );
		$this->assertKeyInNoEntry();
	}

	public function test_schedule_runs_in_seven_days_and_unschedule_removes_it(): void {
		CruxWeekly::schedule();
		$next = Jobs::status( CruxWeekly::NAME )['scheduled'];
		$this->assertNotNull( $next );
		$this->assertEqualsWithDelta( time() + WEEK_IN_SECONDS, $next, 60 );

		CruxWeekly::unschedule();
		$this->assertNull( Jobs::status( CruxWeekly::NAME )['scheduled'] );
	}

	private function assertKeyInNoEntry(): void {
		$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( Events::recent( 100 ) ) );
	}
}
