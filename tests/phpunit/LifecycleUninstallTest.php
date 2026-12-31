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

	public function test_summary_and_weekly_refresh_options_go_with_or_without_keep_data() {
		foreach ( array( false, true ) as $keep ) {
			$this->set_everything();
			update_option( 'perfvitals_summary', '1', false );
			update_option( 'perfvitals_summary_worse_only', '1', false );
			update_option( 'perfvitals_crux_weekly', '1', false );
			if ( $keep ) {
				update_option( 'perfvitals_keep_data', '1' );
			}
			Lifecycle::uninstall_site();
			$this->assertFalse( get_option( 'perfvitals_summary', false ) );
			$this->assertFalse( get_option( 'perfvitals_summary_worse_only', false ) );
			$this->assertFalse( get_option( 'perfvitals_crux_weekly', false ) );
		}
		Lifecycle::uninstall_site( true );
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

	/**
	 * Three sites set up, the second with "Keep data"; returns their ids.
	 *
	 * @return int[]
	 */
	private function three_sites(): array {
		$ids = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $ids as $n => $id ) {
			switch_to_blog( $id );
			Lifecycle::install();
			Events::record( 'daily' );
			update_option( 'perfvitals_crux_key', 'k' );
			if ( 1 === $n ) {
				update_option( 'perfvitals_keep_data', '1' );
			}
			wp_schedule_event( time() + 3600, 'daily', 'perfvitals_test_job' );
			restore_current_blog();
		}
		return $ids;
	}

	/**
	 * A multisite-only test: cleanup_network() is uninstall on every site, then the network option.
	 *
	 * @group ms-required
	 */
	public function test_cleanup_network_honours_keep_data() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids = $this->three_sites();

		$this->assertSame( 3, Lifecycle::cleanup_network() );

		$this->assertTrue( Lifecycle::dormant() );
		foreach ( $ids as $n => $id ) {
			switch_to_blog( $id );
			foreach ( Lifecycle::OPTIONS as $option ) {
				$this->assertFalse( get_option( $option, false ), "$option on site $id" );
			}
			foreach ( _get_cron_array() as $events ) {
				foreach ( array_keys( $events ) as $hook ) {
					$this->assertStringStartsNotWith( 'perfvitals_', $hook, "site $id" );
				}
			}
			$kept = 1 === $n;
			$this->assertSame( $kept, Lifecycle::table_exists( Lifecycle::table( 'daily' ) ), "site $id" );
			$this->assertSame( $kept, Lifecycle::table_exists( Lifecycle::table( 'changes' ) ), "site $id" );
			$this->assertSame( $kept, (bool) get_option( 'perfvitals_events', false ), "site $id" );
			Lifecycle::uninstall_site( true );
			restore_current_blog();
		}
		delete_network_option( null, 'perfvitals_cleaned' );
	}

	/**
	 * A multisite-only test: while dormant nothing is set up, noted, stored or worked on.
	 *
	 * @group ms-required
	 */
	public function test_dormant_network_does_nothing() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		Lifecycle::cleanup_network();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $admin );
		wp_set_current_user( $admin );

		ob_start();
		\Performant\CoreWebVitalsMonitor\Admin\Screen::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( esc_html( Lifecycle::dormant_message() ), $html );
		$this->assertStringNotContainsString( 'nav-tab', $html );

		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		$request = new \WP_REST_Request( 'POST', '/performant-vitals/v1/measuring' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( '{"on":true}' );
		$response = rest_do_request( $request );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfvitals_cleaned', $response->get_data()['code'] );
		$this->assertFalse( get_option( 'perfvitals_measuring', false ) );

		$_POST['on']          = '1';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfvitals_measuring' );
		try {
			\Performant\CoreWebVitalsMonitor\Admin\Screen::post_measuring();
			$this->fail( 'The no-JavaScript form stored the switch.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( esc_html( Lifecycle::dormant_message() ), $e->getMessage() );
		}
		unset( $_POST['on'], $_REQUEST['_wpnonce'] );
		$this->assertFalse( get_option( 'perfvitals_measuring', false ) );

		add_filter( 'pre_site_option_active_sitewide_plugins', static fn() => array( plugin_basename( PERFVITALS_FILE ) => time() ) );
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		restore_current_blog();

		do_action( 'activated_plugin', 'hello.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		$this->assertFalse( get_option( 'perfvitals_state', false ) );
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( $events ) as $hook ) {
				$this->assertStringStartsNotWith( 'perfvitals_', $hook );
			}
		}
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );

		global $wpdb;
		Lifecycle::dormant(); // WordPress caches the two reads it makes, as on any request.
		$before = $wpdb->num_queries;
		$this->assertFalse( \Performant\CoreWebVitalsMonitor\Jobs\Daily::run(), 'finished: no more work' );
		$this->assertSame( $before, $wpdb->num_queries );
		delete_network_option( null, 'perfvitals_cleaned' );
	}

	/**
	 * A multisite-only test: activating again clears the cleaned state.
	 *
	 * @group ms-required
	 */
	public function test_activation_ends_dormancy() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		Lifecycle::cleanup_network();
		Lifecycle::ensure_site();
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );

		Lifecycle::activate( true );

		$this->assertFalse( get_network_option( null, 'perfvitals_cleaned' ) );
		$this->assertFalse( Lifecycle::dormant() );
		Lifecycle::ensure_site();
		$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		Lifecycle::uninstall_site( true );
	}
}
