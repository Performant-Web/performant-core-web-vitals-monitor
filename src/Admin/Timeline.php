<?php
/**
 * The Overview's 90-day timeline: inline SVG, no script, no library (SPEC F6, §9).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Compare;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Store;

/**
 * One chart a metric: the site's p75 over the 7 days ending each day, the thresholds, the change days.
 */
final class Timeline {

	const DAYS   = 90;
	const RANGE  = 7;
	const WIDTH  = 720;
	const HEIGHT = 140;
	const STEP   = 8;

	/**
	 * The three charts and the link to the Changes tab. Two queries of ours.
	 *
	 * @param string $device all, phone or desktop.
	 */
	public static function render( string $device ): string {
		$today = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		$sums  = array();
		foreach ( Store::sums( $today->modify( '-95 days' )->format( 'Y-m-d' ), $today->format( 'Y-m-d' ), $device, 'day' ) as $row ) {
			$sums[ (string) $row['day'] ] = $row;
		}
		return self::build( $sums, $device, false );
	}

	/**
	 * The three charts from daily sums the caller gives (a page's, F9): a metric with no figure says how far it got.
	 *
	 * @param array<string,array<string,mixed>> $sums   Daily sums keyed by Y-m-d, from 96 days ago.
	 * @param string                            $device all, phone or desktop.
	 */
	public static function series_html( array $sums, string $device ): string {
		return self::build( $sums, $device, true );
	}

	/**
	 * The charts and the link to the Changes tab.
	 *
	 * @param array<string,array<string,mixed>> $sums   Daily sums keyed by day.
	 * @param string                            $device all, phone or desktop.
	 * @param bool                              $page   Whether the series is one page's.
	 */
	private static function build( array $sums, string $device, bool $page ): string {
		$today = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		$days  = array();
		for ( $i = self::DAYS - 1; $i >= 0; $i-- ) {
			$days[] = $today->modify( "-{$i} days" )->format( 'Y-m-d' );
		}
		$marks = self::marks( Log::rows_between( $days[0], $days[ self::DAYS - 1 ] ) );

		$out = '<div class="perfvitals-timeline">';
		foreach ( array_keys( Overview::TITLES ) as $metric ) {
			$out .= self::chart( $metric, $days, $sums, $marks, $page );
		}
		$url  = add_query_arg(
			array(
				'page'   => Screen::SLUG,
				'tab'    => 'changes',
				'device' => $device,
			),
			admin_url( 'tools.php' )
		);
		$out .= '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'See every change on the Changes tab', 'performant-core-web-vitals-monitor' ) . '</a></p></div>';
		return $out;
	}

	/**
	 * Change rows by day.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows ordered by happened, id.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function marks( array $rows ): array {
		$by = array();
		foreach ( $rows as $row ) {
			$by[ (string) $row['day'] ][] = $row;
		}
		return $by;
	}

	/**
	 * One metric's chart: its heading, line, thresholds and change-day marks.
	 *
	 * @param string                                       $metric lcp, inp or cls.
	 * @param array<int,string>                            $days   The 90 days.
	 * @param array<string,array<string,mixed>>            $sums   Daily sums.
	 * @param array<string,array<int,array<string,mixed>>> $marks  Change rows by day.
	 * @param bool                                         $page   One page's series: the notice shows the best 7-day count.
	 */
	private static function chart( string $metric, array $days, array $sums, array $marks, bool $page = false ): string {
		list( $good, $poor ) = Buckets::THRESHOLDS[ $metric ];
		$points              = array();
		$top                 = (float) $poor;
		$last_n              = 0;
		$best_n              = 0;
		foreach ( $days as $i => $day ) {
			$counts = self::counts_with_history( $metric, $day, $sums );
			$p75    = Buckets::p75( $metric, $counts );
			$best_n = max( $best_n, array_sum( $counts ) );
			if ( self::DAYS - 1 === $i ) {
				$last_n = array_sum( $counts );
			}
			if ( null !== $p75 ) {
				$points[ $i ] = $p75;
				$top          = max( $top, $p75['value'] );
			}
		}
		$max = 1.1 * $top;
		$y   = static fn ( float $v ): string => self::num( self::HEIGHT - $v / $max * self::HEIGHT );

		$path = '';
		foreach ( $points as $i => $p75 ) {
			$cmd   = isset( $points[ $i - 1 ] ) ? 'L' : 'M';
			$path .= $cmd . self::num( $i * self::STEP + self::STEP / 2 ) . ' ' . $y( $p75['value'] ) . ' ';
		}

		$svg  = '<svg viewBox="0 0 ' . self::WIDTH . ' ' . self::HEIGHT . '" class="perfvitals-chart" role="img" aria-label="' . esc_attr( self::label( $metric, $points[ self::DAYS - 1 ] ?? null, $page ? $best_n : $last_n, count( $marks ) ) ) . '">';
		$svg .= '<line class="perfvitals-good" x1="0" x2="' . self::WIDTH . '" y1="' . $y( (float) $good ) . '" y2="' . $y( (float) $good ) . '"/>';
		$svg .= '<line class="perfvitals-poor" x1="0" x2="' . self::WIDTH . '" y1="' . $y( (float) $poor ) . '" y2="' . $y( (float) $poor ) . '"/>';
		foreach ( $days as $i => $day ) {
			if ( isset( $marks[ $day ] ) ) {
				$x    = self::num( $i * self::STEP + self::STEP / 2 );
				$svg .= '<g><title>' . esc_html( self::mark_title( $day, $marks[ $day ] ) ) . '</title><line class="perfvitals-mark" x1="' . $x . '" x2="' . $x . '" y1="0" y2="' . self::HEIGHT . '"/></g>';
			}
		}
		if ( '' !== $path ) {
			$svg .= '<path class="perfvitals-line" d="' . esc_attr( trim( $path ) ) . '"/>';
		}
		$svg .= '</svg>';
		$note = $page && array() === $points ? '<p>' . esc_html( Buckets::not_enough( $best_n ) ) . '</p>' : '';
		return '<h3>' . esc_html( Compare::NAMES[ $metric ] ) . '</h3>' . $note . $svg;
	}

