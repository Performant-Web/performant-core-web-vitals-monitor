<?php
/**
 * Download CSV: SPEC F10.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use Performant\CoreWebVitalsMonitor\Admin\Export;
use Performant\CoreWebVitalsMonitor\Admin\Report;
use Performant\CoreWebVitalsMonitor\Cli;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
require_once dirname( __DIR__, 2 ) . '/wp-cli-stubs.php';

/**
 * The file's rows and the handler's refusals.
 */
class ExportTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		update_option( 'perfvitals_measuring', '0' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * The file's lines parsed.
	 *
	 * @param string $text The file.
	 * @return array<int,array<int,string|null>>
	 */
	private function parse( string $text ): array {
		return array_map( static fn( $line ) => str_getcsv( $line, ',', '"', '' ), explode( "\n", trim( $text ) ) );
	}

	/**
	 * Call the handler and return the status it died with.
	 *
	 * @param array<string,string> $get Query arguments.
	 */
	private function status( array $get ): string {
		$_GET     = $get;
		$_REQUEST = $get;
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title, $args ) {
					throw new \RuntimeException( esc_html( (string) ( $args['response'] ?? '' ) ) );
				};
			}
		);
		try {
			Export::handle();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return 'sent';
	}

	public function test_template_file_has_one_line_with_the_flags() {
		Lab::load( 'flag-worse' );
		$rows = $this->parse( Export::body( 'template', 28, 'all' ) );
		$this->assertCount( 2, $rows );
		$this->assertSame( Export::COLUMNS, $rows[0] );
		$line = array_combine( Export::COLUMNS, $rows[1] );
		$this->assertSame( '3375', $line['lcp_p75'] );
		$this->assertSame( 'needs-improvement', $line['lcp_rating'] );
		$this->assertSame( 'worse', $line['lcp_flag'] );
		$this->assertSame( 'unknown', $line['inp_flag'] );
		$this->assertSame( 'unknown', $line['cls_flag'] );
	}

	public function test_pages_file_has_1000_lines_and_equals_the_cli() {
		Lab::load( 'pages-1200' );
		$_GET = array( 'template' => 'single:page' );
		$text = Export::body( 'page', 28, 'all' );
		$this->assertCount( 1001, $this->parse( $text ) );
		\WP_CLI::reset();
		( new Cli() )->list( array(), array( 'by' => 'page', 'days' => '28', 'format' => 'csv' ) );
		$this->assertSame( $this->parse( implode( "\n", \WP_CLI::$lines ) ), $this->parse( $text ) );
	}

	public function test_header_has_19_columns_with_ttfb_and_fcp_last() {
		$this->assertCount( 19, Export::COLUMNS );
		$this->assertSame( array( 'ttfb_p75', 'ttfb_rating', 'ttfb_flag', 'fcp_p75', 'fcp_rating', 'fcp_flag' ), array_slice( Export::COLUMNS, 13 ) );
		Lab::load( 'flag-worse' );
		$rows = $this->parse( Export::body( 'template', 28, 'all' ) );
		$this->assertCount( 19, $rows[0] );
	}

	public function test_seven_days_and_phone_only() {
		Lab::load( 'flag-worse' );
		$this->assertCount( 1, $this->parse( Export::body( 'template', 7, 'desktop' ) ) );
		$this->assertCount( 2, $this->parse( Export::body( 'template', 7, 'phone' ) ) );
	}

	public function test_a_formula_looking_key_is_quoted() {
		Lab::load_rows(
			array(
				'daily' => array(
					array( 'days_ago' => 2, 'page_key' => '-x', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l2' => 1 ) ),
				),
			)
		);
		$rows = $this->parse( Export::body( 'page', 28, 'all' ) );
		$this->assertSame( "'-x", $rows[1][0] );
	}

	public function test_refusals() {
		Lab::load( 'flag-worse' );
		$get = array(
			'action'   => 'perfvitals_export',
			'by'       => 'template',
			'days'     => '28',
			'device'   => 'all',
			'_wpnonce' => wp_create_nonce( 'perfvitals_export' ),
		);
		$this->assertSame( '400', $this->status( array( 'by' => 'widgets' ) + $get ) );
		unset( $get['_wpnonce'] );
		$this->assertSame( '403', $this->status( $get ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$get['_wpnonce'] = wp_create_nonce( 'perfvitals_export' );
		$this->assertSame( '403', $this->status( $get ) );
	}

	public function test_no_button_without_rows() {
		Lab::load( 'site-20' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		$this->assertStringNotContainsString( 'Download CSV', Report::templates_html() );
		$this->assertStringNotContainsString( 'Download CSV', Report::pages_html() );
		Lab::load( 'flag-worse' );
		$this->assertStringContainsString( 'Download CSV', Report::templates_html() );
		$this->assertStringContainsString( 'by=template&#038;days=28&#038;device=all', Report::templates_html() );
		$this->assertStringContainsString( 'Download CSV', Report::pages_html() );
	}

	public function test_file_holds_no_secret_and_stays_in_budget() {
		global $wpdb;
		update_option( 'perfvitals_crux_key', 'GOOGLE-KEY-456' );
		Lab::load( 'flag-worse' );
		$before = $wpdb->num_queries;
		$text   = Export::body( 'template', 28, 'all' );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertStringNotContainsString( 'GOOGLE-KEY-456', $text );
	}
}
