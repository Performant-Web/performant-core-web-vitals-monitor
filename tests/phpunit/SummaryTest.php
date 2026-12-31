<?php
/**
 * The weekly summary email's subject and text (SPEC F14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Summary;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Summary::build().
 */
class SummaryTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'blogname', 'Tea & Cake' );
	}

	/**
	 * Scenario flag-worse, shifted into the two weeks.
	 *
	 * @param array<int,array<string,mixed>> $changes Change rows.
	 */
	private function load( array $changes = array() ): void {
		Lab::load_rows(
			array(
				'daily'   => array(
					array( 'days_ago' => 10, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 70 ) ),
					array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l6' => 70 ) ),
				),
				'changes' => $changes,
			)
		);
	}

	private function today(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'today', wp_timezone() );
	}

	public function test_a_worse_week(): void {
		$this->load();
		$email = Summary::build( $this->today() );
		$to    = $this->today()->modify( '-1 day' )->format( 'Y-m-d' );
		$from  = $this->today()->modify( '-7 days' )->format( 'Y-m-d' );
		$this->assertSame( '[Tea & Cake] Core Web Vitals got worse: week to ' . $to, $email['subject'] );
		$this->assertTrue( $email['worse'] );
		$this->assertSame( 70, $email['views'] );
		$body = $email['body'];
		$this->assertStringContainsString( "This site's Core Web Vitals for {$from} to {$to}, all devices:", $body );
		$this->assertStringContainsString( 'LCP 3.4 s, Needs improvement (previous week 1.9 s, Good) — Got worse', $body );
		$this->assertStringContainsString( 'INP: Not enough visits yet (0 of 20)', $body );
		$this->assertStringContainsString( '70 measured visits.', $body );
		$this->assertStringContainsString( 'No changes recorded.', $body );
		$this->assertStringContainsString( 'These figures show what was measured, not what lay behind a change.', $body );
		$this->assertStringContainsString( 'You get this email because the weekly summary is switched on at ' . admin_url( 'tools.php?page=performant-core-web-vitals-monitor' ) . '. Switch it off there.', $body );
		$this->assertLessThan( strpos( $body, '70 measured visits.' ), strpos( $body, 'LCP 3.4 s' ) );
	}

	public function test_a_week_without_a_flag_has_the_plain_subject(): void {
		Lab::load_rows( array( 'daily' => array( array( 'days_ago' => 3, 'page_key' => 'post:1', 'template' => 'single:post', 'device' => 'phone', 'counts' => array( 'l3' => 30 ) ) ) ) );
		$email = Summary::build( $this->today() );
		$this->assertStringStartsWith( '[Tea & Cake] Core Web Vitals: week to ', $email['subject'] );
		$this->assertFalse( $email['worse'] );
		$this->assertStringContainsString( 'LCP 1.9 s, Good (previous week Not enough visits yet (0 of 20))', $email['body'] );
	}

	public function test_the_weeks_changes_are_listed_and_older_ones_are_not(): void {
		$this->load(
			array(
				array( 'days_ago' => 2, 'kind' => 'note', 'subject' => 'note', 'slug' => '', 'name' => 'New hero image' ),
				array( 'days_ago' => 4, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'shop/shop.php', 'name' => 'Shop', 'from_text' => '1.0', 'to_text' => '2.0' ),
				array( 'days_ago' => 9, 'kind' => 'updated', 'subject' => 'plugin', 'slug' => 'seo/seo.php', 'name' => 'SEO', 'from_text' => '1.0', 'to_text' => '2.0' ),
			)
		);
		$body = Summary::build( $this->today() )['body'];
		$this->assertStringContainsString( 'Changes recorded this week:', $body );
		$this->assertStringContainsString( 'Note: New hero image', $body );
		$this->assertStringContainsString( 'Shop updated 1.0 → 2.0', $body );
		$this->assertStringNotContainsString( 'SEO', $body );
		$this->assertStringNotContainsString( 'No changes recorded.', $body );
	}

	public function test_the_body_holds_no_secret_and_no_page_address(): void {
		update_option( 'perfvitals_secret', 'SECRET-VALUE-123' );
		$this->load();
		$email = Summary::build( $this->today() );
		$this->assertStringNotContainsString( 'SECRET-VALUE-123', $email['body'] . $email['subject'] );
		$this->assertStringNotContainsString( 'post:1', $email['body'] );
		$this->assertStringNotContainsString( 'single:post', $email['body'] );
		$this->assertStringNotContainsString( home_url( '/' ), str_replace( admin_url(), '', $email['body'] ) );
	}

	public function test_it_makes_three_queries(): void {
		global $wpdb;
		$this->load();
		$before = $wpdb->num_queries;
		Summary::build( $this->today() );
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );
	}
}
