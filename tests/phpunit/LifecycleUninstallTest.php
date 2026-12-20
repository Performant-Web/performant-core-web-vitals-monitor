<?php
/**
 * Uninstall, Keep data and per-site set-up on multisite.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle's uninstall half.
 */
class LifecycleUninstallTest extends WP_UnitTestCase {

	/**
	 * Start with no table at all: the suite turns DROP TABLE into DROP TEMPORARY TABLE, which would leave a real one.
	 */
	public function set_up() {
		parent::set_up();
		global $wpdb;
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		foreach ( array( 'daily', 'changes' ) as $which ) {
			// Twice: the first drop removes a temporary table that shadows a real one.
			$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table( $which ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table( $which ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	private function set_everything(): void {
		global $wpdb;
		Lifecycle::activate();
		foreach ( Lifecycle::OPTIONS as $option ) {
			if ( 'perfvitals_keep_data' !== $option && false === get_option( $option, false ) ) {
				update_option( $option, 'x' );
			}
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table( 'daily' ),
			array(
				'day'      => '2026-01-01',
				'page_key' => 'a',
				'template' => 't',
				'device'   => 'phone',
			)
		);
		wp_schedule_event( time() + 3600, 'daily', 'perfvitals_test_job' );
	}

	private function rows( string $which ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::table( $which ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_uninstall_site_removes_everything() {
		$this->set_everything();
		$this->assertSame( 1, $this->rows( 'daily' ) );

		Lifecycle::uninstall_site();

		foreach ( Lifecycle::OPTIONS as $option ) {
			$this->assertFalse( get_option( $option, false ), $option );
		}
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'changes' ) ) );
		$this->assertFalse( wp_next_scheduled( 'perfvitals_test_job' ) );
	}

	public function test_keep_data_keeps_the_tables_only() {
		$this->set_everything();
		update_option( 'perfvitals_keep_data', '1' );

		Lifecycle::uninstall_site();

		$this->assertSame( 1, $this->rows( 'daily' ) );
		$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'changes' ) ) );
		foreach ( Lifecycle::OPTIONS as $option ) {
			$this->assertFalse( get_option( $option, false ), $option );
		}
		Lifecycle::uninstall_site();
	}

	public function test_event_log_goes_unless_keep_data() {
		$this->set_everything();
		Events::record( 'daily' );
		Lifecycle::uninstall_site();
		$this->assertFalse( get_option( 'perfvitals_events', false ) );

		$this->set_everything();
		Events::record( 'daily' );
		update_option( 'perfvitals_keep_data', '1' );
		Lifecycle::uninstall_site();
		$this->assertNotFalse( get_option( 'perfvitals_events', false ) );
		Lifecycle::uninstall_site( true );
	}

