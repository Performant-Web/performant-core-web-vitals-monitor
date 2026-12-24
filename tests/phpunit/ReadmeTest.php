<?php
/**
 * The readme's FAQ quotes the status-header texts verbatim (design-guidance 15, SPEC F8, issue #73).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use WP_UnitTestCase;

/**
 * Keeps readme.txt's FAQ in step with the screen's texts.
 */
class ReadmeTest extends WP_UnitTestCase {

	/**
	 * Each text up to its first placeholder, as the FAQ question quotes it, and the file that owns it.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function quoted_texts(): array {
		return array(
			'test_failed' => array( "Visitors' browsers can't reach the measurement address", 'src/Status.php' ),
			'no_visits'   => array( 'No visit has been measured since', 'src/Status.php' ),
			'paused'      => array( 'Measuring is paused until midnight', 'src/Status.php' ),
			'daily_stale' => array( "The daily tidy-up hasn't run since", 'src/Status.php' ),
			'not_enough'  => array( 'Not enough visits yet', 'src/Buckets.php' ),
		);
	}

	/**
	 * Every quoted text is in its source file and, verbatim, in the readme.
	 */
	public function test_faq_quotes_each_status_text_verbatim(): void {
		$root   = dirname( __DIR__, 2 );
		$readme = (string) file_get_contents( $root . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( self::quoted_texts() as $code => $pair ) {
			list( $text, $source ) = $pair;
			$code_text             = (string) file_get_contents( $root . '/' . $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$this->assertStringContainsString( $text, $code_text, "$code: $source no longer has the text; update the readme too." );
			$this->assertStringContainsString( $text, $readme, "$code: readme.txt does not quote the text verbatim." );
		}
	}

	/**
	 * The FAQ section exists and sits before the changelog.
	 */
	public function test_readme_has_faq_section_before_changelog(): void {
		$readme = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$faq    = strpos( $readme, "== Frequently Asked Questions ==\n" );
		$log    = strpos( $readme, "== Changelog ==\n" );
		$this->assertNotFalse( $faq, 'readme.txt has no FAQ section.' );
		$this->assertNotFalse( $log, 'readme.txt has no changelog.' );
		$this->assertLessThan( $log, $faq );
	}
}
