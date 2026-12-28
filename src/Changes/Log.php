<?php
/**
 * The change log table: read, notes, trim (SPEC F5, §9).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Changes;

use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_Error;

/**
 * The only class that touches the changes table. No user is stored with a row.
 */
final class Log {

	const MAX_ROWS     = 2000;
	const MAX_DAYS     = 400;
	const NOTE_DAYS    = 90;
	const NOTE_LENGTH  = 200;
	const DELETE_BATCH = 1000;
	const ROW_COLUMNS  = array( 'happened', 'day', 'kind', 'subject', 'slug', 'name', 'from_text', 'to_text', 'found' );

	/**
	 * A row as one line of plain text, without its time (not escaped; escape it on output).
	 *
	 * @param array<string,mixed> $row A change row.
	 */
	public static function text( array $row ): string {
		$name = '' !== (string) $row['name'] ? (string) $row['name'] : (string) $row['slug'];
		$from = (string) ( $row['from_text'] ?? '' );
		$to   = (string) ( $row['to_text'] ?? '' );
		switch ( $row['kind'] ) {
			case 'note':
				/* translators: %s: the owner's note. */
				return sprintf( __( 'Note: %s', 'performant-core-web-vitals-monitor' ), (string) $row['name'] );
			case 'updated':
				/* translators: 1: name, 2: old version, 3: new version. */
				$text = sprintf( __( '%1$s updated %2$s → %3$s', 'performant-core-web-vitals-monitor' ), $name, $from, $to );
				break;
			case 'activated':
				/* translators: 1: name, 2: version. */
				$text = sprintf( __( '%1$s activated (%2$s)', 'performant-core-web-vitals-monitor' ), $name, $to );
				break;
			case 'deactivated':
				/* translators: 1: name, 2: version. */
				$text = sprintf( __( '%1$s deactivated (%2$s)', 'performant-core-web-vitals-monitor' ), $name, $from );
				break;
			default:
				/* translators: 1: old theme, 2: new theme, 3: new version. */
				$text = sprintf( __( 'Theme switched: %1$s → %2$s (%3$s)', 'performant-core-web-vitals-monitor' ), $from, $name, $to );
		}
		$when = (int) strtotime( (string) $row['happened'] . ' UTC' );
		if ( ! empty( $row['found'] ) ) {
			/* translators: %s: date. */
			return $text . '; ' . sprintf( __( "found on %s; the exact time isn't known", 'performant-core-web-vitals-monitor' ), wp_date( (string) get_option( 'date_format' ), $when ) );
		}
		return $text;
	}

	/**
	 * The time to show before a row's text: only for a row seen as it happened, never a note.
	 *
	 * @param array<string,mixed> $row A change row.
	 */
	public static function time( array $row ): string {
		if ( 'note' === $row['kind'] || ! empty( $row['found'] ) ) {
			return '';
		}
		return (string) wp_date( (string) get_option( 'time_format' ), (int) strtotime( (string) $row['happened'] . ' UTC' ) );
	}

