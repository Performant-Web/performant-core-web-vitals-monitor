<?php
/**
 * Signature: signing and checking a page key and template (SPEC F1, F2).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Signature;
use WP_UnitTestCase;

/**
 * Covers the acceptance criteria of issue #9 for Signature.
 */
class SignatureTest extends WP_UnitTestCase {

	const SECRET = '0123456789abcdef0123456789abcdef';

	/**
	 * Store a known secret for the test.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'perfvitals_secret', self::SECRET, true );
	}

	/**
	 * The first 16 characters of the HMAC, computed by hand.
	 */
	public function test_sign_is_first_16_hex_characters_of_hmac(): void {
		$expected = substr( hash_hmac( 'sha256', 'post:123|single:post', self::SECRET ), 0, 16 );
		$this->assertSame( $expected, Signature::sign( 'post:123', 'single:post' ) );
	}

	/**
	 * The shape the browser and the collect route expect.
	 */
	public function test_sign_is_sixteen_lowercase_hex(): void {
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', Signature::sign( 'post:123', 'single:post' ) );
	}

	/**
	 * A signature is accepted only for the exact key and template it was made for.
	 */
	public function test_check_accepts_own_signature_and_refuses_others(): void {
		$signature = Signature::sign( 'post:123', 'single:post' );

		$this->assertTrue( Signature::check( 'post:123', 'single:post', $signature ) );
		$this->assertFalse( Signature::check( 'post:124', 'single:post', $signature ) );
		$this->assertFalse( Signature::check( 'post:123', 'single:page', $signature ) );

		$tampered = substr( $signature, 0, 15 ) . ( '0' === substr( $signature, -1 ) ? '1' : '0' );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', $tampered ) );
	}

	/**
	 * Without a stored secret nothing is printed or stored, and nothing is accepted.
	 */
	public function test_no_secret_means_empty_signature_and_no_check(): void {
		delete_option( 'perfvitals_secret' );

		$this->assertSame( '', Signature::sign( 'post:123', 'single:post' ) );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', '' ) );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', '0123456789abcdef' ) );
		$this->assertSame( '', get_option( 'perfvitals_secret', '' ), 'sign() must not create a secret.' );
	}

	/**
	 * On multisite, each site has its own secret: a signature from site 1 is refused on site 2.
	 */
	public function test_signature_from_one_site_is_refused_on_another(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite run (MULTISITE=on).' );
		}
		$second = self::factory()->blog->create();

		update_option( 'perfvitals_secret', self::SECRET, true );
		$signature = Signature::sign( 'post:123', 'single:post' );

		switch_to_blog( $second );
		update_option( 'perfvitals_secret', 'fedcba9876543210fedcba9876543210', true );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', $signature ) );
		restore_current_blog();
	}
}
