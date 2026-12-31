<?php
/**
 * Value to bucket, p75 from counts, rating, shares and display formats (SPEC F2).
 *
 * Pure arithmetic: no database, no hooks. The edges are part of the schema (SPEC §9).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use InvalidArgumentException;

/**
 * Every figure in the plugin goes through here.
 */
final class Buckets {

	const MIN_SAMPLES = 20;
	const OPEN        = 11;

	/** Column prefix by metric slug. */
	const PREFIXES = array(
		'lcp'  => 'l',
		'inp'  => 'i',
		'cls'  => 'c',
		'ttfb' => 'b',
		'fcp'  => 'f',
	);

	/** The metrics Google's assessment, and so the overall rating, rests on. */
	const CORE_WEB_VITALS = array( 'lcp', 'inp', 'cls' );

	/** Upper edges of buckets 0 to 10. */
	const EDGES = array(
		'lcp'  => array( 500, 1000, 1500, 2000, 2500, 3000, 3500, 4000, 5000, 6000, 8000 ),
		'inp'  => array( 50, 100, 150, 200, 250, 300, 400, 500, 750, 1000, 2000 ),
		'cls'  => array( 0.01, 0.025, 0.05, 0.075, 0.1, 0.15, 0.2, 0.25, 0.35, 0.5, 1 ),
		'ttfb' => array( 100, 200, 300, 400, 600, 800, 1000, 1200, 1500, 1800, 2500 ),
		'fcp'  => array( 500, 1000, 1500, 1800, 2000, 2500, 3000, 3500, 4000, 5000, 6000 ),
	);

	/** Good up to, poor above. */
	const THRESHOLDS = array(
		'lcp'  => array( 2500, 4000 ),
		'inp'  => array( 200, 500 ),
		'cls'  => array( 0.1, 0.25 ),
		'ttfb' => array( 800, 1800 ),
		'fcp'  => array( 1800, 3000 ),
	);

	/**
	 * Bucket (0 to 11) of a value: the first whose upper edge is at least the value.
	 *
	 * @param string $metric lcp, inp or cls.
	 * @param float  $value  The measurement.
	 * @return int
	 */
	public static function bucket( string $metric, float $value ): int {
		foreach ( self::edges( $metric ) as $index => $edge ) {
			if ( $value <= $edge ) {
				return $index;
			}
		}
		return self::OPEN;
	}

	/**
	 * 75th percentile from the 12 counters, or null under 20 samples (Must never 7).
	 *
	 * @param string         $metric lcp, inp or cls.
	 * @param array<int,int> $counts Counters, index 0 to 11; missing ones are 0.
	 * @return array{value:float,open:bool,n:int}|null
	 */
	public static function p75( string $metric, array $counts ): ?array {
		$edges  = self::edges( $metric );
		$counts = self::normalise( $counts );
		$n      = array_sum( $counts );
		if ( $n < self::MIN_SAMPLES ) {
			return null;
		}
		$target  = 0.75 * $n;
		$before  = 0;
		$last    = self::OPEN;
		$running = 0;
		foreach ( $counts as $index => $count ) {
			$running += $count;
			if ( $running >= $target ) {
				$last = $index;
				break;
			}
			$before = $running;
		}
		$lower = 0 === $last ? 0 : $edges[ $last - 1 ];
		if ( self::OPEN === $last ) {
			return array(
				'value' => (float) $edges[ self::OPEN - 1 ],
				'open'  => true,
				'n'     => $n,
			);
		}
		return array(
			'value' => $lower + ( $edges[ $last ] - $lower ) * ( $target - $before ) / $counts[ $last ],
			'open'  => false,
			'n'     => $n,
		);
	}

	/**
	 * Rating slug: none, good, needs-improvement or poor.
	 *
	 * @param string                                  $metric lcp, inp or cls.
	 * @param array{value:float,open:bool,n:int}|null $p75    Result of p75().
	 * @return string
	 */
	public static function rating( string $metric, ?array $p75 ): string {
		list( $good, $poor ) = self::thresholds( $metric );
		if ( null === $p75 ) {
			return 'none';
		}
		if ( $p75['open'] || $p75['value'] > $poor ) {
			return 'poor';
		}
		return $p75['value'] <= $good ? 'good' : 'needs-improvement';
	}

