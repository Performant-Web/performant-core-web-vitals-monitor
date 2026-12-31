<?php
/**
 * Plugin entry point.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::maybe_upgrade();
		add_action( 'wp_initialize_site', array( Lifecycle::class, 'initialize_site' ), 11 );
		add_action( 'wp_uninitialize_site', array( Lifecycle::class, 'uninitialize_site' ) );
		Collect\Route::init();
		Front\Tag::init();
		Rest::init();
		Admin\Screen::init();
		Core\Diagnostics::init();
		add_action( 'admin_init', array( Lifecycle::class, 'privacy_text' ) );
		Jobs\PauseCheck::register();
		Jobs\Daily::register();
		Jobs\Record::register();
		Jobs\Summary::register();
		Jobs\CruxWeekly::register();
		Changes\Recorder::init();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-vitals', Cli::class );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfvitals_loaded' );
	}
}
