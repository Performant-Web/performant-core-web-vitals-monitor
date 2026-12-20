<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFVITALS_VERSION' ) );
		$this->assertTrue( defined( 'PERFVITALS_FILE' ) );
		$this->assertTrue( defined( 'PERFVITALS_DIR' ) );
		$this->assertFileExists( PERFVITALS_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFVITALS_FILE, false, false );
		$this->assertSame( $data['Version'], PERFVITALS_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFVITALS_VERSION . "\n", (string) file_get_contents( PERFVITALS_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfvitals_loaded' ) );
	}
}
