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
			'test_failed'  => array( "Visitors' browsers can't reach the measurement address", 'src/Status.php' ),
			'no_visits'    => array( 'No visit has been measured since', 'src/Status.php' ),
			'paused'       => array( 'Measuring is paused until midnight', 'src/Status.php' ),
			'daily_stale'  => array( "The daily tidy-up hasn't run since", 'src/Status.php' ),
			'not_enough'   => array( 'Not enough visits yet', 'src/Buckets.php' ),
			'google_gone'  => array( 'Google no longer accepts the key.', 'src/Status.php' ),
			'google_diff'  => array( 'Google counts Chrome users over 28 days. This site counts every browser that can report a figure.', 'src/Admin/GoogleTab.php' ),
			'summary_fail' => array( 'The last summary could not be sent (', 'src/Admin/Overview.php' ),
			'summary_box'  => array( 'Email me a weekly summary', 'src/Admin/Overview.php' ),
			'summary_only' => array( 'Only when a figure got worse', 'src/Admin/Overview.php' ),
			'clear_button' => array( 'Clear measurements…', 'src/Admin/Clear.php' ),
			'crux_weekly'  => array( "Refresh the site's figures once a week", 'src/Admin/GoogleTab.php' ),
			'ttfb_name'    => array( 'Time to First Byte (TTFB)', 'src/Admin/Overview.php' ),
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

	/**
	 * The v0.3 FAQ entries are there, by their titles (issue #202).
	 */
	public function test_faq_has_the_v03_entries(): void {
		$readme = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( array(
			'= The last summary could not be sent (…) =',
			'= How do I clear the measurements? =',
			'= What are TTFB and FCP? =',
			'= Can it email me when something gets worse? =',
		) as $title ) {
			$this->assertStringContainsString( $title . "\n", $readme, "The FAQ has no entry \"$title\"." );
		}
		$this->assertStringContainsString( '`wp performant-vitals clear --yes`', $readme );
		$this->assertStringContainsString( 'six', self::section( $readme, '= Can I export the figures? =', '= ' ), 'The export entry names the six new columns.' );
	}

	/**
	 * External services names the weekly refresh and the summary email, both off until switched on (SPEC §13, issue #202).
	 */
	public function test_external_services_names_weekly_refresh_and_summary_email(): void {
		$readme  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$section = self::section( $readme, "== External services ==\n", "== Frequently Asked Questions ==\n" );
		$this->assertStringContainsString( "Refresh the site's figures once a week", $section );
		$this->assertStringContainsString( 'Sent from your server, only on the four actions above and, once you switch it on, the weekly refresh.', $section );
		$this->assertStringContainsString( '* Service: Weekly summary email (off until you switch it on)', $section );
		$this->assertStringContainsString( 'administration email address', $section );
		$this->assertStringContainsString( 'nothing is sent to us', $section );
		$this->assertStringNotContainsString( 'only on the four actions above.', $section, 'The old sentence leaves out the weekly refresh.' );
	}

	/**
	 * The Unreleased changelog describes the summary switch as on main, not as coming later (SPEC F14, issue #221).
	 */
	public function test_changelog_says_the_summary_switch_is_already_there(): void {
		$readme  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$section = self::section( $readme, "= Unreleased =\n", "= 0.1.0 =\n" );
		$this->assertStringNotContainsString( 'The switch itself comes in a later release.', $section, 'The switch shipped in #200.' );
		$this->assertStringContainsString( 'Email me a weekly summary', $section, 'The changelog quotes the box label.' );
		$this->assertStringContainsString( 'Only when a figure got worse', $section, 'The changelog quotes the worse-only box label.' );
	}

	/**
	 * The text from $start up to the next $end after it.
	 *
	 * @param string $text  The readme.
	 * @param string $start Where the part starts.
	 * @param string $end   What ends it.
	 */
	private static function section( string $text, string $start, string $end ): string {
		$from = strpos( $text, $start );
		if ( false === $from ) {
			return '';
		}
		$to = strpos( $text, $end, $from + strlen( $start ) );
		return false === $to ? substr( $text, $from ) : substr( $text, $from, $to - $from );
	}
}
