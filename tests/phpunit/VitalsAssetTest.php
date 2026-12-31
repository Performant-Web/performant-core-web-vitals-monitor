<?php
/**
 * The built measuring script: its size and its named source (SPEC F1, §15.1, Must never 9).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Reads two files of the plugin.
 */
class VitalsAssetTest extends TestCase {

	public function test_built_script_is_4096_bytes_gzipped_or_less() {
		$file = dirname( __DIR__, 2 ) . '/assets/vitals.js';
		$this->assertFileExists( $file );
		$size = strlen( (string) gzencode( (string) file_get_contents( $file ), 9 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own files.
		fwrite( STDERR, "\nassets/vitals.js: {$size} bytes gzipped\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertLessThanOrEqual( 4096, $size );
	}

	public function test_source_names_the_pinned_library_and_its_licence() {
		$root    = dirname( __DIR__, 2 );
		$package = json_decode( (string) file_get_contents( $root . '/package.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own files.
		$version = $package['dependencies']['web-vitals'] ?? '';
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $version, 'Pinned exactly, no range.' );
		$source = (string) file_get_contents( $root . '/assets/src/vitals.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own files.
		$this->assertStringContainsString( 'web-vitals ' . $version, $source );
		$this->assertStringContainsString( 'Apache-2.0', $source );
	}

	public function test_source_measures_ttfb_and_fcp_into_b_and_f() {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/src/vitals.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own files.
		$this->assertStringContainsString( 'onTTFB', $source );
		$this->assertStringContainsString( 'onFCP', $source );
		$this->assertStringContainsString( 'values.b =', $source );
		$this->assertStringContainsString( 'values.f =', $source );
	}
}
