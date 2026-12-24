<?php
/**
 * Test-only mu-plugin: the CrUX lab for Playwright (SPEC §12). tests/ never ships (.distignore).
 *
 * A spec copies this file into the tests site's wp-content/mu-plugins, sets the script with
 * `wp option update perfvitals_lab_crux '["quota","ok-origin"]' --format=json`, and afterwards
 * deletes the option, this file and wp-content/perfvitals-crux-calls.jsonl. While the option holds
 * a script, requests to chromeuxreport.googleapis.com are answered from it (the count of lines in
 * the calls file carries the call order across requests), and each call is written to the file as
 * one JSON object per line, as outbound-logger.php does. Without the option, nothing is answered.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a test-only log.

$perfvitals_crux_script = get_option( 'perfvitals_lab_crux' );
if ( is_string( $perfvitals_crux_script ) ) {
	$perfvitals_crux_script = json_decode( $perfvitals_crux_script, true );
}
if ( is_array( $perfvitals_crux_script ) && array() !== $perfvitals_crux_script ) {
	require_once WP_PLUGIN_DIR . '/performant-core-web-vitals-monitor/tests/fixtures/vitals/CruxLab.php';
	$perfvitals_crux_log = WP_CONTENT_DIR . '/perfvitals-crux-calls.jsonl';
	$perfvitals_crux_old = is_file( $perfvitals_crux_log ) ? substr_count( (string) file_get_contents( $perfvitals_crux_log ), "\n" ) : 0;
	CruxLab::use( $perfvitals_crux_script, $perfvitals_crux_old );
	CruxLab::install(
		static function ( array $call ) use ( $perfvitals_crux_log ): void {
			unset( $call['args'] );
			file_put_contents( $perfvitals_crux_log, wp_json_encode( $call ) . "\n", FILE_APPEND | LOCK_EX );
		}
	);
}
unset( $perfvitals_crux_script, $perfvitals_crux_log, $perfvitals_crux_old );
