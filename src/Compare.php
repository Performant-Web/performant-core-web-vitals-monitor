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
		'lcp' => 'LCP',
		'inp' => 'INP',
		'cls' => 'CLS',
	);

	/**
	 * The result for one change day.
	 *
	 * @param string $day    Y-m-d change day, site time.
	 * @param string $device all, phone or desktop.
	 * @return array{result:string,text:string,metrics:array<string,mixed>,k:int,others:string[],templates:string[],measured:string,note:string,others_text:string}
	 */
	public static function for_day( string $day, string $device ): array {
		$out   = array(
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
		$today = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		$d     = new DateTimeImmutable( $day, wp_timezone() );
		if ( $d >= $today ) {
			return $out;
		}
		$shift = static fn ( DateTimeImmutable $from, int $n ): string => $from->modify( ( $n < 0 ? '' : '+' ) . $n . ' days' )->format( 'Y-m-d' );
		$last  = min( $d->modify( '+7 days' ), $today );
		$b     = array( $shift( $d, -7 ), $shift( $d, -1 ) );
		$a     = array( $shift( $d, 1 ), $last->format( 'Y-m-d' ) );
		$k     = (int) $d->diff( $last )->days;

		$before = Stats::range_figures( 'site', null, $b[0], $b[1], $device );
		$after  = Stats::range_figures( 'site', null, $a[0], $a[1], $device );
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
		$out['others']   = self::others( $day, $shift( $d, -7 ), $shift( $d, 7 ) );
		if ( $out['others'] ) {
			/* translators: %s: comma-separated dates */
			$out['others_text'] = sprintf( __( 'Other changes in these two weeks: %s.', 'performant-core-web-vitals-monitor' ), implode( ', ', $out['others'] ) );
		}
		$out['templates'] = self::templates( $b, $a, $device );
		return $out;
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
	 * "LCP 1.9 s → 3.4 s, INP …" for some metrics, in LCP, INP, CLS order.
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
	 * @param string $day  The change day.
	 * @param string $from First day of the two weeks.
	 * @param string $to   Last day of the two weeks.
	 * @return string[]
	 */
	private static function others( string $day, string $from, string $to ): array {
		$days = array();
		foreach ( Log::between( $from, $to ) as $found ) {
			if ( $found['day'] !== $day ) {
				$days[] = $found['day'];
			}
		}
		sort( $days );
		return array_map(
			static fn ( string $d ): string => (string) wp_date( (string) get_option( 'date_format' ), ( new DateTimeImmutable( $d, wp_timezone() ) )->getTimestamp() ),
			$days
		);
	}

	/**
	 * Each template whose rating changed between the two ranges, with its figures.
	 *
	 * @param string[] $b      Before from and to.
	 * @param string[] $a      After from and to.
	 * @param string   $device Device filter.
	 * @return string[]
	 */
	private static function templates( array $b, array $a, string $device ): array {
		$before = Stats::range_templates( $b[0], $b[1], $device );
		$after  = Stats::range_templates( $a[0], $a[1], $device );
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
}