	/**
	 * Whole-percent shares of good, needs-improvement and poor visits, or null under 20 samples.
	 *
	 * Each is rounded on its own, so the three need not add up to 100.
	 *
	 * @param string         $metric lcp, inp or cls.
	 * @param array<int,int> $counts Counters, index 0 to 11.
	 * @return array{good:int,needs-improvement:int,poor:int}|null
	 */
	public static function shares( string $metric, array $counts ): ?array {
		$edges               = self::edges( $metric );
		list( $good, $poor ) = self::thresholds( $metric );
		$counts              = self::normalise( $counts );
		$n                   = array_sum( $counts );
		if ( $n < self::MIN_SAMPLES ) {
			return null;
		}
		$sums = array(
			'good'              => 0,
			'needs-improvement' => 0,
			'poor'              => 0,
		);
		foreach ( $counts as $index => $count ) {
			if ( self::OPEN === $index || $edges[ $index ] > $poor ) {
				$sums['poor'] += $count;
			} elseif ( $edges[ $index ] <= $good ) {
				$sums['good'] += $count;
			} else {
				$sums['needs-improvement'] += $count;
			}
		}
		return array_map(
			static fn( int $sum ): int => (int) round( 100 * $sum / $n ),
			$sums
		);
	}

	/**
	 * A figure as text; the "not enough visits" text for null.
	 *
	 * @param string                                  $metric lcp, inp or cls.
	 * @param array{value:float,open:bool,n:int}|null $p75    Result of p75().
	 * @param int                                     $n      Samples so far, for the null text.
	 * @return string
	 * @throws InvalidArgumentException For an unknown metric.
	 */
	public static function format( string $metric, ?array $p75, int $n = 0 ): string {
		if ( null === $p75 ) {
			return self::not_enough( $n );
		}
		switch ( $metric ) {
			case 'lcp':
			case 'fcp':
				/* translators: %s: seconds with one decimal, e.g. 2.4 */
				$text = sprintf( __( '%s s', 'performant-core-web-vitals-monitor' ), number_format_i18n( $p75['value'] / 1000, 1 ) );
				break;
			case 'inp':
			case 'ttfb':
				/* translators: %s: milliseconds, e.g. 180 */
				$text = sprintf( __( '%s ms', 'performant-core-web-vitals-monitor' ), number_format_i18n( round( $p75['value'] / 10 ) * 10 ) );
				break;
			case 'cls':
				$text = number_format_i18n( $p75['value'], 2 );
				break;
			default:
				throw new InvalidArgumentException( 'Unknown metric: ' . $metric ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		if ( $p75['open'] ) {
			/* translators: %s: a figure such as 8.0 s */
			return sprintf( __( 'more than %s', 'performant-core-web-vitals-monitor' ), $text );
		}
		return $text;
	}

	/**
	 * Rating slug of a bare p75 such as Google's (F7): none for null, else as rating().
	 *
	 * @param string     $metric lcp, inp or cls.
	 * @param float|null $value  The p75, or null when there is none.
	 */
	public static function rate_value( string $metric, ?float $value ): string {
		return self::rating( $metric, null === $value ? null : self::bare( $value ) );
	}

	/**
	 * A bare p75 as text, as format() does; "no figures" for null (F7).
	 *
	 * @param string     $metric lcp, inp or cls.
	 * @param float|null $value  The p75, or null when there is none.
	 */
	public static function format_value( string $metric, ?float $value ): string {
		return null === $value ? __( 'no figures', 'performant-core-web-vitals-monitor' ) : self::format( $metric, self::bare( $value ) );
	}

	/**
	 * A bare value in p75()'s shape.
	 *
	 * @param float $value The p75.
	 * @return array{value:float,open:bool,n:int}
	 */
	private static function bare( float $value ): array {
		return array(
			'value' => $value,
			'open'  => false,
			'n'     => self::MIN_SAMPLES,
		);
	}

	/**
	 * Must never 7 text.
	 *
	 * @param int $n Samples so far.
	 * @return string
	 */
	public static function not_enough( int $n ): string {
		/* translators: 1: samples so far, 2: samples needed */
		return sprintf( __( 'Not enough visits yet (%1$d of %2$d)', 'performant-core-web-vitals-monitor' ), $n, self::MIN_SAMPLES );
	}

	/**
	 * Upper edges for a metric.
	 *
	 * @param string $metric Slug.
	 * @return array<int,float|int>
	 * @throws InvalidArgumentException For an unknown metric.
	 */
	private static function edges( string $metric ): array {
		if ( ! isset( self::EDGES[ $metric ] ) ) {
			throw new InvalidArgumentException( 'Unknown metric: ' . $metric ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		return self::EDGES[ $metric ];
	}

	/**
	 * The good and poor thresholds for a metric.
	 *
	 * @param string $metric Slug.
	 * @return array<int,float|int>
	 */
	private static function thresholds( string $metric ): array {
		self::edges( $metric );
		return self::THRESHOLDS[ $metric ];
	}

	/**
	 * Exactly 12 integer counters.
	 *
	 * @param array<int,int> $counts Counters, possibly short.
	 * @return int[]
	 */
	private static function normalise( array $counts ): array {
		$out = array();
		for ( $i = 0; $i <= self::OPEN; $i++ ) {
			$out[ $i ] = (int) ( $counts[ $i ] ?? 0 );
		}
		return $out;
	}
}