	/**
	 * Counters for the 7 days ending on a date, whether or not it is in the 90.
	 *
	 * @param string                            $metric lcp, inp or cls.
	 * @param string                            $day    Y-m-d.
	 * @param array<string,array<string,mixed>> $sums   Daily sums.
	 * @return array<int,int>
	 */
	private static function counts_with_history( string $metric, string $day, array $sums ): array {
		$prefix = Buckets::PREFIXES[ $metric ];
		$counts = array_fill( 0, Buckets::OPEN + 1, 0 );
		$end    = new DateTimeImmutable( $day, wp_timezone() );
		for ( $j = 0; $j < self::RANGE; $j++ ) {
			$key = $end->modify( "-{$j} days" )->format( 'Y-m-d' );
			if ( isset( $sums[ $key ] ) ) {
				foreach ( $counts as $b => $unused ) {
					$counts[ $b ] += (int) $sums[ $key ][ $prefix . $b ];
				}
			}
		}
		return $counts;
	}

	/**
	 * The chart's accessible label.
	 *
	 * @param string                                  $metric lcp, inp or cls.
	 * @param array{value:float,open:bool,n:int}|null $point  Today's point.
	 * @param int                                     $n      Samples in the last 7 days.
	 * @param int                                     $marked Days with changes.
	 */
	private static function label( string $metric, ?array $point, int $n, int $marked ): string {
		$names = array(
			'good'              => __( 'Good', 'performant-core-web-vitals-monitor' ),
			'needs-improvement' => __( 'Needs improvement', 'performant-core-web-vitals-monitor' ),
			'poor'              => __( 'Poor', 'performant-core-web-vitals-monitor' ),
		);
		$now   = null === $point
			? Buckets::not_enough( $n )
			: Buckets::format( $metric, $point ) . ', ' . ( $names[ Buckets::rating( $metric, $point ) ] ?? '' );
		/* translators: 1: metric name, 2: the latest figure and its rating. */
		$text = sprintf( __( '%1$s over the last 90 days. Last 7 days: %2$s.', 'performant-core-web-vitals-monitor' ), Compare::NAMES[ $metric ], $now );
		/* translators: %d: number of days. */
		return $text . ' ' . sprintf( _n( '%d day with changes.', '%d days with changes.', $marked, 'performant-core-web-vitals-monitor' ), $marked );
	}

	/**
	 * A change day's tooltip: its date, then each row on its own line.
	 *
	 * @param string                         $day  Y-m-d.
	 * @param array<int,array<string,mixed>> $rows The day's rows.
	 */
	private static function mark_title( string $day, array $rows ): string {
		$date  = new DateTimeImmutable( $day . ' 12:00:00', wp_timezone() );
		$lines = array( wp_date( (string) get_option( 'date_format' ), $date->getTimestamp() ) );
		foreach ( $rows as $row ) {
			$lines[] = Log::text( $row );
		}
		return implode( "\n", $lines );
	}

	/**
	 * A coordinate with at most two decimals.
	 *
	 * @param float|int $value The number.
	 */
	private static function num( $value ): string {
		return rtrim( rtrim( sprintf( '%.2F', $value ), '0' ), '.' );
	}
}
