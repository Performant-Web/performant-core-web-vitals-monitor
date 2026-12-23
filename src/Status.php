<?php
/**
 * Status: the first matching line of the status header (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

/**
 * Reads the run state and the options; the two Google lines come with F7.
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
			?? self::test_failed( $state, $measuring )
			?? self::paused( $measuring )
			?? self::no_visits( $state, $measuring )
			?? self::row_cap( $state )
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
	 * Line 3 of F8's table without Google: the last Test failed.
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
		$since = (int) ( $state['measuring_since'] ?? 0 );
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
