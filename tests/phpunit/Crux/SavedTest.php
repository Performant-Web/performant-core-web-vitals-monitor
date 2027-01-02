<?php
/**
 * Google's figures, saved (SPEC F7, Must never 6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Crux;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Crux\Client;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly;
use Performant\CoreWebVitalsMonitor\Jobs\Summary as SummaryJob;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Covers Saved.
 */
class SavedTest extends WP_UnitTestCase {

	const KEY = 'FAKEKEY-perfvitals-0123456789';

	public function set_up() {
		parent::set_up();
		delete_option( Events::OPTION );
		delete_option( Saved::KEY );
		CruxLab::reset();
		CruxLab::install();
	}

	public function tear_down() {
		CruxLab::uninstall();
		CruxLab::reset();
		parent::tear_down();
	}

	public function test_disconnect_removes_the_three_options_and_googles_last_answer(): void {
		CruxLab::use( array( 'ok-origin', 'ok-history', 'ok-origin' ) );
		Client::save_key( self::KEY );
		Client::page( 'home' );
		foreach ( array( Saved::KEY, Saved::ORIGIN, Saved::PAGES ) as $option ) {
			$this->assertNotFalse( get_option( $option ), $option );
		}
		$this->assertArrayHasKey( 'google_status', Lifecycle::state() );

		Saved::disconnect();

		foreach ( array( Saved::KEY, Saved::ORIGIN, Saved::PAGES ) as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertFalse( Saved::connected() );
		$this->assertArrayNotHasKey( 'google_status', Lifecycle::state() );
		$this->assertArrayNotHasKey( 'google_at', Lifecycle::state() );
	}

	public function test_the_options_are_not_autoloaded(): void {
		global $wpdb;
		CruxLab::use( array( 'ok-origin', 'ok-history', 'ok-origin' ) );
		Client::save_key( self::KEY );
		Client::page( 'home' );
		foreach ( array( Saved::KEY, Saved::ORIGIN, Saved::PAGES ) as $option ) {
			$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->assertContains( $autoload, array( 'no', 'off' ), $option );
		}
	}

	public function test_the_key_appears_in_no_event_after_a_full_save_key_run(): void {
		CruxLab::use( array( 'ok-origin', 'ok-history' ) );
		Client::save_key( self::KEY );
		CruxLab::use( array( 'refused-key' ) );
		Client::refresh();
		CruxLab::use( array( 'timeout' ) );
		Client::page( 'home' );

		$events = Events::recent( 1000 );
		$this->assertGreaterThanOrEqual( 6, count( $events ) );
		$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( $events ) );
		$this->assertStringNotContainsString( self::KEY, (string) get_option( 'perfvitals_state' ) );
	}

	public function test_a_p75_is_read_as_a_number_or_a_numeric_string_else_null(): void {
		$body = CruxLab::answer( 'ok-origin' )['body'];
		$body['record']['metrics']['interaction_to_next_paint']['percentiles']['p75'] = 'n/a';
		unset( $body['record']['metrics']['largest_contentful_paint'] );

		$this->assertSame(
			array(
				'lcp' => null,
				'inp' => null,
				'cls' => 0.05,
			),
			Saved::from_record( $body )['p75']
		);
	}

	public function test_history_without_periods_is_not_a_record(): void {
		$this->assertNull( Saved::from_history( array( 'record' => array() ) ) );
		$this->assertNull( Saved::from_record( array() ) );
	}

	public function test_the_key_appears_in_no_summary_email(): void {
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::install();
		Lab::load_rows(
			array(
				'daily' => array(
					array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 30 ) ),
				),
			)
		);
		update_option( 'perfvitals_summary', '1' );
		update_option( 'perfvitals_summary_worse_only', '0' );
		update_option( 'admin_email', 'owner@example.org' );
		update_option( 'start_of_week', (int) wp_date( 'w' ) );
		update_option( CruxWeekly::OPTION, '1', false );
		Lifecycle::update_state( array( 'summary_sent_day' => null, 'summary_sent_at' => null, 'summary_failed_at' => null, 'failed_job' => null ) );
		$mails = array();
		$catch = static function ( $short, array $atts ) use ( &$mails ) {
			$mails[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $catch, 10, 2 );

		CruxLab::use( array( 'ok-origin', 'ok-history' ) );
		Client::save_key( self::KEY );
		CruxWeekly::run();
		SummaryJob::run();

		remove_filter( 'pre_wp_mail', $catch, 10 );
		Jobs::use_runner( null );
		$this->assertCount( 1, $mails, 'The summary must go out, or the test proves nothing.' );
		$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( $mails ) );
		$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( Events::recent( 100 ) ) );
	}

	public function test_disconnect_deletes_the_weekly_refresh_and_its_schedule(): void {
		Jobs::use_runner( 'wp-cron' );
		Saved::store_key( self::KEY );
		update_option( CruxWeekly::OPTION, '1', false );
		CruxWeekly::schedule();
		$this->assertNotNull( Jobs::status( CruxWeekly::NAME )['scheduled'] );

		Saved::disconnect();

		$this->assertFalse( get_option( CruxWeekly::OPTION ) );
		$this->assertNull( Jobs::status( CruxWeekly::NAME )['scheduled'] );
		Jobs::use_runner( null );
	}
}
