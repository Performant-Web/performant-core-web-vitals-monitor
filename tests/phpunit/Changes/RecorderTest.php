<?php
/**
 * Tests for the change recorder: SPEC F5.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Changes;

use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Changes\Recorder;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Jobs\Daily;
use Performant\CoreWebVitalsMonitor\Jobs\Record;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Hooks take notes, the Record job compares.
 */
class RecorderTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables: one test renames the changes table, and MySQL cannot rename a temporary table.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		Lifecycle::install();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		Jobs::use_runner( 'wp-cron' );
		Daily::use_steps( null );
		add_filter(
			'pre_http_request',
			function () {
				$this->fail( 'An HTTP request was made.' );
			}
		);
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore
		Lifecycle::update_state(
			array(
				'change_notes' => null,
				'failed_job'   => null,
			)
		);
		Record::register();
		Daily::register();
		remove_all_actions( 'upgrader_process_complete' );
		Recorder::init();
	}

	public function tear_down() {
		global $wpdb;
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		delete_option( Recorder::SNAPSHOT );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		foreach ( array( Lifecycle::table( 'changes' ), Lifecycle::table( 'daily' ) ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	/**
	 * Fire one of WordPress's hooks.
	 *
	 * @param string $hook Hook name.
	 * @param mixed  ...$args Arguments.
	 */
	private function fire( string $hook, ...$args ): void {
		do_action_ref_array( $hook, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
	}

	/**
	 * Count queries that touch our options or tables while a callable runs.
	 *
	 * @param callable $work The work.
	 */
	private function our_queries( callable $work ): int {
		$count  = 0;
		$filter = static function ( $query ) use ( &$count ) {
			if ( false !== strpos( $query, 'perfvitals' ) && false === strpos( $query, "'cron'" ) ) { // WordPress's own cron write is not ours.
				++$count;
			}
			return $query;
		};
		add_filter( 'query', $filter );
		$work();
		remove_filter( 'query', $filter );
		return $count;
	}

	private function snapshot(): void {
		update_option( Recorder::SNAPSHOT, Recorder::current(), false );
	}

	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( 'changes' ) . ' ORDER BY id', ARRAY_A ); // phpcs:ignore
	}

	private function run_record(): void {
		Record::run();
	}

	public function test_activation_stores_a_snapshot_and_keeps_a_stored_one() {
		delete_option( Recorder::SNAPSHOT );
		Lifecycle::install();
		$snapshot = get_option( Recorder::SNAPSHOT );
		$this->assertSame( get_bloginfo( 'version' ), $snapshot['core'] );
		update_option( Recorder::SNAPSHOT, array( 'core' => '1.0' ), false );
		Lifecycle::install();
		$this->assertSame( array( 'core' => '1.0' ), get_option( Recorder::SNAPSHOT ) );
	}

	public function test_no_snapshot_stores_one_and_writes_nothing() {
		delete_option( Recorder::SNAPSHOT );
		$this->assertSame( 0, Recorder::compare() );
		$this->assertIsArray( get_option( Recorder::SNAPSHOT ) );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_core_update_with_a_note_is_found_zero() {
		$this->snapshot();
		$snap         = get_option( Recorder::SNAPSHOT );
		$snap['core'] = '1.0';
		update_option( Recorder::SNAPSHOT, $snap, false );
		$this->fire( 'upgrader_process_complete', null, array( 'type' => 'core' ) );
		$this->run_record();
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'updated', $rows[0]['kind'] );
		$this->assertSame( Recorder::CORE_SLUG, $rows[0]['slug'] );
		$this->assertSame( '1.0', $rows[0]['from_text'] );
		$this->assertSame( '0', $rows[0]['found'] );
	}

	public function test_sweep_finds_a_change_with_no_hook_once() {
		$snap         = Recorder::current();
		$snap['core'] = '1.0';
		update_option( Recorder::SNAPSHOT, $snap, false );
		Daily::use_steps( array( array( Record::class, 'sweep_step' ) ) );
		$this->assertFalse( Daily::run() );
		$this->run_record();
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( '1', $rows[0]['found'] );
		$this->run_record();
		$this->assertCount( 1, $this->rows() );
	}

	public function test_theme_switch_row() {
		$this->snapshot();
		$snap                        = get_option( Recorder::SNAPSHOT );
		$snap['stylesheet']          = 'old-theme';
		$snap['themes']['old-theme'] = array(
			'name'    => 'Old Theme',
			'version' => '1.0',
		);
		update_option( Recorder::SNAPSHOT, $snap, false );
		$theme = wp_get_theme();
		$this->fire( 'switch_theme', $theme->get( 'Name' ), $theme, wp_get_theme( 'old-theme' ) );
		$this->run_record();
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'switched', $rows[0]['kind'] );
		$this->assertSame( get_stylesheet(), $rows[0]['slug'] );
		$this->assertSame( 'Old Theme', $rows[0]['from_text'] );
		$this->assertSame( '0', $rows[0]['found'] );
	}

	public function test_activated_and_deactivated_plugins_from_the_snapshot() {
		$snap                               = Recorder::current();
		$snap['plugins']['gone/gone.php']   = array(
			'name'    => 'Gone',
			'version' => '2.0',
		);
		$snap['plugins']['gone2/gone2.php'] = array(
			'name'    => 'Gone Two',
			'version' => '3.0',
		);
		update_option( Recorder::SNAPSHOT, $snap, false );
		$this->fire( 'deactivated_plugin', 'gone/gone.php' );
		$this->run_record();
		$rows = $this->rows();
		$this->assertCount( 2, $rows );
		$this->assertSame( 'deactivated', $rows[0]['kind'] );
		$this->assertSame( 'Gone', $rows[0]['name'] );
		$this->assertSame( '2.0', $rows[0]['from_text'] );
		$this->assertNull( $rows[0]['to_text'] );
		$this->assertSame( '0', $rows[0]['found'] );
		$this->assertSame( '1', $rows[1]['found'], 'Seen only by the sweep.' );
		$this->assertSame( 'Gone Two', $rows[1]['name'] );
	}

	public function test_own_plugin_activation_writes_no_row() {
		$snap = Recorder::current();
		update_option( Recorder::SNAPSHOT, $snap, false );
		$this->fire( 'activated_plugin', plugin_basename( PERFVITALS_FILE ) );
		$this->assertEmpty( Lifecycle::state()['change_notes'] ?? array() );
		$this->run_record();
		$this->assertSame( array(), $this->rows() );
	}

	public function test_activated_then_deactivated_before_the_run_writes_nothing() {
		$this->snapshot();
		$this->fire( 'activated_plugin', 'x/x.php' );
		$this->fire( 'deactivated_plugin', 'x/x.php' );
		$this->assertCount( 2, Lifecycle::state()['change_notes'] );
		$this->run_record();
		$this->assertSame( array(), $this->rows() );
		$this->assertEmpty( Lifecycle::state()['change_notes'] ?? array() );
	}

	public function test_three_updates_in_one_hook_schedule_one_run() {
		$this->snapshot();
		$this->fire(
			'upgrader_process_complete',
			null,
			array(
				'type'    => 'plugin',
				'plugins' => array( 'a/a.php', 'b/b.php', 'c/c.php' ),
			)
		);
		$this->assertCount( 3, Lifecycle::state()['change_notes'] );
		$events = 0;
		foreach ( _get_cron_array() as $hooks ) {
			$events += count( $hooks['perfvitals_job_record'] ?? array() );
		}
		$this->assertSame( 1, $events );
	}

	public function test_notes_are_capped_at_200() {
		$this->snapshot();
		$list = array();
		for ( $i = 1; $i <= 201; $i++ ) {
			$list[] = "p{$i}/p{$i}.php";
		}
		$this->fire(
			'upgrader_process_complete',
			null,
			array(
				'type'    => 'plugin',
				'plugins' => $list,
			)
		);
		$notes = Lifecycle::state()['change_notes'];
		$this->assertCount( 200, $notes );
		$this->assertSame( 'p2/p2.php', $notes[0][1] );
	}

	public function test_hook_query_counts() {
		$this->snapshot();
		wp_cache_flush();
		$count = $this->our_queries(
			function () {
				$this->fire( 'activated_plugin', 'a/a.php' );
				$this->fire( 'activated_plugin', 'b/b.php' );
			}
		);
		$this->assertLessThanOrEqual( 3, $count, 'Two hooks: 2 + 1 queries of ours.' );
	}

	public function test_record_query_count_for_two_changes() {
		$snap                       = Recorder::current();
		$snap['core']               = '1.0';
		$snap['plugins']['g/g.php'] = array(
			'name'    => 'G',
			'version' => '1',
		);
		update_option( Recorder::SNAPSHOT, $snap, false );
		wp_cache_flush();
		$count = $this->our_queries(
			function () {
				$this->assertSame( 2, Recorder::compare() );
			}
		);
		$this->assertLessThanOrEqual( 5, $count );
	}

	public function test_hook_on_an_unset_site_takes_no_snapshot() {
		delete_option( 'perfvitals_db_version' );
		delete_option( Recorder::SNAPSHOT );
		$this->fire( 'activated_plugin', 'a/a.php' );
		$this->assertNotFalse( get_option( 'perfvitals_db_version' ) );
		$this->assertFalse( get_option( Recorder::SNAPSHOT ) );
	}

	public function test_missing_table_throws_and_keeps_snapshot() {
		$snap         = Recorder::current();
		$snap['core'] = '1.0';
		update_option( Recorder::SNAPSHOT, $snap, false );
		global $wpdb;
		$table = Lifecycle::table( 'changes' );
		$wpdb->query( "ALTER TABLE {$table} RENAME TO {$table}_x" ); // phpcs:ignore
		try {
			Recorder::compare();
			$this->fail( 'Expected an exception.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( '1.0', get_option( Recorder::SNAPSHOT )['core'] );
		} finally {
			$wpdb->query( "ALTER TABLE {$table}_x RENAME TO {$table}" ); // phpcs:ignore
		}
	}
}
