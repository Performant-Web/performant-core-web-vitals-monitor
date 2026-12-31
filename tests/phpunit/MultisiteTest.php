<?php
/**
 * Multisite: the sites of one network keep separate data, switch, change log and set-up (SPEC §11, §12, §14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Admin\Screen;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Front\Tag;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Stats;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Two sites of a network, each with its own tables, options and cron.
 */
class MultisiteTest extends WP_UnitTestCase {

	/**
	 * The test's own site.
	 *
	 * @var int
	 */
	private $first;

	/**
	 * The second site, set up and measuring.
	 *
	 * @var int
	 */
	private $second;

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			return;
		}
		$this->first  = get_current_blog_id();
		$this->second = self::factory()->blog->create();
		$this->set_up_site( $this->first );
		$this->set_up_site( $this->second );
		$this->on_site( $this->second, static fn() => update_option( 'perfvitals_measuring', '1' ) );
	}

	public function test_a_sample_on_one_site_is_stored_only_there() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->on_site(
			$this->second,
			function () {
				$response = Lab::post_sample( array( 'l' => 2412, 'i' => 180, 'c' => 0.04 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				$this->assertSame( 204, $response->get_status() );
				$this->assertCount( 1, $this->rows( 'daily' ) );
			}
		);
		$this->on_site(
			$this->first,
			function () {
				$this->assertCount( 0, $this->rows( 'daily' ) );
				$figures = Stats::figures( 'site', '', 28, 'all' );
				$this->assertSame( 0, $figures['visits'] );
				$this->assertNull( $figures['metrics']['lcp']['p75'] );
			}
		);
	}

	public function test_measuring_and_the_front_end_tag_are_per_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->on_site(
			$this->first,
			function () {
				$this->assertSame( '0', get_option( 'perfvitals_measuring' ) );
				$this->assertSame( 100, (int) get_option( 'perfvitals_rate' ) );
				$this->assertFalse( $this->tag_queued() );
			}
		);
		// Positive control: the same page is measured once site 2 measures, so the first check means something.
		$this->on_site(
			$this->second,
			function () {
				$this->assertTrue( $this->tag_queued() );
			}
		);
	}

	public function test_the_change_log_is_per_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->on_site(
			$this->second,
			function () {
				$today = wp_date( 'Y-m-d' );
				$this->assertNotWPError( Log::add_note( $today, 'Moved the hero image' ) );
				$this->assertSame( 1, Log::count_days() );
			}
		);
		$this->on_site(
			$this->first,
			function () {
				$this->assertSame( 0, Log::count_days() );
			}
		);
	}

	public function test_a_site_with_no_set_up_is_set_up_by_the_screen_only() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$third         = self::factory()->blog->create();
		$before        = $this->site_options( $this->first );
		$second_before = $this->site_options( $this->second );

		$this->on_site(
			$third,
			function () {
				$this->assertFalse( get_option( 'perfvitals_db_version', false ) );
				Screen::prepare();
				$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfvitals_db_version' ) );
				$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
				$this->assertTrue( Lifecycle::table_exists( Lifecycle::table( 'changes' ) ) );
				$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', get_option( 'perfvitals_secret' ) );
				$this->assertArrayHasKey( 'setup_at', Lifecycle::state() );
				$this->assertTrue( $this->has_daily_job() );
			}
		);

		$this->assertSame( $before, $this->site_options( $this->first ) );
		$this->assertSame( $second_before, $this->site_options( $this->second ) );
	}

	public function test_a_front_end_sample_to_a_site_not_set_up_stores_nothing() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$third = self::factory()->blog->create();
		$this->on_site(
			$third,
			function () {
				$response = Lab::post_sample( array( 'l' => 2412 ) );
				$this->assertSame( 204, $response->get_status() );
				$this->assertFalse( Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) );
				$this->assertFalse( get_option( 'perfvitals_db_version', false ) );
			}
		);
	}

	/**
	 * Run a callback with a site as the current one, then go back.
	 *
	 * @param int      $site     Site id.
	 * @param callable $callback What to run.
	 */
	private function on_site( int $site, callable $callback ): void {
		switch_to_blog( $site );
		try {
			$callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Set a site up the way activation does, without a versions snapshot so the change log starts empty.
	 *
	 * @param int $site Site id.
	 */
	private function set_up_site( int $site ): void {
		$this->on_site(
			$site,
			static function () {
				Lifecycle::install( false );
				update_option( 'perfvitals_secret', 'test-only-not-a-secret-' . get_current_blog_id() );
			}
		);
	}

	/**
	 * Rows of a table on the current site.
	 *
	 * @param string $which 'daily' or 'changes'.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( string $which ): array {
		global $wpdb;
		// The table name is ours, not user input.
		return (array) $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( $which ) . ' ORDER BY 1', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table name.
	}

	/**
	 * The options that a site's own data lives in, to compare before and after another site changes.
	 *
	 * @param int $site Site id.
	 * @return array<string,mixed>
	 */
	private function site_options( int $site ): array {
		$out = array();
		$this->on_site(
			$site,
			static function () use ( &$out ) {
				foreach ( array( 'perfvitals_secret', 'perfvitals_measuring', 'perfvitals_rate', 'perfvitals_db_version' ) as $name ) {
					$out[ $name ] = get_option( $name, false );
				}
				$out['setup_at'] = Lifecycle::state()['setup_at'] ?? null;
			}
		);
		return $out;
	}

	/**
	 * Whether the front-end tag is queued for a post on the current site.
	 */
	private function tag_queued(): bool {
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		// A queue left by an earlier test in this process would make the check below true.
		wp_dequeue_script( 'perfvitals' );
		wp_deregister_script( 'perfvitals' );
		Tag::maybe_enqueue();
		return (bool) wp_script_is( 'perfvitals', 'enqueued' );
	}

	/**
	 * Whether the current site has a scheduled perfvitals daily job.
	 */
	private function has_daily_job(): bool {
		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( $events ) as $hook ) {
				if ( 0 === strpos( $hook, 'perfvitals_job_daily' ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
