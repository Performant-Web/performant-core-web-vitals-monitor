<?php
/**
 * Compare: a change day to its before-and-after result (SPEC §9, F6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Front\PageIdentity;

/**
 * Reads figures through Stats and change days through Log. It says what happened after, never why.
 */
final class Compare {

	const NAMES = array(
		'lcp'  => 'LCP',
		'inp'  => 'INP',
		'cls'  => 'CLS',
		'ttfb' => 'TTFB',
		'fcp'  => 'FCP',
	);

	/**
	 * The result for one change day.
	 *
	 * @param string $day    Y-m-d change day, site time.
	 * @param string $device all, phone or desktop.
	 * @return array{result:string,text:string,metrics:array<string,mixed>,k:int,others:string[],templates:string[],measured:string,note:string,others_text:string}
	 */
	public static function for_day( string $day, string $device ): array {
		return self::for_days( array( $day ), $device )[ $day ];
	}

	/**
	 * The results for a page of change days: three queries of ours, whatever the number of days.
	 *
	 * @param string[] $days   Y-m-d change days, site time.
	 * @param string   $device all, phone or desktop.
	 * @return array<string,array{result:string,text:string,metrics:array<string,mixed>,k:int,others:string[],templates:string[],measured:string,note:string,others_text:string}> Day to what for_day() returns.
	 */
	public static function for_days( array $days, string $device ): array {
		if ( array() === $days ) {
			return array();
		}
		$today = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		$first = new DateTimeImmutable( min( $days ), wp_timezone() );
		$last  = min( ( new DateTimeImmutable( max( $days ), wp_timezone() ) )->modify( '+7 days' ), $today );
		$from  = $first->modify( '-7 days' )->format( 'Y-m-d' );
		$to    = $last->format( 'Y-m-d' );
		$data  = Stats::daily_sums( $from, $to, $device );
		$log   = array_column( Log::between( $from, $to ), 'day' );
		$out   = array();
		foreach ( $days as $day ) {
			$out[ $day ] = self::result( $day, $today, $data, $log );
		}
		return $out;
	}

	/**
	 * One day's result from the sums and the change days already read.
	 *
	 * @param string              $day   Y-m-d.
	 * @param DateTimeImmutable   $today Today, site time.
	 * @param array<string,mixed> $data  From Stats::daily_sums().
	 * @param string[]            $log   Days with a change.
	 * @return array{result:string,text:string,metrics:array<string,mixed>,k:int,others:string[],templates:string[],measured:string,note:string,others_text:string}
	 */
	private static function result( string $day, DateTimeImmutable $today, array $data, array $log ): array {
		$out = array(
			'result'      => 'too-soon',
			'text'        => __( 'Too soon to compare', 'performant-core-web-vitals-monitor' ),
			'metrics'     => array(),
			'k'           => 0,
			'others'      => array(),
			'templates'   => array(),
			'measured'    => '',
			'note'        => '',
			'others_text' => '',
		);
		$d   = new DateTimeImmutable( $day, wp_timezone() );
		if ( $d >= $today ) {
			return $out;
		}
		$shift = static fn ( DateTimeImmutable $from, int $n ): string => $from->modify( ( $n < 0 ? '' : '+' ) . $n . ' days' )->format( 'Y-m-d' );
		$last  = min( $d->modify( '+7 days' ), $today );
		$b     = array( $shift( $d, -7 ), $shift( $d, -1 ) );
		$a     = array( $shift( $d, 1 ), $last->format( 'Y-m-d' ) );
		$k     = (int) $d->diff( $last )->days;

		$before = Stats::metrics( Stats::add_sums( self::within( $data['site'], $b ) ) );
		$after  = Stats::metrics( Stats::add_sums( self::within( $data['site'], $a ) ) );
		$flags  = array();
		foreach ( $before as $metric => $old ) {
			$flags[ $metric ] = Stats::flag( $after[ $metric ], $old );
		}
		list( $out['result'], $out['text'] ) = self::verdict( $before, $after, $flags );
		$out['metrics']                      = array(
			'before' => $before,
			'after'  => $after,
			'flags'  => $flags,
		);
		$out['k']                            = $k;
		/* translators: 1: days before (7), 2: days after, as a number */
		$out['measured'] = sprintf( _n( 'Measured in the %1$d days before and the %2$d day after.', 'Measured in the %1$d days before and the %2$d days after.', $k, 'performant-core-web-vitals-monitor' ), 7, $k );
		$out['note']     = __( 'This shows what happened after the change, not what was behind it.', 'performant-core-web-vitals-monitor' );
		$out['others']   = self::others( $day, $shift( $d, -7 ), $shift( $d, 7 ), $log );
		if ( $out['others'] ) {
			/* translators: %s: comma-separated dates */
			$out['others_text'] = sprintf( __( 'Other changes in these two weeks: %s.', 'performant-core-web-vitals-monitor' ), implode( ', ', $out['others'] ) );
		}
		$out['templates'] = self::templates( $data['templates'], $b, $a );
		return $out;
	}

	/**
	 * The rows of the days inside a range.
	 *
	 * @param array<string,array<string,mixed>> $by_day Day to row.
	 * @param string[]                          $range  From and to.
	 * @return array<int,array<string,mixed>>
	 */
	private static function within( array $by_day, array $range ): array {
		return array_values( array_filter( $by_day, static fn ( string $day ): bool => $day >= $range[0] && $day <= $range[1], ARRAY_FILTER_USE_KEY ) );
	}

