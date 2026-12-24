<?php
/**
 * Google's figures, asked for (SPEC F7): Save key, Refresh and Ask about one page, by F7's answer tables.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Crux;

use Performant\CoreWebVitalsMonitor\Admin\Names;
use Performant\CoreWebVitalsMonitor\Core\Http;
use Performant\CoreWebVitalsMonitor\Lifecycle;

/**
 * Calls only when the owner asks (SPEC §6.5), three at most per action. A body holds only the origin
 * or the URL, the form factor and the metrics; the key goes only in the query string.
 */
final class Client {

	// The whole address is written out so the readme check finds the host (WPORG.md, External services).
	const ENDPOINT     = 'https://chromeuxreport.googleapis.com/v1/records:';
	const METRICS      = array(
		'lcp' => 'largest_contentful_paint',
		'inp' => 'interaction_to_next_paint',
		'cls' => 'cumulative_layout_shift',
	);
	const FORM_FACTORS = array(
		'phone'   => 'PHONE',
		'desktop' => 'DESKTOP',
	);
	const KEY_PATTERN  = '/^[A-Za-z0-9_-]{20,200}$/D';

	/**
	 * Save key: check it with one call for the origin, then Refresh at once.
	 *
	 * @param string $key The key the owner typed.
	 * @return array<string,string> 'outcome' (stored, already_connected, key_format, key_refused, google_busy,
	 *                              google_unreachable), 'message' when there is one, and 'phone' and 'desktop' once stored.
	 */
	public static function save_key( string $key ): array {
		if ( Saved::connected() ) {
			return array( 'outcome' => 'already_connected' );
		}
		if ( 1 !== preg_match( self::KEY_PATTERN, $key ) ) {
			return array( 'outcome' => 'key_format' );
		}
		$answer = self::call( $key, 'queryRecord', array( 'origin' => self::origin() ) );
		$kind   = self::kind( $answer );
		if ( 'ok' === $kind ) {
			Saved::store_key( $key );
			return array( 'outcome' => 'stored' ) + self::form_factors( self::refresh() );
		}
		if ( 'none' === $kind ) {
			Saved::store_key( $key );
			foreach ( array_keys( self::FORM_FACTORS ) as $form_factor ) {
				Saved::save_origin( $form_factor, array( 'empty' => true ) );
			}
			return array(
				'outcome' => 'stored',
				'phone'   => 'none',
				'desktop' => 'none',
			);
		}
		return self::stopped( $kind, $answer, $key );
	}

	/**
	 * Refresh: the history for the origin, phones then desktop.
	 *
	 * @return array<string,string> 'outcome' (done, no_key, key_refused, google_busy), 'message', 'phone', 'desktop'.
	 */
	public static function refresh(): array {
		return self::ask(
			array( 'origin' => self::origin() ),
			'queryHistoryRecord',
			static function ( string $form_factor, ?array $figures ): void {
				Saved::save_origin( $form_factor, $figures ?? array( 'empty' => true ) );
			}
		);
	}

	/**
	 * Ask Google about one page, phones then desktop.
	 *
	 * @param string $page_key Page key such as post:123.
	 * @return array<string,string> As refresh(), or 'outcome' no_url for a key without a link.
	 */
	public static function page( string $page_key ): array {
		if ( ! Saved::connected() ) {
			return array( 'outcome' => 'no_key' );
		}
		$url = Names::page_name( $page_key, '' )[1];
		if ( '' === $url ) {
			return array( 'outcome' => 'no_url' );
		}
		$answers = array();
		$result  = self::ask(
			array( 'url' => $url ),
			'queryRecord',
			static function ( string $form_factor, ?array $figures ) use ( &$answers ): void {
				if ( null === $figures ) {
					$answers[ $form_factor ] = 'empty';
					return;
				}
				$answers[ $form_factor ] = $figures['p75'];
				$answers['end']          = $figures['end'];
			}
		);
		if ( array() !== $answers ) {
			Saved::save_page( $page_key, $answers );
		}
		return $result;
	}

	/**
	 * The origin Google is asked about: scheme, host and port of the home URL, never its path.
	 */
	public static function origin(): string {
		$home   = (string) home_url();
		$scheme = (string) wp_parse_url( $home, PHP_URL_SCHEME );
		$host   = (string) wp_parse_url( $home, PHP_URL_HOST );
		$port   = wp_parse_url( $home, PHP_URL_PORT );
		return $scheme . '://' . $host . ( $port ? ':' . (int) $port : '' );
	}

