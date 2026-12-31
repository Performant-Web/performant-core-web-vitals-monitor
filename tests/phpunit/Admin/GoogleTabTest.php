<?php
/**
 * The Google tab and a page row's Google line (SPEC F7).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

use Performant\CoreWebVitalsMonitor\Admin\GoogleTab;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Crux\Client;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers GoogleTab, with the saved options set directly.
 */
class GoogleTabTest extends WP_UnitTestCase {

	const KEY = 'FAKEKEY-perfvitals-0123456789';

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		Saved::disconnect();
	}

	/**
	 * A saved history of $count weekly periods ending 2026-12-20, oldest first.
	 *
	 * @param int $count Periods.
	 * @param int $nulls How many of the oldest have null p75s.
	 */
	private function history( int $count, int $nulls = 0 ): array {
		$figures = array(
			'ends'   => array(),
			'lcp'    => array(),
			'inp'    => array(),
			'cls'    => array(),
			'shares' => array(
				'lcp' => array( 0.8, 0.15, 0.05 ),
				'inp' => null,
				'cls' => null,
			),
		);
		for ( $i = 0; $i < $count; $i++ ) {
			$figures['ends'][] = gmdate( 'Y-m-d', strtotime( '2026-12-20 -' . ( 7 * ( $count - 1 - $i ) ) . ' days' ) );
			$figures['lcp'][]  = $i < $nulls ? null : 2600.0;
			$figures['inp'][]  = $i < $nulls ? null : 180.0;
			$figures['cls'][]  = $i < $nulls ? null : 0.05;
		}
		return $figures;
	}

	public function test_the_weekly_refresh_box_shows_only_while_connected(): void {
		$this->assertStringNotContainsString( 'name="crux_weekly"', GoogleTab::html() );

		Saved::store_key( self::KEY );
		$html = GoogleTab::html();
		$this->assertStringContainsString( 'name="crux_weekly"', $html );
		$this->assertStringContainsString( esc_html( "Refresh the site's figures once a week" ), $html );
		$this->assertStringContainsString( 'Single pages are asked only when you press Ask Google about this page.', $html );
		$this->assertStringNotContainsString( "checked='checked'", $html );
		$this->assertLessThan( strpos( $html, 'name="crux_weekly"' ), strpos( $html, 'perfvitals-google-refresh' ) );

		update_option( 'perfvitals_crux_weekly', '1', false );
		$this->assertStringContainsString( "checked='checked'", GoogleTab::html() );
	}

	public function test_no_key_shows_the_field_and_the_instructions(): void {
		$html = GoogleTab::html();
		$this->assertStringContainsString( 'id="perfvitals-google-key"', $html );
		$this->assertStringContainsString( 'type="password"', $html );
		$this->assertStringContainsString( 'Chrome UX Report API', $html );
		$this->assertStringContainsString( 'Save key', $html );
		$this->assertStringContainsString( Client::origin(), $html );
		$this->assertStringContainsString( 'Chrome users only', $html );
	}

	public function test_connected_shows_no_field_and_no_part_of_the_key(): void {
		Saved::store_key( self::KEY );
		Saved::save_origin( 'phone', $this->history( 3 ) );
		$html = GoogleTab::html();
		$this->assertStringContainsString( 'Connected', $html );
		$this->assertStringNotContainsString( 'perfvitals-google-key', $html );
		foreach ( array( self::KEY, substr( self::KEY, 0, 8 ), substr( self::KEY, -6 ) ) as $part ) {
			$this->assertStringNotContainsString( $part, $html );
		}
		$this->assertStringContainsString( 'Disconnect', $html );
		$this->assertStringContainsString( 'This site counts every browser', $html );
	}

	public function test_25_periods_with_5_null_render_25_rows_5_without_figures(): void {
		Saved::store_key( self::KEY );
		Saved::save_origin( 'phone', $this->history( 25, 5 ) );
		Saved::save_origin( 'desktop', array( 'empty' => true ) );
		$html  = GoogleTab::html();
		$table = substr( $html, strpos( $html, '<tbody>' ), strpos( $html, '</tbody>' ) - strpos( $html, '<tbody>' ) );
		$this->assertSame( 25, substr_count( $table, '<tr>' ) );
		$this->assertSame( 15, substr_count( $table, 'no figures' ) );
		$this->assertStringContainsString( '2.6 s', $html );
		$this->assertStringContainsString( '80% good', $html );
		$this->assertStringContainsString( 'Google has no figures for this site on desktop', $html );
	}

	public function test_phones_never_saved_and_desktop_saved(): void {
		Saved::store_key( self::KEY );
		Saved::save_origin( 'desktop', $this->history( 2 ) );
		$html = GoogleTab::html();
		$this->assertStringContainsString( 'No figures saved yet.', $html );
		$this->assertStringContainsString( '180 ms', $html );
	}

	public function test_both_empty_shows_the_no_figures_for_origin_line(): void {
		Saved::store_key( self::KEY );
		Saved::save_origin( 'phone', array( 'empty' => true ) );
		Saved::save_origin( 'desktop', array( 'empty' => true ) );
		$this->assertStringContainsString( 'Google has no figures for ' . Client::origin() . ': not enough Chrome visitors.', GoogleTab::html() );
	}

	public function test_nothing_saved_shows_connected_no_figures_and_the_last_answer(): void {
		Saved::store_key( self::KEY );
		Lifecycle::update_state(
			array(
				'google_status' => 500,
				'google_at'     => time(),
			)
		);
		$html = GoogleTab::html();
		$this->assertStringContainsString( 'Connected. No figures saved yet.', $html );
		$this->assertStringContainsString( 'Could not reach Google: 500', $html );
		$this->assertStringContainsString( 'id="perfvitals-google-refresh"', $html );
	}

	public function test_page_line_for_one_fetched_form_factor_and_one_not(): void {
		$this->assertSame( '', GoogleTab::row_action( 'home' ) );
		Saved::store_key( self::KEY );
		Saved::save_page(
			'home',
			array(
				'phone' => array(
					'lcp' => 2600.0,
					'inp' => 210.0,
					'cls' => 0.05,
				),
				'end'   => '2026-12-20',
			)
		);
		$line = wp_strip_all_tags( GoogleTab::page_line( 'home' ) );
		$this->assertStringContainsString( 'Google, 28 days to', $line );
		$this->assertStringContainsString( 'phones LCP 2.6 s, INP 210 ms, CLS 0.05; desktop not fetched', $line );
		$this->assertStringContainsString( 'Ask Google about this page', GoogleTab::row_action( 'home' ) );
		$this->assertSame( '', GoogleTab::page_line( 'post:9' ) );
	}

	public function test_a_change_day_in_a_periods_last_7_days_is_on_its_row(): void {
		Saved::store_key( self::KEY );
		Saved::save_origin( 'phone', $this->history( 3 ) ); // Ends 2026-12-06, 12-13, 12-20.
		Log::add(
			array(
				'day'      => '2026-12-15',
				'happened' => '2026-12-15 10:00:00',
				'kind'     => 'note',
				'subject'  => 'note',
				'name'     => 'moved host',
			)
		);
		$html = GoogleTab::html();
		$date = wp_date( (string) get_option( 'date_format' ), strtotime( '2026-12-15 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
		preg_match_all( '#<tr><td[^>]*>([^<]*)</td>.*?</tr>#', $html, $rows );
		$this->assertCount( 3, $rows[0] );
		$this->assertStringContainsString( $date, $rows[0][0] ); // 12-20: 12-14 to 12-20.
		$this->assertStringNotContainsString( $date, $rows[0][1] ); // 12-13.
		$this->assertStringNotContainsString( $date, $rows[0][2] );
	}
}
