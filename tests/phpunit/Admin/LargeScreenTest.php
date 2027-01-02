<?php
/**
 * The screen's budget on scenario `large`: SPEC F8, §10.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Admin\Export;
use Performant\CoreWebVitalsMonitor\Admin\Overview;
use Performant\CoreWebVitalsMonitor\Admin\ChangesTab;
use Performant\CoreWebVitalsMonitor\Admin\PageChart;
use Performant\CoreWebVitalsMonitor\Admin\Report;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';

/**
 * Each tab, with its default filters and with Window 7 and Device Phones, makes 10 queries of ours or fewer;
 * so do the chart page (F9) and the Pages CSV (F10), which also writes nothing of ours.
 */
class LargeScreenTest extends WP_UnitTestCase {

	const BUDGET = 10;

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		update_option( 'perfvitals_measuring', '1' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		Lab::load_rows( array() ); // Leave no 180,000 rows behind for other classes.
		parent::tear_down();
	}

	/**
	 * The renders SPEC §10 budgets: each built tab, page 1 and 20 of Pages, and the two filters once each.
	 *
	 * @return array<string,array{0:callable,1:array<string,string>}>
	 */
	private function renders(): array {
		$overview  = array( Overview::class, 'html' );
		$templates = array( Report::class, 'templates_html' );
		$pages     = array( Report::class, 'pages_html' );
		$changes   = array( ChangesTab::class, 'html' );
		return array(
			'Overview'            => array( $overview, array() ),
			'Overview, window 7'  => array( $overview, array( 'window' => '7' ) ),
			'Overview, phones'    => array( $overview, array( 'device' => 'phone' ) ),
			'Templates'           => array( $templates, array() ),
			'Templates, window 7' => array( $templates, array( 'window' => '7' ) ),
			'Templates, phones'   => array( $templates, array( 'device' => 'phone' ) ),
			'Pages, page 1'       => array( $pages, array() ),
			'Pages, page 20'      => array( $pages, array( 'paged' => '20' ) ),
			'Pages, window 7'     => array( $pages, array( 'window' => '7' ) ),
			'Pages, phones'       => array( $pages, array( 'device' => 'phone' ) ),
			'Changes, page 1'     => array( $changes, array() ),
			'Changes, phones'     => array( $changes, array( 'device' => 'phone' ) ),
		);
	}

	/**
	 * Queries of ours in one render: not WordPress's lookups of the posts, terms and users named (SPEC §10).
	 *
	 * Counted through the `query` filter: wpdb keeps `$wpdb->queries` only when SAVEQUERIES is defined.
	 *
	 * @param callable             $render The tab's renderer.
	 * @param array<string,string> $get    Its filters.
	 * @return array{0:int,1:float,2:string} Queries of ours, milliseconds, the HTML.
	 */
	private function measure( callable $render, array $get ): array {
		$_GET    = $get;
		$callers = array();
		$count   = static function ( $sql ) use ( &$callers ) {
			$callers[] = (string) wp_debug_backtrace_summary(); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- The caller tells our queries from WordPress lookups (SPEC §10).
			return $sql;
		};
		add_filter( 'query', $count );
		$start = microtime( true );
		$html  = (string) $render();
		$ms    = ( microtime( true ) - $start ) * 1000;
		remove_filter( 'query', $count );
		$ours = array_filter( $callers, array( self::class, 'is_ours' ) );
		return array( count( $ours ), $ms, $html );
	}

	/**
	 * Whether a query's caller is ours rather than WordPress's lookup of a named post, term or user.
	 *
	 * @param string $caller The backtrace summary.
	 */
	public static function is_ours( string $caller ): bool {
		return 1 !== preg_match( '/get_post\b|get_instance|_prime_|get_term|get_userdata|get_user_by/', $caller );
	}