	public function test_deactivate_removes_schedules_and_keeps_data() {
		$this->set_everything();
		Jobs::register( 'x', array( 'callback' => '__return_false' ) );
		Jobs::every( 'x', 900 );
		$this->assertNotFalse( wp_next_scheduled( 'perfvitals_job_x_recurring' ) );

		Lifecycle::deactivate();

		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( $events ) as $hook ) {
				$this->assertStringStartsNotWith( 'perfvitals_', $hook );
			}
		}
		foreach ( Lifecycle::OPTIONS as $option ) {
			if ( 'perfvitals_keep_data' !== $option ) {
				$this->assertNotFalse( get_option( $option, false ), $option );
			}
		}
		$this->assertSame( 1, $this->rows( 'daily' ) );
		Lifecycle::uninstall_site();
	}

	/**
	 * Schedule a job event on every site, then return the sites' ids.
	 *
	 * @return int[]
	 */
	private function schedule_on_every_site(): array {
		$ids = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			Lifecycle::install();
			wp_schedule_event( time() + 3600, 'daily', 'perfvitals_test_job' );
			restore_current_blog();
		}
		return $ids;
	}

	private function assert_no_plugin_events( int $id ): void {
		switch_to_blog( $id );
		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( $events ) as $hook ) {
				$this->assertStringStartsNotWith( 'perfvitals_', $hook, "site $id" );
			}
		}
		$this->assertNotFalse( get_option( 'perfvitals_secret', false ), "site $id keeps its secret" );
		$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ), "site $id keeps its table" );
		restore_current_blog();
	}

	/**
	 * A multisite-only test: a network deactivation clears every site's schedules and keeps their data.
	 *
	 * @group ms-required
	 */
	public function test_network_deactivation_clears_every_sites_schedules() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids = $this->schedule_on_every_site();

		Lifecycle::deactivate( true );

		foreach ( $ids as $id ) {
			$this->assert_no_plugin_events( $id );
		}
		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			Lifecycle::uninstall_site( true );
			restore_current_blog();
		}
	}

	/**
	 * A multisite-only test: a single-site deactivation clears only the current site.
	 *
	 * @group ms-required
	 */
	public function test_single_site_deactivation_leaves_other_sites_alone() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids = $this->schedule_on_every_site();

		switch_to_blog( $ids[1] );
		Lifecycle::deactivate( false );
		restore_current_blog();

		$this->assert_no_plugin_events( $ids[1] );
		switch_to_blog( $ids[2] );
		$this->assertNotFalse( wp_next_scheduled( 'perfvitals_test_job' ) );
		restore_current_blog();

		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			Lifecycle::uninstall_site( true );
			restore_current_blog();
		}
	}

	public function test_uninstall_removes_job_options() {
		$this->set_everything();
		update_option( 'perfvitals_joblock_x', time(), false );
		Lifecycle::uninstall_site();
		$this->assertFalse( get_option( 'perfvitals_jobs', false ) );
		$this->assertFalse( get_option( 'perfvitals_joblock_x', false ) );
	}

	public function test_uninstalling_a_site_with_nothing_set_up_is_quiet() {
		Lifecycle::uninstall_site();
		Lifecycle::uninstall_site();
		$this->assertFalse( get_option( 'perfvitals_secret', false ) );
	}

	/**
	 * A multisite-only test.
	 *
	 * @group ms-required
	 */
	public function test_multisite_lifecycle() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$one = self::factory()->blog->create();
		$two = self::factory()->blog->create();

		Lifecycle::activate( true );
		foreach ( array( get_current_blog_id(), $one, $two ) as $id ) {
			switch_to_blog( $id );
			$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ), "site $id" );
			restore_current_blog();
		}

		switch_to_blog( $one );
		Lifecycle::ensure_site();
		$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		$this->assertNotFalse( get_option( 'perfvitals_secret', false ) );
		restore_current_blog();
		switch_to_blog( $two );
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		update_option( 'perfvitals_keep_data', '1' );
		Lifecycle::install();
		restore_current_blog();

		Lifecycle::uninstall();
		switch_to_blog( $one );
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		$this->assertFalse( get_option( 'perfvitals_secret', false ) );
		restore_current_blog();
		switch_to_blog( $two );
		$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		$this->assertFalse( get_option( 'perfvitals_keep_data', false ) );
		Lifecycle::uninstall_site( true );
		restore_current_blog();
		$this->assertFalse( get_network_option( null, 'perfvitals_cleaned' ) );
	}

	/**
	 * A multisite-only test.
	 *
	 * @group ms-required
	 */
	public function test_new_and_deleted_sites() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		add_filter(
			'pre_site_option_active_sitewide_plugins',
			static fn() => array( plugin_basename( PERFVITALS_FILE ) => time() )
		);
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		$this->assertNotFalse( get_option( 'perfvitals_secret', false ) );
		$this->assertArrayHasKey( 'setup_at', Lifecycle::state() );
		$table = Lifecycle::table( 'daily' );
		restore_current_blog();

		wpmu_delete_blog( $id, true );
		$this->assertFalse( Lifecycle::table_exists( $table ) );
	}
}
