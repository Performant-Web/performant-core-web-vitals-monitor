<?php
/**
 * The diagnostics block and the Site Health section (CORE C8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Core;

use Performant\CoreWebVitalsMonitor\Core\Diagnostics;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Status;
use Performant\CoreWebVitalsMonitor\Store;
use WP_UnitTestCase;

/**
 * Diagnostics::block() and ::site_health().
 */
class DiagnosticsTest extends WP_UnitTestCase {

	const KEY = 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12';

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		update_option( 'perfvitals_crux_key', self::KEY );
		update_option( 'perfvitals_secret', 'topsecretvalue1234567890' );
		Events::uninstall();
	}

	public function test_no_key_or_secret_anywhere(): void {
		$all = Diagnostics::block() . wp_json_encode( Diagnostics::site_health( array() ) ) . wp_json_encode( Status::diagnostics() );
		$this->assertStringNotContainsString( self::KEY, $all );
		$this->assertStringNotContainsString( 'topsecretvalue1234567890', $all );
		$this->assertStringContainsString( 'Google: connected', Diagnostics::block() );
	}

	public function test_home_is_scheme_and_host_only(): void {
		update_option( 'home', 'https://example.org/blog/path' );
		$block = Diagnostics::block();
		$this->assertStringContainsString( 'Home: https://example.org', $block );
		$this->assertStringNotContainsString( '/blog/path', $block );
	}

	public function test_log_lines_hold_only_time_kind_code_result(): void {
		Events::record( 'daily', array( 'url' => 'https://secret.example/page' ) );
		$this->assertStringNotContainsString( 'secret.example', Diagnostics::block() );
		$this->assertStringContainsString( ' event daily', Diagnostics::block() );
	}

	public function test_twenty_lines_of_twenty_five_events(): void {
		for ( $i = 0; $i < 25; $i++ ) {
			Events::record( 'ev' . $i );
		}
		$this->assertSame( 20, substr_count( Diagnostics::block(), ' UTC event ev' ) );
	}

	public function test_site_health_section(): void {
		$info = Diagnostics::site_health( array() );
		$this->assertArrayHasKey( 'performant-core-web-vitals-monitor', $info );
		$fields = $info['performant-core-web-vitals-monitor']['fields'];
		$this->assertSame( array_keys( Status::diagnostics() ), array_column( $fields, 'label' ) );
	}

	public function test_missing_tables_give_zero_and_the_table_error(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'DROP TABLE ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		Lifecycle::update_state( array( 'table_error' => 'Boom' ) );
		$block = Diagnostics::block();
		$this->assertStringContainsString( 'Measurement rows: 0', $block );
		$this->assertStringContainsString( 'Changes recorded: 0', $block );
		$this->assertStringContainsString( 'Table: Boom', $block );
		Lifecycle::install();
	}

	public function test_views_between_without_the_table_is_zero(): void {
		global $wpdb;
		// A database error must not be printed; wpdb prints one when show_errors is on.
		$this->expectOutputString( '' );
		$wpdb->query( 'DROP TABLE ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 0, Store::views_between( '2020-01-01', '2030-01-01' ) );
		Lifecycle::install();
	}
}
