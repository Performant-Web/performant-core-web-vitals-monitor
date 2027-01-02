<?php
/**
 * Cli: wp performant-vitals status, measuring and list (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Cli;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Store;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/vitals/Lab.php';
require_once dirname( __DIR__ ) . '/wp-cli-stubs.php';

/**
 * The F8 commands, run through a stand-in for WP-CLI.
 */
class CliTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		\WP_CLI::reset();
	}

	/**
	 * Run a command and return its exit code.
	 *
	 * @param string              $command Method name.
	 * @param array<int,string>   $args    Positional arguments.
	 * @param array<string,mixed> $assoc   Named arguments.
	 */
	private function run_cli( string $command, array $args = array(), array $assoc = array() ): int {
		\WP_CLI::reset();
		try {
			( new Cli() )->$command( $args, $assoc );
		} catch ( \WP_CLI\ExitException $e ) {
			return $e->getCode();
		}
		return 0;
	}

	/**
	 * The rows the last command printed as CSV.
	 *
	 * @return array<int,array<int,string|null>>
	 */
	private function csv(): array {
		return array_map( static fn( $line ) => str_getcsv( $line, ',', '"', '' ), explode( "\n", implode( "\n", \WP_CLI::$lines ) ) );
	}

	/**
	 * The rows the last command printed as JSON.
	 *
	 * @return array<int,array<string,string|int>>
	 */
	private function json(): array {
		return json_decode( implode( '', \WP_CLI::$lines ), true );
	}

	public function test_template_csv_in_order(): void {
		Lab::load( 'order' );
		$this->assertSame( 0, $this->run_cli( 'list', array(), array( 'by' => 'template', 'format' => 'csv' ) ) );
		$rows = $this->csv();
		$this->assertSame( Cli::COLUMNS, $rows[0] );
		$this->assertCount( 4, $rows );
		$this->assertSame( array( 'single:page', 'single:post', 'home' ), array_column( array_slice( $rows, 1 ), 0 ) );
		$this->assertSame( array( '', '', '' ), array_column( array_slice( $rows, 1 ), 2 ) );
		$this->assertSame( array( '90', '40', '500' ), array_column( array_slice( $rows, 1 ), 3 ) );
	}

	public function test_site_20_figures(): void {
		Lab::load( 'site-20' );
		$this->run_cli( 'list', array(), array( 'by' => 'template', 'format' => 'json' ) );
		$row = $this->json()[0];
		$this->assertSame( '2417', $row['lcp_p75'] );
		$this->assertSame( 'good', $row['lcp_rating'] );
		$this->assertSame( 'unknown', $row['lcp_flag'] );
		$this->assertSame( '', $row['inp_p75'] );
		$this->assertSame( 'none', $row['inp_rating'] );
		$this->assertSame( 'unknown', $row['inp_flag'] );
		$this->assertMatchesRegularExpression( '/^\d+\.\d{3}$/', $row['cls_p75'] );
	}

	public function test_pages_limit_and_urls(): void {
		Lab::load( 'pages-1200' );
		$this->run_cli( 'list', array(), array( 'format' => 'json' ) );
		$keys = array_column( $this->json(), 'key' );
		$this->assertCount( 1000, $keys );
		$this->assertContains( 'post:0000a', $keys );
	}

	public function test_page_urls(): void {
		$live = self::factory()->post->create();
		$gone = self::factory()->post->create();
		wp_delete_post( $gone, true );
		Lab::load_rows(
			array(
				'daily' => array(
					array(
						'days_ago' => 2,
						'page_key' => 'post:' . $live,
						'template' => 'single:post',
						'device'   => 'phone',
						'counts'   => array( 'l2' => 5 ),
					),
					array(
						'days_ago' => 2,
						'page_key' => 'post:' . $gone,
						'template' => 'single:post',
						'device'   => 'phone',
						'counts'   => array( 'l2' => 4 ),
					),
				),
			)
		);
		$this->run_cli( 'list', array(), array( 'format' => 'json' ) );
		$by_key = array_column( $this->json(), 'url', 'key' );
		$this->assertSame( get_permalink( $live ), $by_key[ 'post:' . $live ] );
		$this->assertSame( '', $by_key[ 'post:' . $gone ] );
	}

	public function test_ttfb_and_fcp_columns_and_open_bucket(): void {
		Lab::load_rows(
			array(
				'daily' => array(
					array(
						'days_ago' => 2,
						'page_key' => 'home',
						'template' => 'home',
						'device'   => 'phone',
						'counts'   => array( 'b11' => 20, 'f1' => 19 ),
					),
				),
			)
		);
		$this->assertSame( 0, $this->run_cli( 'list', array(), array( 'by' => 'template', 'format' => 'csv' ) ) );
		$rows = $this->csv();
		$this->assertCount( 19, $rows[0] );
		$this->assertSame( array( 'ttfb_p75', 'ttfb_rating', 'ttfb_flag', 'fcp_p75', 'fcp_rating', 'fcp_flag' ), array_slice( $rows[0], 13 ) );
		$line = array_combine( $rows[0], $rows[1] );
		$this->assertSame( '2500', $line['ttfb_p75'] );
		$this->assertSame( 'poor', $line['ttfb_rating'] );
		$this->assertSame( '', $line['fcp_p75'] );
		$this->assertSame( 'none', $line['fcp_rating'] );
		$this->assertSame( 'unknown', $line['fcp_flag'] );
	}

	public function test_open_bucket(): void {
		Lab::load_rows(
			array(
				'daily' => array(
					array(
						'days_ago' => 2,
						'page_key' => 'home',
						'template' => 'home',
						'device'   => 'phone',
						'counts'   => array( 'l11' => 30 ),
					),
				),
			)
		);
		$this->run_cli( 'list', array(), array( 'by' => 'template', 'format' => 'json' ) );
		$row = $this->json()[0];
		$this->assertSame( '8000', $row['lcp_p75'] );
		$this->assertSame( 'poor', $row['lcp_rating'] );
	}

	/**
	 * Each wrong argument ends with exit code 2, its message and no output.
	 *
	 * @dataProvider wrong_arguments
	 *
	 * @param string              $command Method.
	 * @param array<int,string>   $args    Positional.
	 * @param array<string,mixed> $assoc   Named.
	 * @param string              $message Expected message.
	 */
	public function test_wrong_arguments( string $command, array $args, array $assoc, string $message ): void {
		$this->assertSame( 2, $this->run_cli( $command, $args, $assoc ) );
		$this->assertSame( array( $message ), \WP_CLI::$errors );
		$this->assertSame( array(), \WP_CLI::$lines );
	}

	/**
	 * Cases for the test above.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function wrong_arguments(): array {
		return array(
			'days'             => array( 'list', array(), array( 'days' => '5' ), '--days must be 7 or 28.' ),
			'by'               => array( 'list', array(), array( 'by' => 'site' ), '--by must be page or template.' ),
			'device'           => array( 'list', array(), array( 'device' => 'tablet' ), '--device must be all, phone or desktop.' ),
			'format'           => array( 'list', array(), array( 'format' => 'xml' ), '--format must be table, json or csv.' ),
			'measure'          => array( 'measuring', array( 'maybe' ), array(), 'Use: wp performant-vitals measuring <on|off>' ),
			'changes days 0'   => array( 'changes', array(), array( 'days' => '0' ), '--days must be a whole number from 1 to 400.' ),
			'changes days 401' => array( 'changes', array(), array( 'days' => '401' ), '--days must be a whole number from 1 to 400.' ),
			'changes days abc' => array( 'changes', array(), array( 'days' => 'abc' ), '--days must be a whole number from 1 to 400.' ),
			'changes format'   => array( 'changes', array(), array( 'format' => 'xml' ), '--format must be table, json or csv.' ),
		);
	}

	public function test_measuring_on_and_off(): void {
		update_option( 'perfvitals_rate', 40 );
		$this->assertSame( 0, $this->run_cli( 'measuring', array( 'on' ) ) );
		$this->assertSame( '1', (string) get_option( 'perfvitals_measuring' ) );
		$this->assertNotNull( \Performant\CoreWebVitalsMonitor\Core\Jobs::status( 'pause_check' )['scheduled'] );
		$this->assertSame( 0, $this->run_cli( 'measuring', array( 'off' ) ) );
		$this->assertSame( '0', (string) get_option( 'perfvitals_measuring' ) );
		$this->assertNull( \Performant\CoreWebVitalsMonitor\Core\Jobs::status( 'pause_check' )['scheduled'] );
		$this->assertSame( 40, (int) get_option( 'perfvitals_rate' ) );
	}

	public function test_status_hides_secrets(): void {
		update_option( 'perfvitals_secret', 'SECRET-VALUE-123' );
		update_option( 'perfvitals_crux_key', 'GOOGLE-KEY-456' );
		$this->assertSame( 0, $this->run_cli( 'status' ) );
		$out = implode( "\n", \WP_CLI::$lines );
		$this->assertStringContainsString( 'Measuring', $out );
		$this->assertStringNotContainsString( 'SECRET-VALUE-123', $out );
		$this->assertStringNotContainsString( 'GOOGLE-KEY-456', $out );
	}

	public function test_missing_table_exits_1(): void {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $table . '`' ); // phpcs:ignore WordPress.DB
		$this->assertFalse( Lifecycle::table_exists( $table ) );
		$this->assertSame( 1, $this->run_cli( 'status' ) );
		$this->assertNotSame( array(), \WP_CLI::$lines );
		$this->assertSame( 1, $this->run_cli( 'list' ) );
		$this->assertStringContainsString( "The plugin's tables could not be created", \WP_CLI::$errors[0] );
	}

	/**
	 * A site-time day a number of days back, as Y-m-d.
	 *
	 * @param int $days Days back from today.
	 */
	private function day_ago( int $days ): string {
		return ( new DateTimeImmutable( Sampling::today(), wp_timezone() ) )->modify( '-' . $days . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Write one change row, as the plugin's hooks do.
	 *
	 * @param string $day   Y-m-d, site time.
	 * @param string $time  H:i:s, UTC.
	 * @param string $name  The plugin's name.
	 */
	private function add_change( string $day, string $time, string $name ): void {
		Log::add(
			array(
				'happened'  => $day . ' ' . $time,
				'day'       => $day,
				'kind'      => 'updated',
				'subject'   => 'plugin',
				'slug'      => 'shop/shop.php',
				'name'      => $name,
				'from_text' => '1.0',
				'to_text'   => '2.0',
				'found'     => 0,
			)
		);
	}

	public function test_clear(): void {
		Lab::load_rows( array() );
		foreach ( array( 'a', 'b', 'c' ) as $key ) {
			Store::add_sample( Sampling::today(), $key, 'front', 'phone', array( 'l' => 1 ) );
		}
		$this->assertSame( 0, $this->run_cli( 'clear', array(), array( 'yes' => true ) ) );
		$this->assertSame( array( 'Success: Deleted 3 measurement rows.' ), \WP_CLI::$lines );
		$this->assertSame( array(), \WP_CLI::$confirms );
		$this->assertSame( 0, Store::count_rows() );

		$this->assertSame( 0, $this->run_cli( 'clear' ) );
		$this->assertSame( array( 'Nothing to clear.' ), \WP_CLI::$lines );

		Store::add_sample( Sampling::today(), 'a', 'front', 'phone', array( 'l' => 1 ) );
		$this->assertSame( 0, $this->run_cli( 'clear' ) );
		$this->assertSame( array( 'Delete all 1 measurement rows?' ), \WP_CLI::$confirms );

		$this->assertSame( 2, $this->run_cli( 'clear', array(), array( 'all' => true ) ) );
	}

	public function test_clear_missing_table_exits_1(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table( 'daily' ) . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, $this->run_cli( 'clear', array(), array( 'yes' => true ) ) );
	}

	public function test_clear_truncate_failure_exits_1(): void {
		Lab::load_rows( array() );
		Store::add_sample( Sampling::today(), 'a', 'front', 'phone', array( 'l' => 1 ) );
		$break = static fn ( $sql ) => 0 === strpos( $sql, 'TRUNCATE' ) ? 'TRUNCATE NOT A TABLE' : $sql;
		add_filter( 'query', $break );
		try {
			$this->assertSame( 1, $this->run_cli( 'clear', array(), array( 'yes' => true ) ) );
		} finally {
			remove_filter( 'query', $break );
			global $wpdb;
			$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		}
		$this->assertSame( 'clear', Events::recent( 1, 'failure' )[0]['type'] );
	}

	public function test_changes_csv_has_results_and_notes(): void {
		Lab::load( 'change-worse' );
		$day = $this->day_ago( 10 );
		Log::add_note( $day, 'Hero image swapped' );
		$this->assertSame( 0, $this->run_cli( 'changes', array(), array( 'format' => 'csv' ) ) );
		$rows = $this->csv();
		$this->assertSame( Cli::CHANGE_COLUMNS, $rows[0] );
		$this->assertCount( 3, $rows );
		$this->assertSame( array( $day, 'updated', 'worse' ), array( $rows[1][1], $rows[1][2], $rows[1][9] ) );
		$this->assertSame( array( $day, 'note', '', '', '', 'worse' ), array( $rows[2][1], $rows[2][2], $rows[2][4], $rows[2][6], $rows[2][7], $rows[2][9] ) );
	}

	public function test_changes_json_newest_day_first(): void {
		Lab::load_rows( array() );
		$this->add_change( $this->day_ago( 2 ), '10:00:00', 'Older' );
		$this->add_change( $this->day_ago( 1 ), '15:00:00', 'Later' );
		$this->add_change( $this->day_ago( 1 ), '09:00:00', 'Earlier' );
		$this->assertSame( 0, $this->run_cli( 'changes', array(), array( 'format' => 'json' ) ) );
		$rows = $this->json();
		$this->assertSame( array( 'Earlier', 'Later', 'Older' ), array_column( $rows, 'name' ) );
		$this->assertSame( $rows[0]['result'], $rows[1]['result'] );
		$this->assertSame( Cli::CHANGE_COLUMNS, array_keys( $rows[0] ) );
	}

	public function test_changes_days_window(): void {
		Lab::load_rows( array() );
		$this->add_change( $this->day_ago( 0 ), '08:00:00', 'Today' );
		$this->add_change( $this->day_ago( 100 ), '08:00:00', 'Old' );
		$this->run_cli( 'changes', array(), array( 'format' => 'json' ) );
		$this->assertSame( array( 'Today' ), array_column( $this->json(), 'name' ) );
		$this->run_cli( 'changes', array(), array( 'format' => 'json', 'days' => '120' ) );
		$this->assertSame( array( 'Today', 'Old' ), array_column( $this->json(), 'name' ) );
		$this->run_cli( 'changes', array(), array( 'format' => 'json', 'days' => '1' ) );
		$this->assertSame( array( 'Today' ), array_column( $this->json(), 'name' ) );
	}

	public function test_changes_empty_json_is_an_empty_list(): void {
		Lab::load_rows( array() );
		$this->assertSame( 0, $this->run_cli( 'changes', array(), array( 'format' => 'json' ) ) );
		$this->assertSame( '[]', implode( '', \WP_CLI::$lines ) );
	}

	public function test_changes_missing_table_exits_1(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table( 'changes' ) . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, $this->run_cli( 'changes' ) );
		$this->assertStringContainsString( "The plugin's tables could not be created", \WP_CLI::$errors[0] );
	}

	public function test_cleanup_needs_network(): void {
		$this->assertSame( 2, $this->run_cli( 'cleanup' ) );
		$this->assertSame( array( 'Use: wp performant-vitals cleanup --network' ), \WP_CLI::$errors );
	}

	public function test_cleanup_on_a_single_site_is_a_wrong_argument(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}
		$this->assertSame( 2, $this->run_cli( 'cleanup', array(), array( 'network' => true ) ) );
		$this->assertStringContainsString( 'deleting the plugin removes its data', \WP_CLI::$errors[0] );
		$this->assertNotFalse( get_option( 'perfvitals_secret', false ) );
	}

	/**
	 * A multisite-only test.
	 *
	 * @group ms-required
	 */
	public function test_cleanup_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids = array( self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			Lifecycle::install();
			restore_current_blog();
		}
		switch_to_blog( $ids[0] );
		update_option( 'perfvitals_keep_data', '1' );
		restore_current_blog();

		$this->assertSame( 0, $this->run_cli( 'cleanup', array(), array( 'network' => true, 'yes' => true ) ) );
		$this->assertSame( array( "Success: Removed the plugin's data from 3 sites." ), \WP_CLI::$lines );
		$this->assertSame( array(), \WP_CLI::$confirms );
		$this->assertTrue( Lifecycle::dormant() );
		$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		switch_to_blog( $ids[0] );
		$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
		$this->assertFalse( get_option( 'perfvitals_secret', false ) );
		$this->assertFalse( get_option( 'perfvitals_crux_key', false ) );
		Lifecycle::uninstall_site( true );
		restore_current_blog();

		$this->assertSame( 0, $this->run_cli( 'cleanup', array(), array( 'network' => true ) ) );
		$this->assertSame( array( "Remove the plugin's data from all 3 sites of this network? Sites with 'Keep data when the plugin is deleted' keep their measurements and change log." ), \WP_CLI::$confirms );
		$this->assertSame( array( "Success: Removed the plugin's data from 3 sites." ), \WP_CLI::$lines );

		$commands = array(
			array( 'status', array() ),
			array( 'list', array() ),
			array( 'measuring', array( 'on' ) ),
			array( 'changes', array() ),
		);
		foreach ( $commands as $command ) {
			$this->assertSame( 1, $this->run_cli( $command[0], $command[1] ), $command[0] );
			$this->assertSame( array( Lifecycle::dormant_message() ), \WP_CLI::$errors, $command[0] );
			$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ), $command[0] );
			$this->assertFalse( get_option( 'perfvitals_measuring', false ), $command[0] );
		}
		delete_network_option( null, 'perfvitals_cleaned' );
	}

	/**
	 * Run `google refresh` with the CrUX lab answering from a script, and return the exit code.
	 *
	 * @param array<int,string> $answers The lab's answers in call order.
	 */
	private function google_refresh( array $answers ): int {
		CruxLab::reset();
		CruxLab::install();
		CruxLab::use( $answers );
		try {
			$code = $this->run_cli( 'google', array( 'refresh' ) );
		} finally {
			CruxLab::uninstall();
		}
		$out = implode( "\n", array_merge( \WP_CLI::$lines, \WP_CLI::$errors ) );
		$this->assertStringNotContainsString( 'FAKEKEY', $out );
		return $code;
	}

	public function test_google_refresh_without_a_key_exits_1(): void {
		delete_option( Saved::KEY );
		$this->assertSame( 1, $this->google_refresh( array( 'ok-history' ) ) );
		$this->assertCount( 0, CruxLab::calls() );
		$this->assertNotSame( array(), \WP_CLI::$errors );
	}

	public function test_google_refresh_200_then_500_exits_1(): void {
		Saved::store_key( 'FAKEKEY-perfvitals-0123456789' );
		$this->assertSame( 1, $this->google_refresh( array( 'ok-history', 'server' ) ) );
		$this->assertSame( array( 'phone: saved', 'desktop: failed' ), \WP_CLI::$lines );
		$this->assertStringContainsString( 'Could not reach Google: 500', \WP_CLI::$errors[0] );
	}

	public function test_google_refresh_200_then_404_exits_0(): void {
		Saved::store_key( 'FAKEKEY-perfvitals-0123456789' );
		$this->assertSame( 0, $this->google_refresh( array( 'ok-history', 'not-found' ) ) );
		$this->assertSame( array( 'phone: saved', 'desktop: none' ), \WP_CLI::$lines );
		$this->assertSame( array(), \WP_CLI::$errors );
	}

	public function test_google_refresh_refused_and_busy_exit_1(): void {
		Saved::store_key( 'FAKEKEY-perfvitals-0123456789' );
		$this->assertSame( 1, $this->google_refresh( array( 'refused-key' ) ) );
		$this->assertSame( array( 'phone: failed', 'desktop: failed' ), \WP_CLI::$lines );
		$this->assertSame( 1, $this->google_refresh( array( 'ok-history', 'quota' ) ) );
		$this->assertSame( array( 'phone: failed', 'desktop: failed' ), \WP_CLI::$lines );
	}

	public function test_google_wrong_subcommand_exits_2(): void {
		$this->assertSame( 2, $this->run_cli( 'google', array( 'fetch' ) ) );
	}
}
