<?php
/**
 * Safe HTTP (CORE C7): the calls an owner started, bounded and logged.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Core;

/**
 * A wrapper over wp_safe_remote_post: timeout, size cap, JSON in and out, one C6 entry per call.
 * Never throws. Logs the host only: the path, query string and body can hold a key (SPEC F7).
 */
final class Http {

	const TIMEOUT  = 8;
	const MAX_SIZE = 1048576; // 1 MB.

	/**
	 * POST a JSON body.
	 *
	 * @param string              $url  Address; never logged beyond its host.
	 * @param array<string,mixed> $body Sent as JSON.
	 * @param array<string,mixed> $args 'timeout' (seconds, default 8), 'retries' (default 0; only 0 is used, so no retry loop is built), 'purpose' (logged).
	 * @return array{status:int|null,body:array<mixed>|null,error:string|null,ms:int}
	 */
	public static function post( string $url, array $body, array $args = array() ): array {
		$start    = microtime( true );
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'             => isset( $args['timeout'] ) ? (int) $args['timeout'] : self::TIMEOUT,
				'limit_response_size' => self::MAX_SIZE,
				'headers'             => array( 'content-type' => 'application/json' ),
				'body'                => (string) wp_json_encode( $body ),
			)
		);

		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			$result = array(
				'status' => null,
				'body'   => null,
				'error'  => $response->get_error_message(),
				'ms'     => $ms,
			);
		} else {
			$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$result  = array(
				'status' => (int) wp_remote_retrieve_response_code( $response ),
				'body'   => is_array( $decoded ) ? $decoded : null,
				'error'  => null,
				'ms'     => $ms,
			);
		}

		Events::record(
			'api_call',
			array(
				'host'    => (string) wp_parse_url( $url, PHP_URL_HOST ),
				'status'  => $result['status'] ?? 'error',
				'ms'      => $ms,
				'purpose' => isset( $args['purpose'] ) && is_string( $args['purpose'] ) ? $args['purpose'] : '',
			)
		);
		return $result;
	}
}
