<?php
/**
 * The admin REST routes (SPEC §9): the switch, the Test result, the settings and the change notes;
 * the Google routes are registered from here (Crux\Routes).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use Performant\CoreWebVitalsMonitor\Admin\Screen;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Jobs\PauseCheck;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly;
use Performant\CoreWebVitalsMonitor\Jobs\Summary as SummaryJob;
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
	 * Register the routes.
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
		self::register_notes();
		Crux\Routes::register();
	}

	/**
	 * Register the two note routes.
	 */
	private static function register_notes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/changes/note',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'add_note' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/changes/note/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'delete_note' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
	}

	/**
	 * Whether the current user may use the admin routes. On a cleaned network nothing may be stored (SPEC §14): 409.
	 *
	 * @return bool|WP_Error
	 */
	public static function allowed() {
		if ( ! current_user_can( Screen::capability() ) ) {
			return false;
		}
		if ( Lifecycle::dormant() ) {
			return new WP_Error( 'perfvitals_cleaned', Lifecycle::dormant_message(), array( 'status' => 409 ) );
		}
		return true;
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
		$params = $request->get_json_params();
		$values = array();
		foreach ( array( 'keep_data', 'wait_consent', 'summary', 'summary_worse_only', 'crux_weekly' ) as $key ) {
			if ( is_array( $params ) && array_key_exists( $key, $params ) ) {
				$values[ $key ] = self::flag( $params, $key );
				if ( null === $values[ $key ] ) {
					return self::bad_request();
				}
			}
		}
		if ( ! $values ) {
			return self::bad_request();
		}
		if ( ! empty( $values['crux_weekly'] ) && ! Saved::connected() ) {
			return new WP_Error( 'perfvitals_no_key', Crux\Routes::message( 'no_key', '' ), array( 'status' => 409 ) );
		}
		$setters = array(
			'keep_data'          => array( self::class, 'set_keep_data' ),
			'wait_consent'       => array( self::class, 'set_wait_consent' ),
			'summary'            => array( self::class, 'set_summary' ),
			'summary_worse_only' => array( self::class, 'set_summary_worse_only' ),
			'crux_weekly'        => array( self::class, 'set_crux_weekly' ),
		);
		foreach ( $values as $key => $value ) {
			call_user_func( $setters[ $key ], $value );
		}
		return new WP_REST_Response(
			array(
				'keep_data'          => (bool) get_option( 'perfvitals_keep_data', false ),
				'wait_consent'       => '1' === (string) get_option( 'perfvitals_wait_consent', '0' ),
				'summary'            => SummaryJob::on(),
				'summary_worse_only' => '1' === (string) get_option( 'perfvitals_summary_worse_only', '0' ),
				'crux_weekly'        => CruxWeekly::on(),
			),
			200
		);
	}

	/**
	 * The weekly summary box, shared with the no-JavaScript form: the job runs only while it is on.
	 *
	 * @param bool $on Whether to email the weekly summary.
	 */
	public static function set_summary( bool $on ): void {
		update_option( 'perfvitals_summary', $on ? '1' : '0', false );
		if ( $on ) {
			SummaryJob::schedule();
			return;
		}
		SummaryJob::unschedule();
	}

	/**
	 * The weekly Google refresh box, shared with the no-JavaScript form; the caller checks the key is saved.
	 *
	 * @param bool $on Whether to refresh the site's figures once a week.
	 */
	public static function set_crux_weekly( bool $on ): void {
		update_option( CruxWeekly::OPTION, $on ? '1' : '0', false );
		if ( $on ) {
			CruxWeekly::schedule();
			return;
		}
		CruxWeekly::unschedule();
	}

	/**
	 * The "Only when a figure got worse" box, shared with the no-JavaScript form.
	 *
	 * @param bool $worse_only Whether to skip the weeks where nothing got worse.
	 */
	public static function set_summary_worse_only( bool $worse_only ): void {
		update_option( 'perfvitals_summary_worse_only', $worse_only ? '1' : '0', false );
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
	 * The Wait for consent box, shared with the no-JavaScript form.
	 *
	 * @param bool $wait Whether sending waits for the visitor's consent.
	 */
	public static function set_wait_consent( bool $wait ): void {
		update_option( 'perfvitals_wait_consent', $wait ? '1' : '0', true );
	}

	/**
	 * Add a note to the change log.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_note( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$text   = $params['text'] ?? null;
		$date   = $params['date'] ?? ( new \DateTimeImmutable( 'today', wp_timezone() ) )->format( 'Y-m-d' );
		if ( ! is_string( $text ) || ! is_string( $date ) ) {
			return self::bad_request();
		}
		$id = Log::add_note( $date, $text );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return new WP_REST_Response( Log::get( $id ), 201 );
	}

	/**
	 * Delete a note.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_note( WP_REST_Request $request ) {
		$done = Log::delete_note( (int) $request['id'] );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	/**
	 * A required boolean from the JSON body (true, false, 1 or 0), or null.
	 *
	 * @param mixed  $params The decoded body.
	 * @param string $name   The argument.
	 */
	private static function flag( $params, string $name ): ?bool {
		if ( ! is_array( $params ) || ! isset( $params[ $name ] ) ) {
			return null;
		}
		if ( is_bool( $params[ $name ] ) ) {
			return $params[ $name ];
		}
		if ( 0 === $params[ $name ] || 1 === $params[ $name ] ) {
			return 1 === $params[ $name ];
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
