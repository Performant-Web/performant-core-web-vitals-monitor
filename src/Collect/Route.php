<?php
/**
 * The public collect route (SPEC F2).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Collect;

use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Front\PageIdentity;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Signature;
use Performant\CoreWebVitalsMonitor\Store;
use WP_REST_Request;
use WP_REST_Response;

/**
 * POST /performant-vitals/v1/collect: the one route that writes without a login, by design (SPEC §13).
 * Every refusal answers 204 like a stored sample, so a prober learns nothing. It reads no user, IP
 * address, user agent, referrer or cookie (Must never 3).
 */
final class Route {

	const MAX_BYTES = 512;

	/** Beacon key => metric slug. */
	const METRICS = array(
		'l' => 'lcp',
		'i' => 'inp',
		'c' => 'cls',
		'b' => 'ttfb',
		'f' => 'fcp',
	);

	/** Beacon device letter => stored device. */
	const DEVICES = array(
		'p' => 'phone',
		'd' => 'desktop',
	);

	/**
	 * Hook the registration.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
	}

	/**
	 * Register the route. Not through CORE C4: it needs no capability or nonce (SPEC F2).
	 */
	public static function register(): void {
		register_rest_route(
			'performant-vitals/v1',
			'/collect',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Run F2's checks in order; 204 whatever happens, except for the test body.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function handle( WP_REST_Request $request ): WP_REST_Response {
		$body = (string) $request->get_body();
		if ( '{"test":1}' === $body ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$sample = self::parse( $body );
		if ( null !== $sample ) {
			Store::add_sample( Sampling::today(), $sample['key'], $sample['template'], $sample['device'], $sample['buckets'] );
		}
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Checks 1 to 5: the sample to store, or null when the message is dropped.
	 *
	 * @param string $body Raw body.
	 * @return array{key:string,template:string,device:string,buckets:array<string,int>}|null
	 */
	private static function parse( string $body ): ?array {
		if ( ! Sampling::is_measuring() || strlen( $body ) > self::MAX_BYTES ) {
			return null;
		}
		$data = json_decode( $body );
		if ( ! $data instanceof \stdClass ) {
			return null;
		}
		$key      = $data->k ?? null;
		$template = $data->t ?? null;
		$sig      = $data->s ?? null;
		if ( ! self::is_page_part( $key ) || ! self::is_page_part( $template ) || ! is_string( $sig ) || ! Signature::check( $key, $template, $sig ) ) {
			return null;
		}
		$device = $data->d ?? null;
		if ( ! is_string( $device ) || ! isset( self::DEVICES[ $device ] ) ) {
			return null;
		}
		$buckets = self::buckets( $data );
		if ( array() === $buckets ) {
			return null;
		}
		return array(
			'key'      => $key,
			'template' => $template,
			'device'   => self::DEVICES[ $device ],
			'buckets'  => $buckets,
		);
	}

	/**
	 * Whether a value is a string of the page key shape.
	 *
	 * @param mixed $value Decoded value.
	 * @phpstan-assert-if-true string $value
	 */
	private static function is_page_part( $value ): bool {
		return is_string( $value ) && 1 === preg_match( PageIdentity::PATTERN, $value );
	}

	/**
	 * Check 5: a bucket for each valid number; the rest is ignored.
	 *
	 * @param \stdClass $data Decoded message.
	 * @return array<string,int>
	 */
	private static function buckets( \stdClass $data ): array {
		$buckets = array();
		foreach ( self::METRICS as $letter => $metric ) {
			$value = $data->$letter ?? null;
			if ( ! is_int( $value ) && ! is_float( $value ) ) {
				continue;
			}
			if ( $value < 0 || ( in_array( $letter, array( 'l', 'b', 'f' ), true ) && $value <= 0 ) || is_nan( (float) $value ) ) {
				continue;
			}
			$buckets[ $letter ] = Buckets::bucket( $metric, (float) $value );
		}
		return $buckets;
	}
}
