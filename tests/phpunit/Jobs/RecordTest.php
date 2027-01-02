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
		global $wpdb;
		// Real tables: the test renames one, and MySQL cannot rename a temporary table.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		Lifecycle::install();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::update_state( array( 'failed_job' => null ) );
		Record::register();
	}

	public function tear_down() {
		global $wpdb;
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		foreach ( array( Lifecycle::table( 'changes' ), Lifecycle::table( 'daily' ) ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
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
