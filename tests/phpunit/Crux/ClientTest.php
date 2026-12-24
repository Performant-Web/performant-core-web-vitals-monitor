<?php
/**
 * Google's figures, asked for (SPEC F7): every line of the two answer tables, by the CrUX lab.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Crux;

use Performant\CoreWebVitalsMonitor\Crux\Client;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;
use WP_UnitTestCase;

/**
 * Covers Client.
 */
class ClientTest extends WP_UnitTestCase {

	const KEY = 'FAKEKEY-perfvitals-0123456789';

	public function set_up() {
		parent::set_up();
		delete_option( Saved::KEY );
		delete_option( Saved::ORIGIN );
		delete_option( Saved::PAGES );
		update_option( 'home', 'https://site.example/blog' );
		CruxLab::reset();
		CruxLab::install();
	}

	public function tear_down() {
		CruxLab::uninstall();
		CruxLab::reset();
		parent::tear_down();
	}

	private function connect(): void {
		Saved::store_key( self::KEY );
	}

	private function assert_nothing_stored(): void {
		$this->assertFalse( get_option( Saved::KEY ) );
		$this->assertFalse( get_option( Saved::ORIGIN ) );
		$this->assertFalse( Saved::connected() );
	}

	public function test_save_key_200_stores_and_refreshes_with_three_calls_to_google(): void {
		CruxLab::use( array( 'ok-origin', 'ok-history' ) );
		$result = Client::save_key( self::KEY );

		$this->assertSame(
			array(
				'outcome' => 'stored',
				'phone'   => 'saved',
				'desktop' => 'saved',
			),
			$result
		);
		$calls = CruxLab::calls();
		$this->assertCount( 3, $calls );
		$this->assertSame( self::KEY, get_option( Saved::KEY ) );
		$this->assertSame( array( 'phone', 'desktop' ), array_keys( Saved::origin() ) );
		$methods = array();
		foreach ( $calls as $call ) {
			$this->assertSame( 'chromeuxreport.googleapis.com', wp_parse_url( $call['url'], PHP_URL_HOST ) );
			$this->assertSame( 'key=' . self::KEY, wp_parse_url( $call['url'], PHP_URL_QUERY ) );
			$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( $call['body'] ) );
			$this->assertSame( 'https://site.example', $call['body']['origin'] );
			$this->assertSame( Client::METRICS, array_combine( array_keys( Client::METRICS ), $call['body']['metrics'] ) );
			$methods[] = substr( (string) wp_parse_url( $call['url'], PHP_URL_PATH ), strlen( '/v1/records:' ) );
		}
		$this->assertSame( array( 'origin', 'metrics' ), array_keys( $calls[0]['body'] ) );
		$this->assertSame( array( 'origin', 'formFactor', 'metrics' ), array_keys( $calls[1]['body'] ) );
		$this->assertSame( array( 'queryRecord', 'queryHistoryRecord', 'queryHistoryRecord' ), $methods );
		$this->assertSame( array( 'PHONE', 'DESKTOP' ), array( $calls[1]['body']['formFactor'], $calls[2]['body']['formFactor'] ) );
		$this->assertSame( 200, Lifecycle::state()['google_status'] );
		$this->assertIsInt( Lifecycle::state()['google_at'] );
	}

	public function test_save_key_404_stores_the_key_and_both_empty_with_one_call(): void {
		CruxLab::use( array( 'not-found' ) );
		$result = Client::save_key( self::KEY );

		$this->assertSame( 'stored', $result['outcome'] );
		$this->assertSame( array( 'none', 'none' ), array( $result['phone'], $result['desktop'] ) );
		$this->assertCount( 1, CruxLab::calls() );
		$this->assertTrue( Saved::connected() );
		$origin = Saved::origin();
		$this->assertTrue( $origin['phone']['empty'] );
		$this->assertTrue( $origin['desktop']['empty'] );
		$this->assertIsInt( $origin['desktop']['fetched'] );
	}

	/**
	 * 400, 401 and 403 store nothing.
	 *
	 * @dataProvider refused_answers
	 *
	 * @param string|array $answer  Lab answer.
	 * @param string       $message Google's message.
	 */
	public function test_save_key_refused_stores_nothing_and_carries_googles_message( $answer, string $message ): void {
		CruxLab::use( array( $answer ) );
		$result = Client::save_key( self::KEY );

		$this->assertSame(
			array(
				'outcome' => 'key_refused',
				'message' => $message,
			),
			$result
		);
		$this->assertCount( 1, CruxLab::calls() );
		$this->assert_nothing_stored();
	}

	public static function refused_answers(): array {
		$code_401 = array(
			'code' => 401,
			'body' => array(
				'error' => array(
					'code'    => 401,
					'message' => 'Request is missing required authentication credential.',
					'status'  => 'UNAUTHENTICATED',
				),
			),
		);
		return array(
			'400' => array( 'refused-key', 'API key not valid. Please pass a valid API key.' ),
			'401' => array( $code_401, 'Request is missing required authentication credential.' ),
			'403' => array( 'api-disabled', 'Chrome UX Report API has not been used in project 123456789 before or it is disabled.' ),
		);
	}

	public function test_save_key_429_stores_nothing(): void {
		CruxLab::use( array( 'quota' ) );
		$this->assertSame( array( 'outcome' => 'google_busy' ), Client::save_key( self::KEY ) );
		$this->assertCount( 1, CruxLab::calls() );
		$this->assert_nothing_stored();
		$this->assertSame( 429, Lifecycle::state()['google_status'] );
	}

	public function test_save_key_500_stores_nothing(): void {
		CruxLab::use( array( 'server' ) );
		$this->assertSame(
			array(
				'outcome' => 'google_unreachable',
				'message' => '500',
			),
			Client::save_key( self::KEY )
		);
		$this->assertCount( 1, CruxLab::calls() );
		$this->assert_nothing_stored();
	}

	public function test_save_key_timeout_stores_nothing(): void {
		CruxLab::use( array( 'timeout' ) );
		$result = Client::save_key( self::KEY );
		$this->assertSame( 'google_unreachable', $result['outcome'] );
		$this->assertStringContainsString( 'timed out', $result['message'] );
		$this->assertCount( 1, CruxLab::calls() );
		$this->assert_nothing_stored();
		$this->assertSame( 'error', Lifecycle::state()['google_status'] );
	}

	public function test_the_error_is_noted_without_the_key_and_cleared_by_disconnect(): void {
		$this->connect();
		CruxLab::use( array( 'timeout' ) );
		add_filter( 'pre_http_request', array( $this, 'echo_the_address' ), 20, 3 );
		Client::refresh();
		remove_filter( 'pre_http_request', array( $this, 'echo_the_address' ), 20 );
		$error = Lifecycle::state()['google_error'];
		$this->assertStringContainsString( 'timed out', $error );
		$this->assertStringNotContainsString( self::KEY, $error );
		Saved::disconnect();
		$this->assertNull( Lifecycle::state()['google_error'] ?? null );
	}

	/**
	 * Make the lab's error echo the address with the key, as some transports do.
	 *
	 * @param mixed  $answer The lab's answer.
	 * @param array  $args   Request arguments.
	 * @param string $url    The address.
	 * @return mixed
	 */
	public function echo_the_address( $answer, $args, $url ) {
		unset( $args );
		return is_wp_error( $answer ) ? new \WP_Error( 'http_request_failed', $answer->get_error_message() . ' for ' . $url ) : $answer;
	}

	/**
	 * A key of the wrong form is refused without a call.
	 *
	 * @dataProvider badly_formed_keys
	 *
	 * @param string $key The key.
	 */
	public function test_save_key_badly_formed_makes_no_call( string $key ): void {
		CruxLab::use( array( 'ok-origin' ) );
		$this->assertSame( array( 'outcome' => 'key_format' ), Client::save_key( $key ) );
		$this->assertCount( 0, CruxLab::calls() );
		$this->assert_nothing_stored();
	}

	public static function badly_formed_keys(): array {
		return array(
			'10 characters'  => array( 'ABCDEFGHIJ' ),
			'201 characters' => array( str_repeat( 'a', 201 ) ),
			'a space'        => array( 'FAKEKEY perfvitals 0123456789' ),
			'a newline'      => array( self::KEY . "\n" ),
		);
	}

	public function test_save_key_while_connected_makes_no_call(): void {
		$this->connect();
		CruxLab::use( array( 'ok-origin' ) );
		$this->assertSame( array( 'outcome' => 'already_connected' ), Client::save_key( 'ANOTHER-key-0123456789' ) );
		$this->assertCount( 0, CruxLab::calls() );
		$this->assertSame( self::KEY, Saved::key() );
	}

	public function test_save_key_200_then_429_keeps_the_key_with_both_failed(): void {
		CruxLab::use( array( 'ok-origin', 'quota' ) );
		$result = Client::save_key( self::KEY );

		$this->assertSame( array( 'stored', 'failed', 'failed' ), array( $result['outcome'], $result['phone'], $result['desktop'] ) );
		$this->assertCount( 2, CruxLab::calls() );
		$this->assertTrue( Saved::connected() );
		$this->assertSame( array(), Saved::origin() );
	}

	public function test_refresh_200_saves_the_history(): void {
		$this->connect();
		CruxLab::use( array( 'ok-history' ) );
		$result = Client::refresh();

		$this->assertSame(
			array(
				'outcome' => 'done',
				'phone'   => 'saved',
				'desktop' => 'saved',
			),
			$result
		);
		$this->assertCount( 2, CruxLab::calls() );
		$phone = Saved::origin()['phone'];
		$this->assertCount( 25, $phone['ends'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}$/', $phone['ends'][24] );
		$this->assertLessThan( $phone['ends'][24], $phone['ends'][0] );
		foreach ( array( 'lcp', 'inp', 'cls' ) as $metric ) {
			$this->assertCount( 25, $phone[ $metric ] );
			$this->assertSame( array( null, null, null, null, null ), array_slice( $phone[ $metric ], 0, 5 ) );
			$this->assertIsFloat( $phone[ $metric ][5] );
		}
		$this->assertSame( 0.13, $phone['cls'][5] );
		$this->assertSame( array( 0.8, 0.12, 0.08 ), $phone['shares']['lcp'] );
		$this->assertIsInt( $phone['fetched'] );
	}

	public function test_refresh_404_saves_empty_and_continues(): void {
		$this->connect();
		CruxLab::use( array( 'not-found', 'ok-history' ) );
		$result = Client::refresh();

		$this->assertSame( array( 'none', 'saved' ), array( $result['phone'], $result['desktop'] ) );
		$this->assertCount( 2, CruxLab::calls() );
		$this->assertTrue( Saved::origin()['phone']['empty'] );
		$this->assertCount( 25, Saved::origin()['desktop']['ends'] );
	}

	public function test_refresh_403_stops_and_leaves_the_figures_unchanged(): void {
		$this->connect();
		$before = array(
			'phone' => array(
				'empty'   => true,
				'fetched' => 1,
			),
		);
		update_option( Saved::ORIGIN, $before, false );
		CruxLab::use( array( 'restricted', 'ok-history' ) );
		$result = Client::refresh();

		$this->assertSame( 'key_refused', $result['outcome'] );
		$this->assertStringContainsString( 'are blocked', $result['message'] );
		$this->assertSame( array( 'failed', 'failed' ), array( $result['phone'], $result['desktop'] ) );
		$this->assertCount( 1, CruxLab::calls() );
		$this->assertSame( $before, Saved::origin() );
		$this->assertSame( 403, Lifecycle::state()['google_status'] );
	}

	public function test_refresh_429_on_the_first_call_stops_with_both_failed_and_unchanged(): void {
		$this->connect();
		CruxLab::use( array( 'ok-history' ) );
		Client::refresh();
		$before = Saved::origin();

		CruxLab::use( array( 'quota', 'ok-history' ) );
		$result = Client::refresh();

		$this->assertSame(
			array(
				'outcome' => 'google_busy',
				'phone'   => 'failed',
				'desktop' => 'failed',
			),
			$result
		);
		$this->assertCount( 1, CruxLab::calls() );
		$this->assertSame( $before, Saved::origin() );
	}

	public function test_refresh_500_on_phones_leaves_phone_absent_and_saves_desktop(): void {
		$this->connect();
		CruxLab::use( array( 'server', 'ok-history' ) );
		$result = Client::refresh();

		$this->assertSame( 'done', $result['outcome'] );
		$this->assertSame( array( 'failed', 'saved' ), array( $result['phone'], $result['desktop'] ) );
		$this->assertSame( '500', $result['message'] );
		$this->assertCount( 2, CruxLab::calls() );
		$this->assertSame( array( 'desktop' ), array_keys( Saved::origin() ) );
	}

	public function test_refresh_without_a_key_makes_no_call(): void {
		CruxLab::use( array( 'ok-history' ) );
		$this->assertSame( array( 'outcome' => 'no_key' ), Client::refresh() );
		$this->assertCount( 0, CruxLab::calls() );
	}

	public function test_origin_keeps_the_port_and_an_http_scheme_and_drops_the_path(): void {
		update_option( 'home', 'http://site.example:8080/blog/' );
		$this->assertSame( 'http://site.example:8080', Client::origin() );
	}

	public function test_page_makes_two_calls_with_the_permalink_and_saves_the_p75s(): void {
		$this->connect();
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		CruxLab::use( array( 'ok-origin', 'not-found' ) );
		$result = Client::page( 'post:' . $post );

		$this->assertSame( array( 'done', 'saved', 'none' ), array( $result['outcome'], $result['phone'], $result['desktop'] ) );
		$calls = CruxLab::calls();
		$this->assertCount( 2, $calls );
		foreach ( $calls as $i => $call ) {
			$this->assertSame( array( 'url', 'formFactor', 'metrics' ), array_keys( $call['body'] ) );
			$this->assertSame( get_permalink( $post ), $call['body']['url'] );
			$this->assertSame( array( 'PHONE', 'DESKTOP' )[ $i ], $call['body']['formFactor'] );
			$this->assertStringContainsString( '/v1/records:queryRecord?', $call['url'] );
		}
		$page = Saved::pages()[ 'post:' . $post ];
		$this->assertSame(
			array(
				'lcp' => 2100.0,
				'inp' => 150.0,
				'cls' => 0.05,
			),
			$page['phone']
		);
		$this->assertSame( 'empty', $page['desktop'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}$/', $page['end'] );
		$this->assertIsInt( $page['fetched'] );
	}

	public function test_page_without_a_link_makes_no_call(): void {
		$this->connect();
		CruxLab::use( array( 'ok-origin' ) );
		$this->assertSame( array( 'outcome' => 'no_url' ), Client::page( 'search' ) );
		$this->assertSame( array( 'outcome' => 'no_url' ), Client::page( 'post:999999' ) );
		$this->assertCount( 0, CruxLab::calls() );
	}

	public function test_page_failing_on_both_saves_nothing(): void {
		$this->connect();
		CruxLab::use( array( 'server' ) );
		$result = Client::page( 'home' );
		$this->assertSame( array( 'failed', 'failed' ), array( $result['phone'], $result['desktop'] ) );
		$this->assertCount( 2, CruxLab::calls() );
		$this->assertSame( array(), Saved::pages() );
	}

	public function test_the_51st_page_drops_the_one_fetched_longest_ago(): void {
		$this->connect();
		$pages = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$pages[ 'term:' . $i ] = array(
				'phone'   => 'empty',
				'fetched' => 1000 + ( 7 === $i ? 0 : $i ),
			);
		}
		update_option( Saved::PAGES, $pages, false );
		CruxLab::use( array( 'ok-origin' ) );
		Client::page( 'home' );

		$saved = Saved::pages();
		$this->assertCount( 50, $saved );
		$this->assertArrayNotHasKey( 'term:7', $saved );
		$this->assertArrayHasKey( 'home', $saved );
		$this->assertArrayHasKey( 'term:1', $saved );
	}
}