	/**
	 * One call per form factor, answered by F7's Refresh table.
	 *
	 * @param array<string,string> $target array( 'origin' ) or array( 'url' ).
	 * @param string               $method queryRecord or queryHistoryRecord.
	 * @param callable             $save   Called with the form factor and its parsed figures, or null for "no figures".
	 * @return array<string,string>
	 */
	private static function ask( array $target, string $method, callable $save ): array {
		$key = Saved::key();
		if ( '' === $key ) {
			return array( 'outcome' => 'no_key' );
		}
		$result = array( 'outcome' => 'done' );
		foreach ( self::FORM_FACTORS as $form_factor => $google_name ) {
			$answer  = self::call( $key, $method, $target + array( 'formFactor' => $google_name ) );
			$kind    = self::kind( $answer );
			$figures = 'ok' === $kind ? self::parse( $method, (array) $answer['body'] ) : null;
			if ( 'ok' === $kind && null === $figures ) {
				$kind = 'unreachable';
			}
			if ( 'ok' === $kind || 'none' === $kind ) {
				$save( $form_factor, $figures );
				$result[ $form_factor ] = 'ok' === $kind ? 'saved' : 'none';
				continue;
			}
			$result[ $form_factor ] = 'failed';
			if ( 'busy' === $kind ) {
				// SPEC F7: a 429 reports both form factors failed, the one saved before it too.
				$both = array(
					'phone'   => 'failed',
					'desktop' => 'failed',
				);
				return array_merge( $result, self::stopped( $kind, $answer, $key ), $both );
			}
			if ( 'refused' === $kind ) {
				return array_merge( $result, self::stopped( $kind, $answer, $key ) ) + array( 'desktop' => 'failed' );
			}
			$result['message'] = self::stopped( $kind, $answer, $key )['message'];
		}
		return $result;
	}

	/**
	 * Parse a 200 answer, or null when it is not a record.
	 *
	 * @param string       $method queryRecord or queryHistoryRecord.
	 * @param array<mixed> $body   Google's answer.
	 * @return array<string,mixed>|null
	 */
	private static function parse( string $method, array $body ): ?array {
		return 'queryHistoryRecord' === $method ? Saved::from_history( $body ) : Saved::from_record( $body );
	}

	/**
	 * One POST to Google, and Google's last answer noted in the run state.
	 *
	 * @param string              $key    The key, sent only in the query string.
	 * @param string              $method queryRecord or queryHistoryRecord.
	 * @param array<string,mixed> $body   The origin or URL and the form factor; the metrics are added.
	 * @return array{status:int|null,body:array<mixed>|null,error:string|null,ms:int}
	 */
	private static function call( string $key, string $method, array $body ): array {
		$answer = Http::post(
			self::ENDPOINT . $method . '?key=' . rawurlencode( $key ),
			$body + array( 'metrics' => array_values( self::METRICS ) ),
			array(
				'timeout' => 8,
				'retries' => 0,
				'purpose' => 'crux',
			)
		);
		$error  = $answer['error'] ?? null;
		Lifecycle::update_state(
			array(
				'google_status' => $answer['status'] ?? 'error',
				'google_at'     => time(),
				// For the status header's "Could not reach Google" line; the key is taken out in case the error echoes the address.
				'google_error'  => is_string( $error ) ? str_replace( $key, '…', $error ) : null,
			)
		);
		return $answer;
	}

	/**
	 * Which line of F7's tables an answer is: ok, none, refused, busy or unreachable.
	 *
	 * @param array<string,mixed> $answer Http::post()'s result.
	 */
	private static function kind( array $answer ): string {
		$status = $answer['status'];
		if ( 200 === $status ) {
			return 'ok';
		}
		if ( 404 === $status && 'NOT_FOUND' === ( $answer['body']['error']['status'] ?? null ) ) {
			return 'none';
		}
		if ( in_array( $status, array( 400, 401, 403 ), true ) ) {
			return 'refused';
		}
		return 429 === $status ? 'busy' : 'unreachable';
	}

	/**
	 * The outcome for an answer that stores nothing, with Google's message or the error; the key is
	 * taken out of any text, in case an error echoes the address.
	 *
	 * @param string              $kind   refused, busy or unreachable.
	 * @param array<string,mixed> $answer Http::post()'s result.
	 * @param string              $key    The key.
	 * @return array<string,string>
	 */
	private static function stopped( string $kind, array $answer, string $key ): array {
		if ( 'busy' === $kind ) {
			return array( 'outcome' => 'google_busy' );
		}
		if ( 'refused' === $kind ) {
			$message = $answer['body']['error']['message'] ?? '';
			$outcome = 'key_refused';
		} else {
			$message = $answer['error'] ?? (string) ( $answer['status'] ?? '' );
			$outcome = 'google_unreachable';
		}
		return array(
			'outcome' => $outcome,
			'message' => str_replace( $key, '…', is_string( $message ) ? $message : '' ),
		);
	}

	/**
	 * The two form factors' outcomes from a Refresh result.
	 *
	 * @param array<string,string> $refresh refresh()'s result.
	 * @return array<string,string>
	 */
	private static function form_factors( array $refresh ): array {
		return array(
			'phone'   => $refresh['phone'] ?? 'failed',
			'desktop' => $refresh['desktop'] ?? 'failed',
		);
	}
}