	/**
	 * Write one row.
	 *
	 * @param array<string,mixed> $row Column values.
	 * @return int The new id, or 0 when the write failed or the table is missing.
	 */
	public static function add( array $row ): int {
		global $wpdb;
		$values = array();
		foreach ( self::ROW_COLUMNS as $column ) {
			$values[ $column ] = $row[ $column ] ?? ( in_array( $column, array( 'from_text', 'to_text' ), true ) ? null : ( 'found' === $column ? 0 : '' ) );
		}
		$values['found'] = (int) $values['found'];
		$formats         = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' );

		$suppress = $wpdb->suppress_errors( true );
		$done     = $wpdb->insert( Lifecycle::table( 'changes' ), $values, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id       = $done ? (int) $wpdb->insert_id : 0;
		$wpdb->suppress_errors( $suppress );

		if ( $id > 0 ) {
			/**
			 * A change was written to the log.
			 *
			 * @param array $row The row, with its id.
			 */
			do_action( 'perfvitals_change_recorded', $values + array( 'id' => $id ) );
		}
		return $id;
	}

	/**
	 * Add a note.
	 *
	 * @param string $date Y-m-d in site time.
	 * @param string $text The note.
	 * @return int|WP_Error The new id.
	 */
	public static function add_note( string $date, string $text ) {
		$text   = sanitize_text_field( $text );
		$length = mb_strlen( $text );
		if ( $length < 1 || $length > self::NOTE_LENGTH ) {
			return new WP_Error( 'perfvitals_note_length', __( 'A note is 1 to 200 characters.', 'performant-core-web-vitals-monitor' ), array( 'status' => 400 ) );
		}
		$day = self::parse_day( $date );
		$now = new \DateTimeImmutable( 'today', wp_timezone() );
		if ( null === $day || $day > $now || $day < $now->modify( '-' . self::NOTE_DAYS . ' days' ) ) {
			return new WP_Error( 'perfvitals_bad_date', __( 'A note is dated today or up to 90 days back.', 'performant-core-web-vitals-monitor' ), array( 'status' => 400 ) );
		}
		if ( ! Lifecycle::table_exists( Lifecycle::table( 'changes' ) ) ) {
			return new WP_Error( 'perfvitals_no_table', __( 'The change log table is missing.', 'performant-core-web-vitals-monitor' ), array( 'status' => 500 ) );
		}
		$id = self::add(
			array(
				'happened' => $day->setTime( 12, 0 )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'day'      => $day->format( 'Y-m-d' ),
				'kind'     => 'note',
				'subject'  => 'note',
				'slug'     => '',
				'name'     => $text,
			)
		);
		if ( 0 === $id ) {
			return new WP_Error( 'perfvitals_no_table', __( 'The note could not be saved.', 'performant-core-web-vitals-monitor' ), array( 'status' => 500 ) );
		}
		return $id;
	}

	/**
	 * Delete a note. Other rows cannot be deleted.
	 *
	 * @param int $id Row id.
	 * @return true|WP_Error
	 */
	public static function delete_note( int $id ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$deleted  = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id = %d AND kind = 'note'", Lifecycle::table( 'changes' ), $id ) ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $suppress );
		if ( ! $deleted ) {
			return new WP_Error( 'perfvitals_not_a_note', __( 'There is no such note.', 'performant-core-web-vitals-monitor' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * One row by id.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$rows = self::rows( fn () => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Lifecycle::table( 'changes' ), $id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB
		return $rows[0] ?? null;
	}

	/**
	 * A page of change days, newest first, each with its rows.
	 *
	 * @param int $page     From 1.
	 * @param int $per_page Days a page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function days( int $page, int $per_page = 20 ): array {
		global $wpdb;
		$table = Lifecycle::table( 'changes' );
		$rows  = self::rows(
			fn () => $wpdb->get_results( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					'SELECT c.* FROM %i c JOIN ( SELECT DISTINCT day FROM %i ORDER BY day DESC LIMIT %d OFFSET %d ) d ON c.day = d.day ORDER BY c.day DESC, c.happened, c.id', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders
					$table,
					$table,
					max( 1, $per_page ),
					max( 0, $page - 1 ) * max( 1, $per_page )
				),
				ARRAY_A
			)
		);
		return self::group( $rows );
	}

	/**
	 * How many change rows there are: one query, 0 for a missing table.
	 */
	public static function count_rows(): int {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$count    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Lifecycle::table( 'changes' ) ) ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $suppress );
		return $count;
	}

	/**
	 * How many days have a change.
	 */
	public static function count_days(): int {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$count    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT day) FROM %i', Lifecycle::table( 'changes' ) ) ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $suppress );
		return $count;
	}

	/**
	 * The days with a change in a range, with their rows.
	 *
	 * @param string $from_day Y-m-d, first day.
	 * @param string $to_day   Y-m-d, last day.
	 * @return array<int,array<string,mixed>>
	 */
	public static function between( string $from_day, string $to_day ): array {
		global $wpdb;
		return self::group( self::rows( fn () => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE day BETWEEN %s AND %s ORDER BY day DESC, happened, id', Lifecycle::table( 'changes' ), $from_day, $to_day ), ARRAY_A ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Every row with its day in a range, oldest first (one query; none for a missing table).
	 *
	 * @param string $from_day Y-m-d, first day.
	 * @param string $to_day   Y-m-d, last day.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows_between( string $from_day, string $to_day ): array {
		global $wpdb;
		return self::rows( fn () => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE day BETWEEN %s AND %s ORDER BY happened, id', Lifecycle::table( 'changes' ), $from_day, $to_day ), ARRAY_A ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Delete rows older than 400 days, then the oldest beyond 2,000.
	 *
	 * @param float $deadline When to stop, as a microtime.
	 * @return bool Whether more is left.
	 * @throws \RuntimeException When a statement fails.
	 */
	public static function trim( float $deadline ): bool {
		global $wpdb;
		$table  = Lifecycle::table( 'changes' );
		$cutoff = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . self::MAX_DAYS . ' days' )->format( 'Y-m-d' );
		do {
			$old = self::statement( fn () => $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s LIMIT %d', $table, $cutoff, self::DELETE_BATCH ) ) ); // phpcs:ignore WordPress.DB
		} while ( $old >= self::DELETE_BATCH && microtime( true ) < $deadline );
		if ( $old >= self::DELETE_BATCH ) {
			return true;
		}

		$extra = (int) self::statement( fn () => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) ) - self::MAX_ROWS; // phpcs:ignore WordPress.DB
		if ( $extra <= 0 ) {
			return false;
		}
		$batch = min( $extra, self::DELETE_BATCH );
		self::statement( fn () => $wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY happened, id LIMIT %d', $table, $batch ) ) ); // phpcs:ignore WordPress.DB
		return $extra > $batch;
	}

	/**
	 * Run a statement; a failure throws so the job records it (CORE C5).
	 *
	 * The statement is passed as a closure so each call site builds its prepared SQL inline.
	 *
	 * @param callable $query Runs the statement and returns its result.
	 * @return mixed
	 * @throws \RuntimeException When it fails.
	 */
	private static function statement( callable $query ) {
		global $wpdb;
		$suppress         = $wpdb->suppress_errors( true );
		$wpdb->last_error = ''; // phpcs:ignore WordPress.DB
		$result           = $query();
		$error            = (string) ( get_object_vars( $wpdb )['last_error'] ?? '' );
		$wpdb->suppress_errors( $suppress );
		if ( '' !== $error || false === $result ) {
			throw new \RuntimeException( 'A change log query failed: ' . esc_html( $error ) );
		}
		return $result;
	}

	/**
	 * Read rows; a missing table gives none.
	 *
	 * @param callable $query Runs the query and returns its rows.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( callable $query ): array {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$rows     = $query();
		$wpdb->suppress_errors( $suppress );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Group ordered rows by day.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows ordered by day.
	 * @return array<int,array<string,mixed>>
	 */
	private static function group( array $rows ): array {
		$days = array();
		$by   = array();
		foreach ( $rows as $row ) {
			$day = (string) $row['day'];
			if ( ! isset( $by[ $day ] ) ) {
				$by[ $day ] = count( $days );
				$days[]     = array(
					'day'  => $day,
					'rows' => array(),
				);
			}
			$days[ $by[ $day ] ]['rows'][] = $row;
		}
		return $days;
	}

	/**
	 * A real Y-m-d date at midnight site time, or null.
	 *
	 * @param string $date The text.
	 */
	private static function parse_day( string $date ): ?\DateTimeImmutable {
		$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		return ( $day && $day->format( 'Y-m-d' ) === $date ) ? $day : null;
	}
}