	public function test_each_tab_within_the_query_budget_on_large(): void {
		$start = microtime( true );
		Lab::load( 'large' );
		fwrite( STDERR, sprintf( "\n  large: loaded in %.1f s", microtime( true ) - $start ) );
		$over = array();
		foreach ( $this->renders() as $name => $render ) {
			list( $queries, $ms, $html ) = $this->measure( $render[0], $render[1] );
			fwrite( STDERR, sprintf( "\n  large: %-20s %2d queries of ours, %6.1f ms", $name, $queries, $ms ) );
			$this->assertNotSame( '', $html, $name );
			$this->assertGreaterThan( 0, $queries, $name . ': the count must see the render\'s queries.' );
			if ( str_starts_with( $name, 'Overview' ) ) {
				foreach ( array( 'ttfb', 'fcp' ) as $metric ) {
					$this->assertStringContainsString( Overview::TITLES[ $metric ], $html, $name . ': the card for ' . $metric . ' is missing.' );
				}
				$this->assertStringNotContainsString( 'Not enough visits yet', $html, $name . ': a card has too few visits.' );
			}
			if ( 'Pages, page 20' === $name ) {
				$this->assertStringContainsString( 'Page 20 of 20', $html );
			}
			if ( $queries > self::BUDGET ) {
				$over[] = $name . ': ' . $queries;
			}
		}
		$this->assertSame( array(), $over, 'Renders over the budget of ' . self::BUDGET . ' queries of ours.' );
	}

	/**
	 * The first page key in ORDER BY page_key ASC, with its template: the chart's page on scenario `large`.
	 *
	 * @return array{page_key:string,template:string}
	 */
	private function first_page(): array {
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT page_key, template FROM ' . Lifecycle::table( 'daily' ) . ' ORDER BY page_key ASC LIMIT 1', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The name is ours; a test reads it once.
		$this->assertIsArray( $row, 'Scenario large has no rows.' );
		return array(
			'page_key' => (string) $row['page_key'],
			'template' => (string) $row['template'],
		);
	}

	/**
	 * The chart page for one page, device all, makes 10 queries of ours or fewer (SPEC F9, §10).
	 */
	public function test_chart_page_within_the_query_budget_on_large(): void {
		Lab::load( 'large' );
		$page = $this->first_page();

		$render                      = static fn (): string => PageChart::html( $page['page_key'], $page['template'], 'all' );
		list( $queries, $ms, $html ) = $this->measure( $render, array() );
		fwrite( STDERR, sprintf( "\n  large: %-20s %2d queries of ours, %6.1f ms", 'Chart, one page', $queries, $ms ) );
		$this->assertStringContainsString( '<svg', $html, 'The chart must draw, not show an empty state.' );
		$this->assertSame( count( Buckets::PREFIXES ), substr_count( $html, 'class="perfvitals-line"' ), 'The chart must draw a series for each of the five metrics.' );
		$this->assertGreaterThan( 0, $queries, 'The count must see the render\'s queries.' );
		$this->assertLessThanOrEqual( self::BUDGET, $queries, 'The chart page is over the budget of ' . self::BUDGET . ' queries of ours.' );
	}

	/**
	 * The Pages CSV builds at most 1,000 rows, with 10 queries of ours or fewer and no write of ours (SPEC F10, §10).
	 */
	public function test_page_csv_within_the_budget_and_writes_nothing_on_large(): void {
		Lab::load( 'large' );
		$writes = array();
		$log    = static function ( $sql ) use ( &$writes ) {
			if ( false !== strpos( $sql, 'perfvitals_' ) && 1 === preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|ALTER|CREATE|DROP)\b/i', $sql ) ) {
				$writes[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $log );
		list( $queries, $ms, $text ) = $this->measure( static fn (): string => Export::body( 'page', 28, 'all' ), array() );
		remove_filter( 'query', $log );
		$rows = count( array_filter( explode( "\n", trim( $text ) ) ) ) - 1; // The header line is not a row.
		fwrite( STDERR, sprintf( "\n  large: %-20s %2d queries of ours, %6.1f ms, %d rows", 'Pages CSV', $queries, $ms, $rows ) );
		$this->assertGreaterThan( 0, $rows, 'The CSV must have rows.' );
		$this->assertLessThanOrEqual( 1000, $rows, 'The CSV is over 1,000 rows.' );
		$lines  = array_values( array_filter( explode( "\n", trim( $text ) ) ) );
		$header = str_getcsv( $lines[0], ',', '"', '' );
		$this->assertCount( 19, $header, 'The CSV header must have the 19 columns.' );
		$first = array_combine( $header, str_getcsv( $lines[1], ',', '"', '' ) );
		$this->assertNotSame( '', $first['ttfb_p75'], 'The first row has no TTFB figure.' );
		$this->assertNotSame( '', $first['fcp_p75'], 'The first row has no FCP figure.' );
		$this->assertLessThanOrEqual( self::BUDGET, $queries, 'The CSV is over the budget of ' . self::BUDGET . ' queries of ours.' );
		$this->assertSame( array(), $writes, 'The CSV must write nothing of ours.' );
	}
}
