<?php
/**
 * The screen's Overview and set-up: SPEC F8.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

use Performant\CoreWebVitalsMonitor\Admin\Overview;
use Performant\CoreWebVitalsMonitor\Admin\ChangesTab;
use Performant\CoreWebVitalsMonitor\Admin\Report;
use Performant\CoreWebVitalsMonitor\Admin\Screen;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Store;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Server-rendered pieces.
 */
class ScreenTest extends WP_UnitTestCase {

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function overview( string $scenario, array $get = array() ): string {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( $scenario );
		$_GET = $get;
		return Overview::html();
	}

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		update_option( 'perfvitals_measuring', '0' );
	}

	public function test_empty_table_shows_first_text_and_switch() {
		$html = Screen::switch_html();
		$this->assertStringContainsString( 'Nothing is measured yet.', $html );
		$this->assertStringContainsString( 'Measure real visitors', $html );
	}

	public function test_with_a_row_says_measuring_is_off() {
		Store::add_sample( gmdate( 'Y-m-d' ), 'home', 'front', 'phone', array( 'l' => 1 ) );
		$html = Screen::switch_html();
		$this->assertSame( 1, Store::count_rows() );
		$this->assertStringContainsString( 'Measuring is off.', $html );
		$this->assertStringNotContainsString( 'Nothing is measured yet.', $html );
	}

	public function test_a_visit_clears_a_table_error() {
		Lifecycle::update_state( array( 'table_error' => 'boom' ) );
		Screen::prepare();
		$this->assertArrayNotHasKey( 'table_error', Lifecycle::state() );
	}

	public function test_site_20_cards() {
		$html = $this->overview( 'site-20' );
		$this->assertStringContainsString( '2.4 s', $html );
		$this->assertStringContainsString( 'Good', $html );
		$this->assertStringContainsString( 'from 20 measured visits', $html );
		$this->assertStringContainsString( 'Good 80%, Needs improvement 20%, Poor 0%', $html );
		$this->assertStringContainsString( 'Not enough visits yet (0 of 20)', $html );
		$this->assertStringContainsString( '0.01', $html );
		$this->assertSame( 5, substr_count( $html, 'class="perfvitals-card"' ) );
		$this->assertStringContainsString( 'Time to First Byte (TTFB)', $html );
		$this->assertStringContainsString( 'First Contentful Paint (FCP)', $html );
		$this->assertStringContainsString( 'Also measured: they help explain a slow LCP.', $html );
	}

	public function test_ttfb_thin_card_and_table_columns() {
		Lab::load_rows(
			array(
				'daily' => array(
					array(
						'days_ago' => 3,
						'page_key' => 'post:1',
						'template' => 'single:post',
						'device'   => 'phone',
						'counts'   => array( 'b3' => 19 ),
					),
				),
			)
		);
		$_GET = array();
		$this->assertStringContainsString( 'Not enough visits yet (19 of 20)', Overview::html() );
		$this->assertMatchesRegularExpression( '/CLS<\/th><th[^>]*>TTFB<\/th><th[^>]*>FCP<\/th>/', Report::templates_html() );
		$this->assertMatchesRegularExpression( '/CLS<\/th><th[^>]*>TTFB<\/th><th[^>]*>FCP<\/th>/', Report::pages_html() );
	}

	public function test_flag_worse_and_thin() {
		$html = $this->overview( 'flag-worse' );
		$this->assertStringContainsString( '1.9 s → 3.4 s', $html );
		$this->assertStringContainsString( 'Got worse', $html );
		// A thin current window shows the Must never 7 text and no flag (F4); an unknown flag shows a dash.
		$thin = $this->overview( 'flag-thin' );
		$this->assertStringContainsString( 'Not enough visits yet (19 of 20)', $thin );
		$this->assertStringNotContainsString( 'Got worse', $thin );
		Lab::load_rows(
			array(
				'daily' => array(
					array( 'days_ago' => 40, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'views' => 19, 'counts' => array( 'l3' => 19 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
					array( 'days_ago' => 5, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'views' => 20, 'counts' => array( 'l6' => 20 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				),
			)
		);
		$this->assertStringContainsString( '<p>—</p>', Overview::html() );
	}

	public function test_filters_fall_back() {
		$_GET = array(
			'window' => '5',
			'device' => 'tablet',
		);
		$this->assertSame( 28, Overview::window() );
		$this->assertSame( 'all', Overview::device() );
		$html = $this->overview( 'site-20', array( 'device' => 'desktop' ) );
		$this->assertSame( 10, substr_count( $html, 'Not enough visits yet (0 of 20)' ) ); // Five cards and five chart labels.
	}

	public function test_empty_states() {
		$none = $this->overview( 'site-20' );
		$this->assertStringContainsString( 'perfvitals-card', $none );
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		$this->assertStringNotContainsString( 'perfvitals-card', Overview::html() );
		update_option( 'perfvitals_measuring', '1' );
		$html = Overview::html();
		$this->assertStringContainsString( 'Waiting for the first visits.', $html );
		$this->assertStringNotContainsString( 'perfvitals-card', $html );
		update_option( 'perfvitals_measuring', '0' );
		Lab::load_rows(
			array(
				'daily' => array(
					array(
						'days_ago' => 10,
						'page_key' => 'home',
						'template' => 'home',
						'device'   => 'phone',
						'views'    => 25,
						'counts'   => array( 'l3' => 25 ),
					),
				),
			)
		);
		$_GET = array( 'window' => '7' );
		$this->assertStringContainsString( 'Measuring is off.', Screen::switch_html() );
		$this->assertSame( 10, substr_count( Overview::html(), 'Not enough visits yet (0 of 20)' ) ); // Five cards and five chart labels.
	}

	public function test_overview_query_budget() {
		global $wpdb;
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'site-20' );
		$before = $wpdb->num_queries;
		Overview::html();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}

	private function templates( string $scenario, array $get = array() ): string {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( $scenario );
		$_GET = $get;
		return Report::templates_html();
	}

	public function test_templates_flags() {
		$html = $this->templates( 'flag-worse' );
		$this->assertStringContainsString( '1.9 s → 3.4 s', $html );
		$this->assertStringContainsString( 'Got worse', $html );
		$thin = $this->templates( 'flag-thin' );
		$this->assertStringContainsString( 'Not enough visits yet (19 of 20)', $thin );
		$this->assertStringContainsString( '—', $thin );
		$same = $this->templates( 'flag-same' );
		$this->assertStringContainsString( '4.5 s → 7.0 s', $same );
		$this->assertStringNotContainsString( 'Got worse', $same );
		$this->assertStringNotContainsString( 'Improved', $same );
	}

	public function test_templates_order() {
		$html = $this->templates( 'order' );
		$a    = strpos( $html, 'single:page' );
		$b    = strpos( $html, 'single:post' );
		$c    = strpos( $html, '<code>home</code>' );
		$this->assertTrue( $a < $b && $b < $c );
	}

	public function test_template_label_and_link() {
		$html = $this->templates( 'order', array( 'window' => '7', 'device' => 'phone' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertStringContainsString( '>Page</a><br><code>single:page</code>', $html );
		$this->assertStringContainsString( 'tab=pages&#038;template=single:page&#038;window=7&#038;device=phone', $html );
		Lab::load_rows(
			array(
				'daily' => array(
					array( 'days_ago' => 3, 'page_key' => 'x:1', 'template' => 'single:gone', 'device' => 'phone', 'views' => 5, 'counts' => array( 'l2' => 5 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				),
			)
		);
		$this->assertStringContainsString( '>single:gone</a>', Report::templates_html() );
	}

	public function test_templates_empty_states() {
		$html = $this->templates( 'order', array( 'device' => 'desktop' ) );
		$this->assertStringContainsString( 'Nothing was measured for this period, device and filter.', $html );
		$this->assertSame( 1, substr_count( $html, '<tr><td colspan' ) );
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
		$html = Report::templates_html();
		$this->assertStringContainsString( 'Nothing is measured yet.', $html );
		$this->assertStringContainsString( 'Go to the Overview', $html );
		$this->assertStringNotContainsString( '<table', $html );
		update_option( 'perfvitals_measuring', '1' );
		$this->assertStringContainsString( 'Waiting for the first visits.', Report::templates_html() );
		Lab::load( 'order' );
		$this->assertStringNotContainsString( 'Measuring is off.', Report::templates_html() );
		update_option( 'perfvitals_measuring', '0' );
		$this->assertStringContainsString( 'Measuring is off.', Report::templates_html() );
	}

	public function test_templates_query_budget() {
		global $wpdb;
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'order' );
		$before = $wpdb->num_queries;
		Report::templates_html();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}

	private function pages( string $scenario, array $get = array() ): string {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( $scenario );
		$_GET = $get;
		return Report::pages_html();
	}

	private function rows_in( string $html ): int {
		return substr_count( $html, '<tr><td' );
	}

	public function test_pages_paging_and_filters() {
		$html = $this->pages( 'pages-1200' );
		$this->assertSame( 50, $this->rows_in( $html ) );
		$this->assertStringContainsString( 'Page 1 of 20 (1,000 pages in all)', $html );
		$_GET = array( 'template' => 'single:page' );
		$html = Report::pages_html();
		$this->assertStringContainsString( 'Page 1 of 4 (200 pages in all)', $html );
		$_GET = array( 'orderby' => 'visits', 'paged' => '99' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertStringContainsString( 'Page 20 of 20', Report::pages_html() );
		$_GET = array( 'orderby' => 'visits' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertStringContainsString( '2,000', Report::pages_html() );
		$_GET = array( 'rating' => 'poor' );
		$this->assertStringContainsString( 'Nothing was measured for this period, device and filter.', Report::pages_html() );
		$_GET = array( 'rating' => 'none' );
		$this->assertStringContainsString( '1,000 pages in all', Report::pages_html() );
	}

	public function test_pages_names_and_actions() {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		$live  = self::factory()->post->create( array( 'post_title' => 'Live one' ) );
		$draft = self::factory()->post->create( array( 'post_title' => 'Hidden one', 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$day   = static fn ( string $key, string $template ): array => array( 'days_ago' => 2, 'page_key' => $key, 'template' => $template, 'device' => 'phone', 'views' => 30, 'counts' => array( 'l2' => 30 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		Lab::load_rows( array( 'daily' => array( $day( 'post:' . $live, 'single:post' ), $day( 'post:' . $draft, 'single:post' ), $day( 'post:77777', 'single:post' ), $day( 'other', 'single:post' ), $day( 'date', 'date' ) ) ) );
		$html  = Report::pages_html();
		$this->assertStringContainsString( '(deleted) post:77777', $html );
		$this->assertStringContainsString( '(unpublished) Hidden one', $html );
		$this->assertStringContainsString( 'Other pages (Post)', $html );
		$this->assertStringContainsString( 'Date archives', $html );
		$this->assertSame( 1, substr_count( $html, 'View page' ) );
		$link = get_permalink( $live );
		$this->assertStringContainsString( 'href="' . esc_url( Report::PSI_URL . rawurlencode( $link ) ) . '"', $html );
		$this->assertStringContainsString( 'href="' . esc_url( $link ) . '"', $html );
	}

	public function test_pages_device_and_window() {
		$html = $this->pages( 'pages-1200', array( 'device' => 'desktop' ) );
		$this->assertStringContainsString( 'Nothing was measured for this period, device and filter.', $html );
		$this->assertStringContainsString( 'Page 1 of 20', $this->pages( 'pages-1200', array( 'device' => 'phone' ) ) );
		$old = $this->pages( 'pages-1200', array( 'window' => '7' ) );
		$this->assertStringContainsString( 'Page 1 of 20', $old );
		Lab::load_rows( array( 'daily' => array( array( 'days_ago' => 10, 'page_key' => 'home', 'template' => 'home', 'device' => 'phone', 'views' => 25, 'counts' => array( 'l3' => 25 ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$_GET = array( 'window' => '7' );
		$html = Report::pages_html();
		$this->assertStringContainsString( 'Nothing was measured for this period, device and filter.', $html );
		$this->assertSame( 1, substr_count( $html, '<tr><td colspan' ) );
	}

	public function test_pages_query_budget() {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'pages-1200' );
		// Counted through the `query` filter: wpdb keeps `$wpdb->queries` only when SAVEQUERIES is defined.
		$callers = array();
		$count   = static function ( $sql ) use ( &$callers ) {
			$callers[] = (string) wp_debug_backtrace_summary(); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- The caller tells our queries from WordPress lookups (SPEC §10).
			return $sql;
		};
		add_filter( 'query', $count );
		Report::pages_html();
		remove_filter( 'query', $count );
		// Queries of ours: not WordPress's lookups of the posts, terms and users named (SPEC §10).
		$ours = array_filter(
			$callers,
			static fn ( string $caller ): bool => 1 !== preg_match( '/get_post\b|get_instance|_prime_|get_term|get_userdata|get_user_by/', $caller )
		);
		$this->assertNotEmpty( $ours );
		$this->assertLessThanOrEqual( 10, count( $ours ) );
	}

	private function changes( string $scenario, array $get = array() ): string {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( $scenario );
		$_GET = $get;
		return ChangesTab::html();
	}

	public function test_changes_tab_shows_the_comparison() {
		$html = $this->changes( 'change-worse' );
		$this->assertStringContainsString( 'Worse after: LCP 1.9 s → 3.4 s', $html );
		$this->assertStringContainsString( 'Measured in the 7 days before and the 7 days after.', $html );
		$this->assertStringContainsString( 'Post: LCP 1.9 s → 3.4 s, got worse', $html );
		$this->assertStringContainsString( 'By template', $html );
		$this->assertStringNotContainsString( 'Window', Overview::filters_html( 'changes', '', false ) );
	}

	public function test_changes_tab_device_filter() {
		$all     = $this->changes( 'change-worse' );
		$phones  = $this->changes( 'change-worse', array( 'device' => 'phone' ) );
		$desktop = $this->changes( 'change-worse', array( 'device' => 'desktop' ) );
		$this->assertStringContainsString( 'Worse after: LCP 1.9 s → 3.4 s', $all );
		$this->assertStringContainsString( 'Worse after: LCP 1.9 s → 3.4 s', $phones );
		// The fixture has phone visits only, so the desktop filter must not find the change.
		$this->assertStringNotContainsString( 'Worse after', $desktop );
	}

	public function test_changes_tab_empty_state_and_escaping() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		$_GET = array();
		$html = ChangesTab::html();
		$this->assertStringContainsString( 'No changes recorded yet. Updates, activations, deactivations and theme switches are listed here from', $html );
		$this->assertStringContainsString( 'name="text"', $html );
		// A plugin name with markup must reach the page escaped, so the test fails if esc_html() goes.
		Log::add(
			array(
				'happened'  => gmdate( 'Y-m-d H:i:s' ),
				'day'       => gmdate( 'Y-m-d' ),
				'kind'      => 'updated',
				'subject'   => 'plugin',
				'slug'      => 'x/x.php',
				'name'      => '<script>alert(1)</script> & Tom',
				'from_text' => '1.0',
				'to_text'   => '2.0',
			)
		);
		$html = ChangesTab::html();
		$this->assertStringNotContainsString( '<script>alert(1)', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt; &amp; Tom updated 1.0 → 2.0', $html );
		Log::add_note( gmdate( 'Y-m-d' ), '<b>bold</b> & more' );
		$html = ChangesTab::html();
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'Note: bold &amp; more', $html );
		$this->assertStringContainsString( 'Delete', $html );
	}

	public function test_changes_tab_paging_and_budget() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		$today = new \DateTimeImmutable( Sampling::today(), wp_timezone() );
		for ( $i = 1; $i <= 25; $i++ ) {
			$day = $today->modify( "-{$i} days" );
			Log::add(
				array(
					'happened' => $day->setTime( 12, 0 )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
					'day'      => $day->format( 'Y-m-d' ),
					'kind'     => 'updated',
					'subject'  => 'plugin',
					'slug'     => 'p' . $i,
					'name'     => 'Plugin' . $i . 'x',
				)
			);
		}
		$_GET   = array();
		$before = $wpdb->num_queries;
		$page1  = ChangesTab::html();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertSame( 20, substr_count( $page1, '<h2>' ) );
		$this->assertStringContainsString( 'Plugin1x', $page1 );
		$this->assertStringNotContainsString( 'Plugin21x', $page1 );
		$_GET  = array( 'paged' => '2' );
		$page2 = ChangesTab::html();
		$this->assertSame( 5, substr_count( $page2, '<h2>' ) );
		$this->assertStringContainsString( 'Plugin25x', $page2 );
		// Out of range: the last page shows its days, not the "no changes at all" text.
		$_GET  = array( 'paged' => '3' );
		$page3 = ChangesTab::html();
		$this->assertStringNotContainsString( 'No changes recorded yet', $page3 );
		$this->assertSame( 5, substr_count( $page3, '<h2>' ) );
		$this->assertStringContainsString( 'Plugin25x', $page3 );
	}

	public function test_note_handlers_refuse_a_subscriber_and_bad_nonce() {
		global $wpdb;
		$count = static fn (): int => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'TRUNCATE TABLE ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		$_POST = array( // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'date' => gmdate( 'Y-m-d' ),
			'text' => 'a note',
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( array( 'post_note', 'post_note_delete' ) as $handler ) {
			try {
				ChangesTab::$handler();
				$this->fail( 'A subscriber got through.' );
			} catch ( \WPDieException $e ) {
				$this->assertStringContainsString( 'not allowed', $e->getMessage() );
			}
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->expectException( \WPDieException::class );
		try {
			ChangesTab::post_note();
		} finally {
			$this->assertSame( 0, $count() );
			$_POST = array();
		}
	}

	private function post_measuring_with( array $post ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST    = $post + array( '_wpnonce' => wp_create_nonce( 'perfvitals_measuring' ) );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$hook     = static function ( $location ) {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput
		};
		add_filter( 'wp_redirect', $hook );
		try {
			Screen::post_measuring();
			$this->fail( 'No redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'page=', $e->getMessage() );
		}
		remove_filter( 'wp_redirect', $hook );
		$_POST    = array();
		$_REQUEST = array();
	}

	public function test_post_measuring_stores_wait_consent() {
		$this->post_measuring_with( array( 'on' => '1', 'wait_consent' => '1' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( '1', get_option( 'perfvitals_wait_consent' ) );
		$this->post_measuring_with( array( 'on' => '1' ) );
		$this->assertSame( '0', get_option( 'perfvitals_wait_consent' ) );
	}

	public function test_checkbox_and_text_under_the_switch() {
		$html = Screen::switch_html();
		$this->assertStringContainsString( 'Wait for the visitor', $html );
		$this->assertStringContainsString( 'consent before sending', $html );
		$this->assertStringContainsString( 'Pages where it is not set send nothing', $html );
	}

	public function test_summary_checkboxes_under_the_switch() {
		update_option( 'admin_email', 'owner@example.org' );
		$html = Screen::switch_html();
		$this->assertStringContainsString( 'Email me a weekly summary', $html );
		$this->assertStringContainsString( 'Once a week, to owner@example.org:', $html );
		$this->assertStringContainsString( 'It holds no visitor data.', $html );
		$this->assertStringNotContainsString( 'Only when a figure got worse', $html );
		$this->assertLessThan( strpos( $html, 'Email me a weekly summary' ), strpos( $html, 'consent before sending' ) );

		update_option( 'perfvitals_summary', '1', false );
		$html = Screen::switch_html();
		$this->assertStringContainsString( 'Only when a figure got worse', $html );
		$this->assertStringContainsString( 'Skip the weeks where nothing got worse.', $html );
		$this->assertStringNotContainsString( 'could not be sent', $html );
	}

	public function test_summary_failed_line() {
		update_option( 'perfvitals_summary', '1', false );
		Lifecycle::update_state( array( 'summary_failed_at' => strtotime( '2026-12-28 08:00:00' ) ) );
		$this->assertStringContainsString( 'The last summary could not be sent (', Screen::switch_html() );
		$this->assertStringContainsString( 'Check that this site can send email.', Screen::switch_html() );
		Lifecycle::update_state( array( 'summary_failed_at' => null ) );
		$this->assertStringNotContainsString( 'could not be sent', Screen::switch_html() );
	}

	public function test_post_settings_saves_the_summary_and_leaves_keep_data() {
		update_option( 'perfvitals_keep_data', '1', false );
		$this->post_settings_with( array( 'form' => 'summary', 'summary' => '1', 'summary_worse_only' => '1' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( '1', get_option( 'perfvitals_summary' ) );
		$this->assertSame( '1', get_option( 'perfvitals_summary_worse_only' ) );
		$this->assertSame( '1', get_option( 'perfvitals_keep_data' ) );
		$this->assertNotNull( \Performant\CoreWebVitalsMonitor\Core\Jobs::status( 'summary' )['scheduled'] );
		$this->post_settings_with( array( 'form' => 'summary' ) );
		$this->assertSame( '0', get_option( 'perfvitals_summary' ) );
		$this->assertSame( '1', get_option( 'perfvitals_summary_worse_only' ) );
		$this->assertNull( \Performant\CoreWebVitalsMonitor\Core\Jobs::status( 'summary' )['scheduled'] );
		$this->assertSame( '1', get_option( 'perfvitals_keep_data' ) );
		$this->post_settings_with( array( 'form' => 'summary', 'summary' => '1' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( '0', get_option( 'perfvitals_summary_worse_only' ) );
	}

	/**
	 * Run the settings form as an administrator and catch the redirect.
	 *
	 * @param array<string,string> $post The form fields.
	 */
	private function post_settings_with( array $post ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST    = $post + array( '_wpnonce' => wp_create_nonce( 'perfvitals_settings' ) );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$hook     = static function ( $location ) {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput
		};
		add_filter( 'wp_redirect', $hook );
		try {
			Screen::post_settings();
			$this->fail( 'No redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'page=', $e->getMessage() );
		}
		remove_filter( 'wp_redirect', $hook );
		$_POST    = array();
		$_REQUEST = array();
	}

	public function test_nothing_since_consent_line() {
		$line = 'Nothing has been measured since you switched on Wait for consent';
		update_option( 'perfvitals_wait_consent', '1', true );
		update_option( 'perfvitals_measuring', '1' );
		Lifecycle::update_state( array( 'measuring_since' => time() - 25 * HOUR_IN_SECONDS ) );
		$this->assertStringContainsString( $line, Screen::switch_html() );
		Store::add_sample( gmdate( 'Y-m-d' ), 'home', 'front', 'phone', array( 'l' => 1 ) );
		$this->assertStringNotContainsString( $line, Screen::switch_html() );
	}

	public function test_a_201_character_note_stores_nothing() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST    = array(
			'date'     => gmdate( 'Y-m-d' ),
			'text'     => str_repeat( 'a', 201 ),
			'_wpnonce' => wp_create_nonce( 'perfvitals_note' ),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
		);
		try {
			ChangesTab::post_note();
			$this->fail( 'No redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'perfvitals_msg=perfvitals_note_length', $e->getMessage() );
		}
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'changes' ) ) ); // phpcs:ignore WordPress.DB
		$_POST    = array();
		$_REQUEST = array();
	}

	public function test_every_tab_footer_links_to_diagnostics_without_building_it() {
		global $wpdb;
		foreach ( array_keys( Screen::tabs() ) as $tab ) {
			$_GET = array( 'tab' => $tab );
			$html = Screen::keep_data_html();
			$this->assertStringContainsString( 'view=diagnostics', $html );
			$this->assertStringContainsString( 'tab=' . $tab, $html );
		}
		$before = $wpdb->num_queries;
		Screen::keep_data_html();
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_diagnostics_view_has_a_labelled_read_only_textarea() {
		$html = Screen::diagnostics_html();
		$this->assertStringContainsString( '<label for="perfvitals-diagnostics">Diagnostics</label>', $html );
		$this->assertMatchesRegularExpression( '/<textarea[^>]*readonly[^>]*rows="20"|<textarea[^>]*rows="20"[^>]*readonly/', $html );
		$this->assertStringContainsString( 'aria-describedby="perfvitals-diagnostics-help"', $html );
	}

	public function test_a_subscriber_gets_403() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		$_GET = array(
			'tab'  => 'overview',
			'view' => 'diagnostics',
		);
		$this->expectExceptionMessage( '403' );
		Screen::render();
	}

	public function test_pages_row_has_a_chart_link_even_for_a_deleted_post() {
		$html = $this->pages( 'page-chart' );
		$this->assertStringContainsString( 'chart=post%3A5', $html );
		$this->assertStringContainsString( 'template=single%3Apost', $html );
		wp_delete_post( 5, true );
		$this->assertStringContainsString( 'chart=post%3A5', Report::pages_html() );
	}

	public function test_chart_argument_shows_the_page_chart_instead_of_the_table() {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'page-chart' );
		$_GET = array(
			'tab'      => 'pages',
			'chart'    => 'post:5',
			'template' => 'single:post',
		);
		$html = Report::pages_html();
		$this->assertStringContainsString( 'Back to the Pages list', $html );
		$this->assertStringNotContainsString( '<table', $html );
	}

	public function test_a_subscriber_gets_403_on_the_chart() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		$_GET = array(
			'tab'      => 'pages',
			'chart'    => 'post:5',
			'template' => 'single:post',
		);
		$this->expectExceptionMessage( '403' );
		Screen::render();
	}

	/**
	 * POST to the clear handler and return where it redirected, or the HTTP status it died with.
	 *
	 * @param array<string,string> $post  The form.
	 * @param string               $role  The user's role.
	 * @param bool                 $nonce Whether to send a good nonce.
	 */
	private function post_clear_with( array $post, string $role = 'administrator', bool $nonce = true ): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$_POST    = $post + array( '_wpnonce' => $nonce ? wp_create_nonce( 'perfvitals_clear' ) : 'wrong' );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$redirect = static function ( $location ) {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput
		};
		add_filter( 'wp_redirect', $redirect );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		try {
			Screen::post_clear();
			return 'no answer';
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $redirect );
			remove_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
			$_POST    = array();
			$_REQUEST = array();
		}
	}

	public function test_clear_empties_the_measurements_and_keeps_the_rest() {
		global $wpdb;
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'site-20' );
		Log::add_note( gmdate( 'Y-m-d' ), 'a note' );
		update_option( 'perfvitals_measuring', '1' );
		update_option( 'perfvitals_crux_pages', array( 'saved' => 'figure' ) );
		Lifecycle::update_state( array( 'rowcap_deleted' => 5 ) );
		$changes = static fn (): array => $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( 'changes' ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$before  = $changes();
		$rows    = Store::count_rows();
		$this->assertGreaterThan( 0, $rows );
		$this->assertNotSame( '', Screen::clear_button_html() );

		$this->assertSame( '400', $this->post_clear_with( array() ) );
		$this->assertSame( $rows, Store::count_rows() );
		$this->assertSame( '403', $this->post_clear_with( array( 'confirm' => '1' ), 'administrator', false ) );
		$this->assertSame( '403', $this->post_clear_with( array( 'confirm' => '1' ), 'subscriber' ) );
		$this->assertSame( $rows, Store::count_rows() );

		$location = $this->post_clear_with( array( 'confirm' => '1' ) );
		$this->assertStringContainsString( 'perfvitals_clear=done', $location );
		$this->assertStringContainsString( 'tab=overview', $location );
		$this->assertSame( 0, Store::count_rows() );
		$this->assertSame( $before, $changes() );
		$this->assertSame( '1', get_option( 'perfvitals_measuring' ) );
		$this->assertSame( array( 'saved' => 'figure' ), get_option( 'perfvitals_crux_pages' ) );
		$state = Lifecycle::state();
		$this->assertArrayNotHasKey( 'rowcap_deleted', $state );
		$this->assertGreaterThan( time() - 60, $state['cleared_at'] );
		$event = Events::recent( 1, 'event' )[0];
		$this->assertSame( array( 'measurements_cleared', $rows ), array( $event['type'], $event['data']['rows'] ) );

		$this->assertSame( '', Screen::clear_button_html() );
		$this->assertStringContainsString( 'perfvitals_clear=none', $this->post_clear_with( array( 'confirm' => '1' ) ) );
		$_GET = array( 'perfvitals_clear' => 'done' );
		$this->assertStringContainsString( 'Measurements cleared.', Screen::clear_notice_html() );
	}

	public function test_clear_confirm_step_names_the_row_count() {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'site-20' );
		$_GET = array( 'tab' => 'pages' );
		$this->assertSame( '', Screen::clear_confirm_html() );
		$this->assertStringContainsString( 'confirm_clear=1', Screen::clear_button_html() );
		$this->assertStringContainsString( 'tab=pages', Screen::clear_button_html() );
		$_GET = array(
			'tab'           => 'pages',
			'confirm_clear' => '1',
		);
		$html = Screen::clear_confirm_html();
		$this->assertStringContainsString( 'Delete all ' . number_format_i18n( Store::count_rows() ) . ' measurement rows?', $html );
		$this->assertStringContainsString( 'name="action" value="perfvitals_clear"', $html );
		$this->assertStringContainsString( 'name="confirm" value="1"', $html );
		$this->assertStringContainsString( 'Yes, clear measurements', $html );
		$this->assertStringContainsString( 'Cancel', $html );
	}

	public function test_clear_with_a_missing_table_answers_500() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table( 'daily' ) . '`' ); // phpcs:ignore WordPress.DB
		try {
			$this->assertSame( '500', $this->post_clear_with( array( 'confirm' => '1' ) ) );
		} finally {
			Lifecycle::install();
		}
	}

	public function die_handler() {
		return static function ( $message, $title, $args ) {
			throw new \RuntimeException( esc_html( (string) ( $args['response'] ?? '' ) ) );
		};
	}
}
