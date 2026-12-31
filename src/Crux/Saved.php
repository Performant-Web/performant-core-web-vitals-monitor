<?php
/**
 * Google's figures, saved (SPEC F7): the key and the two results, in three options, autoload off, and a flag option that says whether a key is saved.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Crux;

use Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly;
use Performant\CoreWebVitalsMonitor\Lifecycle;

/**
 * The key is never shown (SPEC §6.6): connected() is what everything reads; key() is for Client's
 * URL builder only.
 */
final class Saved {

	const KEY       = 'perfvitals_crux_key';
	const FLAG      = 'perfvitals_crux_connected';
	const ORIGIN    = 'perfvitals_crux_origin';
	const PAGES     = 'perfvitals_crux_pages';
	const MAX_PAGES = 50;

	/**
	 * Whether a key is saved.
	 */
	public static function connected(): bool {
		return '' !== self::key();
	}

	/**
	 * Whether a key is saved, read from a one-character option that is autoloaded, so an admin screen that
	 * is not ours pays no query for it (SPEC §10). The key option itself is not autoloaded. A site that has no
	 * flag yet (set up before it existed) gets it from the key, once.
	 */
	public static function connected_flag(): bool {
		$flag = get_option( self::FLAG, null );
		if ( null === $flag ) {
			$flag = self::connected() ? '1' : '0';
			add_option( self::FLAG, $flag, '', true );
		}
		return '1' === $flag;
	}

	/**
	 * The saved key, or ''. Only Client reads it, to build Google's address.
	 *
	 * @internal
	 */
	public static function key(): string {
		$key = get_option( self::KEY, '' );
		return is_string( $key ) ? $key : '';
	}

	/**
	 * Store the key.
	 *
	 * @param string $key A key Google answered.
	 */
	public static function store_key( string $key ): void {
		update_option( self::KEY, $key, false );
		update_option( self::FLAG, '1', true );
	}

	/**
	 * The site's figures by form factor ('phone', 'desktop'); a form factor never saved is absent.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function origin(): array {
		$saved = get_option( self::ORIGIN, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Save one form factor of the site's figures.
	 *
	 * @param string              $form_factor 'phone' or 'desktop'.
	 * @param array<string,mixed> $figures     The parsed history, or array( 'empty' => true ); 'fetched' is added.
	 */
	public static function save_origin( string $form_factor, array $figures ): void {
		$saved                 = self::origin();
		$saved[ $form_factor ] = $figures + array( 'fetched' => time() );
		update_option( self::ORIGIN, $saved, false );
	}

	/**
	 * Google's figures for pages, by page key.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages(): array {
		$saved = get_option( self::PAGES, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Save one page's answer. A form factor left out keeps what was saved; 50 page keys at most,
	 * the one fetched longest ago is dropped (ties: the first in the list).
	 *
	 * @param string              $page_key Page key such as post:123.
	 * @param array<string,mixed> $answers  'phone' and/or 'desktop' (three p75s, or 'empty'), and 'end'.
	 */
	public static function save_page( string $page_key, array $answers ): void {
		$pages              = self::pages();
		$page               = array_merge( $pages[ $page_key ] ?? array(), $answers, array( 'fetched' => time() ) );
		$pages[ $page_key ] = $page;
		$over               = count( $pages ) - self::MAX_PAGES;
		for ( $i = 0; $i < $over; $i++ ) {
			unset( $pages[ self::oldest( $pages ) ] );
		}
		update_option( self::PAGES, $pages, false );
	}

	/**
	 * Disconnect: forget the key, both results, Google's last answer and the weekly refresh.
	 */
	public static function disconnect(): void {
		delete_option( self::KEY );
		delete_option( CruxWeekly::OPTION );
		CruxWeekly::unschedule();
		update_option( self::FLAG, '0', true );
		delete_option( self::ORIGIN );
		delete_option( self::PAGES );
		Lifecycle::update_state(
			array(
				'google_status' => null,
				'google_at'     => null,
				'google_error'  => null,
			)
		);
	}

