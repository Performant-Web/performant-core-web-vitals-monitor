<?php
/**
 * Must never 3: the plugin reads nothing that identifies a visitor.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Scans src/ outside src/Core/ for the server values and calls that identify a visitor.
 */
class SourceScanTest extends WP_UnitTestCase {

	public function test_no_visitor_identifying_reads() {
		$src      = dirname( __DIR__, 2 ) . '/src';
		$banned   = array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_USER_AGENT', 'HTTP_REFERER', '$_COOKIE', 'setcookie' );
		$found    = array();
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, RecursiveDirectoryIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			$path = $file->getPathname();
			if ( 'php' !== $file->getExtension() || str_contains( $path, DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR ) ) {
				continue;
			}
			$code = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test file.
			foreach ( $banned as $needle ) {
				if ( str_contains( $code, $needle ) ) {
					$found[] = $path . ': ' . $needle;
				}
			}
		}
		$this->assertSame( array(), $found );
	}
}
