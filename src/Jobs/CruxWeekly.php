<?php
/**
 * The weekly refresh of Google's figures for the site (SPEC F15).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Jobs;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Crux\Client;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Lifecycle;

/**
 * Once a week while connected and on: exactly F7's Refresh, never a page (SPEC §7). No retry before next week.
 */
final class CruxWeekly {

	const NAME   = 'crux_weekly';
	const OPTION = 'perfvitals_crux_weekly';

	/**
	 * Register the job with the runner. Adds actions only.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'run' ),
				'on_failure' => static function ( string $error ): void {
					Daily::note_failure( 'CruxWeekly', $error );
				},
				'on_success' => static function (): void {
					Daily::clear_failure( 'CruxWeekly' );
				},
			)
		);
	}

	/**
	 * Start the weekly schedule; the first run is a week away, as the owner has just seen fresh figures.
	 */
	public static function schedule(): void {
		self::register();
		Jobs::every( self::NAME, WEEK_IN_SECONDS );
	}

	/**
	 * Stop the schedule (the setting, Disconnect).
	 */
	public static function unschedule(): void {
		Jobs::cancel( self::NAME );
	}

	/**
	 * Whether the owner switched the weekly refresh on.
	 */
	public static function on(): bool {
		return '1' === (string) get_option( self::OPTION, '0' );
	}

	/**
	 * One run: two calls at most. Never more work to do.
	 */
	public static function run(): bool {
		if ( Lifecycle::dormant() || ! self::on() || ! Saved::connected() ) {
			return false;
		}
		// F8's red line stands until the owner saves a key Google accepts: asking again changes nothing.
		if ( in_array( Lifecycle::state()['google_status'] ?? null, array( 400, 401, 403 ), true ) ) {
			Events::record( self::NAME, array( 'result' => 'Weekly refresh skipped: Google refused the key' ) );
			return false;
		}
		$result = Client::refresh();
		Events::record(
			self::NAME,
			array(
				'result'  => 'Weekly refresh: ' . $result['outcome'],
				'phone'   => $result['phone'] ?? 'none',
				'desktop' => $result['desktop'] ?? 'none',
			)
		);
		return false;
	}
}
