<?php
/**
 * The vitals lab (SPEC §12): load a scenario into both tables, and post a signed sample.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Fixtures;

// Test tooling writes to our own tables directly; the names are ours.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

use DateTimeImmutable;
use InvalidArgumentException;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Signature;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Seeds the measurements and change tables from a scenario, and posts samples as a tagged page would.
 */
final class Lab {

	const BATCH = 1000;

	/** Columns of a change row the scenario may give. */
	const CHANGE_COLUMNS = array( 'kind', 'subject', 'slug', 'name', 'from_text', 'to_text', 'found' );

	/**
	 * Empty both tables and load a named scenario from scenarios/<name>.php.
	 *
	 * @param string $scenario Scenario name.
	 * @throws InvalidArgumentException When no such scenario exists.
	 */
	public static function load( string $scenario ): void {
		$file = __DIR__ . '/scenarios/' . $scenario . '.php';
		if ( 1 !== preg_match( '/^[a-z0-9-]+$/', $scenario ) || ! is_file( $file ) ) {
			throw new InvalidArgumentException( 'Unknown vitals scenario.' );
		}
		self::load_rows( require $file );
	}

	/**
	 * Empty both tables and load the rows given.
	 *
	 * Each list may be an array or a generator (scenario `large`): rows are converted and inserted a batch at a time.
	 *
	 * @param array<string,mixed> $scenario Keys 'daily' and 'changes', each an iterable of rows.
	 */
	public static function load_rows( array $scenario ): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Lifecycle::table( 'daily' ) );
		$wpdb->query( 'TRUNCATE TABLE ' . Lifecycle::table( 'changes' ) );

		$daily = static function () use ( $scenario ): \Generator {
			foreach ( self::rows_of( $scenario, 'daily' ) as $row ) {
				yield self::daily_row( (array) $row );
			}
		};
		self::insert( Lifecycle::table( 'daily' ), array_merge( array( 'day', 'page_key', 'template', 'device', 'views' ), Lifecycle::counter_columns() ), $daily() );

		$changes = static function () use ( $scenario ): \Generator {
			foreach ( self::rows_of( $scenario, 'changes' ) as $row ) {
				yield self::change_row( (array) $row );
			}
		};
		self::insert( Lifecycle::table( 'changes' ), array_merge( array( 'happened', 'day' ), self::CHANGE_COLUMNS ), $changes() );
	}

	/**
	 * One list of a scenario, as an iterable.
	 *
	 * @param array<string,mixed> $scenario The scenario.
	 * @param string              $key      'daily' or 'changes'.
	 * @return iterable<mixed>
	 */
	private static function rows_of( array $scenario, string $key ): iterable {
		$rows = $scenario[ $key ] ?? array();
		return is_iterable( $rows ) ? $rows : (array) $rows;
	}

	/**
	 * Sign and post a sample through the real collect route, logged out, as vitals.js would.
	 *
	 * @param array<string,int|float> $values   Metric values: 'l', 'i', 'c'.
	 * @param string                  $key      Page key.
	 * @param string                  $template Template name.
	 * @param string                  $device   'p' or 'd'.
	 */
	public static function post_sample( array $values, string $key = 'post:123', string $template = 'single:post', string $device = 'p' ): WP_REST_Response {
		wp_set_current_user( 0 );
		$message = array(
			'k' => $key,
			't' => $template,
			's' => Signature::sign( $key, $template ),
			'd' => $device,
		);
		foreach ( array( 'l', 'i', 'c' ) as $metric ) {
			if ( isset( $values[ $metric ] ) ) {
				$message[ $metric ] = $values[ $metric ];
			}
		}
		$request = new WP_REST_Request( 'POST', '/performant-vitals/v1/collect' );
		$request->set_header( 'Content-Type', 'text/plain' );
		$request->set_body( (string) wp_json_encode( $message ) );
		return rest_do_request( $request );
	}

	/**
	 * The values of one measurements row, in column order.
	 *
	 * @param array<string,mixed> $row Scenario row.
	 * @return array<int,int|string>
	 */
	private static function daily_row( array $row ): array {
		$counts = (array) ( $row['counts'] ?? array() );
		$totals = array_fill_keys( array( 'l', 'i', 'c', 'b', 'f' ), 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$values = array();
		foreach ( Lifecycle::counter_columns() as $column ) {
			$count = (int) ( $counts[ $column ] ?? 0 );
			$totals[ $column[0] ] += $count;
			$values[]              = $count;
		}
		$views = isset( $row['views'] ) ? (int) $row['views'] : max( $totals );
		return array_merge(
			array( self::day( (int) ( $row['days_ago'] ?? 0 ) ), (string) $row['page_key'], (string) $row['template'], (string) $row['device'], $views ),
			$values
		);
	}

	/**
	 * The values of one change row, in column order.
	 *
	 * @param array<string,mixed> $row Scenario row.
	 * @return array<int,int|string|null>
	 */
	private static function change_row( array $row ): array {
		$days_ago = (int) ( $row['days_ago'] ?? 0 );
		$noon     = new DateTimeImmutable( self::day( $days_ago ) . ' 12:00:00', wp_timezone() );
		$values   = array( $noon->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ), self::day( $days_ago ) );
		foreach ( self::CHANGE_COLUMNS as $column ) {
			$values[] = $row[ $column ] ?? ( 'found' === $column ? 0 : null );
		}
		return $values;
	}

	/**
	 * The site-time day a number of days before today.
	 *
	 * @param int $days_ago Days back from today.
	 */
	private static function day( int $days_ago ): string {
		$today = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		return $today->modify( '-' . $days_ago . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Multi-row INSERTs of at most BATCH rows, built as the rows arrive.
	 *
	 * @param string                       $table   Table name.
	 * @param string[]                     $columns Column names.
	 * @param iterable<array<int,mixed>>   $rows    Values per row.
	 */
	private static function insert( string $table, array $columns, iterable $rows ): void {
		global $wpdb;
		$head   = 'INSERT INTO ' . $table . ' (' . implode( ',', $columns ) . ') VALUES ';
		$tuples = array();
		foreach ( $rows as $values ) {
			$tuples[] = self::tuple( $values );
			if ( count( $tuples ) >= self::BATCH ) {
				$wpdb->query( $head . implode( ',', $tuples ) );
				$tuples = array();
			}
		}
		if ( $tuples ) {
			$wpdb->query( $head . implode( ',', $tuples ) );
		}
	}

	/**
	 * One row's values as SQL.
	 *
	 * @param array<int,mixed> $values Values in column order.
	 */
	private static function tuple( array $values ): string {
		$parts = array();
		foreach ( $values as $value ) {
			if ( null === $value ) {
				$parts[] = 'NULL';
			} elseif ( is_int( $value ) ) {
				$parts[] = (string) $value;
			} else {
				$parts[] = "'" . esc_sql( (string) $value ) . "'";
			}
		}
		return '(' . implode( ',', $parts ) . ')';
	}
}
