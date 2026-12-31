<?php
/**
 * Collect route: every criterion of SPEC F2.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Collect;

// These queries set up and read back our own table; the name is ours.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short one-line overrides keep the cases readable.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Signature;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Posts raw text/plain bodies through rest_do_request.
 */
class RouteTest extends WP_UnitTestCase {

	/**
	 * HTTP requests seen.
	 *
	 * @var int
	 */
	private int $http = 0;

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) );
		update_option( 'perfvitals_secret', wp_generate_password( 32, false ) );
		update_option( 'perfvitals_measuring', '1' );
		update_option( 'perfvitals_paused_day', '' );
		$this->http = 0;
		add_filter(
			'pre_http_request',
			function () {
				++$this->http;
				return false;
			}
		);
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	}

	/**
	 * A valid signed message with overrides.
	 *
	 * @param array<string,mixed> $extra Keys to add or replace.
	 */
	private function message( array $extra = array() ): string {
		$base = array(
			'k' => 'post:123',
			't' => 'single:post',
			's' => Signature::sign( 'post:123', 'single:post' ),
			'd' => 'p',
			'l' => 2412,
			'i' => 180,
			'c' => 0.04,
		);
		return (string) wp_json_encode( array_merge( $base, $extra ) );
	}

	/**
	 * Post a raw body.
	 *
	 * @param string $body Body.
	 * @return \WP_REST_Response
	 */
	private function post( string $body ) {
		$request = new WP_REST_Request( 'POST', '/performant-vitals/v1/collect' );
		$request->set_header( 'Content-Type', 'text/plain' );
		$request->set_body( $body );
		return rest_do_request( $request );
	}

	/**
	 * Rows as stored.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( 'daily' ) . ' ORDER BY day', ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Assert a 204 with no body.
	 *
	 * @param \WP_REST_Response $response Response.
	 */
	private function assert_204( $response ): void {
		$this->assertSame( 204, $response->get_status() );
		$this->assertNull( $response->get_data() );
	}

	public function test_example_message_stores_one_row_in_one_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assert_204( $this->post( $this->message() ) );
		$queries = $wpdb->num_queries - $before;
		$this->assertSame( 1, $queries );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( Sampling::today(), $rows[0]['day'] );
		$this->assertSame( 'phone', $rows[0]['device'] );
		$this->assertSame( '1', (string) $rows[0]['views'] );
		$this->assertSame( '1', (string) $rows[0]['l4'] );
		$this->assertSame( '1', (string) $rows[0]['i3'] );
		$this->assertSame( '1', (string) $rows[0]['c2'] );
		$this->assertSame( 0, $this->http );

		$this->post( $this->message() );
		$this->post( $this->message() );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( '3', (string) $rows[0]['views'] );
		$this->assertSame( '3', (string) $rows[0]['l4'] );
	}

	/**
	 * Bodies that are dropped.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function dropped_provider(): array {
		return array(
			'wrong signature' => array( $this->message( array( 's' => '0000000000000000' ) ) ),
			'bad device'      => array( $this->message( array( 'd' => 'x' ) ) ),
			'big body'        => array( $this->message( array( 'pad' => str_repeat( 'a', 600 ) ) ) ),
			'array body'      => array( '[1,2]' ),
			'string body'     => array( '"x"' ),
			'bad key'         => array( $this->message( array( 'k' => 'Bad Key' ) ) ),
			'no values'       => array( $this->message( array( 'l' => '2400', 'i' => null, 'c' => -1 ) ) ),
			'short body'      => array( '{"k":"x"}' ),
		);
	}

	/**
	 * A dropped message answers 204 and writes nothing.
	 *
	 * @dataProvider dropped_provider
	 * @param string $body Body.
	 */
	public function test_dropped_messages_answer_204_and_write_nothing( string $body ) {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assert_204( $this->post( $body ) );
		$queries = $wpdb->num_queries - $before;
		$this->assertSame( array(), $this->rows() );
		$this->assertSame( 0, $queries );
	}

	public function test_measuring_off_and_paused_drop() {
		update_option( 'perfvitals_measuring', '0' );
		$this->assert_204( $this->post( $this->message() ) );
		update_option( 'perfvitals_measuring', '1' );
		update_option( 'perfvitals_paused_day', Sampling::today() );
		$this->assert_204( $this->post( $this->message() ) );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_only_lcp() {
		$this->post( $this->message( array( 'i' => null, 'c' => null ) ) );
		$row = $this->rows()[0];
		$this->assertSame( '1', (string) $row['views'] );
		$this->assertSame( '1', (string) $row['l4'] );
		$this->assertSame( '0', (string) $row['i3'] );
		$this->assertSame( '0', (string) $row['c2'] );
	}

	public function test_invalid_values_are_ignored() {
		$this->post( $this->message( array( 'l' => -5, 'i' => 'x', 'c' => 0.2 ) ) );
		$row = $this->rows()[0];
		$this->assertSame( '1', (string) $row['c6'] );
		$this->assertSame( '0', (string) $row['l4'] );
		$this->assertSame( '0', (string) $row['i3'] );
	}

	public function test_zero_cls_and_lcp_edges() {
		$this->post( $this->message( array( 'l' => null, 'i' => null, 'c' => 0 ) ) );
		$this->assertSame( '1', (string) $this->rows()[0]['c0'] );

		$this->post( $this->message( array( 'l' => 2500, 'i' => null, 'c' => null ) ) );
		$this->post( $this->message( array( 'l' => 2501, 'i' => null, 'c' => null ) ) );
		$this->post( $this->message( array( 'l' => 90000, 'i' => null, 'c' => null ) ) );
		$row = $this->rows()[0];
		$this->assertSame( '1', (string) $row['l4'] );
		$this->assertSame( '1', (string) $row['l5'] );
		$this->assertSame( '1', (string) $row['l11'] );
	}

	public function test_lcp_zero_is_ignored() {
		$this->post( $this->message( array( 'l' => 0, 'i' => null, 'c' => null ) ) );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_extra_key_is_ignored() {
		$this->post( $this->message( array( 'extra' => 'yes' ) ) );
		$this->assertCount( 1, $this->rows() );
	}

	public function test_test_body() {
		foreach ( array( '1', '0' ) as $on ) {
			update_option( 'perfvitals_measuring', $on );
			$response = $this->post( '{"test":1}' );
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( array( 'ok' => true ), $response->get_data() );
		}
		$this->assertSame( array(), $this->rows() );
	}

	public function test_administrator_gets_the_same() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assert_204( $this->post( $this->message() ) );
		$this->assertCount( 1, $this->rows() );
	}

	public function test_midnight_in_site_time_makes_two_days() {
		update_option( 'timezone_string', 'Pacific/Auckland' );
		$zone = wp_timezone();
		$late = ( new \DateTimeImmutable( '2026-06-10 23:59:59', $zone ) )->getTimestamp();
		$next = ( new \DateTimeImmutable( '2026-06-11 00:00:01', $zone ) )->getTimestamp();
		foreach ( array( $late, $next ) as $time ) {
			$this->post_at( $time );
		}
		$days = array_column( $this->rows(), 'day' );
		$this->assertSame( array( '2026-06-10', '2026-06-11' ), $days );
	}

	/**
	 * Post the example message with the clock at a time (wp_date reads the filter below).
	 *
	 * @param int $time Unix time.
	 */
	private function post_at( int $time ): void {
		add_filter(
			'wp_date',
			static function ( $date, $format ) use ( $time ) {
				return self::format_at( $format, $time );
			},
			10,
			2
		);
		$this->post( $this->message() );
		remove_all_filters( 'wp_date' );
	}

	/**
	 * Format a time in the site's zone.
	 *
	 * @param string $format Date format.
	 * @param int    $time   Unix time.
	 */
	private static function format_at( string $format, int $time ): string {
		return ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( wp_timezone() )->format( $format );
	}

	/**
	 * Plain permalinks: the tag's address is the ?rest_route= form, and a sample posted there stores one row.
	 */
	public function test_plain_permalinks_store_a_sample() {
		$this->set_permalink_structure( '' );
		$this->assertStringContainsString( '?rest_route=/performant-vitals/v1/collect', rest_url( 'performant-vitals/v1/collect' ) );
		$this->post( $this->message() );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( '1', (string) $rows[0]['views'] );
	}

	/**
	 * A tag cached before the plugin was deactivated: the route is gone, WordPress answers its own 404, nothing is stored.
	 */
	public function test_tag_cached_before_deactivation_gets_404_and_stores_nothing() {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own REST server global.
		$saved                     = $GLOBALS['wp_rest_server'];
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server(); // A server without the plugin's routes.
		try {
			$response = $this->post( $this->message() );
		} finally {
			$GLOBALS['wp_rest_server'] = $saved;
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_ttfb_and_fcp_are_counted_in_one_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->post( $this->message( array( 'b' => 620, 'f' => 1600 ) ) );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$row = $this->rows()[0];
		$this->assertSame( '1', (string) $row['views'] );
		$this->assertSame( '1', (string) $row['b5'] );
		$this->assertSame( '1', (string) $row['f3'] );
	}

	public function test_zero_ttfb_is_ignored_and_fcp_still_counted() {
		$this->post( $this->message( array( 'b' => 0, 'f' => 1600 ) ) );
		$row = $this->rows()[0];
		$this->assertSame( '1', (string) $row['f3'] );
		$this->assertSame( '0', (string) $row['b0'] );
		$this->assertSame( '0', (string) $row['b5'] );
	}
}
