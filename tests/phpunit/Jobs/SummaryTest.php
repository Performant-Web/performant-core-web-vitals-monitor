<?php
/**
 * The weekly summary job (SPEC F14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Jobs;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Jobs\Summary;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * When the email goes, and what is noted when it does not.
 */
class SummaryTest extends WP_UnitTestCase {

	/**
	 * Mails caught by pre_wp_mail.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $mails = array();

	/**
	 * What pre_wp_mail returns: null to send (WordPress's test mailer), false to fail.
	 *
	 * @var bool|null
	 */
	private $result = true;

	/**
	 * HTTP requests seen.
	 *
	 * @var string[]
	 */
	private array $http = array();

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::install();
		Lifecycle::update_state( array( 'summary_sent_day' => null, 'summary_sent_at' => null, 'summary_failed_at' => null, 'failed_job' => null ) );
		update_option( 'perfvitals_summary', '1' );
		update_option( 'perfvitals_summary_worse_only', '0' );
		update_option( 'admin_email', 'owner@example.org' );
		update_option( 'start_of_week', (int) wp_date( 'w' ) );
		$this->mails  = array();
		$this->http   = array();
		$this->result = true;
		add_filter(
			'pre_wp_mail',
			function ( $short, array $atts ) {
				$this->mails[] = $atts;
				return $this->result;
			},
			10,
			2
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->http[] = $url;
				return $pre;
			},
			10,
			3
		);
		Lab::load_rows(
			array(
				'daily' => array(
					array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 30 ) ),
				),
			)
		);
	}

	public function tear_down() {
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		delete_option( 'perfvitals_summary' );
		delete_option( 'perfvitals_summary_worse_only' );
		parent::tear_down();
	}

	private function last_event(): string {
		$events = Events::recent( 1 );
		return (string) ( $events[0]['data']['result'] ?? '' );
	}

	public function test_one_mail_on_the_first_day_of_the_week_and_none_again_that_day(): void {
		Summary::run();
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'owner@example.org', $this->mails[0]['to'] );
		$this->assertStringContainsString( 'Core Web Vitals: week to', $this->mails[0]['subject'] );
		$this->assertSame( wp_date( 'Y-m-d' ), Lifecycle::state()['summary_sent_day'] );
		$this->assertGreaterThan( 0, Lifecycle::state()['summary_sent_at'] );
		$this->assertSame( 'Summary sent', $this->last_event() );

		Summary::run();
		$this->assertCount( 1, $this->mails );
	}

	public function test_another_weekday_sends_nothing(): void {
		update_option( 'start_of_week', ( (int) wp_date( 'w' ) + 1 ) % 7 );
		Summary::run();
		$this->assertCount( 0, $this->mails );
	}

	public function test_the_option_off_sends_nothing(): void {
		update_option( 'perfvitals_summary', '0' );
		Summary::run();
		delete_option( 'perfvitals_summary' );
		Summary::run();
		$this->assertCount( 0, $this->mails );
	}

	public function test_a_week_with_no_sample_sends_nothing(): void {
		Lab::load_rows( array( 'daily' => array( array( 'days_ago' => 10, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 30 ) ) ) ) );
		Summary::run();
		$this->assertCount( 0, $this->mails );
		$this->assertSame( 'Summary skipped: nothing measured', $this->last_event() );
		$this->assertSame( wp_date( 'Y-m-d' ), Lifecycle::state()['summary_sent_day'] );
	}

	public function test_worse_only_and_nothing_worse_sends_nothing(): void {
		update_option( 'perfvitals_summary_worse_only', '1' );
		Summary::run();
		$this->assertCount( 0, $this->mails );
		$this->assertSame( 'Summary skipped: nothing got worse', $this->last_event() );
	}

	public function test_worse_only_and_a_worse_week_sends(): void {
		update_option( 'perfvitals_summary_worse_only', '1' );
		Lab::load_rows(
			array(
				'daily' => array(
					array( 'days_ago' => 10, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 70 ) ),
					array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l6' => 70 ) ),
				),
			)
		);
		Summary::run();
		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( 'got worse', $this->mails[0]['subject'] );
	}

	public function test_a_failed_send_is_noted_and_not_tried_again_that_day(): void {
		$this->result = false;
		Summary::run();
		$this->assertCount( 1, $this->mails );
		$this->assertGreaterThan( 0, Lifecycle::state()['summary_failed_at'] ?? 0 );
		$this->assertSame( 'Summary could not be sent', $this->last_event() );
		Summary::run();
		$this->assertCount( 1, $this->mails );
	}

	public function test_a_later_send_clears_the_failure(): void {
		Lifecycle::update_state( array( 'summary_failed_at' => time() - WEEK_IN_SECONDS ) );
		Summary::run();
		$this->assertArrayNotHasKey( 'summary_failed_at', Lifecycle::state() );
	}

	public function test_a_run_stays_in_budget(): void {
		global $wpdb;
		$before = $wpdb->num_queries;
		Summary::run();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( array(), $this->http );
	}

	public function test_schedule_at_eight_and_unschedule(): void {
		Summary::schedule();
		$next = Jobs::status( Summary::NAME )['scheduled'];
		$this->assertNotNull( $next );
		$this->assertSame( '08:00', wp_date( 'H:i', $next ) );
		Summary::unschedule();
		$this->assertNull( Jobs::status( Summary::NAME )['scheduled'] );
	}

	public function test_a_thrown_error_names_summary(): void {
		Summary::register();
		$fail = static function () {
			throw new \RuntimeException( 'Boom' );
		};
		add_filter( 'pre_option_perfvitals_summary', $fail );
		do_action( 'perfvitals_job_summary' );
		remove_filter( 'pre_option_perfvitals_summary', $fail );
		$this->assertSame( 'Summary', Lifecycle::state()['failed_job']['job'] ?? null );
	}
}
