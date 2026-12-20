<?php
/**
 * Signs and checks a page key and template (SPEC F1, F2).
 *
 * The browser sends back a signature the site printed, so a message cannot create keys of its own.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * HMAC of "<key>|<template>" with the site's secret, cut to 16 hex characters.
 */
final class Signature {

	/** Characters kept from the HMAC: enough to stop guessing, short enough for the tag. */
	const LENGTH = 16;

	/**
	 * Signature for a page key and template, or '' when the site has no secret.
	 *
	 * An empty secret disables signing rather than making one here: the secret is made on
	 * activation only, never on a front-end request.
	 *
	 * @param string $key      Page key, e.g. "post:123".
	 * @param string $template Template, e.g. "single:post".
	 * @return string
	 */
	public static function sign( string $key, string $template ): string {
		$secret = self::secret();
		if ( '' === $secret ) {
			return '';
		}
		return substr( hash_hmac( 'sha256', $key . '|' . $template, $secret ), 0, self::LENGTH );
	}

	/**
	 * Whether the signature is the one this site would print for the key and template.
	 *
	 * @param string $key       Page key.
	 * @param string $template  Template.
	 * @param string $signature Signature sent back by the browser.
	 * @return bool
	 */
	public static function check( string $key, string $template, string $signature ): bool {
		$expected = self::sign( $key, $template );
		if ( '' === $expected ) {
			return false;
		}
		return hash_equals( $expected, $signature );
	}

	/**
	 * The stored secret. Never returned to a screen, a REST answer or a log.
	 *
	 * @return string
	 */
	private static function secret(): string {
		return (string) get_option( 'perfvitals_secret', '' );
	}
}