	/**
	 * The first matching line of F6's table.
	 *
	 * @param array<string,array<string,mixed>> $before Figures.
	 * @param array<string,array<string,mixed>> $after  Figures.
	 * @param array<string,string>              $flags  Flag per metric.
	 * @return array{0:string,1:string}
	 */
	private static function verdict( array $before, array $after, array $flags ): array {
		$known = array_filter( $flags, static fn ( string $f ): bool => 'unknown' !== $f );
		if ( ! $known ) {
			$b = (int) max( 0, ...array_column( $before, 'n' ) );
			$a = (int) max( 0, ...array_column( $after, 'n' ) );
			/* translators: 1: samples before, 2: samples after, 3: samples needed */
			return array( 'no-data', sprintf( __( 'Not enough visits to compare (before: %1$d, after: %2$d; %3$d are needed)', 'performant-core-web-vitals-monitor' ), $b, $a, Buckets::MIN_SAMPLES ) );
		}
		$worse  = self::figures_text( $before, $after, array_keys( $flags, 'worse', true ) );
		$better = self::figures_text( $before, $after, array_keys( $flags, 'better', true ) );
		if ( '' !== $worse ) {
			/* translators: %s: figures such as LCP 1.9 s → 3.4 s */
			return array( 'worse', sprintf( __( 'Worse after: %s', 'performant-core-web-vitals-monitor' ), $worse ) );
		}
		if ( '' !== $better ) {
			/* translators: %s: figures such as LCP 3.4 s → 1.9 s */
			return array( 'better', sprintf( __( 'Better after: %s', 'performant-core-web-vitals-monitor' ), $better ) );
		}
		$all = self::figures_text( $before, $after, array_keys( $known ) );
		return array( 'steady', __( 'No change in rating', 'performant-core-web-vitals-monitor' ) . ( '' === $all ? '' : ': ' . $all ) );
	}

	/**
	 * "LCP 1.9 s → 3.4 s, INP …" for some metrics, in LCP, INP, CLS, TTFB, FCP order.
	 *
	 * @param array<string,array<string,mixed>> $before  Figures.
	 * @param array<string,array<string,mixed>> $after   Figures.
	 * @param string[]                          $metrics Metrics to show.
	 */
	private static function figures_text( array $before, array $after, array $metrics ): string {
		$parts = array();
		foreach ( array_keys( self::NAMES ) as $metric ) {
			if ( in_array( $metric, $metrics, true ) ) {
				$parts[] = self::NAMES[ $metric ] . ' ' . Buckets::format( $metric, $before[ $metric ]['p75'], $before[ $metric ]['n'] )
					. ' → ' . Buckets::format( $metric, $after[ $metric ]['p75'], $after[ $metric ]['n'] );
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Other change days within the two weeks, as dates in the site's format, oldest first.
	 *
	 * @param string   $day  The change day.
	 * @param string   $from First day of the two weeks.
	 * @param string   $to   Last day of the two weeks.
	 * @param string[] $log  Days with a change.
	 * @return string[]
	 */
	private static function others( string $day, string $from, string $to, array $log ): array {
		$days = array_unique( array_filter( $log, static fn ( string $d ): bool => $d !== $day && $d >= $from && $d <= $to ) );
		sort( $days );
		return array_map(
			static fn ( string $d ): string => (string) wp_date( (string) get_option( 'date_format' ), ( new DateTimeImmutable( $d, wp_timezone() ) )->getTimestamp() ),
			$days
		);
	}

	/**
	 * Each template whose rating changed between the two ranges, with its figures.
	 *
	 * @param array<string,array<string,array<string,mixed>>> $by_day Day to template to sums.
	 * @param string[]                                        $b      Before from and to.
	 * @param string[]                                        $a      After from and to.
	 * @return string[]
	 */
	private static function templates( array $by_day, array $b, array $a ): array {
		$before = self::template_figures( $by_day, $b );
		$after  = self::template_figures( $by_day, $a );
		$lines  = array();
		$names  = array_keys( array_intersect_key( $before, $after ) );
		sort( $names );
		foreach ( $names as $name ) {
			$old   = $before[ $name ];
			$new   = $after[ $name ];
			$flags = array();
			foreach ( array_keys( self::NAMES ) as $metric ) {
				$flags[ $metric ] = Stats::flag( $new[ $metric ], $old[ $metric ] );
			}
			$label = PageIdentity::label( $name );
			foreach ( array(
				'worse'  => __( 'got worse', 'performant-core-web-vitals-monitor' ),
				'better' => __( 'improved', 'performant-core-web-vitals-monitor' ),
			) as $flag => $words ) {
				$text = self::figures_text( $old, $new, array_keys( $flags, $flag, true ) );
				if ( '' !== $text ) {
					/* translators: 1: template as shown, 2: figures, 3: "got worse" or "improved" */
					$lines[] = sprintf( __( '%1$s: %2$s, %3$s', 'performant-core-web-vitals-monitor' ), $label, $text, $words );
				}
			}
		}
		return $lines ? $lines : array( __( 'No template changed rating.', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * Each template's figures over a range.
	 *
	 * @param array<string,array<string,array<string,mixed>>> $by_day Day to template to sums.
	 * @param string[]                                        $range  From and to.
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	private static function template_figures( array $by_day, array $range ): array {
		$rows = array();
		foreach ( self::within( $by_day, $range ) as $templates ) {
			foreach ( $templates as $name => $row ) {
				$rows[ $name ][] = $row;
			}
		}
		return array_map( static fn ( array $group ): array => Stats::metrics( Stats::add_sums( $group ) ), $rows );
	}
}
