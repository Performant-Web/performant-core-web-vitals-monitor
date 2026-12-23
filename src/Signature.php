<?php
/**
 * Sign and check a page key with its template (SPEC F1, F2).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * A message must carry a signature the site itself printed, so it cannot create keys of its own.
 * The secret is made only on activation and ensure_site(), never here, and is never returned.
 */
final class Signature {

	/**
	 * The first 16 hex characters of the HMAC, or '' when the site has no secret.
	 *
	 * @param string $key      Page key.
	 * @param string $template Template name.
	 */
	public static function sign( string $key, string $template ): string {
		$secret = self::secret();
		if ( '' === $secret ) {
			return '';
		}
		return substr( hash_hmac( 'sha256', $key . '|' . $template, $secret ), 0, 16 );
	}

	/**
	 * Whether the signature is the one this site would print for the key and template.
	 *
	 * @param string $key       Page key.
	 * @param string $template  Template name.
	 * @param string $signature Signature received.
	 */
	public static function check( string $key, string $template, string $signature ): bool {
		$expected = self::sign( $key, $template );
		return '' !== $expected && hash_equals( $expected, $signature );
	}

	/**
	 * The stored secret, or '' when none (autoloaded option: no query).
	 */
	private static function secret(): string {
		$secret = get_option( 'perfvitals_secret', '' );
		return is_string( $secret ) ? $secret : '';
	}
}
