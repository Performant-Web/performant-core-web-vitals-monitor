<?php
/**
 * The change log table: SPEC F5.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Changes;

use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Notes, reads and trim.
 */
class LogTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		add_filter(
			'pre_http_request',
			function () {
				$this->fail( 'An HTTP request was made.' );
				return false;
			}
		);
	}

	private function day( int $offset ): string {
		return ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( "{$offset} days" )->format( 'Y-m-d' );
	}

	private function seed( string $day, string $happened, string $kind = 'updated' ): int {
		return Log::add(
			array(
				'happened' => $happened,
				'day'      => $day,
				'kind'     => $kind,
				'subject'  => 'plugin',
				'slug'     => 'x',
				'name'     => 'X',
			)
		);
	}

	private function rows_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
	}

	public function test_note_dated_yesterday_is_stored_at_noon_site_time() {
		update_option( 'timezone_string', 'America/New_York' );
		$id  = Log::add_note( $this->day( -1 ), 'moved host' );
		$row = Log::get( $id );
		$this->assertSame( 'note', $row['kind'] );
		$this->assertSame( 'moved host', $row['name'] );
		$this->assertSame( $this->day( -1 ), $row['day'] );
		$noon = new \DateTimeImmutable( $this->day( -1 ) . ' 12:00:00', wp_timezone() );
		$this->assertSame( $noon->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ), $row['happened'] );
		$this->assertSame( 1, $this->rows_count() );
	}

	public function test_refused_notes_store_nothing() {
		$cases = array(
			array( $this->day( 0 ), str_repeat( 'a', 201 ), 'perfvitals_note_length' ),
			array( $this->day( 0 ), '', 'perfvitals_note_length' ),
			array( $this->day( 1 ), 'x', 'perfvitals_bad_date' ),
			array( $this->day( -91 ), 'x', 'perfvitals_bad_date' ),
			array( '2026-02-30', 'x', 'perfvitals_bad_date' ),
		);
		foreach ( $cases as $case ) {
			$result = Log::add_note( $case[0], $case[1] );
			$this->assertWPError( $result );
			$this->assertSame( $case[2], $result->get_error_code() );
			$this->assertSame( 400, $result->get_error_data()['status'] );
		}
		$this->assertSame( 0, $this->rows_count() );
		$this->assertIsInt( Log::add_note( $this->day( 0 ), str_repeat( 'a', 200 ) ) );
		$this->assertIsInt( Log::add_note( $this->day( -90 ), 'edge' ) );
		$this->assertSame( 2, $this->rows_count() );
	}

	public function test_delete_note_only_deletes_notes() {
		$note    = Log::add_note( $this->day( 0 ), 'a note' );
		$updated = $this->seed( $this->day( 0 ), gmdate( 'Y-m-d H:i:s' ) );
		$this->assertTrue( Log::delete_note( $note ) );
		$result = Log::delete_note( $updated );
		$this->assertWPError( $result );
		$this->assertSame( 'perfvitals_not_a_note', $result->get_error_code() );
		$this->assertSame( 404, $result->get_error_data()['status'] );
		$this->assertNotNull( Log::get( $updated ) );
		$this->assertSame( 'perfvitals_not_a_note', Log::delete_note( 999999 )->get_error_code() );
	}

	public function test_add_fires_the_action_once() {
		$seen = array();
		add_action(
			'perfvitals_change_recorded',
			static function ( $row ) use ( &$seen ) {
				$seen[] = $row;
			}
		);
		$id = $this->seed( $this->day( 0 ), gmdate( 'Y-m-d H:i:s' ) );
		$this->assertCount( 1, $seen );
		$this->assertSame( $id, $seen[0]['id'] );
		$this->assertSame( 'updated', $seen[0]['kind'] );
	}

	public function test_trim_keeps_2000_and_400_days() {
		global $wpdb;
		$table = Lifecycle::table( 'changes' );
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB
		$day  = $this->day( -5 );
		$rows = array();
		for ( $i = 0; $i < 2001; $i++ ) {
			$rows[] = $wpdb->prepare( "(%s,%s,'updated','plugin','x','X',0)", gmdate( 'Y-m-d H:i:s', 1700000000 + $i * 60 ), $day ); // phpcs:ignore WordPress.DB
		}
		$wpdb->query( "INSERT INTO {$table} (happened,day,kind,subject,slug,name,found) VALUES " . implode( ',', $rows ) ); // phpcs:ignore WordPress.DB
		$guard = 0;
		while ( Log::trim( microtime( true ) + 20 ) && ++$guard < 10 ) {
			continue;
		}
		$this->assertSame( 2000, $this->rows_count() );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE happened = '" . gmdate( 'Y-m-d H:i:s', 1700000000 ) . "'" ) ); // phpcs:ignore WordPress.DB

		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB
		$this->seed( $this->day( -401 ), gmdate( 'Y-m-d H:i:s' ) );
		$this->seed( $this->day( -400 ), gmdate( 'Y-m-d H:i:s' ) );
		$this->assertFalse( Log::trim( microtime( true ) + 20 ) );
		$left = Log::between( '2000-01-01', '2100-01-01' );
		$this->assertCount( 1, $left );
		$this->assertSame( $this->day( -400 ), $left[0]['day'] );
	}

	public function test_days_pages_newest_first() {
		for ( $i = 0; $i < 25; $i++ ) {
			$this->seed( $this->day( -$i ), gmdate( 'Y-m-d H:i:s', 1700000000 + $i ) );
		}
		$this->seed( $this->day( 0 ), gmdate( 'Y-m-d H:i:s', 1700009999 ) );
		$page = Log::days( 1 );
		$this->assertCount( 20, $page );
		$this->assertSame( $this->day( 0 ), $page[0]['day'] );
		$this->assertCount( 2, $page[0]['rows'] );
		$this->assertSame( $this->day( -19 ), $page[19]['day'] );
		$this->assertCount( 5, Log::days( 2 ) );
		$this->assertSame( 25, Log::count_days() );
	}

	public function test_missing_table_is_quiet() {
		global $wpdb;
		$table = Lifecycle::table( 'changes' );
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB
		$this->assertSame( array(), Log::days( 1 ) );
		$this->assertSame( array(), Log::between( '2026-01-01', '2026-12-31' ) );
		$this->assertSame( 0, Log::count_days() );
		$this->assertSame( 0, $this->seed( $this->day( 0 ), gmdate( 'Y-m-d H:i:s' ) ) );
		$this->assertSame( 'perfvitals_no_table', Log::add_note( $this->day( 0 ), 'x' )->get_error_code() );
		$this->expectException( \RuntimeException::class );
		Log::trim( microtime( true ) + 5 );
	}

	public function test_text_of_each_kind() {
		$base = array(
			'happened'  => '2026-01-01 10:00:00',
			'found'     => 0,
			'slug'      => 'x',
			'from_text' => null,
			'to_text'   => null,
		);
		$this->assertSame( 'WooCommerce updated 9.1.0 → 9.2.0', Log::text( array( 'kind' => 'updated', 'name' => 'WooCommerce', 'from_text' => '9.1.0', 'to_text' => '9.2.0' ) + $base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Elementor activated (3.2.1)', Log::text( array( 'kind' => 'activated', 'name' => 'Elementor', 'to_text' => '3.2.1' ) + $base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Elementor deactivated (3.2.1)', Log::text( array( 'kind' => 'deactivated', 'name' => 'Elementor', 'from_text' => '3.2.1' ) + $base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Theme switched: Twenty Twenty-Four → Astra (4.6.0)', Log::text( array( 'kind' => 'switched', 'name' => 'Astra', 'from_text' => 'Twenty Twenty-Four', 'to_text' => '4.6.0' ) + $base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'WordPress updated 6.8.1 → 6.8.2', Log::text( array( 'kind' => 'updated', 'name' => 'WordPress', 'from_text' => '6.8.1', 'to_text' => '6.8.2' ) + $base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'Note: moved to the new host', Log::text( array( 'kind' => 'note', 'name' => 'moved to the new host' ) + $base ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( '', Log::time( array( 'kind' => 'note' ) + $base ) );
		$this->assertNotSame( '', Log::time( array( 'kind' => 'updated' ) + $base ) );
	}

	public function test_text_falls_back_to_slug_and_marks_found_rows() {
		$row  = array(
			'happened'  => '2026-01-01 10:00:00',
			'kind'      => 'updated',
			'name'      => '',
			'slug'      => 'my-plugin/my-plugin.php',
			'from_text' => '1',
			'to_text'   => '2',
			'found'     => 1,
		);
		$text = Log::text( $row );
		$this->assertStringStartsWith( 'my-plugin/my-plugin.php updated 1 → 2; found on ', $text );
		$this->assertStringEndsWith( "; the exact time isn't known", $text );
		$this->assertSame( '', Log::time( $row ) );
	}

	public function test_rows_between_is_ordered_and_bounded(): void {
		$b = $this->seed( $this->day( -2 ), gmdate( 'Y-m-d H:i:s', 2000000000 ) );
		$a = $this->seed( $this->day( -2 ), gmdate( 'Y-m-d H:i:s', 1900000000 ) );
		$c = $this->seed( $this->day( -1 ), gmdate( 'Y-m-d H:i:s', 1800000000 ) );
		$this->seed( $this->day( -5 ), gmdate( 'Y-m-d H:i:s', 1700000000 ) );
		$ids = array_map( 'intval', array_column( Log::rows_between( $this->day( -2 ), $this->day( -1 ) ), 'id' ) );
		$this->assertSame( array( $c, $a, $b ), $ids );
	}

	public function test_rows_between_without_the_table_is_empty(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( array(), Log::rows_between( '2020-01-01', '2030-01-01' ) );
	}

	public function test_count_rows(): void {
		$this->assertSame( 0, Log::count_rows() );
		$this->seed( $this->day( 0 ), gmdate( 'Y-m-d H:i:s' ) );
		$this->seed( $this->day( -1 ), gmdate( 'Y-m-d H:i:s' ) );
		$this->seed( $this->day( -1 ), gmdate( 'Y-m-d H:i:s', time() - 60 ) );
		$this->assertSame( 3, Log::count_rows() );
	}

	public function test_count_rows_without_the_table_is_zero(): void {
		global $wpdb;
		// A database error must not be printed; wpdb prints one when show_errors is on.
		$this->expectOutputString( '' );
		$wpdb->query( 'DROP TABLE ' . Lifecycle::table( 'changes' ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 0, Log::count_rows() );
		Lifecycle::install();
	}
}
