<?php
/**
 * Uninstall (SPEC §14). Lifecycle::uninstall_site() lists what each site loses.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\CoreWebVitalsMonitor\Autoloader::register( __DIR__ . '/src' );
Performant\CoreWebVitalsMonitor\Lifecycle::uninstall();
