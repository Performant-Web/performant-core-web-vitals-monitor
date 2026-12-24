<?php
/**
 * The screen's budget on scenario `large`: SPEC F8, §10.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

use Performant\CoreWebVitalsMonitor\Admin\Overview;
use Performant\CoreWebVitalsMonitor\Admin\ChangesTab;
use Performant\CoreWebVitalsMonitor\Admin\Report;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';

/**
 * Each tab, with its default filters and with Window 7 and Device Phones, makes 10 queries of ours or fewer.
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
			if ( 'Pages, page 20' === $name ) {
				$this->assertStringContainsString( 'Page 20 of 20', $html );
			}
			if ( $queries > self::BUDGET ) {
				$over[] = $name . ': ' . $queries;
			}
		}
		$this->assertSame( array(), $over, 'Renders over the budget of ' . self::BUDGET . ' queries of ours.' );
	}
}
