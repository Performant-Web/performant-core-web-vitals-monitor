<?php
/**
 * Admin routes: SPEC F8.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly;
use Performant\CoreWebVitalsMonitor\Jobs\Summary as JobsSummary;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Posts JSON through rest_do_request.
 */
class RestTest extends WP_UnitTestCase {

	const KEY = 'FAKEKEY-perfvitals-0123456789';

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		Saved::disconnect();
		CruxLab::reset();
		CruxLab::install();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	}

	public function tear_down() {
		CruxLab::uninstall();
		CruxLab::reset();
		parent::tear_down();
	}

	public function test_settings_wait_consent() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'perfvitals_keep_data', '1', false );
		$this->assertSame( 200, $this->post( '/settings', array( 'wait_consent' => true ) )->get_status() );
		$this->assertSame( '1', get_option( 'perfvitals_wait_consent' ) );
		$this->post( '/settings', array( 'wait_consent' => false ) );
		$this->assertSame( '0', get_option( 'perfvitals_wait_consent' ) );
		$this->assertSame( '1', get_option( 'perfvitals_keep_data' ) );
		foreach ( array( array( 'wait_consent' => 2 ), array() ) as $body ) {
			$bad = $this->post( '/settings', $body );
			$this->assertSame( 400, $bad->get_status() );
			$this->assertSame( 'perfvitals_bad_request', $bad->as_error()->get_error_code() );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( '/settings', array( 'wait_consent' => true ) )->get_status() );
	}

	public function test_settings_summary_schedules_and_unschedules() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$answer = $this->post( '/settings', array( 'summary' => 1, 'summary_worse_only' => 1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 200, $answer->get_status() );
		$this->assertSame( array( 'keep_data', 'wait_consent', 'summary', 'summary_worse_only', 'crux_weekly' ), array_keys( $answer->get_data() ) );
		$this->assertTrue( $answer->get_data()['summary'] );
		$this->assertSame( '1', get_option( 'perfvitals_summary' ) );
		$this->assertSame( '1', get_option( 'perfvitals_summary_worse_only' ) );
		$this->assertNotNull( Jobs::status( JobsSummary::NAME )['scheduled'] );

		$this->post( '/settings', array( 'summary' => 0 ) );
		$this->assertSame( '0', get_option( 'perfvitals_summary' ) );
		$this->assertNull( Jobs::status( JobsSummary::NAME )['scheduled'] );
	}

	public function test_settings_summary_rejects_other_values() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( array( 'summary' => 2 ), array( 'summary_worse_only' => 'yes' ), array( 'summary' => 1, 'summary_worse_only' => 2 ) ) as $body ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$bad = $this->post( '/settings', $body );
			$this->assertSame( 400, $bad->get_status() );
			$this->assertSame( 'perfvitals_bad_request', $bad->as_error()->get_error_code() );
		}
		$this->assertFalse( get_option( 'perfvitals_summary', false ) );
		$this->assertFalse( get_option( 'perfvitals_summary_worse_only', false ) );
		$this->assertNull( Jobs::status( JobsSummary::NAME )['scheduled'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( '/settings', array( 'summary' => 1 ) )->get_status() );
		$this->assertFalse( get_option( 'perfvitals_summary', false ) );
	}

	public function test_settings_crux_weekly_schedules_and_unschedules() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Saved::store_key( self::KEY );
		$answer = $this->post( '/settings', array( 'crux_weekly' => 1 ) );
		$this->assertSame( 200, $answer->get_status() );
		$this->assertTrue( $answer->get_data()['crux_weekly'] );
		$this->assertSame( '1', get_option( CruxWeekly::OPTION ) );
		$next = Jobs::status( CruxWeekly::NAME )['scheduled'];
		$this->assertNotNull( $next );
		$this->assertGreaterThan( time() + WEEK_IN_SECONDS - 60, $next );
		$this->assertSame( array(), CruxLab::calls() );

		$this->post( '/settings', array( 'crux_weekly' => 0 ) );
		$this->assertSame( '0', get_option( CruxWeekly::OPTION ) );
		$this->assertNull( Jobs::status( CruxWeekly::NAME )['scheduled'] );
	}

	public function test_settings_crux_weekly_needs_a_key_a_flag_and_an_admin() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$no_key = $this->post( '/settings', array( 'crux_weekly' => 1 ) );
		$this->assertSame( 409, $no_key->get_status() );
		$this->assertSame( 'perfvitals_no_key', $no_key->as_error()->get_error_code() );
		$this->assertFalse( get_option( CruxWeekly::OPTION, false ) );
		$this->assertNull( Jobs::status( CruxWeekly::NAME )['scheduled'] );

		Saved::store_key( self::KEY );
		$bad = $this->post( '/settings', array( 'crux_weekly' => 2 ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfvitals_bad_request', $bad->as_error()->get_error_code() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( '/settings', array( 'crux_weekly' => 1 ) )->get_status() );
		$this->assertFalse( get_option( CruxWeekly::OPTION, false ) );
		$this->assertNull( Jobs::status( CruxWeekly::NAME )['scheduled'] );
	}

	/**
	 * Post a JSON body.
	 *
	 * @param string $path Route under the namespace.
	 * @param array  $body Body.
	 */
	private function post( string $path, array $body ) {
		$request = new WP_REST_Request( 'POST', '/performant-vitals/v1' . $path );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	public function test_logged_out_is_401_and_subscriber_403() {
		foreach ( array( '/measuring', '/measuring/test-result', '/settings' ) as $path ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->post( $path, array( 'on' => true ) )->get_status() );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, $this->post( $path, array( 'on' => true ) )->get_status() );
		}
	}

	public function test_measuring_on_and_off() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'perfvitals_rate', 40 );
		$this->assertSame( 200, $this->post( '/measuring', array( 'on' => true ) )->get_status() );
		$this->assertSame( '1', get_option( 'perfvitals_measuring' ) );
		$this->assertArrayHasKey( 'measuring_since', Lifecycle::state() );
		$this->assertSame( 'pause_check', $this->scheduled() );

		$this->assertSame( 200, $this->post( '/measuring', array( 'on' => false ) )->get_status() );
		$this->assertSame( '0', get_option( 'perfvitals_measuring' ) );
		$this->assertNull( $this->scheduled() );
		$this->assertSame( 40, (int) get_option( 'perfvitals_rate' ) );
		$this->assertSame( 400, $this->post( '/measuring', array() )->get_status() );
	}

	public function test_test_result() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$bad = $this->post( '/measuring/test-result', array() );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfvitals_bad_request', $bad->as_error()->get_error_code() );
		$this->assertSame( 200, $this->post( '/measuring/test-result', array( 'ok' => false, 'code' => '403' ) )->get_status() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$test = Lifecycle::state()['last_test'];
		$this->assertFalse( $test['ok'] );
		$this->assertSame( '403', $test['code'] );
	}

	public function test_settings_and_capability_filter() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->post( '/settings', array( 'keep_data' => true ) );
		$this->assertSame( '1', get_option( 'perfvitals_keep_data' ) );
		$this->post( '/settings', array( 'keep_data' => false ) );
		$this->assertFalse( get_option( 'perfvitals_keep_data', false ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->post( '/settings', array( 'keep_data' => true ) )->get_status() );
		add_filter(
			'perfvitals_capability',
			static function () {
				return 'edit_posts';
			}
		);
		$this->assertSame( 200, $this->post( '/settings', array( 'keep_data' => true ) )->get_status() );
	}

	/**
	 * The job name when pause_check is scheduled.
	 */
	private function scheduled(): ?string {
		$status = Jobs::status( 'pause_check' );
		return empty( $status['scheduled'] ) ? null : 'pause_check';
	}

	public function test_note_routes_are_gated() {
		foreach ( array( 'POST' => '/changes/note', 'DELETE' => '/changes/note/1' ) as $method => $path ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			wp_set_current_user( 0 );
			$this->assertSame( 401, rest_do_request( new WP_REST_Request( $method, '/performant-vitals/v1' . $path ) )->get_status() );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, rest_do_request( new WP_REST_Request( $method, '/performant-vitals/v1' . $path ) )->get_status() );
		}
	}

	public function test_notes_add_and_delete() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$added = $this->post( '/changes/note', array( 'text' => 'moved host' ) );
		$this->assertSame( 201, $added->get_status() );
		$row = $added->get_data();
		$this->assertSame( 'note', $row['kind'] );
		$this->assertSame( 'moved host', $row['name'] );

		$this->assertSame( 400, $this->post( '/changes/note', array( 'text' => str_repeat( 'a', 201 ) ) )->get_status() );
		$this->assertSame( 400, $this->post( '/changes/note', array( 'text' => 'x', 'date' => gmdate( 'Y-m-d', time() + 3 * DAY_IN_SECONDS ) ) )->get_status() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 400, $this->post( '/changes/note', array() )->get_status() );

		$delete = rest_do_request( new WP_REST_Request( 'DELETE', '/performant-vitals/v1/changes/note/' . $row['id'] ) );
		$this->assertSame( 200, $delete->get_status() );
		$this->assertSame( array( 'deleted' => true ), $delete->get_data() );
		$again = rest_do_request( new WP_REST_Request( 'DELETE', '/performant-vitals/v1/changes/note/' . $row['id'] ) );
		$this->assertSame( 404, $again->get_status() );
	}

	/**
	 * Send a request to a Google route as an administrator.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Route under the namespace.
	 * @param array  $body   Body.
	 */
	private function google( string $method, string $path, array $body = array() ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		}
		$request = new WP_REST_Request( $method, '/performant-vitals/v1' . $path );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		$response = rest_do_request( $request );
		$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( $response->get_data() ) );
		$this->assertStringNotContainsString( substr( self::KEY, 0, 12 ), (string) wp_json_encode( $response->get_data() ) );
		return $response;
	}

	/**
	 * Assert an error answer's status and code.
	 *
	 * @param int    $status Expected HTTP status.
	 * @param string $code   Expected error code.
	 * @param mixed  $response The response.
	 */
	private function assert_error( int $status, string $code, $response ): void {
		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
	}

	public function test_google_routes_are_gated() {
		$routes = array( array( 'POST', '/google/key' ), array( 'POST', '/google/refresh' ), array( 'POST', '/google/page' ), array( 'DELETE', '/google/key' ) );
		foreach ( $routes as list( $method, $path ) ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, rest_do_request( new WP_REST_Request( $method, '/performant-vitals/v1' . $path ) )->get_status() );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, rest_do_request( new WP_REST_Request( $method, '/performant-vitals/v1' . $path ) )->get_status() );
		}
		$this->assertCount( 0, CruxLab::calls() );
	}

	public function test_save_key_200_answers_each_form_factor() {
		CruxLab::use( array( 'ok-origin', 'ok-history' ) );
		$response = $this->google( 'POST', '/google/key', array( 'key' => self::KEY ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'phone' => 'saved', 'desktop' => 'saved' ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertTrue( Saved::connected() );
	}

	public function test_save_key_404_answers_none_for_both() {
		CruxLab::use( array( 'not-found' ) );
		$response = $this->google( 'POST', '/google/key', array( 'key' => self::KEY ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'phone' => 'none', 'desktop' => 'none' ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function test_save_key_while_connected_is_409() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'ok-origin' ) );
		$this->assert_error( 409, 'perfvitals_already_connected', $this->google( 'POST', '/google/key', array( 'key' => 'ANOTHER-key-0123456789abc' ) ) );
		$this->assertCount( 0, CruxLab::calls() );
		$this->assertSame( self::KEY, get_option( Saved::KEY ) );
	}

	public function test_save_key_wrong_format_is_400() {
		CruxLab::use( array( 'ok-origin' ) );
		$this->assert_error( 400, 'perfvitals_key_format', $this->google( 'POST', '/google/key', array( 'key' => 'short' ) ) );
		$this->assert_error( 400, 'perfvitals_key_format', $this->google( 'POST', '/google/key', array() ) );
		$this->assertCount( 0, CruxLab::calls() );
	}

	public function test_save_key_refused_is_400_with_googles_message() {
		CruxLab::use( array( 'api-disabled' ) );
		$response = $this->google( 'POST', '/google/key', array( 'key' => self::KEY ) );
		$this->assert_error( 400, 'perfvitals_key_refused', $response );
		$this->assertStringContainsString( 'Chrome UX Report API has not been used in project', $response->get_data()['message'] );
		$this->assertFalse( Saved::connected() );
	}

	public function test_save_key_quota_is_429() {
		CruxLab::use( array( 'quota' ) );
		$this->assert_error( 429, 'perfvitals_google_busy', $this->google( 'POST', '/google/key', array( 'key' => self::KEY ) ) );
		$this->assertFalse( Saved::connected() );
	}

	public function test_save_key_server_error_is_502() {
		CruxLab::use( array( 'server' ) );
		$response = $this->google( 'POST', '/google/key', array( 'key' => self::KEY ) );
		$this->assert_error( 502, 'perfvitals_google_unreachable', $response );
		$this->assertStringContainsString( '500', $response->get_data()['message'] );
		$this->assertFalse( Saved::connected() );
	}

	public function test_refresh_200_answers_each_form_factor() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'not-found', 'ok-history' ) );
		$response = $this->google( 'POST', '/google/refresh' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'phone' => 'none', 'desktop' => 'saved' ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function test_refresh_with_a_500_answers_failed_and_the_message() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'server', 'ok-history' ) );
		$response = $this->google( 'POST', '/google/refresh' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'phone' => 'failed', 'desktop' => 'saved', 'message' => '500' ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function test_refresh_without_a_key_is_409() {
		CruxLab::use( array( 'ok-history' ) );
		$this->assert_error( 409, 'perfvitals_no_key', $this->google( 'POST', '/google/refresh' ) );
		$this->assertCount( 0, CruxLab::calls() );
	}

	public function test_refresh_refused_is_400() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'refused-key' ) );
		$this->assert_error( 400, 'perfvitals_key_refused', $this->google( 'POST', '/google/refresh' ) );
	}

	public function test_refresh_quota_is_429() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'ok-history', 'quota' ) );
		$this->assert_error( 429, 'perfvitals_google_busy', $this->google( 'POST', '/google/refresh' ) );
	}

	public function test_page_answers_as_refresh() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'ok-origin', 'not-found' ) );
		$response = $this->google( 'POST', '/google/page', array( 'page_key' => 'home' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'phone' => 'saved', 'desktop' => 'none' ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertArrayHasKey( 'home', Saved::pages() );
	}

	public function test_page_without_a_key_is_409() {
		CruxLab::use( array( 'ok-origin' ) );
		$this->assert_error( 409, 'perfvitals_no_key', $this->google( 'POST', '/google/page', array( 'page_key' => 'home' ) ) );
	}

	public function test_page_without_a_link_is_400() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'ok-origin' ) );
		$this->assert_error( 400, 'perfvitals_no_url', $this->google( 'POST', '/google/page', array( 'page_key' => 'post:999999' ) ) );
		$this->assertCount( 0, CruxLab::calls() );
	}

	public function test_page_key_is_checked() {
		Saved::store_key( self::KEY );
		CruxLab::use( array( 'ok-origin' ) );
		foreach ( array( 'Home', str_repeat( 'a', 41 ), 'post/1', '' ) as $page_key ) {
			$this->assert_error( 400, 'perfvitals_bad_request', $this->google( 'POST', '/google/page', array( 'page_key' => $page_key ) ) );
		}
		$this->assert_error( 400, 'perfvitals_bad_request', $this->google( 'POST', '/google/page', array() ) );
		$this->assertCount( 0, CruxLab::calls() );
	}

	public function test_disconnect_forgets_everything() {
		Saved::store_key( self::KEY );
		update_option( Saved::ORIGIN, array( 'phone' => array( 'empty' => true ) ), false );
		update_option( Saved::PAGES, array( 'home' => array( 'phone' => 'empty' ) ), false );
		Lifecycle::update_state( array( 'google_status' => 403, 'google_at' => time() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$response = $this->google( 'DELETE', '/google/key' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( get_option( Saved::KEY ) );
		$this->assertFalse( get_option( Saved::ORIGIN ) );
		$this->assertFalse( get_option( Saved::PAGES ) );
		$this->assertNull( Lifecycle::state()['google_status'] ?? null );
		CruxLab::use( array( 'ok-history' ) );
		$this->assert_error( 409, 'perfvitals_no_key', $this->google( 'POST', '/google/refresh' ) );
	}
}
