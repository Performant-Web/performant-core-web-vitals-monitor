<?php
/**
 * Activation, the two tables, the schema version and the run state (SPEC §9, §14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use Performant\CoreWebVitalsMonitor\Changes\Recorder;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Privacy;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Jobs\Daily;
use Performant\CoreWebVitalsMonitor\Jobs\PauseCheck;
use Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly;
use Performant\CoreWebVitalsMonitor\Jobs\Summary as SummaryJob;

/**
 * Sets one site up, and removes it again on uninstall (SPEC §9, §11, §14).
 */
final class Lifecycle {

	/**
	 * The schema version this code expects (CORE C12).
	 */
	const DB_VERSION = 2;

	/**
	 * Bucket counter columns of the measurements table: l0..l11, i0..i11, c0..c11, b0..b11, f0..f11 (SPEC §9).
	 *
	 * @return string[]
	 */
	public static function counter_columns(): array {
		$columns = array();
		foreach ( array( 'l', 'i', 'c', 'b', 'f' ) as $prefix ) {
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
	 * Every option of SPEC §9's table. Later issues add theirs here.
	 */
	const OPTIONS = array(
		'perfvitals_measuring',
		'perfvitals_rate',
		'perfvitals_paused_day',
		'perfvitals_secret',
		'perfvitals_db_version',
		'perfvitals_state',
		'perfvitals_versions',
		'perfvitals_crux_key',
		'perfvitals_crux_connected',
		'perfvitals_crux_origin',
		'perfvitals_crux_pages',
		'perfvitals_keep_data',
		'perfvitals_wait_consent',
		'perfvitals_jobs',
		'perfvitals_summary',
		'perfvitals_summary_worse_only',
		'perfvitals_crux_weekly',
	);

	/**
	 * Plugin activation: set this site up. Makes no request and prints nothing. A network activation sets up
	 * no site: each follows ensure_site() (SPEC §11).
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() ) {
			delete_network_option( null, 'perfvitals_cleaned' ); // Activating again starts over (SPEC §14).
		}
		if ( $network_wide && is_multisite() ) {
			return;
		}
		self::install();
	}

	/**
	 * Plugin deactivation: remove every job's schedule, on every site when network-wide. Keeps every option and table (SPEC §14).
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated (WordPress passes this).
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::each_site( static fn() => self::unschedule_everything() );
			return;
		}
		self::unschedule_everything();
	}

	/**
	 * Whether `cleanup --network` removed the plugin's data from this network: then it is dormant (SPEC §14).
	 * A set-up site can't be dormant (cleanup removed every site's schema version), so the autoloaded option is
	 * read first and a set-up site pays no query.
	 */
	public static function dormant(): bool {
		return is_multisite()
			&& false === get_option( 'perfvitals_db_version', false )
			&& (bool) get_network_option( null, 'perfvitals_cleaned' );
	}

	/**
	 * The one line a cleaned network shows instead of the plugin (SPEC §14).
	 */
	public static function dormant_message(): string {
		return __( "The plugin's data was removed from this network. Delete the plugin, or deactivate and activate it again to start over.", 'performant-core-web-vitals-monitor' );
	}

	/**
	 * Do on every site what uninstall does, honouring each site's "Keep data", then mark the network cleaned.
	 *
	 * @return int The number of sites walked.
	 */
	public static function cleanup_network(): int {
		$count = 0;
		self::each_site(
			static function () use ( &$count ): void {
				self::uninstall_site();
				++$count;
			}
		);
		update_network_option( null, 'perfvitals_cleaned', 1 );
		return $count;
	}

	/**
	 * Run a callback on every site of the network, 100 at a time (SPEC §14), switched to each site in turn.
	 *
	 * @param callable $action Called with no arguments on each site.
	 */
	private static function each_site( callable $action ): void {
		$offset = 0;
		do {
			$ids = get_sites(
				array(
					'number'  => 100,
					'offset'  => $offset,
					'fields'  => 'ids',
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				$action();
				restore_current_blog();
			}
			$offset += 100;
		} while ( ! empty( $ids ) );
	}

	/**
	 * Remove every job's schedule and any other event of ours.
	 */
	private static function unschedule_everything(): void {
		Jobs::unschedule_all();
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'perfvitals_' ) ) {
					wp_clear_scheduled_hook( $hook );
				}
			}
		}
	}

	/**
	 * Set the current site up when it never was, unless the network was cleaned. Costs no query when it is set up.
	 *
	 * @param bool $snapshot Whether to take the versions snapshot (not when an F5 hook is what set the site up).
	 */
	public static function ensure_site( bool $snapshot = true ): void {
		if ( false !== get_option( 'perfvitals_db_version', false ) ) {
			return;
		}
		if ( self::dormant() ) {
			return;
		}
		self::install( $snapshot );
	}

	/**
	 * A site created while the plugin is network-active gets set up once WordPress has made its tables.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function initialize_site( $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( self::dormant() || ! is_plugin_active_for_network( plugin_basename( PERFVITALS_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * A deleted site loses its tables and options whatever "Keep data" said: the site itself is gone.
	 *
	 * @param \WP_Site $site The site being deleted.
	 */
	public static function uninitialize_site( $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::uninstall_site( true );
		restore_current_blog();
	}

	/**
	 * Remove everything from the current site: scheduled jobs, options and, unless "Keep data" is set, both tables.
	 *
	 * @param bool $force_drop Drop the tables even when "Keep data" is set.
	 */
	public static function uninstall_site( bool $force_drop = false ): void {
		global $wpdb;
		$keep = (bool) get_option( 'perfvitals_keep_data', false );

		self::unschedule_everything();
		Jobs::forget_group();

		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( Jobs::LOCK_PREFIX ) . '%' ) ) as $lock ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			delete_option( $lock );
		}

		if ( $keep && ! $force_drop ) {
			return;
		}
		Events::uninstall();
		foreach ( array( 'daily', 'changes' ) as $which ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::table( $which ) ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The name is ours.
		}
	}

	/**
	 * Uninstall: this site, or on multisite every site, 100 at a time, then the network option.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		if ( ! get_network_option( null, 'perfvitals_cleaned' ) ) {
			self::each_site( static fn() => self::uninstall_site() );
		}
		delete_network_option( null, 'perfvitals_cleaned' );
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
	 *
	 * @param bool $snapshot Whether to take the versions snapshot when none is stored.
	 */
	public static function install( bool $snapshot = true ): void {
		$error = self::create_tables();

		add_option( 'perfvitals_measuring', '0', '', true );
		add_option( 'perfvitals_rate', 100, '', true );
		add_option( 'perfvitals_paused_day', '', '', true );
		add_option( 'perfvitals_secret', bin2hex( random_bytes( 16 ) ), '', true );
		add_option( 'perfvitals_wait_consent', '0', '', true );
		Saved::connected_flag(); // Makes the flag, so that admin screens find it in the autoloaded options.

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
		if ( $snapshot ) {
			Recorder::snapshot_if_missing();
		}

		Daily::schedule();
		if ( '1' === (string) get_option( 'perfvitals_measuring', '0' ) ) {
			PauseCheck::schedule();
		}
		if ( SummaryJob::on() ) {
			SummaryJob::schedule();
		}
		if ( CruxWeekly::on() && Saved::connected() ) {
			CruxWeekly::schedule();
		}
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
	 * Suggested privacy-policy text for the Privacy Policy Guide (SPEC §13). Admin requests only. The Google
	 * paragraph appears only once a key is saved: until then nothing is sent to Google.
	 */
	public static function privacy_text(): void {
		$html = '<p>' . esc_html__( 'This site measures how fast its pages load for visitors, using Performant Core Web Vitals Monitor.', 'performant-core-web-vitals-monitor' )
			. ' ' . esc_html__( "When measuring is on, a visitor's browser sends the site three loading times for the page it viewed, and whether the device is a phone or a desktop.", 'performant-core-web-vitals-monitor' )
			. ' ' . esc_html__( 'No cookie is set and nothing that identifies a visitor is stored: the site keeps only daily counts per page.', 'performant-core-web-vitals-monitor' )
			. ' ' . esc_html__( 'Nothing is sent to anyone else.', 'performant-core-web-vitals-monitor' ) . '</p>';

		if ( Saved::connected_flag() ) {
			$html .= '<p>' . esc_html__( "This site also asks Google's Chrome UX Report for Google's own speed figures for this site's address and, when the site owner asks, for single pages.", 'performant-core-web-vitals-monitor' )
				. ' ' . esc_html__( 'Google receives the site\'s or a page\'s address, never anything about its visitors.', 'performant-core-web-vitals-monitor' )
				. ' ' . esc_html__( "Google's privacy policy: https://policies.google.com/privacy", 'performant-core-web-vitals-monitor' ) . '</p>';
		}

		if ( '1' === (string) get_option( 'perfvitals_wait_consent', '0' ) ) {
			$html .= '<p>' . esc_html__( 'Loading times are sent only from pages where the visitor has agreed to be measured.', 'performant-core-web-vitals-monitor' ) . '</p>';
		}

		Privacy::register( __( 'Performant Core Web Vitals Monitor', 'performant-core-web-vitals-monitor' ), $html );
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
