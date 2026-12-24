<?php
/**
 * The Google part of the vitals lab (SPEC §12): stands in for the Chrome UX Report API.
 *
 * Built on SPEC §15 q4's fallback (Mike on #74): answers grouped by status code, plus Google's
 * documented 404 body. Recorded answers are added before release.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Fixtures;

use InvalidArgumentException;
use WP_Error;

/**
 * Answers requests to chromeuxreport.googleapis.com through `pre_http_request`, from a script.
 *
 * A script is a list of answers given in call order; the last one repeats. An answer is a name
 * (see answer()) or an array with 'code' and 'body' (a string, sent as it is, or an array, sent as JSON).
 */
final class CruxLab {

	const HOST    = 'chromeuxreport.googleapis.com';
	const PERIODS = 25;

	/** @var array<int,string|array<string,mixed>> */
	private static $script = array();

	/** @var array<int,array<string,mixed>> */
	private static $calls = array();

	/** @var int Calls answered before this script was set in this request (the mu-plugin counts across requests). */
	private static $answered = 0;

	/** @var callable|null */
	private static $on_call = null;

	/**
	 * Start answering. Idempotent.
	 *
	 * @param callable|null $on_call Called with each call as it is noted (the mu-plugin writes it to a file).
	 */
	public static function install( ?callable $on_call = null ): void {
		self::$on_call = $on_call;
		if ( false === has_filter( 'pre_http_request', array( self::class, 'filter' ) ) ) {
			add_filter( 'pre_http_request', array( self::class, 'filter' ), 10, 3 );
		}
	}

	/**
	 * Stop answering.
	 */
	public static function uninstall(): void {
		remove_filter( 'pre_http_request', array( self::class, 'filter' ), 10 );
		self::$on_call = null;
	}

	/**
	 * Set the script.
	 *
	 * @param array<int,string|array<string,mixed>> $answers  Answers in call order; the last one repeats.
	 * @param int                                   $answered Calls already answered from this script in earlier requests.
	 */
	public static function use( array $answers, int $answered = 0 ): void {
		self::$script   = array_values( $answers );
		self::$calls    = array();
		self::$answered = max( 0, $answered );
	}

	/**
	 * The calls answered so far, in order: method, url, body (decoded JSON) and args.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function calls(): array {
		return self::$calls;
	}

	/**
	 * Forget the script and the calls.
	 */
	public static function reset(): void {
		self::$script   = array();
		self::$calls    = array();
		self::$answered = 0;
	}

	/**
	 * The `pre_http_request` filter: answer Google's host from the script, leave any other host alone.
	 *
	 * @param mixed               $preempt Earlier answer.
	 * @param array<string,mixed> $args    Request arguments.
	 * @param string              $url     Request URL.
	 * @return mixed
	 */
	public static function filter( $preempt, $args, $url ) {
		if ( false !== $preempt || self::HOST !== wp_parse_url( (string) $url, PHP_URL_HOST ) || array() === self::$script ) {
			return $preempt;
		}
		$body = json_decode( is_string( $args['body'] ?? null ) ? $args['body'] : '', true );
		$call = array(
			'method' => (string) ( $args['method'] ?? 'GET' ),
			'url'    => (string) $url,
			'body'   => is_array( $body ) ? $body : null,
			'args'   => array(
				'headers'             => $args['headers'] ?? array(),
				'timeout'             => $args['timeout'] ?? null,
				'limit_response_size' => $args['limit_response_size'] ?? null,
			),
		);
		$index         = min( self::$answered + count( self::$calls ), count( self::$script ) - 1 );
		self::$calls[] = $call;
		if ( null !== self::$on_call ) {
			call_user_func( self::$on_call, $call );
		}
		return self::respond( self::$script[ $index ], $call['body'] ?? array() );
	}

