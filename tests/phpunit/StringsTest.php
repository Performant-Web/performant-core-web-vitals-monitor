<?php
/**
 * Must never 2: no string calls a change the cause.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use WP_UnitTestCase;

/**
 * Scans the plugin's source for words that name a cause.
 */
class StringsTest extends WP_UnitTestCase {

	const PATTERN = '/caused|because of|culprit|blame|responsible|slowed by/i';

	public function test_no_string_names_a_cause(): void {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/readme.txt' );
		foreach ( array( 'src', 'assets/src' ) as $dir ) {
			if ( ! is_dir( $root . '/' . $dir ) ) {
				continue;
			}
			$walk = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $walk as $file ) {
				if ( in_array( $file->getExtension(), array( 'php', 'js', 'jsx', 'ts', 'tsx' ), true ) ) {
					$files[] = $file->getPathname();
				}
			}
		}
		foreach ( $files as $file ) {
			if ( ! is_file( $file ) ) {
				continue;
			}
			foreach ( file( $file ) as $number => $line ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$this->assertSame( 0, preg_match( self::PATTERN, $line ), $file . ':' . ( $number + 1 ) . ' ' . trim( $line ) );
			}
		}
	}
}
