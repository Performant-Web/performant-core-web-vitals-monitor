<?php
/**
 * Registers the plugin's suggested privacy-policy text (CORE C13, SPEC §13).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Core;

/**
 * A thin wrapper over wp_add_privacy_policy_content(). Knows nothing about vitals and never prints.
 */
final class Privacy {

	/**
	 * Add one plugin's policy text to the Privacy Policy Guide. Does nothing when WordPress has no such function.
	 *
	 * @param string $name The plugin's name, as the guide lists it.
	 * @param string $html The policy text, as HTML.
	 */
	public static function register( string $name, string $html ): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( $name, $html );
	}
}
