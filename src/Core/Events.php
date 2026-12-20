<?php
/**
 * The event log (CORE C6): Google calls, job results and failures.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Core;

/**
 * One option holding a JSON list, kept to 30 days and 1,000 entries. Knows nothing about vitals.
 * Never throws and never prints. Callers never pass a key or secret.
 */
final class Events {

	const OPTION     = 'perfvitals_events';
	const MAX_ENTRY  = 1000;
	const MAX_AGE    = 2592000; // 30 days.
	const MAX_LENGTH = 300;

	/**
	 * Record an event.
	 *
	 * @param string              $type Short code, such as 'daily'.
	 * @param array<string,mixed> $data Scalar values only; anything else is dropped.
	 */
	public static function record( string $type, array $data = array() ): void {
		self::add( 'event', $type, '', $data );
	}

	/**
	 * Record a failure.
	 *
	 * @param string              $source  Where it came from, such as 'job'.
	 * @param string              $message What went wrong; cut to 300 characters.
	 * @param array<string,mixed> $context Optional 'object' and 'fix' strings.
	 */
	public static function failure( string $source, string $message, array $context = array() ): void {
		$data = array();
		foreach ( array( 'object', 'fix' ) as $key ) {
			if ( isset( $context[ $key ] ) && is_string( $context[ $key ] ) ) {
				$data[ $key ] = $context[ $key ];
			}
		}
		self::add( 'failure', $source, mb_substr( $message, 0, self::MAX_LENGTH ), $data );
	}

	/**
	 * The latest entries, newest first.
	 *
	 * @param int         $limit How many at most.
	 * @param string|null $kind  'event' or 'failure' to filter, or null for both.
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent( int $limit = 20, ?string $kind = null ): array {
		$entries = array_reverse( self::sorted( self::load() ) );
		if ( null !== $kind ) {
			$entries = array_values(
				array_filter(
					$entries,
					static function ( array $entry ) use ( $kind ): bool {
						return $entry['kind'] === $kind;
					}
				)
			);
		}
		return array_slice( $entries, 0, max( 0, $limit ) );
	}

	/**
	 * Remove the log.
	 */
	public static function uninstall(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Append an entry, drop what is too old or over the cap, and save.
	 *
	 * @param string              $kind    'event' or 'failure'.
	 * @param string              $type    Code or source.
	 * @param string              $message Message.
	 * @param array<string,mixed> $data    Data; non-scalars are dropped.
	 */
	private static function add( string $kind, string $type, string $message, array $data ): void {
		$entries   = self::load();
		$entries[] = array(
			'time'    => time(),
			'kind'    => $kind,
			'type'    => $type,
			'message' => $message,
			'data'    => array_filter(
				$data,
				static function ( $value ): bool {
					return null === $value || is_scalar( $value );
				}
			),
		);

		$oldest  = time() - self::MAX_AGE;
		$entries = array_filter(
			$entries,
			static function ( array $entry ) use ( $oldest ): bool {
				return $entry['time'] >= $oldest;
			}
		);
		$entries = array_slice( self::sorted( $entries ), -self::MAX_ENTRY );

		$json = wp_json_encode( $entries );
		if ( false === $json ) {
			return;
		}
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $json, '', false );
		} else {
			update_option( self::OPTION, $json, false );
		}
	}

	/**
	 * Sort oldest first by time, then insertion order.
	 *
	 * @param array<int,array<string,mixed>> $entries Entries in insertion order.
	 * @return array<int,array<string,mixed>>
	 */
	private static function sorted( array $entries ): array {
		$entries = array_values( $entries );
		$order   = array_keys( $entries );
		array_multisort( array_column( $entries, 'time' ), SORT_ASC, $order, SORT_ASC, $entries );
		return $entries;
	}

	/**
	 * The stored list, with anything malformed left out.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function load(): array {
		$list = json_decode( (string) get_option( self::OPTION, '[]' ), true );
		if ( ! is_array( $list ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$list,
				static function ( $entry ): bool {
					return is_array( $entry ) && isset( $entry['time'], $entry['kind'], $entry['type'], $entry['message'], $entry['data'] )
						&& is_int( $entry['time'] ) && is_array( $entry['data'] );
				}
			)
		);
	}
}
