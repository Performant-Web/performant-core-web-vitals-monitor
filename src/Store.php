<?php
/**
 * Store: the only class that touches the measurements table (SPEC §9, F2 step 6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * Writes one sample as one statement; reads the day's total (F3). More reads come with F4.
 */
final class Store {

	const DEVICES = array( 'phone', 'desktop' );

	/**
	 * Count one sample: one row per (day, page key, template, device), one statement.
	 *
	 * The statement adds 1 to views and to each given bucket, so a sample with only an LCP
	 * value leaves the INP and CLS counters alone. Column names come from a fixed list, never
	 * from input (STANDARDS §3.3).
	 *
	 * @param string            $day      Y-m-d, the site-time day.
	 * @param string            $page_key F1's page key.
	 * @param string            $template F1's template.
	 * @param string            $device   phone or desktop.
	 * @param array<string,int> $buckets  l, i and/or c, each with a bucket index 0 to 11.
	 * @return bool False when refused (nothing sent) or when the write failed.
	 */
	public static function add_sample( string $day, string $page_key, string $template, string $device, array $buckets ): bool {
		global $wpdb;

		$columns = self::bucket_columns( $buckets );
		if ( null === $columns || ! self::valid_day( $day ) || ! in_array( $device, self::DEVICES, true ) ) {
			return false;
		}

		// Missing table or a failed write: no notice in debug.log on a public request (SPEC F2).
		$suppress = $wpdb->suppress_errors( true );
		// The column names are from a fixed list and every value is a placeholder, so this is one prepared statement.
		$sql    = $wpdb->prepare( self::insert_sql( $columns ), $day, $page_key, $template, $device ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- insert_sql() builds the text from a fixed list.
		$result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql was prepared on the line above.
		$wpdb->suppress_errors( $suppress );

		return false !== $result;
	}

	/**
	 * Total visits counted on a day, or 0 when there are none or the table is missing.
	 *
	 * @param string $day Y-m-d, the site-time day.
	 */
	public static function views_on( string $day ): int {
		global $wpdb;
		if ( ! self::valid_day( $day ) ) {
			return 0;
		}
		$suppress = $wpdb->suppress_errors( true );
		$sum      = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM ' . Lifecycle::table( 'daily' ) . ' WHERE day = %s', $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The name is ours.
		$wpdb->suppress_errors( $suppress );
		return (int) $sum;
	}

	/**
	 * The counter columns for the given buckets, or null when any is refused.
	 *
	 * @param array<string,int> $buckets Metric prefix => bucket index.
	 * @return string[]|null Column names such as l4, or null when empty or invalid.
	 */
	private static function bucket_columns( array $buckets ): ?array {
		if ( array() === $buckets ) {
			return null;
		}
		$allowed = Lifecycle::counter_columns();
		$columns = array();
		foreach ( $buckets as $prefix => $index ) {
			if ( ! in_array( $prefix . $index, $allowed, true ) ) {
				return null;
			}
			$columns[] = $prefix . $index;
		}
		return $columns;
	}

	/**
	 * Whether a day is a real date in Y-m-d.
	 *
	 * @param string $day The day to check.
	 */
	private static function valid_day( string $day ): bool {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $day, $parts ) ) {
			return false;
		}
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Column names come only from Lifecycle::counter_columns(); every value is a placeholder.
	/**
	 * The statement's text. Values are %s placeholders for the caller's prepare().
	 *
	 * @param string[] $columns Counter columns from bucket_columns().
	 */
	private static function insert_sql( array $columns ): string {
		$ones    = implode( ', ', array_fill( 0, count( $columns ), '1' ) );
		$bumps   = array_map(
			static fn ( string $column ): string => "{$column} = {$column} + 1",
			$columns
		);
		$counted = implode( ', ', $columns );

		return 'INSERT INTO ' . Lifecycle::table( 'daily' ) . " (day, page_key, template, device, views, {$counted}) " // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The name is ours.
			. "VALUES (%s, %s, %s, %s, 1, {$ones}) "
			. 'ON DUPLICATE KEY UPDATE views = views + 1, ' . implode( ', ', $bumps );
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