	/**
	 * A queryHistoryRecord answer as saved: each period's last date, the three p75 series and the
	 * latest period's shares. Null when the answer holds no periods.
	 *
	 * @param array<mixed> $body Google's answer.
	 * @return array<string,mixed>|null
	 */
	public static function from_history( array $body ): ?array {
		$periods = $body['record']['collectionPeriods'] ?? null;
		if ( ! is_array( $periods ) || array() === $periods ) {
			return null;
		}
		$figures = array( 'ends' => array_map( array( self::class, 'date' ), array_values( $periods ) ) );
		$shares  = array();
		foreach ( Client::METRICS as $short => $name ) {
			$metric            = $body['record']['metrics'][ $name ] ?? array();
			$p75s              = $metric['percentilesTimeseries']['p75s'] ?? array();
			$figures[ $short ] = array();
			foreach ( array_keys( $figures['ends'] ) as $i ) {
				$figures[ $short ][] = self::number( is_array( $p75s ) ? ( $p75s[ $i ] ?? null ) : null );
			}
			$shares[ $short ] = self::latest_shares( $metric['histogramTimeseries'] ?? null );
		}
		$figures['shares'] = $shares;
		return $figures;
	}

	/**
	 * A queryRecord answer as saved for a page: 'p75' (the three p75s) and 'end'. Null when not a record.
	 *
	 * @param array<mixed> $body Google's answer.
	 * @return array<string,mixed>|null
	 */
	public static function from_record( array $body ): ?array {
		$record = $body['record'] ?? null;
		if ( ! is_array( $record ) ) {
			return null;
		}
		$p75 = array();
		foreach ( Client::METRICS as $short => $name ) {
			$p75[ $short ] = self::number( $record['metrics'][ $name ]['percentiles']['p75'] ?? null );
		}
		return array(
			'p75' => $p75,
			'end' => self::date( $record['collectionPeriod'] ?? null ),
		);
	}

	/**
	 * A p75 as a float, whether Google sends a number or a numeric string (CLS); anything else is null.
	 *
	 * @param mixed $value Google's value.
	 */
	private static function number( $value ): ?float {
		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * A collection period's last date as Y-m-d, or '' when it has none.
	 *
	 * @param mixed $period Google's period.
	 */
	private static function date( $period ): string {
		$last = is_array( $period ) ? ( $period['lastDate'] ?? null ) : null;
		if ( ! is_array( $last ) ) {
			return '';
		}
		return sprintf( '%04d-%02d-%02d', (int) ( $last['year'] ?? 0 ), (int) ( $last['month'] ?? 0 ), (int) ( $last['day'] ?? 0 ) );
	}

	/**
	 * The latest period's good, needs-improvement and poor shares (0–1), or null when any is missing.
	 *
	 * @param mixed $bins Google's histogramTimeseries.
	 * @return array<int,float>|null
	 */
	private static function latest_shares( $bins ): ?array {
		if ( ! is_array( $bins ) || 3 !== count( $bins ) ) {
			return null;
		}
		$shares = array();
		foreach ( array_values( $bins ) as $bin ) {
			$densities = is_array( $bin ) && is_array( $bin['densities'] ?? null ) ? $bin['densities'] : array();
			$latest    = array() === $densities ? null : end( $densities );
			if ( ! is_numeric( $latest ) ) {
				return null;
			}
			$shares[] = (float) $latest;
		}
		return $shares;
	}

	/**
	 * The page key fetched longest ago; ties go to the first in the list.
	 *
	 * @param array<string,array<string,mixed>> $pages Saved pages.
	 */
	private static function oldest( array $pages ): string {
		$oldest = null;
		$time   = PHP_INT_MAX;
		foreach ( $pages as $key => $page ) {
			$fetched = (int) ( $page['fetched'] ?? 0 );
			if ( $fetched < $time ) {
				$oldest = (string) $key;
				$time   = $fetched;
			}
		}
		return (string) $oldest;
	}
}
