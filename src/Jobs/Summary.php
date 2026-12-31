<?php
/**
 * The weekly summary email's job (SPEC F14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Jobs;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Summary as Email;

/**
 * Runs daily at 08:00 site time while the summary is on; sends on the site's first day of the week, once.
 */
final class Summary {

	const NAME = 'summary';

	/**
	 * Register the job with the runner. Adds actions only.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'run' ),
				'on_failure' => static function ( string $error ): void {
					Daily::note_failure( 'Summary', $error );
				},
				'on_success' => static function (): void {
					Daily::clear_failure( 'Summary' );
				},
			)
		);
	}

	/**
	 * Start the daily schedule at 08:00 site time (the setting calls this).
	 */
	public static function schedule(): void {
		self::register();
		Jobs::daily_at( self::NAME, 8 * HOUR_IN_SECONDS );
	}

	/**
	 * Stop the schedule (the setting calls this).
	 */
	public static function unschedule(): void {
		Jobs::cancel( self::NAME );
	}

	/**
	 * Whether the owner switched the summary on.
	 */
	public static function on(): bool {
		return '1' === (string) get_option( 'perfvitals_summary', '0' );
	}

	/**
	 * One run. Never more work to do.
	 */
	public static function run(): bool {
		if ( Lifecycle::dormant() || ! self::on() ) {
			return false;
		}
		$today = new \DateTimeImmutable( 'today', wp_timezone() );
		$day   = $today->format( 'Y-m-d' );
		if ( (int) $today->format( 'w' ) !== (int) get_option( 'start_of_week', 1 ) || ( Lifecycle::state()['summary_sent_day'] ?? '' ) === $day ) {
			return false;
		}

		$email = Email::build( $today );
		if ( $email['views'] <= 0 ) {
			return self::skip( $day, 'nothing measured' );
		}
		if ( ! $email['worse'] && '1' === (string) get_option( 'perfvitals_summary_worse_only', '0' ) ) {
			return self::skip( $day, 'nothing got worse' );
		}

		if ( wp_mail( (string) get_option( 'admin_email' ), $email['subject'], $email['body'] ) ) {
			Lifecycle::update_state(
				array(
					'summary_sent_day'  => $day,
					'summary_sent_at'   => time(),
					'summary_failed_at' => null,
				)
			);
			Events::record( 'summary', array( 'result' => 'Summary sent' ) );
			return false;
		}
		Lifecycle::update_state(
			array(
				'summary_sent_day'  => $day,
				'summary_failed_at' => time(),
			)
		);
		Events::record( 'summary', array( 'result' => 'Summary could not be sent' ) );
		return false;
	}

	/**
	 * Note a week with nothing to send, so the day's later runs stop.
	 *
	 * @param string $day    Y-m-d, today.
	 * @param string $reason Why nothing was sent.
	 */
	private static function skip( string $day, string $reason ): bool {
		Lifecycle::update_state( array( 'summary_sent_day' => $day ) );
		Events::record( 'summary', array( 'result' => 'Summary skipped: ' . $reason ) );
		return false;
	}
}
