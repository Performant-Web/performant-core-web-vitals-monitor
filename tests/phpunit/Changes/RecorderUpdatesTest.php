<?php
/**
 * Plugin update, inactive, multi-update and activation cases of the change recorder (SPEC F5).
 *
 * Kept apart from RecorderTest so each file stays under the size limit.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Changes;

use Performant\CoreWebVitalsMonitor\Changes\Recorder;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Jobs\Daily;
use Performant\CoreWebVitalsMonitor\Jobs\Record;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Plugin fixtures are real files in the plugins directory, so get_plugins() reads them as WordPress does.
 */
class RecorderUpdatesTest extends WP_UnitTestCase {

	/**
	 * Fixture plugin files written by this test, removed in tear_down.
	 *
	 * @var string[]
	 */
	private $files = array();

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::install();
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
		foreach ( $this->files as $file ) {
			unlink( WP_PLUGIN_DIR . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			rmdir( dirname( WP_PLUGIN_DIR . '/' . $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		wp_clean_plugins_cache( false );
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		delete_option( Recorder::SNAPSHOT );
		parent::tear_down();
	}

	/**
	 * Write a fixture plugin's header at a version, in its own folder.
	 *
	 * @param string $file    Plugin file, relative to the plugins directory.
	 * @param string $name    Plugin name.
	 * @param string $version Version.
	 */
	private function write_plugin( string $file, string $name, string $version ): void {
		wp_mkdir_p( dirname( WP_PLUGIN_DIR . '/' . $file ) );
		$header = "<?php\n/*\nPlugin Name: {$name}\nVersion: {$version}\n*/\n";
		file_put_contents( WP_PLUGIN_DIR . '/' . $file, $header ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Create a fixture plugin, optionally active, and remember it for cleanup.
	 *
	 * @param string $file    Plugin file.
	 * @param string $name    Plugin name.
	 * @param string $version Version.
	 * @param bool   $active  Whether it is in active_plugins.
	 * @return string The file.
	 */
	private function fixture( string $file, string $name, string $version, bool $active ): string {
		$this->write_plugin( $file, $name, $version );
		$this->files[] = $file;
		if ( $active ) {
			$list   = (array) get_option( 'active_plugins', array() );
			$list[] = $file;
			update_option( 'active_plugins', $list );
		}
		return $file;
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
	 * A plugin update as WordPress's upgrader reports it.
	 *
	 * @param string[] $files Plugin files updated.
	 */
	private function fire_plugin_update( array $files ): void {
		$this->fire(
			'upgrader_process_complete',
			null,
			array(
				'type'    => 'plugin',
				'plugins' => $files,
			)
		);
	}

	private function snapshot(): void {
		update_option( Recorder::SNAPSHOT, Recorder::current(), false );
	}

	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( 'changes' ) . ' ORDER BY id', ARRAY_A ); // phpcs:ignore
	}

	public function test_plugin_update_writes_one_row_and_the_snapshot_takes_the_new_version() {
		$file = $this->fixture( 'perfvitals-fixture-a/a.php', 'Fixture A', '5.3', true );
		$this->snapshot();
		$this->write_plugin( $file, 'Fixture A', '5.4' );
		$this->fire_plugin_update( array( $file ) );
		Record::run();
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'updated', $rows[0]['kind'] );
		$this->assertSame( 'plugin', $rows[0]['subject'] );
		$this->assertSame( $file, $rows[0]['slug'] );
		$this->assertSame( 'Fixture A', $rows[0]['name'] );
		$this->assertSame( '5.3', $rows[0]['from_text'] );
		$this->assertSame( '5.4', $rows[0]['to_text'] );
		$this->assertSame( '0', $rows[0]['found'] );
		$this->assertSame( '5.4', get_option( Recorder::SNAPSHOT )['plugins'][ $file ]['version'] );
	}

	public function test_an_inactive_plugin_update_writes_no_row() {
		$file = $this->fixture( 'perfvitals-fixture-b/b.php', 'Fixture B', '1.0', false );
		$this->snapshot();
		$this->write_plugin( $file, 'Fixture B', '1.1' );
		$this->fire_plugin_update( array( $file ) );
		Record::run();
		$this->assertSame( array(), $this->rows() );
		$this->assertArrayNotHasKey( $file, get_option( Recorder::SNAPSHOT )['plugins'] );
	}

	public function test_three_active_plugins_updated_in_one_hook_write_three_rows_with_one_day() {
		$names = array(
			'perfvitals-fixture-c/c.php' => 'Fixture C',
			'perfvitals-fixture-d/d.php' => 'Fixture D',
			'perfvitals-fixture-e/e.php' => 'Fixture E',
		);
		$files = array();
		foreach ( $names as $file => $name ) {
			$files[] = $this->fixture( $file, $name, '1.0', true );
		}
		$this->snapshot();
		foreach ( $names as $file => $name ) {
			$this->write_plugin( $file, $name, '2.0' );
		}
		$this->fire_plugin_update( $files );
		Record::run();
		$rows = $this->rows();
		$this->assertCount( 3, $rows );
		$this->assertSame( $files, array_column( $rows, 'slug' ) );
		foreach ( $rows as $row ) {
			$this->assertSame( 'updated', $row['kind'] );
			$this->assertSame( '0', $row['found'] );
		}
		$this->assertCount( 1, array_unique( array_column( $rows, 'day' ) ) );
	}

	public function test_an_activated_plugin_writes_an_activated_row_from_empty_to_its_version() {
		$file = $this->fixture( 'perfvitals-fixture-f/f.php', 'Fixture F', '4.0', false );
		$this->snapshot();
		update_option( 'active_plugins', array( $file ) );
		$this->fire( 'activated_plugin', $file );
		Record::run();
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'activated', $rows[0]['kind'] );
		$this->assertSame( 'plugin', $rows[0]['subject'] );
		$this->assertSame( $file, $rows[0]['slug'] );
		$this->assertSame( 'Fixture F', $rows[0]['name'] );
		$this->assertNull( $rows[0]['from_text'] );
		$this->assertSame( '4.0', $rows[0]['to_text'] );
		$this->assertSame( '0', $rows[0]['found'] );
		$this->assertArrayHasKey( $file, get_option( Recorder::SNAPSHOT )['plugins'] );
	}

	public function test_a_network_active_plugin_update_writes_a_row_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'The network-active branch of Recorder::current() runs on multisite only.' );
		}
		$file = $this->fixture( 'perfvitals-fixture-g/g.php', 'Fixture G', '1.0', false );
		update_site_option( 'active_sitewide_plugins', array( $file => time() ) );
		$this->snapshot();
		$this->write_plugin( $file, 'Fixture G', '1.1' );
		$this->fire_plugin_update( array( $file ) );
		Record::run();
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'updated', $rows[0]['kind'] );
		$this->assertSame( '1.0', $rows[0]['from_text'] );
		$this->assertSame( '1.1', $rows[0]['to_text'] );
		$this->assertSame( '0', $rows[0]['found'] );
		delete_site_option( 'active_sitewide_plugins' );
	}
}
