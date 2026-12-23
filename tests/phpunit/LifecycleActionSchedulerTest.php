<?php
/**
 * Uninstall leaves nothing of ours in Action Scheduler's tables.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Action Scheduler keeps finished and canceled runs, their log lines and the group row after unscheduling;
 * uninstall removes ours and leaves another plugin's alone (QUALITY §3.1, found by org/lifecycle.spec).
 */
class LifecycleActionSchedulerTest extends WP_UnitTestCase {

	/**
	 * Tables this test made, to drop afterwards (not Action Scheduler's own, when it is loaded).
	 *
	 * @var string[]
	 */
	private $made = array();

	public function set_up() {
		parent::set_up();
		global $wpdb;
		// Real tables: uninstall looks them up with SHOW TABLES, which does not list temporary ones.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		$tables = array(
			'actionscheduler_groups'  => 'group_id bigint unsigned NOT NULL AUTO_INCREMENT, slug varchar(255) NOT NULL, PRIMARY KEY (group_id)',
			'actionscheduler_actions' => 'action_id bigint unsigned NOT NULL AUTO_INCREMENT, hook varchar(191) NOT NULL, status varchar(20) NOT NULL, group_id bigint unsigned NOT NULL DEFAULT 0, PRIMARY KEY (action_id)',
			'actionscheduler_logs'    => 'log_id bigint unsigned NOT NULL AUTO_INCREMENT, action_id bigint unsigned NOT NULL, message text NOT NULL, PRIMARY KEY (log_id)',
		);
		foreach ( $tables as $name => $columns ) {
			$table = $wpdb->prefix . $name;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->query( "CREATE TABLE `{$table}` ({$columns})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$this->made[] = $table;
			}
		}
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
	}

	public function tear_down() {
		global $wpdb;
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		foreach ( $this->made as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		parent::tear_down();
	}

	/**
	 * A group with one canceled run and its log line.
	 *
	 * @param string $slug Group slug.
	 * @param string $hook Action hook.
	 */
	private function add_group( string $slug, string $hook ): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'actionscheduler_groups', array( 'slug' => $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$group = $wpdb->insert_id;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'actionscheduler_actions',
			array(
				'hook'     => $hook,
				'status'   => 'canceled',
				'group_id' => $group,
			)
		);
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'actionscheduler_logs',
			array(
				'action_id' => $wpdb->insert_id,
				'message'   => 'action canceled',
			)
		);
	}

	/**
	 * How many rows of each table belong to a group.
	 *
	 * @param string $slug Group slug.
	 * @return int[] Groups, actions, logs.
	 */
	private function rows_of( string $slug ): array {
		global $wpdb;
		$p = $wpdb->prefix;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}actionscheduler_groups WHERE slug = %s", $slug ) ),
			(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}actionscheduler_actions a JOIN {$p}actionscheduler_groups g ON g.group_id = a.group_id WHERE g.slug = %s", $slug ) ),
			(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}actionscheduler_logs l JOIN {$p}actionscheduler_actions a ON a.action_id = l.action_id JOIN {$p}actionscheduler_groups g ON g.group_id = a.group_id WHERE g.slug = %s", $slug ) ),
		);
		// phpcs:enable
	}

	public function test_uninstall_removes_our_group_and_keeps_others() {
		$this->add_group( Jobs::GROUP, 'perfvitals_job_record' );
		$this->add_group( 'someone-else', 'someone_else_job' );
		$this->assertSame( array( 1, 1, 1 ), $this->rows_of( Jobs::GROUP ) );

		Lifecycle::uninstall_site();

		$this->assertSame( array( 0, 0, 0 ), $this->rows_of( Jobs::GROUP ), 'our group, runs and log lines' );
		$this->assertSame( array( 1, 1, 1 ), $this->rows_of( 'someone-else' ), 'another plugin keeps its own' );
	}

	public function test_forgetting_without_action_scheduler_tables_is_quiet() {
		global $wpdb;
		$wpdb->suppress_errors( false );
		$prefix           = $wpdb->prefix;
		$wpdb->prefix     = 'perfvitals_none_';
		$wpdb->last_error = '';
		Jobs::forget_group();
		$wpdb->prefix = $prefix;
		$this->assertSame( '', $wpdb->last_error );
	}
}
