<?php
/**
 * Admin routes: SPEC F8.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Posts JSON through rest_do_request.
 */
class RestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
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
}
