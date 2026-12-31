<?php
/**
 * Status: the first matching line of the status header (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * Reads the run state and the options. The Google key option (autoload off) is read only when
 * Google's last answer calls for a line, so the usual header costs no extra query.
 */
final class Status {

	/**
	 * The header line to show: the first that matches, top to bottom.
	 *
	 * @return array{colour:string,code:string,text:string,fix:string}
	 */
	public static function header(): array {
		$state     = Lifecycle::state();
		$measuring = '1' === (string) get_option( 'perfvitals_measuring', '0' );

		$line = self::table_error( $state )
			?? self::google_refused( $state )
			?? self::test_failed( $state, $measuring )
			?? self::paused( $measuring )
			?? self::no_visits( $state, $measuring )
			?? self::row_cap( $state )
			?? self::google_failed( $state )
			?? self::job_failed( $state )
			?? self::daily_stale( $state );
		if ( null !== $line ) {
			return $line;
		}
		if ( $measuring ) {
			$from = ( new \DateTimeImmutable( Sampling::today(), wp_timezone() ) )->modify( '-27 days' )->format( 'Y-m-d' );
			$n    = Store::views_between( $from, Sampling::today() );
			/* translators: 1: percent of visits, 2: number of visits. */
			$text = sprintf( __( 'Measuring %1$d%% of visits. %2$s measured in the last 28 days.', 'performant-core-web-vitals-monitor' ), Sampling::rate(), number_format_i18n( $n ) );
			return self::line( 'green', 'measuring', $text );
		}
		return self::line( 'grey', 'off', __( 'Measuring is off.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * The plugin's own values for Copy diagnostics, Site Health and the CLI: label => value, in order.
	 * Built from an allow-list; the Google key is only tested for being set, never read out.
	 *
	 * @return array<string,string>
	 */
	public static function diagnostics(): array {
		$state = Lifecycle::state();
		$test  = $state['last_test'] ?? null;
		if ( is_array( $test ) && array_key_exists( 'ok', $test ) ) {
			/* translators: %s: HTTP status or error. */
			$test_text = $test['ok'] ? 'answered' : sprintf( 'failed (%s)', (string) ( $test['code'] ?? '' ) );
		} else {
			$test_text = 'not run';
		}
		$from   = ( new \DateTimeImmutable( Sampling::today(), wp_timezone() ) )->modify( '-27 days' )->format( 'Y-m-d' );
		$google = get_option( 'perfvitals_crux_key', '' );
		$daily  = (int) ( $state['daily_finished_at'] ?? 0 );
		$sent   = (int) ( $state['summary_sent_at'] ?? 0 );
		$jobs   = array();
		// Looked up by each job's name: WP-Cron's hooks match case and underscores exactly.
		$names = array(
			'PauseCheck' => Jobs\PauseCheck::NAME,
			'Daily'      => Jobs\Daily::NAME,
			'Record'     => Jobs\Record::NAME,
			'Summary'    => Jobs\Summary::NAME,
			'CruxWeekly' => Jobs\CruxWeekly::NAME,
		);
		foreach ( $names as $job => $name ) {
			$status = Core\Jobs::status( $name );
			$next   = null !== $status['scheduled'] ? gmdate( 'Y-m-d H:i', $status['scheduled'] ) . ' UTC' : 'none';
			$jobs[] = $job . ': ' . $status['runner'] . ', next ' . $next;
		}
		return array(
			'Measuring'                   => '1' === (string) get_option( 'perfvitals_measuring', '0' ) ? 'on' : 'off',
			'Share of visits measured'    => Sampling::rate() . '%',
			'Paused today'                => Sampling::is_paused() ? 'yes' : 'no',
			'Measurement rows'            => (string) self::safe_count( array( Store::class, 'count_rows' ) ),
			'Samples in the last 28 days' => (string) self::safe_count( static fn(): int => Store::views_between( $from, Sampling::today() ) ),
			'Last Test'                   => $test_text,
			'Changes recorded'            => (string) Changes\Log::count_rows(),
			'Google'                      => is_string( $google ) && '' !== $google ? 'connected' : 'not connected',
			"Google's last answer"        => (string) ( $state['google_status'] ?? 'none' ),
			'Daily tidy-up last finished' => $daily > 0 ? gmdate( 'Y-m-d', $daily ) : 'never',
			'Weekly summary'              => Jobs\Summary::on() ? 'on' : 'off',
			'Last summary sent'           => $sent > 0 ? gmdate( 'Y-m-d', $sent ) : 'never',
			'Weekly Google refresh'       => Jobs\CruxWeekly::on() ? 'on' : 'off',
			'Jobs'                        => implode( '; ', $jobs ),
			'Table'                       => is_string( $state['table_error'] ?? null ) && '' !== $state['table_error'] ? $state['table_error'] : 'ok',
		);
	}

	/**
	 * A count that reads 0 when the table is missing.
	 *
	 * @param callable $read Reads the count.
	 */
	private static function safe_count( callable $read ): int {
		try {
			return (int) $read();
		} catch ( \RuntimeException $e ) {
			return 0;
		}
	}

	/**
	 * Line 1.
	 *
	 * @param array<string,mixed> $state Run state.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function table_error( array $state ): ?array {
		if ( empty( $state['table_error'] ) || ! is_string( $state['table_error'] ) ) {
			return null;
		}
		/* translators: %s: database error. */
		return self::line( 'red', 'table_error', sprintf( __( "The plugin's tables could not be created: %s", 'performant-core-web-vitals-monitor' ), $state['table_error'] ) );
	}

	/**
	 * Connected, and Google refused the key on its last call (F8, red).
	 *
	 * @param array<string,mixed> $state Run state.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function google_refused( array $state ): ?array {
		$status = $state['google_status'] ?? null;
		if ( ! in_array( $status, array( 400, 401, 403 ), true ) || ! Crux\Saved::connected() ) {
			return null;
		}
		return self::line( 'red', 'google_refused', __( 'Google no longer accepts the key.', 'performant-core-web-vitals-monitor' ), __( 'Copy the whole key; switch on the Chrome UX Report API in that Google Cloud project; if the key is restricted, allow this server.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * Connected, and Google's last call in the past 24 hours hit the limit or got no answer (F8, amber).
	 *
	 * @param array<string,mixed> $state Run state.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function google_failed( array $state ): ?array {
		$status = $state['google_status'] ?? null;
		$failed = 429 === $status || 'error' === $status || ( is_int( $status ) && $status >= 500 );
		if ( ! $failed || time() - (int) ( $state['google_at'] ?? 0 ) >= DAY_IN_SECONDS || ! Crux\Saved::connected() ) {
			return null;
		}
		if ( 429 === $status ) {
			return self::line( 'amber', 'google_busy', Crux\Routes::message( 'google_busy', '' ) );
		}
		$error = $state['google_error'] ?? null;
		$why   = 'error' === $status && is_string( $error ) && '' !== $error ? $error : (string) $status;
		return self::line( 'amber', 'google_unreachable', Crux\Routes::message( 'google_unreachable', $why ) );
	}

	/**
	 * Line 3 of F8's table: the last Test failed.
	 *
	 * @param array<string,mixed> $state     Run state.
	 * @param bool                $measuring Whether measuring is on.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function test_failed( array $state, bool $measuring ): ?array {
		$test = $state['last_test'] ?? null;
		if ( ! $measuring || ! is_array( $test ) || ! array_key_exists( 'ok', $test ) || $test['ok'] ) {
			return null;
		}
		/* translators: %s: HTTP status or error. */
		$text = sprintf( __( "Visitors' browsers can't reach the measurement address (%s).", 'performant-core-web-vitals-monitor' ), (string) ( $test['code'] ?? '' ) );
		/* translators: %s: the measurement address. */
		$fix = sprintf( __( 'A security plugin or firewall may be blocking the REST API for logged-out visitors. Allow POST requests to %s.', 'performant-core-web-vitals-monitor' ), rest_url( 'performant-vitals/v1/collect' ) );
		return self::line( 'amber', 'test_failed', $text, $fix );
	}

	/**
	 * Measuring paused until midnight.
	 *
	 * @param bool $measuring Whether measuring is on.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function paused( bool $measuring ): ?array {
		if ( ! $measuring || ! Sampling::is_paused() ) {
			return null;
		}
		return self::line( 'amber', 'paused', __( 'Measuring is paused until midnight: this site had more visits today than the plugin measures in a day. The share of visits measured lowers itself tomorrow.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * Measuring for 24 hours and no visit counted today or yesterday.
	 *
	 * @param array<string,mixed> $state     Run state.
	 * @param bool                $measuring Whether measuring is on.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function no_visits( array $state, bool $measuring ): ?array {
		// After Clear measurements (F13) the 24 hours count again from the clear.
		$since = max( (int) ( $state['measuring_since'] ?? 0 ), (int) ( $state['cleared_at'] ?? 0 ) );
		if ( ! $measuring || $since <= 0 || time() - $since < DAY_IN_SECONDS ) {
			return null;
		}
		$today     = Sampling::today();
		$yesterday = ( new \DateTimeImmutable( $today, wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
		if ( Store::views_between( $yesterday, $today ) > 0 ) {
			return null;
		}
		$latest = Store::latest_day();
		$date   = null !== $latest ? self::day_text( $latest ) : self::time_text( $since );
		/* translators: %s: a date. */
		$text = sprintf( __( 'No visit has been measured since %s.', 'performant-core-web-vitals-monitor' ), $date );
		return self::line( 'amber', 'no_visits', $text, __( 'Open a public page logged out and look for `perfvitals-config` in its source. If it isn\'t there, clear your page cache. Then press Test.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * Wait for consent is on, measuring has been on for 24 hours and no visit was counted today or yesterday.
	 */
	public static function consent_silent(): bool {
		if ( '1' !== (string) get_option( 'perfvitals_wait_consent', '0' ) || '1' !== (string) get_option( 'perfvitals_measuring', '0' ) ) {
			return false;
		}
		$since = (int) ( Lifecycle::state()['measuring_since'] ?? 0 );
		if ( $since <= 0 || time() - $since < DAY_IN_SECONDS ) {
			return false;
		}
		$today     = Sampling::today();
		$yesterday = ( new \DateTimeImmutable( $today, wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
		return 0 === Store::views_between( $yesterday, $today );
	}

	/**
	 * Older rows were removed to stay under the cap.
	 *
	 * @param array<string,mixed> $state Run state.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function row_cap( array $state ): ?array {
		if ( empty( $state['rowcap_deleted'] ) ) {
			return null;
		}
		/* translators: %s: the row cap. */
		$text = sprintf( __( 'Older measurements were removed early to stay under %s rows.', 'performant-core-web-vitals-monitor' ), number_format_i18n( (int) $state['rowcap_deleted'] ) );
		return self::line( 'amber', 'row_cap', $text, __( 'Raise the cap with the `perfvitals_max_rows` filter.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * A background task failed.
	 *
	 * @param array<string,mixed> $state Run state.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function job_failed( array $state ): ?array {
		$failed = $state['failed_job'] ?? null;
		if ( ! is_array( $failed ) || empty( $failed['job'] ) ) {
			return null;
		}
		/* translators: 1: task name, 2: error. */
		$text = sprintf( __( 'A background task failed (%1$s): %2$s.', 'performant-core-web-vitals-monitor' ), (string) $failed['job'], rtrim( (string) ( $failed['error'] ?? '' ), '.' ) );
		return self::line( 'amber', 'job_failed', $text, __( 'It is tried again by itself. If this line stays, press Copy diagnostics and ask for support.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * The daily tidy-up has not finished for 48 hours.
	 *
	 * @param array<string,mixed> $state Run state.
	 * @return array{colour:string,code:string,text:string,fix:string}|null
	 */
	private static function daily_stale( array $state ): ?array {
		$when = (int) ( $state['daily_finished_at'] ?? $state['setup_at'] ?? 0 );
		if ( $when <= 0 || time() - $when <= 2 * DAY_IN_SECONDS ) {
			return null;
		}
		/* translators: %s: a date. */
		$text = sprintf( __( "The daily tidy-up hasn't run since %s.", 'performant-core-web-vitals-monitor' ), self::time_text( $when ) );
		return self::line( 'amber', 'daily_stale', $text, __( 'Check that scheduled tasks run on this site: Tools → Site Health.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * Print the header as a notice.
	 */
	public static function render(): string {
		$line  = self::header();
		$class = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'green' => 'notice-success',
			'grey'  => 'notice-info',
		)[ $line['colour'] ];
		$html  = '<div class="notice inline perfvitals-status perfvitals-status--' . esc_attr( $line['colour'] ) . ' ' . $class . '"><p><strong>' . esc_html( $line['text'] ) . '</strong></p>';
		if ( '' !== $line['fix'] ) {
			$html .= '<p>' . esc_html( $line['fix'] ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * Build a line.
	 *
	 * @param string $colour red, amber, green or grey.
	 * @param string $code   The line's code.
	 * @param string $text   Its text.
	 * @param string $fix    Its fix, or empty.
	 * @return array{colour:string,code:string,text:string,fix:string}
	 */
	private static function line( string $colour, string $code, string $text, string $fix = '' ): array {
		return array(
			'colour' => $colour,
			'code'   => $code,
			'text'   => $text,
			'fix'    => $fix,
		);
	}

	/**
	 * A Y-m-d day in the site's date format.
	 *
	 * @param string $day Y-m-d.
	 */
	private static function day_text( string $day ): string {
		$time = ( new \DateTimeImmutable( $day, wp_timezone() ) )->getTimestamp();
		return self::time_text( $time );
	}

	/**
	 * A timestamp as a site-time date.
	 *
	 * @param int $time Unix time.
	 */
	private static function time_text( int $time ): string {
		return (string) wp_date( (string) get_option( 'date_format' ), $time );
	}
}
