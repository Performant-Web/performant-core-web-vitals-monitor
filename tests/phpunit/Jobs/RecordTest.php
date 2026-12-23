<?php
/**
 * Tests for the Record job's failure line (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Jobs;

use Performant\CoreWebVitalsMonitor\Changes\Recorder;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Jobs\Record;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Failure is noted and cleared by the next good run.
 */
class RecordTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::install();
		Lifecycle::update_state( array( 'failed_job' => null ) );
		Record::register();
	}

	public function tear_down() {
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		parent::tear_down();
	}

	public function test_a_failing_run_is_noted_and_the_next_good_run_clears_it() {
		global $wpdb;
		$snap         = Recorder::current();
		$snap['core'] = '1.0';
		update_option( Recorder::SNAPSHOT, $snap, false );
		$table = Lifecycle::table( 'changes' );
		$wpdb->query( "ALTER TABLE {$table} RENAME TO {$table}_x" ); // phpcs:ignore
		do_action( 'perfvitals_job_record' );
		$failed = Lifecycle::state()['failed_job'] ?? null;
		$this->assertSame( 'Record', $failed['job'] ?? null );
		$wpdb->query( "ALTER TABLE {$table}_x RENAME TO {$table}" ); // phpcs:ignore

		do_action( 'perfvitals_job_record' );
		$this->assertNull( Lifecycle::state()['failed_job'] ?? null );
	}
}
