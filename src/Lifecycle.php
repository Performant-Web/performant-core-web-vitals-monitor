<?php
/**
 * Activation, the two tables, the schema version and the run state (SPEC §9, §14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * Sets one site up. Uninstall and per-site set-up on multisite come with later issues.
 */
final class Lifecycle {

	/**
	 * The schema version this code expects (CORE C12).
	 */
	const DB_VERSION = 1;

	/**
	 * Bucket counter columns of the measurements table: l0..l11, i0..i11, c0..c11 (SPEC §9).
	 *
	 * @return string[]
	 */
	public static function counter_columns(): array {
		$columns = array();
		foreach ( array( 'l', 'i', 'c' ) as $prefix ) {
			for ( $n = 0; $n < 12; $n++ ) {
				$columns[] = $prefix . $n;
			}
		}
		return $columns;
	}

	/**
	 * A table's full name on this site.
	 *
	 * @param string $which 'daily' or 'changes'.
	 */
	public static function table( string $which ): string {
		global $wpdb;
		return $wpdb->prefix . ( 'changes' === $which ? 'perfvitals_changes' : 'perfvitals_daily' );
	}

	/**
	 * Plugin activation: set this site up. Makes no request and prints nothing.
	 */
	public static function activate(): void {
		self::install();
	}

	/**
	 * Run the schema upgrade when the stored version is lower. A site with no stored version is not set up here.
	 */
	public static function maybe_upgrade(): void {
		$stored = get_option( 'perfvitals_db_version', false );
		if ( false !== $stored && (int) $stored < self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create and verify the tables, and add what is absent: options, secret, set-up time. Safe to repeat.
	 */
	public static function install(): void {
		$error = self::create_tables();

		add_option( 'perfvitals_measuring', '0', '', true );
		add_option( 'perfvitals_rate', 100, '', true );
		add_option( 'perfvitals_paused_day', '', '', true );
		add_option( 'perfvitals_secret', bin2hex( random_bytes( 16 ) ), '', true );

		if ( false === get_option( 'perfvitals_state', false ) ) {
			add_option( 'perfvitals_state', '{}', '', false );
		}
		$state = self::state();
		self::update_state(
			array(
				'setup_at'    => $state['setup_at'] ?? time(),
				'table_error' => '' === $error ? null : $error,
			)
		);

		update_option( 'perfvitals_db_version', self::DB_VERSION, true );
	}

	/**
	 * The run state (SPEC §9), one JSON object in an option that is not autoloaded.
	 *
	 * @return array<string,mixed>
	 */
	public static function state(): array {
		$state = json_decode( (string) get_option( 'perfvitals_state', '{}' ), true );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Merge changes into the run state and save it once. A null value removes its key.
	 *
	 * @param array<string,mixed> $changes Keys to set.
	 */
	public static function update_state( array $changes ): void {
		$state = array_merge( self::state(), $changes );
		foreach ( $changes as $key => $value ) {
			if ( null === $value ) {
				unset( $state[ $key ] );
			}
		}
		// An empty array would encode as a list, not an object.
		update_option( 'perfvitals_state', wp_json_encode( (object) $state ), false );
	}

	/**
	 * Create both tables and check they exist.
	 *
	 * @return string An empty string when both exist, else the error to show.
	 */
	private static function create_tables(): string {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$wpdb->last_error = '';
		$charset          = $wpdb->get_charset_collate();
		$daily            = self::table( 'daily' );
		$changes          = self::table( 'changes' );
		$counters         = '';
		foreach ( self::counter_columns() as $column ) {
			$counters .= "{$column} mediumint(8) unsigned NOT NULL DEFAULT 0,\n";
		}

		dbDelta(
			"CREATE TABLE {$daily} (
day date NOT NULL,
page_key varchar(40) NOT NULL,
template varchar(40) NOT NULL,
device varchar(7) NOT NULL,
views int(10) unsigned NOT NULL DEFAULT 0,
{$counters}PRIMARY KEY  (day,page_key,template,device),
KEY day_template (day,template),
KEY page_day (page_key,day)
) {$charset};"
		);
		$error = self::last_error();

		dbDelta(
			"CREATE TABLE {$changes} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
happened datetime NOT NULL,
day date NOT NULL,
kind varchar(12) NOT NULL,
subject varchar(8) NOT NULL,
slug varchar(191) NOT NULL,
name varchar(200) NOT NULL,
from_text varchar(191) NULL,
to_text varchar(191) NULL,
found tinyint(1) NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY day (day),
KEY happened (happened)
) {$charset};"
		);
		$error = '' !== $error ? $error : self::last_error();

		foreach ( array( $daily, $changes ) as $table ) {
			if ( ! self::table_exists( $table ) ) {
				return '' !== $error ? $error : 'table missing';
			}
		}
		return '';
	}

	/**
	 * The database's last error. A method so a static analyser doesn't treat the property as always empty.
	 */
	private static function last_error(): string {
		global $wpdb;
		return (string) $wpdb->last_error;
	}

	/**
	 * Whether a table exists. SHOW COLUMNS, not SHOW TABLES, so the test suite's temporary tables count.
	 *
	 * @param string $table Full table name.
	 */
	public static function table_exists( string $table ): bool {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$columns  = $wpdb->get_results( 'SHOW COLUMNS FROM `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- The name is ours.
		$wpdb->suppress_errors( $suppress );
		return ! empty( $columns );
	}
}
