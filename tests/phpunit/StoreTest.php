<?php
/**
 * Store: one sample in one INSERT … ON DUPLICATE KEY UPDATE (SPEC F2, §10, P4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

// These queries set up and read back our own table; the name is ours and the values are fixed.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Store;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * Covers the write of SPEC F2 step 6 and the refusals that come before it.
 */
class StoreTest extends WP_UnitTestCase {

	/** Day used by every test that does not say otherwise. */
	const DAY = '2026-12-01';

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		$this->clear_table();
	}

	/**
	 * Empty the measurements table so each test counts its own rows.
	 */
	private function clear_table(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The name is ours.
	}

	/**
	 * Every row of the table, as stored.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( 'daily' ) . ' ORDER BY day, page_key, template, device', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The name is ours.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * A counter column's value in a row.
	 *
	 * @param array<string,mixed> $row    A row from rows().
	 * @param string              $column The column name.
	 */
	private function value( array $row, string $column ): int {
		return (int) $row[ $column ];
	}

	/**
	 * The counters of a row that are not zero.
	 *
	 * @param array<string,mixed> $row A row from rows().
	 * @return array<string,int>
	 */
	private function non_zero( array $row ): array {
		$out = array();
		foreach ( Lifecycle::counter_columns() as $column ) {
			if ( 0 !== $this->value( $row, $column ) ) {
				$out[ $column ] = $this->value( $row, $column );
			}
		}
		return $out;
	}

	public function test_one_sample_makes_one_row_in_one_query() {
		global $wpdb;
		$wpdb->num_queries = 0;

		$stored = Store::add_sample(
			self::DAY,
			'post:123',
			'single:post',
			'phone',
			array(
				'l' => 4,
				'i' => 3,
				'c' => 2,
			)
		);

		$this->assertTrue( $stored );
		$this->assertSame( 1, $wpdb->num_queries );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 1, $this->value( $rows[0], 'views' ) );
		$this->assertSame(
			array(
				'l4' => 1,
				'i3' => 1,
				'c2' => 1,
			),
			$this->non_zero( $rows[0] ),
			'Only views and the three valid buckets are counted.'
		);
	}

	public function test_later_samples_add_to_the_same_row() {
		$buckets = array(
			'l' => 4,
			'i' => 3,
			'c' => 2,
		);
		Store::add_sample( self::DAY, 'post:123', 'single:post', 'phone', $buckets );
		Store::add_sample( self::DAY, 'post:123', 'single:post', 'phone', $buckets );
		Store::add_sample( self::DAY, 'post:123', 'single:post', 'phone', $buckets );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 3, $this->value( $rows[0], 'views' ) );
		$this->assertSame(
			array(
				'l4' => 3,
				'i3' => 3,
				'c2' => 3,
			),
			$this->non_zero( $rows[0] )
		);
	}

	public function test_a_sample_with_only_lcp_counts_only_lcp() {
		Store::add_sample( self::DAY, 'post:123', 'single:post', 'phone', array( 'l' => 4 ) );

		$rows = $this->rows();
		$this->assertSame( 1, $this->value( $rows[0], 'views' ) );
		$this->assertSame( array( 'l4' => 1 ), $this->non_zero( $rows[0] ) );
	}

	public function test_a_different_device_day_key_or_template_makes_a_new_row() {
		$buckets = array( 'l' => 4 );
		Store::add_sample( self::DAY, 'post:123', 'single:post', 'phone', $buckets );
		Store::add_sample( self::DAY, 'post:123', 'single:post', 'desktop', $buckets );
		Store::add_sample( '2026-12-02', 'post:123', 'single:post', 'phone', $buckets );
		Store::add_sample( self::DAY, 'post:124', 'single:post', 'phone', $buckets );
		Store::add_sample( self::DAY, 'post:123', 'archive:category', 'phone', $buckets );

		$this->assertCount( 5, $this->rows() );
	}

	/**
	 * Every refused call returns false and sends no query.
	 */
	public function test_refused_samples_return_false_and_make_no_query() {
		global $wpdb;
		$cases = array(
			'empty buckets'      => array( self::DAY, 'post:123', 'single:post', 'phone', array() ),
			'bucket 12'          => array( self::DAY, 'post:123', 'single:post', 'phone', array( 'l' => 12 ) ),
			'negative bucket'    => array( self::DAY, 'post:123', 'single:post', 'phone', array( 'i' => -1 ) ),
			'tablet device'      => array( self::DAY, 'post:123', 'single:post', 'tablet', array( 'l' => 4 ) ),
			'bad day'            => array( '01/12/2026', 'post:123', 'single:post', 'phone', array( 'l' => 4 ) ),
			'impossible day'     => array( '2026-02-30', 'post:123', 'single:post', 'phone', array( 'l' => 4 ) ),
			'unknown metric key' => array( self::DAY, 'post:123', 'single:post', 'phone', array( 'x' => 4 ) ),
		);
		foreach ( $cases as $name => $args ) {
			$wpdb->num_queries = 0;
			$this->assertFalse( Store::add_sample( ...$args ), $name );
			$this->assertSame( 0, $wpdb->num_queries, $name );
		}
		$this->assertCount( 0, $this->rows() );
	}

	public function test_a_missing_table_returns_false() {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The name is ours; the test drops it on purpose.

		try {
			$this->assertFalse( Store::add_sample( self::DAY, 'post:123', 'single:post', 'phone', array( 'l' => 4 ) ) );
		} finally {
			Lifecycle::install();
		}
	}

	public function test_fold_does_at_most_five_hundred_rows_a_call_and_keeps_totals() {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		for ( $n = 0; $n < 2400; $n++ ) {
			$wpdb->insert( $table, array( 'day' => self::DAY, 'page_key' => sprintf( 'k%04d', $n ), 'template' => 't', 'device' => 'phone', 'views' => 2 ) ); // phpcs:ignore WordPress.Arrays, WordPress.DB.DirectDatabaseQuery
		}
		$this->assertSame( self::DAY, Store::day_to_fold( '2026-12-02', 1000 ) );
		$this->assertTrue( Store::fold( self::DAY, 1000, 0.0 ) );
		$this->assertSame( 500, Store::rows_changed() );
		$this->assertSame( 1901, count( $this->rows() ) );
		$this->assertTrue( Store::fold( self::DAY, 1000, 0.0 ) );
		$this->assertFalse( Store::fold( self::DAY, 1000, 0.0 ) );
		$this->assertSame( 1001, count( $this->rows() ) );
		$this->assertSame( 4800, Store::views_on( self::DAY ) );
		$this->assertNull( Store::day_to_fold( '2026-12-02', 1000 ) );
	}

	public function test_views_between_sums_the_days_inclusive_and_latest_day_is_the_largest(): void {
		$this->assertSame( 0, Store::views_between( '2026-12-01', '2026-12-31' ) );
		$this->assertNull( Store::latest_day() );
		foreach ( array( '2026-11-30', '2026-12-01', '2026-12-03', '2026-12-04' ) as $day ) {
			Store::add_sample( $day, 'home', 'front', 'phone', array( 'l' => 1 ) );
			Store::add_sample( $day, 'home', 'front', 'phone', array( 'l' => 1 ) );
		}
		$this->assertSame( 4, Store::views_between( '2026-12-01', '2026-12-03' ) );
		$this->assertSame( '2026-12-04', Store::latest_day() );
	}

	public function test_clear_empties_the_table_in_two_queries_and_keeps_it() {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		for ( $n = 0; $n < 150; $n++ ) {
			$wpdb->insert( $table, array( 'day' => self::DAY, 'page_key' => sprintf( 'k%04d', $n ), 'template' => 't', 'device' => 'phone', 'views' => 1 ) ); // phpcs:ignore WordPress.Arrays, WordPress.DB.DirectDatabaseQuery
		}
		$before = $wpdb->num_queries;
		$this->assertSame( 150, Store::clear() );
		$this->assertSame( 2, $wpdb->num_queries - $before );
		$this->assertSame( array(), $this->rows() );
		$this->assertTrue( Lifecycle::table_exists( $table ) );
		$this->assertSame( 0, Store::clear() );
	}

	/**
	 * SPEC F13 `large` criterion: clearing runs a fixed number of queries of ours whatever the row count.
	 * Under SPEC F13 (a): one COUNT(*) for the log's n, then one TRUNCATE TABLE.
	 */
	public function test_clear_on_large_runs_a_fixed_number_of_queries(): void {
		global $wpdb;
		Lab::load( 'large' );
		$before = $wpdb->num_queries;
		$this->assertSame( 180000, Store::clear() );
		$this->assertSame( 2, $wpdb->num_queries - $before );
		$this->assertSame( array(), $this->rows() );
		$this->assertSame( 0, Store::clear() );
	}

	public function test_has_rows() {
		$this->assertFalse( Store::has_rows() );
		Store::add_sample( self::DAY, 'home', 'front', 'phone', array( 'l' => 1 ) );
		$this->assertTrue( Store::has_rows() );
	}

	public function test_day_and_day_template_groupings() {
		Store::add_sample( self::DAY, 'home', 'front', 'phone', array( 'l' => 1 ) );
		Store::add_sample( self::DAY, 'home', 'front', 'desktop', array( 'l' => 1 ) );
		Store::add_sample( self::DAY, 'post:1', 'single:post', 'phone', array( 'l' => 1 ) );
		$by_day = Store::sums( self::DAY, self::DAY, 'all', 'day' );
		$this->assertCount( 1, $by_day );
		$this->assertSame( self::DAY, $by_day[0]['day'] );
		$this->assertSame( 3, $by_day[0]['views'] );
		$by_template = Store::sums( self::DAY, self::DAY, 'all', 'day_template' );
		$this->assertCount( 2, $by_template );
		$this->assertSame( 2, array_column( $by_template, 'views', 'template' )['front'] );
		$this->assertCount( 1, Store::sums( self::DAY, self::DAY, 'desktop', 'day' ) );
	}

	public function test_page_days_reads_one_page_and_device(): void {
		require_once __DIR__ . '/../fixtures/vitals/Lab.php';
		\Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab::load( 'page-chart' );
		$to   = \Performant\CoreWebVitalsMonitor\Sampling::today();
		$from = gmdate( 'Y-m-d', strtotime( $to . ' -96 days' ) );
		$this->assertCount( 90, Store::page_days( 'post:5', 'single:post', 'desktop', $from, $to ) );
		$this->assertSame( array(), Store::page_days( 'post:5', 'single:post', 'phone', $from, $to ) );
		$this->assertSame( array(), Store::page_days( 'post:6', 'single:post', 'desktop', $from, $to ) );
	}

	public function test_fold_keeps_the_ttfb_and_fcp_totals() {
		global $wpdb;
		$table = Lifecycle::table( 'daily' );
		for ( $n = 0; $n < 3; $n++ ) {
			$wpdb->insert( $table, array( 'day' => self::DAY, 'page_key' => 'k' . $n, 'template' => 't', 'device' => 'phone', 'views' => 1, 'b5' => 2, 'f3' => 3 ) ); // phpcs:ignore WordPress.Arrays
		}
		while ( Store::fold( self::DAY, 1, 0.0 ) ) {
			continue;
		}
		$b = 0;
		$f = 0;
		foreach ( $this->rows() as $row ) {
			$b += $this->value( $row, 'b5' );
			$f += $this->value( $row, 'f3' );
		}
		$this->assertSame( 6, $b );
		$this->assertSame( 9, $f );
	}
}