	/**
	 * Turn one script entry into what `pre_http_request` returns.
	 *
	 * @param string|array<string,mixed> $answer Name or array( 'code', 'body' ).
	 * @param array<string,mixed>        $query  The request body, to echo its origin or url.
	 * @return array<string,mixed>|WP_Error
	 * @throws InvalidArgumentException For an unknown name.
	 */
	private static function respond( $answer, array $query ) {
		if ( 'timeout' === $answer ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 8000 milliseconds with 0 bytes received' );
		}
		if ( is_string( $answer ) ) {
			$answer = self::answer( $answer, $query );
		}
		$body = $answer['body'] ?? '';
		return array(
			'headers'  => array( 'content-type' => 'application/json; charset=UTF-8' ),
			'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => (int) ( $answer['code'] ?? 200 ),
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A named answer.
	 *
	 * @param string              $name  Answer name.
	 * @param array<string,mixed> $query The request body.
	 * @return array<string,mixed> 'code' and 'body'.
	 * @throws InvalidArgumentException For an unknown name.
	 */
	public static function answer( string $name, array $query = array() ): array {
		$errors = array(
			'not-found'    => array( 404, 'chrome ux report data not found', 'NOT_FOUND' ),
			'refused-key'  => array( 400, 'API key not valid. Please pass a valid API key.', 'INVALID_ARGUMENT' ),
			'api-disabled' => array( 403, 'Chrome UX Report API has not been used in project 123456789 before or it is disabled.', 'PERMISSION_DENIED' ),
			'restricted'   => array( 403, 'Requests to this API chromeuxreport.googleapis.com method google.chrome.uxreport.v1.ChromeUXReport.QueryRecord are blocked.', 'PERMISSION_DENIED' ),
			'quota'        => array( 429, "Quota exceeded for quota metric 'Queries' and limit 'Queries per minute'.", 'RESOURCE_EXHAUSTED' ),
			'server'       => array( 500, 'Internal error encountered.', 'INTERNAL' ),
		);
		if ( isset( $errors[ $name ] ) ) {
			list( $code, $message, $status ) = $errors[ $name ];
			return array(
				'code' => $code,
				'body' => array(
					'error' => array(
						'code'    => $code,
						'message' => $message,
						'status'  => $status,
					),
				),
			);
		}
		$key = isset( $query['url'] ) ? array( 'url' => $query['url'] ) : array( 'origin' => $query['origin'] ?? 'https://example.org' );
		if ( isset( $query['formFactor'] ) ) {
			$key['formFactor'] = $query['formFactor'];
		}
		switch ( $name ) {
			case 'ok-origin':
			case 'ok-url':
				if ( 'ok-url' === $name && ! isset( $key['url'] ) ) {
					$key = array( 'url' => 'https://example.org/' ) + array_diff_key( $key, array( 'origin' => 1 ) );
				}
				return array(
					'code' => 200,
					'body' => array( 'record' => self::record( $key ) ),
				);
			case 'ok-history':
				return array(
					'code' => 200,
					'body' => array( 'record' => self::history( $key ) ),
				);
		}
		throw new InvalidArgumentException( 'Unknown CrUX lab answer.' );
	}

	/**
	 * A queryRecord record: the three metrics, CLS p75 as a string, as Google sends it.
	 *
	 * @param array<string,string> $key The record key.
	 * @return array<string,mixed>
	 */
	private static function record( array $key ): array {
		return array(
			'key'              => $key,
			'metrics'          => array(
				'largest_contentful_paint'  => self::metric( array( 2500, 4000 ), array( 0.81, 0.12, 0.07 ), 2100 ),
				'interaction_to_next_paint' => self::metric( array( 200, 500 ), array( 0.86, 0.1, 0.04 ), 150 ),
				'cumulative_layout_shift'   => self::metric( array( '0.10', '0.25' ), array( 0.9, 0.06, 0.04 ), '0.05' ),
			),
			'collectionPeriod' => self::period( 0 ),
		);
	}

	/**
	 * A queryHistoryRecord record: 25 periods, the first 5 p75s null.
	 *
	 * @param array<string,string> $key The record key.
	 * @return array<string,mixed>
	 */
	private static function history( array $key ): array {
		$series = static function ( callable $value ): array {
			$list = array();
			for ( $i = 0; $i < self::PERIODS; $i++ ) {
				$list[] = $i < 5 ? null : $value( $i );
			}
			return $list;
		};
		$metric = static function ( array $edges, array $p75s ) use ( $series ): array {
			return array(
				'histogramTimeseries'  => array(
					array(
						'start'     => 0,
						'end'       => $edges[0],
						'densities' => $series( fn() => 0.8 ),
					),
					array(
						'start'     => $edges[0],
						'end'       => $edges[1],
						'densities' => $series( fn() => 0.12 ),
					),
					array(
						'start'     => $edges[1],
						'densities' => $series( fn() => 0.08 ),
					),
				),
				'percentilesTimeseries' => array( 'p75s' => $p75s ),
			);
		};
		$periods = array();
		for ( $i = self::PERIODS - 1; $i >= 0; $i-- ) {
			$periods[] = self::period( $i );
		}
		return array(
			'key'               => $key,
			'metrics'           => array(
				'largest_contentful_paint'  => $metric( array( 2500, 4000 ), $series( fn( $i ) => 2600 - 20 * $i ) ),
				'interaction_to_next_paint' => $metric( array( 200, 500 ), $series( fn( $i ) => 220 - 3 * $i ) ),
				'cumulative_layout_shift'   => $metric( array( '0.10', '0.25' ), $series( fn( $i ) => sprintf( '%.2f', 0.15 - 0.004 * $i ) ) ),
			),
			'collectionPeriods' => $periods,
		);
	}

	/**
	 * One metric with three histogram bins and a p75.
	 *
	 * @param array<int,int|string> $edges   Good and poor thresholds.
	 * @param array<int,float>      $density The three densities.
	 * @param int|string            $p75     The 75th percentile.
	 * @return array<string,mixed>
	 */
	private static function metric( array $edges, array $density, $p75 ): array {
		return array(
			'histogram'   => array(
				array(
					'start'   => 0,
					'end'     => $edges[0],
					'density' => $density[0],
				),
				array(
					'start'   => $edges[0],
					'end'     => $edges[1],
					'density' => $density[1],
				),
				array(
					'start'   => $edges[1],
					'density' => $density[2],
				),
			),
			'percentiles' => array( 'p75' => $p75 ),
		);
	}

	/**
	 * A 28-day collection period ending two days ago, $weeks_back weeks earlier.
	 *
	 * @param int $weeks_back Weeks before the latest period.
	 * @return array<string,array<string,int>>
	 */
	private static function period( int $weeks_back ): array {
		$last  = ( new \DateTimeImmutable( 'today', new \DateTimeZone( 'UTC' ) ) )->modify( '-' . ( 2 + 7 * $weeks_back ) . ' days' );
		$first = $last->modify( '-27 days' );
		$date  = static function ( \DateTimeImmutable $day ): array {
			return array(
				'year'  => (int) $day->format( 'Y' ),
				'month' => (int) $day->format( 'n' ),
				'day'   => (int) $day->format( 'j' ),
			);
		};
		return array(
			'firstDate' => $date( $first ),
			'lastDate'  => $date( $last ),
		);
	}
}
