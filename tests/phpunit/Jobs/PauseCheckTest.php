<?php
/**
 * Tests for the F3 jobs.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Jobs;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Jobs\Daily;
use Performant\CoreWebVitalsMonitor\Jobs\PauseCheck;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use WP_UnitTestCase;

/**
 * The pause rule and its job (SPEC F3).
 */
class PauseCheckTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		delete_option( Events::OPTION );
		update_option( 'perfvitals_measuring', '1' );
		update_option( 'perfvitals_rate', 100 );
		update_option( 'perfvitals_paused_day', '' );
		$this->put_views( Sampling::today(), 0 );
	}

	private function row( string $day, int $views ): array {
		return array(
			'day'      => $day,
			'page_key' => 'p',
			'template' => 't',
			'device'   => 'phone',
			'views'    => $views,
		);
	}

	private function put_views( string $day, int $views ): void {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE day = %s", $day ) ); // phpcs:ignore
		if ( $views > 0 ) {
			$wpdb->insert( $table, $this->row( $day, $views ) ); // phpcs:ignore
		}
	}

	private function paused_events(): int {
		return count( Events::recent( 50, 'event' ) );
	}

	public function test_pauses_at_twice_the_target_once() {
		$this->put_views( Sampling::today(), 10400 );
		PauseCheck::run();
		$this->assertSame( Sampling::today(), get_option( 'perfvitals_paused_day' ) );
		$this->assertFalse( Sampling::is_measuring() );
		$this->assertSame( 1, $this->paused_events() );
		PauseCheck::run();
		$this->assertSame( 1, $this->paused_events() );
	}

	public function test_below_the_line_changes_nothing() {
		$this->put_views( Sampling::today(), 9999 );
		PauseCheck::run();
		$this->assertSame( '', get_option( 'perfvitals_paused_day' ) );
		$this->assertSame( 0, $this->paused_events() );
	}

	public function test_measuring_off_reads_and_writes_nothing() {
		global $wpdb;
		update_option( 'perfvitals_measuring', '0' );
		$this->put_views( Sampling::today(), 20000 );
		$before = $wpdb->num_queries;
		PauseCheck::run();
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertSame( '', get_option( 'perfvitals_paused_day' ) );
	}

	public function test_a_run_makes_two_queries_or_fewer() {
		$this->put_views( Sampling::today(), 10400 );
		$ours  = 0;
		$tally = static function ( $sql ) use ( &$ours ) {
			if ( false === strpos( $sql, Events::OPTION ) ) {
				++$ours;
			}
			return $sql;
		};
		add_filter( 'query', $tally );
		Sampling::pause_check();
		remove_filter( 'query', $tally );
		$this->assertLessThanOrEqual( 2, $ours );
	}
}
