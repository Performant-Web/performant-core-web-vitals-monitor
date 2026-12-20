<?php
/**
 * Activation, tables, secret, schema version.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle's activation half.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * Start every test from a site that was never set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->reset_site();
	}

	/**
	 * Drop the options (tables stay: they are created idempotently).
	 */
	private function reset_site(): void {
		foreach ( array( 'measuring', 'rate', 'paused_day', 'secret', 'db_version', 'state' ) as $name ) {
			delete_option( 'perfvitals_' . $name );
		}
	}

	private function table_exists( string $which ): bool {
		return Lifecycle::table_exists( Lifecycle::table( $which ) );
	}

	public function test_activation_sets_the_site_up() {
		Lifecycle::activate();

		$this->assertTrue( $this->table_exists( 'daily' ) );
		$this->assertTrue( $this->table_exists( 'changes' ) );
		$this->assertSame( 1, (int) get_option( 'perfvitals_db_version' ) );
		$this->assertSame( '0', get_option( 'perfvitals_measuring' ) );
		$this->assertSame( 100, (int) get_option( 'perfvitals_rate' ) );
		$this->assertSame( '', get_option( 'perfvitals_paused_day' ) );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', get_option( 'perfvitals_secret' ) );
		$this->assertArrayHasKey( 'setup_at', Lifecycle::state() );
		$this->assertArrayNotHasKey( 'table_error', Lifecycle::state() );
	}

	public function test_a_later_activation_keeps_what_is_set() {
		Lifecycle::activate();
		update_option( 'perfvitals_measuring', '1' );
		$secret = get_option( 'perfvitals_secret' );
		$setup  = Lifecycle::state()['setup_at'];
		Lifecycle::update_state( array( 'setup_at' => $setup - 1000 ) );

		Lifecycle::activate();

		$this->assertSame( '1', get_option( 'perfvitals_measuring' ) );
		$this->assertSame( $secret, get_option( 'perfvitals_secret' ) );
		$this->assertSame( $setup - 1000, Lifecycle::state()['setup_at'] );
		$this->assertTrue( $this->table_exists( 'daily' ) );
	}

	public function test_a_failed_table_is_recorded_and_cleared() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$reject = static function ( $query ) {
			return 1 === preg_match( '/^\s*CREATE\s+(TEMPORARY\s+)?TABLE/i', $query ) ? '' : $query;
		};
		add_filter( 'query', $reject );

		ob_start();
		Lifecycle::activate();
		$output = ob_get_clean();
		remove_filter( 'query', $reject );

		$this->assertSame( '', $output );
		$this->assertArrayHasKey( 'table_error', Lifecycle::state() );
		$this->assertNotSame( '', Lifecycle::state()['table_error'] );

		Lifecycle::install();
		$this->assertArrayNotHasKey( 'table_error', Lifecycle::state() );
		$this->assertTrue( $this->table_exists( 'changes' ) );
	}

	public function test_activation_makes_no_http_request() {
		$calls = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$calls ) {
				++$calls;
				return $pre;
			}
		);
		Lifecycle::activate();
		$this->assertSame( 0, $calls );
	}

	public function test_maybe_upgrade_runs_install_only_for_a_lower_version() {
		global $wpdb;
		Lifecycle::activate();

		update_option( 'perfvitals_db_version', 0 );
		delete_option( 'perfvitals_secret' );
		Lifecycle::maybe_upgrade();
		$this->assertSame( 1, (int) get_option( 'perfvitals_db_version' ) );
		$this->assertNotFalse( get_option( 'perfvitals_secret' ) );

		$before = $wpdb->num_queries;
		Lifecycle::maybe_upgrade();
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_a_site_with_no_version_is_not_set_up_by_an_upgrade_check() {
		Lifecycle::maybe_upgrade();
		$this->assertFalse( get_option( 'perfvitals_db_version', false ) );
	}

	public function test_the_autoloaded_options_are_under_100_bytes() {
		Lifecycle::activate();
		$total = 0;
		foreach ( array( 'measuring', 'rate', 'paused_day', 'secret', 'db_version' ) as $name ) {
			$total += strlen( (string) get_option( 'perfvitals_' . $name ) );
		}
		$this->assertLessThan( 100, $total );
	}
}
