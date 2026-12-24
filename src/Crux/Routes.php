<?php
/**
 * The four Google admin routes (SPEC §9): Save key, Refresh, Ask about one page, Disconnect.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Crux;

use Performant\CoreWebVitalsMonitor\Rest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Turns Client's outcomes into SPEC §9's answers. No answer ever holds the key or any part of it:
 * only the form factors' outcomes and Google's message, which Client has already cleaned of the key.
 */
final class Routes {

	const PAGE_KEY = '/^[a-z0-9_:-]{1,40}$/D';

	/**
	 * Error code and HTTP status for each outcome that stores nothing.
	 */
	const ERRORS = array(
		'already_connected'  => 409,
		'key_format'         => 400,
		'key_refused'        => 400,
		'google_busy'        => 429,
		'google_unreachable' => 502,
		'no_key'             => 409,
		'no_url'             => 400,
	);

	/**
	 * Register the routes; called from Rest::register().
	 */
	public static function register(): void {
		$routes = array(
			array( '/google/key', 'POST', 'save_key' ),
			array( '/google/key', 'DELETE', 'disconnect' ),
			array( '/google/refresh', 'POST', 'refresh' ),
			array( '/google/page', 'POST', 'page' ),
		);
		foreach ( $routes as list( $path, $method, $callback ) ) {
			register_rest_route(
				Rest::NAMESPACE,
				$path,
				array(
					'methods'             => $method,
					'callback'            => array( self::class, $callback ),
					'permission_callback' => array( Rest::class, 'allowed' ),
				)
			);
		}
	}

	/**
	 * Save key.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_key( WP_REST_Request $request ) {
		$key = self::param( $request, 'key' );
		return self::answer( Client::save_key( null === $key ? '' : trim( $key ) ) );
	}

	/**
	 * Refresh.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function refresh() {
		return self::answer( Client::refresh() );
	}

	/**
	 * Ask Google about one page.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function page( WP_REST_Request $request ) {
		$page_key = self::param( $request, 'page_key' );
		if ( null === $page_key || 1 !== preg_match( self::PAGE_KEY, $page_key ) ) {
			return new WP_Error( 'perfvitals_bad_request', __( 'The request is missing a value or has a wrong one.', 'performant-core-web-vitals-monitor' ), array( 'status' => 400 ) );
		}
		return self::answer( Client::page( $page_key ) );
	}

	/**
	 * Disconnect.
	 */
	public static function disconnect(): WP_REST_Response {
		Saved::disconnect();
		return new WP_REST_Response( array( 'connected' => false ), 200 );
	}

	/**
	 * A string from the JSON body, or null.
	 *
	 * @param WP_REST_Request $request The request.
	 * @param string          $name    The argument.
	 */
	private static function param( WP_REST_Request $request, string $name ): ?string {
		$params = $request->get_json_params();
		$value  = is_array( $params ) ? ( $params[ $name ] ?? null ) : null;
		return is_string( $value ) ? $value : null;
	}

	/**
	 * A Client result as the route's answer: 200 with each form factor's outcome, or the error.
	 *
	 * @param array<string,string> $result Client's result.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function answer( array $result ) {
		$outcome = $result['outcome'];
		if ( isset( self::ERRORS[ $outcome ] ) ) {
			return new WP_Error( 'perfvitals_' . $outcome, self::message( $outcome, $result['message'] ?? '' ), array( 'status' => self::ERRORS[ $outcome ] ) );
		}
		$data = array(
			'phone'   => $result['phone'] ?? 'failed',
			'desktop' => $result['desktop'] ?? 'failed',
		);
		if ( isset( $result['message'] ) ) {
			$data['message'] = $result['message'];
		}
		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * F7's text for an outcome that stores nothing.
	 *
	 * @param string $outcome Client's outcome.
	 * @param string $message Google's message or the error.
	 */
	public static function message( string $outcome, string $message ): string {
		switch ( $outcome ) {
			case 'already_connected':
				return __( 'A key is already saved. Disconnect first to use another.', 'performant-core-web-vitals-monitor' );
			case 'key_format':
				return __( 'This is not a Google API key: a key is 20 to 200 letters, digits, - and _.', 'performant-core-web-vitals-monitor' );
			case 'key_refused':
				/* translators: %s: Google's message. */
				return sprintf( __( 'Google refused this key: %s', 'performant-core-web-vitals-monitor' ), $message );
			case 'google_busy':
				return __( "Google's limit for this key is used up for the moment. Try again in a minute.", 'performant-core-web-vitals-monitor' );
			case 'no_key':
				return __( 'No Google key is saved.', 'performant-core-web-vitals-monitor' );
			case 'no_url':
				return __( 'This page has no link to ask Google about.', 'performant-core-web-vitals-monitor' );
		}
		/* translators: %s: the error or HTTP status. */
		return sprintf( __( 'Could not reach Google: %s', 'performant-core-web-vitals-monitor' ), $message );
	}
}
