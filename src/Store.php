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

	/** Page keys folded in one run (SPEC F3). */
	const FOLD_BATCH = 500;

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
		$sum      = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM %i WHERE day = %s', Lifecycle::table( 'daily' ), $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return (int) $sum;
	}

	/**
	 * Total visits counted from one day to another, both included; 0 for none or a missing table.
	 *
	 * @param string $from_day First Y-m-d day.
	 * @param string $to_day   Last Y-m-d day.
	 */
	public static function views_between( string $from_day, string $to_day ): int {
		global $wpdb;
		if ( ! self::valid_day( $from_day ) || ! self::valid_day( $to_day ) ) {
			return 0;
		}
		$suppress = $wpdb->suppress_errors( true );
		$sum      = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM %i WHERE day BETWEEN %s AND %s', Lifecycle::table( 'daily' ), $from_day, $to_day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return (int) $sum;
	}

	/**
	 * The latest day with a row, or null when the table is empty or missing.
	 */
	public static function latest_day(): ?string {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$day      = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(day) FROM %i', Lifecycle::table( 'daily' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return is_string( $day ) ? $day : null;
	}

	/**
	 * Summed counters over a range of days (F4): one query, any grouping.
	 *
	 * Each row has `views` and every counter column as ints, plus `template` and `page_key` for the
	 * groupings that have them. A missing table or a failed query reads as no rows.
	 *
	 * @param string               $from   First Y-m-d day.
	 * @param string               $to     Last Y-m-d day.
	 * @param string               $device all, phone or desktop.
	 * @param string               $group  site, template, page, day or day_template.
	 * @param array<string,string> $where  Equality filters on template and/or page_key.
	 * @param array<int,string[]>  $pairs  When not empty, only these [page_key, template] pairs.
	 * @param int                  $limit  When above 0, the most viewed groups first, this many (ties by page key, template).
	 * @return array<int,array<string,mixed>>
	 */
	public static function sums( string $from, string $to, string $device, string $group, array $where = array(), array $pairs = array(), int $limit = 0 ): array {
		global $wpdb;
		if ( ! self::valid_day( $from ) || ! self::valid_day( $to ) ) {
			return array();
		}
		$keys   = array( 'site' => '', 'template' => 'template', 'page' => 'page_key, template', 'day' => 'day', 'day_template' => 'day, template' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$sums   = implode( ', ', array_map( static fn ( string $c ): string => "SUM({$c}) AS {$c}", Lifecycle::counter_columns() ) );
		$select = ( '' === $keys[ $group ] ? '' : $keys[ $group ] . ', ' ) . "SUM(views) AS views, {$sums}";
		$sql    = 'SELECT ' . $select . ' FROM %i WHERE day BETWEEN %s AND %s';
		$args   = array( Lifecycle::table( 'daily' ), $from, $to );
		if ( 'all' !== $device ) {
			$sql   .= ' AND device = %s';
			$args[] = $device;
		}
		foreach ( array_intersect_key( $where, array( 'template' => 1, 'page_key' => 1 ) ) as $column => $value ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$sql   .= " AND {$column} = %s";
			$args[] = $value;
		}
		if ( array() !== $pairs ) {
			$sql .= ' AND (page_key, template) IN (' . implode( ', ', array_fill( 0, count( $pairs ), '(%s, %s)' ) ) . ')';
			$args = array_merge( $args, ...$pairs );
		}
		if ( 'site' !== $group ) {
			$sql .= ' GROUP BY ' . $keys[ $group ] . ' HAVING SUM(views) > 0';
		}
		if ( $limit > 0 ) {
			$sql   .= ' ORDER BY SUM(views) DESC, page_key ASC, template ASC LIMIT %d';
			$args[] = $limit;
		}

		$suppress = $wpdb->suppress_errors( true );
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Names come from fixed lists; every value is a placeholder.
		$wpdb->suppress_errors( $suppress );

		$ints = array_merge( array( 'views' ), Lifecycle::counter_columns() );
		return array_map(
			static function ( array $row ) use ( $ints ): array {
				foreach ( $ints as $column ) {
					$row[ $column ] = (int) ( $row[ $column ] ?? 0 );
				}
				return $row;
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * One page's daily sums on one template and device, keyed by day (F9). One query.
	 *
	 * @param string $page_key The page key.
	 * @param string $template The row's template.
	 * @param string $device   all, phone or desktop.
	 * @param string $from     First Y-m-d day.
	 * @param string $to       Last Y-m-d day.
	 * @return array<string,array<string,mixed>>
	 */
	public static function page_days( string $page_key, string $template, string $device, string $from, string $to ): array {
		$days = array();
		foreach ( self::sums( $from, $to, $device, 'day', array( 'page_key' => $page_key, 'template' => $template ) ) as $row ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$days[ (string) $row['day'] ] = $row;
		}
		return $days;
	}

	/**
	 * Rows changed by the last fold(), delete_before() or delete_oldest_day() call.
	 *
	 * @var int
	 */
	private static $changed = 0;

	/**
	 * How many rows the last tidy call folded or deleted.
	 */
	public static function rows_changed(): int {
		return self::$changed;
	}

	/**
	 * The oldest day before $before_day with more than $max_keys page keys (other not counted), or null.
	 *
	 * @param string $before_day Y-m-d; only earlier days are looked at.
	 * @param int    $max_keys   How many page keys a day may keep.
	 */
	public static function day_to_fold( string $before_day, int $max_keys ): ?string {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		$day   = self::read( fn () => $wpdb->get_var( $wpdb->prepare( "SELECT day FROM {$table} WHERE day < %s AND page_key <> 'other' GROUP BY day HAVING COUNT(DISTINCT page_key) > %d ORDER BY day LIMIT 1", $before_day, $max_keys ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The name is ours.
		return is_string( $day ) ? $day : null;
	}

	/**
	 * Fold one batch of a day's lowest-ranked page keys into its `other` rows (SPEC F3).
	 *
	 * Rank is views summed over devices, highest first, ties by page key. A batch is one INSERT … SELECT and one
	 * DELETE of the rows it read, in one transaction, so the day's totals never change.
	 *
	 * @param string $day      Y-m-d.
	 * @param int    $max_keys Page keys the day keeps.
	 * @param float  $deadline Microtime to stop at; 0 for none.
	 * @return bool Whether the day still has keys ranked after $max_keys.
	 * @throws \RuntimeException When a statement fails.
	 */
	public static function fold( string $day, int $max_keys, float $deadline ): bool {
		global $wpdb;
		self::$changed = 0;
		if ( ! self::valid_day( $day ) || ( $deadline > 0 && microtime( true ) >= $deadline ) ) {
			return $deadline > 0;
		}
		$table = Lifecycle::table( 'daily' );
		$keys  = self::read( fn () => $wpdb->get_col( $wpdb->prepare( "SELECT page_key FROM {$table} WHERE day = %s AND page_key <> 'other' GROUP BY page_key ORDER BY SUM(views) DESC, page_key ASC LIMIT %d, %d", $day, $max_keys, self::FOLD_BATCH + 1 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The name is ours.
		$more  = count( $keys ) > self::FOLD_BATCH;
		$keys  = array_slice( $keys, 0, self::FOLD_BATCH );
		if ( array() === $keys ) {
			return false;
		}

		$in          = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$columns     = Lifecycle::counter_columns();
		$sums        = implode( ', ', array_map( static fn ( string $c ): string => "SUM({$c}) AS n_{$c}", $columns ) );
		$names       = implode( ', ', $columns );
		$adds        = implode( ', ', array_map( static fn ( string $c ): string => "{$c} = {$c} + n_{$c}", $columns ) );
		$fold        = 'INSERT INTO %i (day, page_key, template, device, views, ' . $names . ') '
			. 'SELECT s.d, \'other\', s.t, s.v, s.nviews, ' . implode( ', ', array_map( static fn ( string $c ): string => "s.n_{$c}", $columns ) ) . ' FROM (SELECT day AS d, template AS t, device AS v, SUM(views) AS nviews, ' . $sums . ' FROM %i WHERE day = %s AND page_key IN (' . $in . ') GROUP BY day, template, device) AS s '
			. 'ON DUPLICATE KEY UPDATE views = views + nviews, ' . $adds;
		$delete      = 'DELETE FROM %i WHERE day = %s AND page_key IN (' . $in . ')';
		$fold_args   = array_merge( array( $table, $table, $day ), $keys );
		$delete_args = array_merge( array( $table, $day ), $keys );

		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$read = $wpdb->query( $wpdb->prepare( $fold, $fold_args ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $fold is built from fixed column lists; every value is a placeholder.
		$gone = false === $read ? false : $wpdb->query( $wpdb->prepare( $delete, $delete_args ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $delete is built from fixed column lists; every value is a placeholder.
		if ( false === $gone ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->suppress_errors( $suppress );
			throw new \RuntimeException( 'Folding the measurements failed.' );
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );

		self::$changed = (int) $gone;
		return $more;
	}

	/**
	 * Delete rows older than a day.
	 *
	 * @param string $day   Y-m-d; rows dated before it go.
	 * @param int    $limit Most rows to delete.
	 * @return int Rows deleted.
	 */
	public static function delete_before( string $day, int $limit ): int {
		global $wpdb;
		self::$changed = 0;
		if ( ! self::valid_day( $day ) ) {
			return 0;
		}
		$table         = Lifecycle::table( 'daily' );
		self::$changed = (int) self::read( fn () => $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s LIMIT %d', $table, $day, $limit ) ) ); // phpcs:ignore WordPress.DB
		return self::$changed;
	}

	/**
	 * How many rows the table holds.
	 */
	public static function count_rows(): int {
		global $wpdb;
		return (int) self::read( fn () => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Lifecycle::table( 'daily' ) ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Whether the table holds any row: one query, false for a missing table.
	 */
	public static function has_rows(): bool {
		global $wpdb;
		try {
			return null !== self::read( fn () => $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', Lifecycle::table( 'daily' ) ) ) ); // phpcs:ignore WordPress.DB
		} catch ( \RuntimeException $e ) {
			return false;
		}
	}

	/**
	 * Empty the table with one TRUNCATE, whatever its size (SPEC F13, Must never 8). The table stays.
	 *
	 * @return int The rows it held just before.
	 * @throws \RuntimeException When the table is missing or the statement fails.
	 */
	public static function clear(): int {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		$count = (int) self::read( fn () => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) ); // phpcs:ignore WordPress.DB
		if ( $count > 0 ) {
			self::read( fn () => $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) ) ); // phpcs:ignore WordPress.DB
		}
		return $count;
	}

	/**
	 * Delete up to $limit rows of the oldest day.
	 *
	 * @param int $limit Most rows to delete.
	 * @return int Rows deleted.
	 */
	public static function delete_oldest_day( int $limit ): int {
		global $wpdb;
		self::$changed = 0;
		$table         = Lifecycle::table( 'daily' );
		$oldest        = self::read( fn () => $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', $table ) ) ); // phpcs:ignore WordPress.DB
		if ( ! is_string( $oldest ) ) {
			return 0;
		}
		self::$changed = (int) self::read( fn () => $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s LIMIT %d', $table, $oldest, $limit ) ) ); // phpcs:ignore WordPress.DB
		return self::$changed;
	}

	/**
	 * Run one prepared statement with errors kept out of debug.log; a failure throws (SPEC F8).
	 *
	 * The statement is passed as a closure so each call site builds its prepared SQL inline.
	 *
	 * @param callable $query Runs the statement and returns its result.
	 * @return mixed
	 * @throws \RuntimeException When the statement fails.
	 */
	private static function read( callable $query ) {
		global $wpdb;
		$suppress         = $wpdb->suppress_errors( true );
		$wpdb->last_error = ''; // phpcs:ignore WordPress.DB
		$result           = $query();
		$error            = (string) ( get_object_vars( $wpdb )['last_error'] ?? '' );
		$wpdb->suppress_errors( $suppress );
		if ( '' !== $error || false === $result ) {
			throw new \RuntimeException( 'A measurements query failed: ' . esc_html( $error ) );
		}
		return $result;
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
