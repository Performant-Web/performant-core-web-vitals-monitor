<?php
/**
 * The event log (CORE C6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Core;

use Performant\CoreWebVitalsMonitor\Core\Events;
use WP_UnitTestCase;

/**
 * Covers Events.
 */
class EventsTest extends WP_UnitTestCase {

	/**
	 * Start from an empty log. Earlier classes commit their options with TRUNCATE or ALTER TABLE, and the
	 * WordPress 6.8 test suite, unlike the current one, does not put the options table back after each class.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Events::OPTION );
	}

	private function seed( array $entries ): void {
		update_option( Events::OPTION, wp_json_encode( $entries ), false );
	}

	private function entry( int $time, string $type = 't' ): array {
		return array(
			'time'    => $time,
			'kind'    => 'event',
			'type'    => $type,
			'message' => '',
			'data'    => array(),
		);
	}

	public function test_record_and_failure() {
		Events::record(
			'daily',
			array(
				'rate'   => 48,
				'folded' => 0,
				'nested' => array( 1 ),
			)
		);
		Events::failure( 'job', 'Table missing', array( 'object' => 'PauseCheck' ) );

		$all = Events::recent();
		$this->assertCount( 2, $all );
		$this->assertSame( 'failure', $all[0]['kind'] );
		$this->assertSame( 'PauseCheck', $all[0]['data']['object'] );
		$this->assertSame( 'Table missing', $all[0]['message'] );
		$this->assertSame( 'event', $all[1]['kind'] );
		$this->assertSame(
			array(
				'rate'   => 48,
				'folded' => 0,
			),
			$all[1]['data']
		);
		$this->assertSame( '', $all[1]['message'] );
	}

	public function test_long_failure_message_is_cut() {
		Events::failure( 'job', str_repeat( 'a', 400 ) );
		$this->assertSame( 300, strlen( Events::recent( 1 )[0]['message'] ) );
	}

	public function test_cap_keeps_newest_1000() {
		$now     = time();
		$entries = array();
		for ( $i = 0; $i < 1004; $i++ ) {
			$entries[] = $this->entry( $now - 100, 'n' . $i );
		}
		$this->seed( $entries );
		Events::record( 'last' );

		$kept = Events::recent( 5000 );
		$this->assertCount( 1000, $kept );
		$this->assertSame( 'last', $kept[0]['type'] );
		$this->assertSame( 'n1003', $kept[1]['type'] );
		$this->assertSame( 'n5', $kept[999]['type'] );
	}

	public function test_old_entries_go_on_next_write() {
		$now = time();
		$this->seed( array( $this->entry( $now - 31 * DAY_IN_SECONDS, 'old' ), $this->entry( $now - 29 * DAY_IN_SECONDS, 'new' ) ) );
		Events::record( 'x' );

		$types = array_column( Events::recent( 10 ), 'type' );
		$this->assertContains( 'new', $types );
		$this->assertNotContains( 'old', $types );
	}

	public function test_recent_limit_kind_autoload_and_uninstall() {
		for ( $i = 0; $i < 25; $i++ ) {
			Events::record( 'e' );
		}
		Events::failure( 'job', 'bad' );

		$this->assertCount( 20, Events::recent( 20 ) );
		$failures = Events::recent( 20, 'failure' );
		$this->assertCount( 1, $failures );
		$this->assertSame( 'failure', $failures[0]['kind'] );

		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Events::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNotContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );

		Events::uninstall();
		$this->assertFalse( get_option( Events::OPTION, false ) );
	}
}
