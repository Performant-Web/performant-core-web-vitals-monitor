<?php
/**
 * The weekly summary email's subject and text (SPEC F14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Changes\Log;

/**
 * Builds the email from the site's figures and the change log. Prints no HTML and sends nothing.
 */
final class Summary {

	/**
	 * The email for the week before a day: three queries.
	 *
	 * @param DateTimeImmutable $today Today, in site time.
	 * @return array{subject:string,body:string,views:int,worse:bool}
	 */
	public static function build( DateTimeImmutable $today ): array {
		$from     = $today->modify( '-7 days' )->format( 'Y-m-d' );
		$to       = $today->modify( '-1 day' )->format( 'Y-m-d' );
		$sums     = Store::sums( $from, $to, 'all', 'site' )[0] ?? array(); // What range_figures() reads, kept for the visits.
		$now      = Stats::metrics( $sums );
		$previous = Stats::range_figures( 'site', null, $today->modify( '-14 days' )->format( 'Y-m-d' ), $today->modify( '-8 days' )->format( 'Y-m-d' ), 'all' );
		$views    = (int) ( $sums['views'] ?? 0 );
		$worse    = false;
		$lines    = array();
		foreach ( $now as $metric => $figure ) {
			$flag    = Stats::flag( $figure, $previous[ $metric ] );
			$worse   = $worse || 'worse' === $flag;
			$lines[] = self::metric_line( $metric, $figure, $previous[ $metric ], $flag );
		}

		$body = array_merge(
			/* translators: 1: first day, 2: last day. */
			array( sprintf( __( "This site's Core Web Vitals for %1\$s to %2\$s, all devices:", 'performant-core-web-vitals-monitor' ), self::day_text( $from ), self::day_text( $to ) ), '' ),
			$lines,
			/* translators: %s: number of visits. */
			array( '', sprintf( __( '%s measured visits.', 'performant-core-web-vitals-monitor' ), number_format_i18n( $views ) ), '' ),
			self::change_lines( $from, $to ),
			array(
				'',
				__( 'These figures show what was measured, not what lay behind a change.', 'performant-core-web-vitals-monitor' ),
				'',
				self::screen_url(),
				'',
				/* translators: %s: the screen's address. */
				sprintf( __( 'You get this email because the weekly summary is switched on at %s. Switch it off there.', 'performant-core-web-vitals-monitor' ), self::screen_url() ),
			)
		);

		return array(
			'subject' => self::subject( $worse, $to ),
			'body'    => implode( "\n", $body ) . "\n",
			'views'   => $views,
			'worse'   => $worse,
		);
	}

	/**
	 * The subject line.
	 *
	 * @param bool   $worse Whether any metric got worse.
	 * @param string $to    Y-m-d, the week's last day.
	 */
	private static function subject( bool $worse, string $to ): string {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		if ( $worse ) {
			/* translators: 1: site name, 2: the week's last day. */
			return sprintf( __( '[%1$s] Core Web Vitals got worse: week to %2$s', 'performant-core-web-vitals-monitor' ), $site, self::day_text( $to ) );
		}
		/* translators: 1: site name, 2: the week's last day. */
		return sprintf( __( '[%1$s] Core Web Vitals: week to %2$s', 'performant-core-web-vitals-monitor' ), $site, self::day_text( $to ) );
	}

	/**
	 * One metric's line, such as "LCP 2.4 s, Good (previous week 2.1 s, Good) — Got worse".
	 *
	 * @param string              $metric   Metric slug.
	 * @param array<string,mixed> $figure   This week's figure.
	 * @param array<string,mixed> $previous The previous week's figure.
	 * @param string              $flag     F4's flag.
	 */
	private static function metric_line( string $metric, array $figure, array $previous, string $flag ): string {
		$name = strtoupper( $metric );
		if ( null === $figure['p75'] ) {
			return $name . ': ' . Buckets::not_enough( (int) $figure['n'] );
		}
		$line = $name . ' ' . self::figure_text( $metric, $figure );
		/* translators: %s: the previous week's figure and rating. */
		$line .= ' (' . sprintf( __( 'previous week %s', 'performant-core-web-vitals-monitor' ), self::figure_text( $metric, $previous ) ) . ')';
		$flags = array(
			'worse'  => __( 'Got worse', 'performant-core-web-vitals-monitor' ),
			'better' => __( 'Improved', 'performant-core-web-vitals-monitor' ),
		);
		return isset( $flags[ $flag ] ) ? $line . ' — ' . $flags[ $flag ] : $line;
	}

	/**
	 * A figure and its rating, such as "2.4 s, Good", or the not-enough text.
	 *
	 * @param string              $metric Metric slug.
	 * @param array<string,mixed> $figure The figure.
	 */
	private static function figure_text( string $metric, array $figure ): string {
		if ( null === $figure['p75'] ) {
			return Buckets::not_enough( (int) $figure['n'] );
		}
		$ratings = array(
			'good'              => __( 'Good', 'performant-core-web-vitals-monitor' ),
			'needs-improvement' => __( 'Needs improvement', 'performant-core-web-vitals-monitor' ),
			'poor'              => __( 'Poor', 'performant-core-web-vitals-monitor' ),
		);
		return Buckets::format( $metric, $figure['p75'], (int) $figure['n'] ) . ', ' . ( $ratings[ $figure['rating'] ] ?? '' );
	}

	/**
	 * The changes recorded in the week, as the Changes tab words them.
	 *
	 * @param string $from Y-m-d, first day.
	 * @param string $to   Y-m-d, last day.
	 * @return string[]
	 */
	private static function change_lines( string $from, string $to ): array {
		$rows = Log::rows_between( $from, $to );
		if ( ! $rows ) {
			return array( __( 'No changes recorded.', 'performant-core-web-vitals-monitor' ) );
		}
		$lines = array( __( 'Changes recorded this week:', 'performant-core-web-vitals-monitor' ) );
		foreach ( $rows as $row ) {
			$lines[] = '- ' . self::day_text( (string) $row['day'] ) . ': ' . Log::text( $row );
		}
		return $lines;
	}

	/**
	 * The plugin screen's address.
	 */
	public static function screen_url(): string {
		return admin_url( 'tools.php?page=' . Admin\Screen::SLUG );
	}

	/**
	 * A Y-m-d day in the site's date format.
	 *
	 * @param string $day Y-m-d.
	 */
	private static function day_text( string $day ): string {
		return (string) wp_date( (string) get_option( 'date_format' ), ( new DateTimeImmutable( $day . ' 12:00:00', wp_timezone() ) )->getTimestamp() );
	}
}
