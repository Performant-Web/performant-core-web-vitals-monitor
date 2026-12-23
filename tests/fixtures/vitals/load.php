<?php
/**
 * Load a vitals scenario: wp eval-file tests/fixtures/vitals/load.php <scenario>
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WP-CLI's $args.

use Performant\CoreWebVitalsMonitor\Tests\Fixtures\Lab;

require_once __DIR__ . '/Lab.php';

try {
	Lab::load( (string) ( $args[0] ?? '' ) );
	echo "Loaded.\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
} catch ( InvalidArgumentException $perfvitals_error ) {
	echo 'Error: ' . $perfvitals_error->getMessage() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	if ( class_exists( 'WP_CLI' ) ) {
		WP_CLI::halt( 1 );
	}
}
