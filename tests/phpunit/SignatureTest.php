<?php
/**
 * Signature: sign and check a page key with its template (SPEC F1, F2).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Signature;
use WP_UnitTestCase;

/**
 * The fixture secrets are plain words so the secret scan cannot mistake them for keys.
 */
class SignatureTest extends WP_UnitTestCase {

	const SECRET = 'test-only-not-a-secret-000001';

	public function set_up() {
		parent::set_up();
		update_option( 'perfvitals_secret', self::SECRET );
	}

	public function test_sign_is_the_first_16_hex_characters_of_the_hmac() {
		$sig = Signature::sign( 'post:123', 'single:post' );
		$this->assertSame( substr( hash_hmac( 'sha256', 'post:123|single:post', self::SECRET ), 0, 16 ), $sig );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', $sig );
	}

	public function test_check_accepts_only_the_right_signature() {
		$sig = Signature::sign( 'post:123', 'single:post' );
		$this->assertTrue( Signature::check( 'post:123', 'single:post', $sig ) );
		$this->assertFalse( Signature::check( 'post:124', 'single:post', $sig ) );
		$this->assertFalse( Signature::check( 'post:123', 'single:page', $sig ) );
		$changed = ( 'a' === $sig[0] ? 'b' : 'a' ) . substr( $sig, 1 );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', $changed ) );
	}

	public function test_without_a_secret_nothing_is_signed_or_accepted() {
		$sig = Signature::sign( 'post:123', 'single:post' );
		delete_option( 'perfvitals_secret' );
		$this->assertSame( '', Signature::sign( 'post:123', 'single:post' ) );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', $sig ) );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', '' ) );
	}

	/**
	 * Multisite: each site has its own secret.
	 */
	public function test_a_signature_from_one_site_is_refused_on_another() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$sig  = Signature::sign( 'post:123', 'single:post' );
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		update_option( 'perfvitals_secret', 'test-only-not-a-secret-000002' );
		$this->assertFalse( Signature::check( 'post:123', 'single:post', $sig ) );
		restore_current_blog();
		$this->assertTrue( Signature::check( 'post:123', 'single:post', $sig ) );
	}
}
