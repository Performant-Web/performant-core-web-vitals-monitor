<?php
/**
 * Cli: wp performant-vitals status, measuring and list (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use Performant\CoreWebVitalsMonitor\Cli;
use Performant\CoreWebVitalsMonitor\Lifecycle;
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
		return array_map( 'str_getcsv', explode( "\n", implode( "\n", \WP_CLI::$lines ) ) );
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
			'days'    => array( 'list', array(), array( 'days' => '5' ), '--days must be 7 or 28.' ),
			'by'      => array( 'list', array(), array( 'by' => 'site' ), '--by must be page or template.' ),
			'device'  => array( 'list', array(), array( 'device' => 'tablet' ), '--device must be all, phone or desktop.' ),
			'format'  => array( 'list', array(), array( 'format' => 'xml' ), '--format must be table, json or csv.' ),
			'measure' => array( 'measuring', array( 'maybe' ), array(), 'Use: wp performant-vitals measuring <on|off>' ),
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
}
