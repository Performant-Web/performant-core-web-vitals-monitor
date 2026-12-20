<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfvitals_like  = '%' . $wpdb->esc_like( 'perfvitals' ) . '%';
$perfvitals_found = array();
$perfvitals_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfvitals_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfvitals_found[] = $where . ':' . $name;
	}
};

$perfvitals_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfvitals_sites as $perfvitals_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfvitals_site );
	}
	$perfvitals_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfvitals_like ) );
	$perfvitals_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfvitals_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfvitals_hooks ) {
		foreach ( array_keys( (array) $perfvitals_hooks ) as $perfvitals_hook ) {
			if ( false !== strpos( (string) $perfvitals_hook, 'perfvitals' ) ) {
				$perfvitals_found[] = 'cron:' . $perfvitals_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfvitals_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfvitals' ) . '%' ) );
	$perfvitals_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfvitals_groups ) ) ) ) {
		$perfvitals_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfvitals_groups} WHERE slug LIKE %s", $perfvitals_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfvitals_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfvitals_like ) );
}
$perfvitals_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfvitals_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfvitals*' ) as $perfvitals_path ) {
	$perfvitals_found[] = 'uploads:' . basename( (string) $perfvitals_path );
}

$perfvitals_found = array_values( array_unique( $perfvitals_found ) );
sort( $perfvitals_found );
echo wp_json_encode( $perfvitals_found );
