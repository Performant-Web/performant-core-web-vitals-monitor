<?php
/**
 * The admin REST routes (SPEC §9): the switch, the Test result and the settings.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use Performant\CoreWebVitalsMonitor\Admin\Screen;
use Performant\CoreWebVitalsMonitor\Jobs\PauseCheck;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Every route here needs the screen's capability; WordPress's cookie nonce check applies on top.
 */
final class Rest {

	const NAMESPACE = 'performant-vitals/v1';

	/**
	 * Hook the registration.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
	}

	/**
	 * Register the three routes.
	 */
	public static function register(): void {
		$routes = array(
			'/measuring'             => 'measuring',
			'/measuring/test-result' => 'test_result',
			'/settings'              => 'settings',
		);
		foreach ( $routes as $path => $method ) {
			register_rest_route(
				self::NAMESPACE,
				$path,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, $method ),
					'permission_callback' => array( self::class, 'allowed' ),
				)
			);
		}
	}

	/**
	 * Whether the current user may use the admin routes.
	 */
	public static function allowed(): bool {
		return current_user_can( Screen::capability() );
	}

	/**
	 * Switch measuring on or off.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function measuring( WP_REST_Request $request ) {
		$on = self::flag( $request->get_json_params(), 'on' );
		if ( null === $on ) {
			return self::bad_request();
		}
		self::set_measuring( $on );
		return new WP_REST_Response( array( 'measuring' => $on ), 200 );
	}

	/**
	 * The switch itself, shared with the screen's no-JavaScript form.
	 *
	 * @param bool $on Whether to measure.
	 */
	public static function set_measuring( bool $on ): void {
		update_option( 'perfvitals_measuring', $on ? '1' : '0', true );
		if ( $on ) {
			Lifecycle::update_state( array( 'measuring_since' => time() ) );
			PauseCheck::schedule();
			return;
		}
		PauseCheck::unschedule();
		Lifecycle::update_state( array( 'last_test' => null ) );
	}

	/**
	 * Store what the screen's Test found.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test_result( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$ok     = self::flag( $params, 'ok' );
		$code   = is_array( $params ) ? ( $params['code'] ?? '' ) : '';
		if ( null === $ok || ! is_string( $code ) || strlen( $code ) > 100 ) {
			return self::bad_request();
		}
		Lifecycle::update_state(
			array(
				'last_test' => array(
					'ok'   => $ok,
					'code' => sanitize_text_field( $code ),
					'time' => time(),
				),
			)
		);
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Save the settings.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$keep = self::flag( $request->get_json_params(), 'keep_data' );
		if ( null === $keep ) {
			return self::bad_request();
		}
		self::set_keep_data( $keep );
		return new WP_REST_Response( array( 'keep_data' => $keep ), 200 );
	}

	/**
	 * The Keep data box, shared with the no-JavaScript form.
	 *
	 * @param bool $keep Whether to keep data on uninstall.
	 */
	public static function set_keep_data( bool $keep ): void {
		if ( $keep ) {
			update_option( 'perfvitals_keep_data', '1', false );
			return;
		}
		delete_option( 'perfvitals_keep_data' );
	}

	/**
	 * A required boolean from the JSON body, or null.
	 *
	 * @param mixed  $params The decoded body.
	 * @param string $name   The argument.
	 */
	private static function flag( $params, string $name ): ?bool {
		if ( is_array( $params ) && isset( $params[ $name ] ) && is_bool( $params[ $name ] ) ) {
			return $params[ $name ];
		}
		return null;
	}

	/**
	 * The 400 answer.
	 */
	private static function bad_request(): WP_Error {
		return new WP_Error( 'perfvitals_bad_request', __( 'The request is missing a value or has a wrong one.', 'performant-core-web-vitals-monitor' ), array( 'status' => 400 ) );
	}
}
