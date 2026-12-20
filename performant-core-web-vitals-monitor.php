<?php
/**
 * Plugin Name:       Performant Core Web Vitals Monitor
 * Description:       See how fast your pages are for real visitors, by page and template, with every update marked on the timeline. Data stays on your site.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-core-web-vitals-monitor
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFVITALS_VERSION', '0.1.0' );
define( 'PERFVITALS_FILE', __FILE__ );
define( 'PERFVITALS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\CoreWebVitalsMonitor\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\CoreWebVitalsMonitor\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\CoreWebVitalsMonitor\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\CoreWebVitalsMonitor\Plugin::class, 'boot' ) );

register_activation_hook( __FILE__, array( Performant\CoreWebVitalsMonitor\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\CoreWebVitalsMonitor\Lifecycle::class, 'deactivate' ) );
