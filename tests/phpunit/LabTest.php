<?php
/**
 * The vitals lab: scenario loader and sample helper (SPEC §12).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.EscapeOutput.OutputNotEscaped

use InvalidArgumentException;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Loader and helper.
 */
class LabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		update_option( 'perfvitals_secret', wp_generate_password( 32, false ) );
		update_option( 'perfvitals_paused_day', '' );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	}

	/**
	 * Rows of a table.
	 *
	 * @param string $which 'daily' or 'changes'.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( string $which ): array {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( $which ) . ' ORDER BY 1', ARRAY_A );
	}

	public function test_load_rows_seeds_both_tables(): void {
		Lab::load_rows(
			array(
				'daily'   => array(
					array( 'days_ago' => 0, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 10, 'i2' => 4, 'c1' => 2 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					array( 'days_ago' => 10, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'desktop', 'counts' => array( 'l0' => 3 ), 'views' => 9 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
				'changes' => array(
					array( 'days_ago' => 5, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'x', 'name' => 'X', 'from_text' => '1', 'to_text' => '2' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
			)
		);
		$daily = $this->rows( 'daily' );
		$this->assertCount( 2, $daily );
		$today = new \DateTimeImmutable( Sampling::today(), wp_timezone() );
		$by    = array();
		foreach ( $daily as $row ) {
			$by[ $row['day'] ] = $row;
		}
		$this->assertSame( '10', $by[ $today->format( 'Y-m-d' ) ]['l3'] );
		$this->assertSame( '10', $by[ $today->format( 'Y-m-d' ) ]['views'] );
		$old = $by[ $today->modify( '-10 days' )->format( 'Y-m-d' ) ];
		$this->assertSame( '3', $old['l0'] );
		$this->assertSame( '9', $old['views'] );
		$changes = $this->rows( 'changes' );
		$this->assertCount( 1, $changes );
		$this->assertSame( $today->modify( '-5 days' )->format( 'Y-m-d' ), $changes[0]['day'] );
		$this->assertSame( 'X', $changes[0]['name'] );
		$this->assertSame( '0', $changes[0]['found'] );
	}

	public function test_second_load_leaves_only_its_own_rows(): void {
		Lab::load_rows( array( 'daily' => array( array( 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l0' => 1 ) ) ), 'changes' => array( array( 'kind' => 'note', 'subject' => 'note', 'slug' => '', 'name' => 'n' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		Lab::load_rows( array( 'daily' => array( array( 'page_key' => 'post:2', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l0' => 1 ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$daily = $this->rows( 'daily' );
		$this->assertCount( 1, $daily );
		$this->assertSame( 'post:2', $daily[0]['page_key'] );
		$this->assertCount( 0, $this->rows( 'changes' ) );
	}

	public function test_large_scenario_counts(): void {
		global $wpdb;
		Lab::load( 'large' );
		$daily   = Lifecycle::table( 'daily' );
		$changes = Lifecycle::table( 'changes' );
		$this->assertSame( '180000', $wpdb->get_var( "SELECT COUNT(*) FROM {$daily}" ) );
		$this->assertSame( '90', $wpdb->get_var( "SELECT COUNT(DISTINCT day) FROM {$daily}" ) );
		$this->assertSame( '20', $wpdb->get_var( "SELECT COUNT(DISTINCT template) FROM {$daily}" ) );
		$this->assertSame( '2000', $wpdb->get_var( "SELECT COUNT(*) FROM {$changes}" ) );
		$this->assertSame( '400', $wpdb->get_var( "SELECT COUNT(DISTINCT day) FROM {$changes}" ) );
		Lab::load_rows( array() );
	}

	public function test_unknown_scenario_throws(): void {
		$this->expectException( InvalidArgumentException::class );
		Lab::load( 'no-such-scenario' );
	}

	public function test_load_php_reports_unknown_scenario_and_changes_nothing(): void {
		Lab::load_rows( array( 'daily' => array( array( 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l0' => 1 ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$args = array( 'no-such-scenario' );
		ob_start();
		try {
			include dirname( __DIR__ ) . '/fixtures/vitals/load.php';
		} catch ( \RuntimeException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement -- CliTest's WP-CLI stand-in halts by throwing.
			unset( $e );
		}
		$output = (string) ob_get_clean();
		$this->assertStringContainsString( 'Error', $output );
		$this->assertCount( 1, $this->rows( 'daily' ) );
	}

	public function test_post_sample_stores_the_f2_example_when_measuring(): void {
		update_option( 'perfvitals_measuring', '1' );
		Lab::load_rows( array() );
		$response = Lab::post_sample( array( 'l' => 2412, 'i' => 180, 'c' => 0.04 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 204, $response->get_status() );
		$rows = $this->rows( 'daily' );
		$this->assertCount( 1, $rows );
		$this->assertSame( '1', $rows[0]['views'] );
		$this->assertSame( '1', $rows[0]['l4'] );
		$this->assertSame( '1', $rows[0]['i3'] );
		$this->assertSame( '1', $rows[0]['c2'] );
	}

	public function test_post_sample_stores_nothing_when_measuring_is_off(): void {
		update_option( 'perfvitals_measuring', '0' );
		Lab::load_rows( array() );
		$response = Lab::post_sample( array( 'l' => 2412 ) );
		$this->assertSame( 204, $response->get_status() );
		$this->assertCount( 0, $this->rows( 'daily' ) );
	}

	public function test_crux_lab_follows_its_script_and_repeats_the_last_answer(): void {
		CruxLab::reset();
		CruxLab::install();
		CruxLab::use( array( 'quota', 'ok-history' ) );
		$url    = 'https://chromeuxreport.googleapis.com/v1/records:queryHistoryRecord?key=fake';
		$codes  = array();
		$bodies = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$response = wp_safe_remote_post(
				$url,
				array(
					'headers' => array( 'content-type' => 'application/json' ),
					'body'    => wp_json_encode( array( 'origin' => 'https://example.org', 'formFactor' => 'PHONE', 'metrics' => array( 'largest_contentful_paint' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				)
			);
			$codes[]  = wp_remote_retrieve_response_code( $response );
			$bodies[] = json_decode( wp_remote_retrieve_body( $response ), true );
		}
		$calls = CruxLab::calls();
		CruxLab::uninstall();

		$this->assertSame( array( 429, 200, 200 ), $codes );
		$this->assertSame( 'RESOURCE_EXHAUSTED', $bodies[0]['error']['status'] );
		$p75s = $bodies[1]['record']['metrics']['cumulative_layout_shift']['percentilesTimeseries']['p75s'];
		$this->assertCount( 25, $p75s );
		$this->assertSame( array( null, null, null, null, null ), array_slice( $p75s, 0, 5 ) );
		$this->assertIsString( $p75s[5] );
		$this->assertCount( 25, $bodies[1]['record']['collectionPeriods'] );
		$this->assertCount( 3, $calls );
		foreach ( $calls as $call ) {
			$this->assertSame( 'POST', $call['method'] );
			$this->assertSame( $url, $call['url'] );
			$this->assertSame( array( 'origin', 'formFactor', 'metrics' ), array_keys( $call['body'] ) );
		}
	}

	public function test_crux_lab_named_answers(): void {
		$origin = CruxLab::answer( 'ok-origin', array( 'origin' => 'https://a.example' ) );
		$this->assertSame( 200, $origin['code'] );
		$this->assertSame( 'https://a.example', $origin['body']['record']['key']['origin'] );
		$this->assertSame( '0.05', $origin['body']['record']['metrics']['cumulative_layout_shift']['percentiles']['p75'] );
		$this->assertCount( 3, $origin['body']['record']['metrics'] );
		$this->assertArrayHasKey( 'url', CruxLab::answer( 'ok-url' )['body']['record']['key'] );
		$this->assertSame( 'NOT_FOUND', CruxLab::answer( 'not-found' )['body']['error']['status'] );
		$expected = array(
			'refused-key'  => 400,
			'api-disabled' => 403,
			'restricted'   => 403,
			'quota'        => 429,
			'server'       => 500,
		);
		foreach ( $expected as $name => $code ) {
			$answer = CruxLab::answer( $name );
			$this->assertSame( $code, $answer['code'], $name );
			$this->assertNotEmpty( $answer['body']['error']['message'], $name );
		}
		$this->expectException( InvalidArgumentException::class );
		CruxLab::answer( 'no-such-answer' );
	}

	public function test_crux_lab_leaves_other_hosts_alone(): void {
		CruxLab::reset();
		CruxLab::install();
		CruxLab::use( array( 'ok-origin' ) );
		$seen = null;
		$stop = static function ( $preempt ) use ( &$seen ) {
			$seen = $preempt;
			return new \WP_Error( 'stopped', 'stopped' );
		};
		add_filter( 'pre_http_request', $stop, 20 );
		wp_safe_remote_post( 'https://example.org/v1/records:queryRecord', array( 'body' => '{}' ) );
		remove_filter( 'pre_http_request', $stop, 20 );
		$calls = CruxLab::calls();
		CruxLab::uninstall();

		$this->assertFalse( $seen );
		$this->assertSame( array(), $calls );
	}
}
