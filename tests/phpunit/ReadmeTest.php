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
			'google_gone' => array( 'Google no longer accepts the key.', 'src/Status.php' ),
			'google_diff' => array( 'Google counts Chrome users over 28 days. This site counts every browser that can report a figure.', 'src/Admin/GoogleTab.php' ),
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

	/**
	 * The External services section names the Chrome UX Report API with its data and links (SPEC §13, issues #106 and #115).
	 */
	public function test_external_services_names_chrome_ux_report_api(): void {
		$readme  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$start   = strpos( $readme, "== External services ==\n" );
		$end     = strpos( $readme, "== Frequently Asked Questions ==\n" );
		$section = substr( $readme, (int) $start, (int) $end - (int) $start );
		$this->assertNotFalse( $start, 'readme.txt has no External services section.' );
		$this->assertStringContainsString( 'chromeuxreport.googleapis.com', $section );
		$this->assertStringContainsString( '`wp performant-vitals google refresh`', $section );
		$this->assertStringContainsString(
			"* Service: Google Chrome UX Report API, https://chromeuxreport.googleapis.com\n",
			$section,
			'The Service line names the host the code calls (issue #115).'
		);
		$this->assertStringContainsString(
			'* [Google Terms of Service](https://policies.google.com/terms), [Google APIs Terms of Service](https://developers.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy), [Chrome UX Report API documentation](https://developer.chrome.com/docs/crux/api)' . "\n",
			$section,
			'The links line ends with the API documentation link (issue #115).'
		);
		$this->assertStringNotContainsString( 'sends nothing to any outside service by itself.', $readme, 'The old sentence is no longer true.' );
	}
}
