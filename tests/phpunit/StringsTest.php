<?php
/**
 * Must never 2: no string calls a change the cause.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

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

	public function test_the_summary_email_names_no_cause(): void {
		\Performant\CoreWebVitalsMonitor\Lifecycle::install();
		\Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab::load_rows(
			array(
				'daily'   => array(
					array( 'days_ago' => 10, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 70 ) ),
					array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l6' => 70 ) ),
				),
				'changes' => array(
					array( 'days_ago' => 2, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'shop/shop.php', 'name' => 'Shop', 'from_text' => '1.0', 'to_text' => '2.0' ),
				),
			)
		);
		$email = \Performant\CoreWebVitalsMonitor\Summary::build( new \DateTimeImmutable( 'today', wp_timezone() ) );
		$this->assertSame( 0, preg_match( self::PATTERN, $email['subject'] . "\n" . $email['body'] ) );
	}
}
