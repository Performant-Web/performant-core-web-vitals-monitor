<?php
/**
 * Clear measurements: the button, the confirm step, the handler and the failure path (SPEC F13).
 *
 * @package Performant\CoreWebVitalsMonitor\Tests
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Admin;

use Performant\CoreWebVitalsMonitor\Admin\Clear;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Store;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;
use WP_UnitTestCase;

/**
 * TRUNCATE commits implicitly, so each test leaves the measurements table empty (asserted in tear_down).
 */
class ClearTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::install();
		$this->empty_table();
		update_option( 'perfvitals_measuring', '0' );
	}

	public function tear_down() {
		$_GET = array();
		$this->empty_table();
		$this->assertSame( 0, Store::count_rows(), 'A test left rows behind.' );
		parent::tear_down();
	}

	private function empty_table(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'daily' ) ); // phpcs:ignore WordPress.DB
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
			Clear::post_clear();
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
		$this->assertNotSame( '', Clear::clear_button_html() );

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

		$this->assertSame( '', Clear::clear_button_html() );
		$this->assertStringContainsString( 'perfvitals_clear=none', $this->post_clear_with( array( 'confirm' => '1' ) ) );
		$_GET = array( 'perfvitals_clear' => 'done' );
		$this->assertStringContainsString( 'Measurements cleared.', Clear::clear_notice_html() );
	}

	public function test_clear_confirm_step_names_the_row_count() {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'site-20' );
		$_GET = array( 'tab' => 'pages' );
		$this->assertSame( '', Clear::clear_confirm_html() );
		$this->assertStringContainsString( 'confirm_clear=1', Clear::clear_button_html() );
		$this->assertStringContainsString( 'tab=pages', Clear::clear_button_html() );
		$_GET = array(
			'tab'           => 'pages',
			'confirm_clear' => '1',
		);
		$html = Clear::clear_confirm_html();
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

	public function test_clear_failing_on_truncate_is_shown_once_and_changes_nothing() {
		require_once dirname( __DIR__, 2 ) . '/fixtures/vitals/Lab.php';
		Lab::load( 'site-20' );
		$rows = Store::count_rows();
		Lifecycle::update_state( array( 'rowcap_deleted' => 5 ) );
		$before = Lifecycle::state();
		$break  = static fn ( $sql ) => 0 === strpos( $sql, 'TRUNCATE' ) ? 'TRUNCATE NOT A TABLE' : $sql;
		add_filter( 'query', $break );
		try {
			$location = $this->post_clear_with( array( 'confirm' => '1' ) );
		} finally {
			remove_filter( 'query', $break );
		}
		$this->assertStringContainsString( 'perfvitals_clear=failed', $location );
		$this->assertSame( $rows, Store::count_rows() );
		$this->assertSame( $before['rowcap_deleted'], Lifecycle::state()['rowcap_deleted'] );
		$this->assertArrayNotHasKey( 'cleared_at', Lifecycle::state() );
		$this->assertCount( 1, Events::recent( 10, 'failure' ) );
		$this->assertSame( 'clear', Events::recent( 1, 'failure' )[0]['type'] );
		$this->assertSame( array(), Events::recent( 10, 'event' ) );

		$_GET  = array( 'perfvitals_clear' => 'failed' );
		$first = Clear::clear_notice_html();
		$this->assertStringContainsString( 'A measurements query failed', $first );
		$this->assertStringContainsString( 'notice-error', $first );
		$this->assertStringContainsString( 'The measurements could not be cleared.', Clear::clear_notice_html() );
	}

	public function die_handler() {
		return static function ( $message, $title, $args ) {
			throw new \RuntimeException( esc_html( (string) ( $args['response'] ?? '' ) ) );
		};
	}
}
