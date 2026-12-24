<?php
/**
 * Safe HTTP (CORE C7).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Core;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Http;
use Performant\CoreWebVitalsMonitor\Tests\Fixtures\CruxLab;
use WP_UnitTestCase;

/**
 * Covers Http, answered by the CrUX lab.
 */
class HttpTest extends WP_UnitTestCase {

	const KEY = 'FAKEKEY-perfvitals-0123456789';
	const URL = 'https://chromeuxreport.googleapis.com/v1/records:queryRecord?key=' . self::KEY;

	public function set_up() {
		parent::set_up();
		delete_option( Events::OPTION );
		CruxLab::reset();
		CruxLab::install();
	}

	public function tear_down() {
		CruxLab::uninstall();
		CruxLab::reset();
		parent::tear_down();
	}

	private function post(): array {
		return Http::post(
			self::URL,
			array(
				'origin'     => 'https://secret-body.example',
				'formFactor' => 'PHONE',
			),
			array( 'purpose' => 'crux_test' )
		);
	}

	public function test_ok_returns_status_and_decoded_body(): void {
		CruxLab::use( array( 'ok-origin' ) );
		$result = $this->post();
		$this->assertSame( 200, $result['status'] );
		$this->assertIsArray( $result['body'] );
		$this->assertArrayHasKey( 'record', $result['body'] );
		$this->assertNull( $result['error'] );
		$this->assertIsInt( $result['ms'] );
	}

	public function test_sends_json_with_the_defaults(): void {
		CruxLab::use( array( 'ok-origin' ) );
		$this->post();
		$calls = CruxLab::calls();
		$this->assertCount( 1, $calls );
		$this->assertSame( 'POST', $calls[0]['method'] );
		$this->assertSame(
			array(
				'origin'     => 'https://secret-body.example',
				'formFactor' => 'PHONE',
			),
			$calls[0]['body']
		);
		$this->assertSame( 'application/json', $calls[0]['args']['headers']['content-type'] );
		$this->assertSame( 8, $calls[0]['args']['timeout'] );
		$this->assertSame( 1048576, $calls[0]['args']['limit_response_size'] );
	}

	public function test_timeout_gives_null_status_and_the_error(): void {
		CruxLab::use( array( 'timeout' ) );
		$result = $this->post();
		$this->assertNull( $result['status'] );
		$this->assertNull( $result['body'] );
		$this->assertIsString( $result['error'] );
		$this->assertNotSame( '', $result['error'] );
	}

	public function test_non_json_body_is_null_and_status_kept(): void {
		CruxLab::use(
			array(
				array(
					'code' => 200,
					'body' => '<html>not json</html>',
				),
			)
		);
		$result = $this->post();
		$this->assertSame( 200, $result['status'] );
		$this->assertNull( $result['body'] );
		$this->assertNull( $result['error'] );
	}

	public function test_each_call_logs_one_entry_without_key_path_or_body(): void {
		CruxLab::use( array( 'quota', 'timeout' ) );
		$this->post();
		$this->post();
		$entries = array_reverse( Events::recent( 10 ) );
		$this->assertCount( 2, $entries );

		$this->assertSame( 'api_call', $entries[0]['type'] );
		$this->assertSame( 'chromeuxreport.googleapis.com', $entries[0]['data']['host'] );
		$this->assertSame( 429, $entries[0]['data']['status'] );
		$this->assertSame( 'crux_test', $entries[0]['data']['purpose'] );
		$this->assertIsInt( $entries[0]['data']['ms'] );
		$this->assertSame( 'error', $entries[1]['data']['status'] );

		$stored = (string) get_option( Events::OPTION );
		$this->assertStringNotContainsString( self::KEY, $stored );
		$this->assertStringNotContainsString( 'key=', $stored );
		$this->assertStringNotContainsString( 'records:queryRecord', $stored );
		$this->assertStringNotContainsString( 'secret-body', $stored );
	}
}
