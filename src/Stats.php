<?php
/**
 * Stats: a scope, window and device to figures, flags and the overall rating (SPEC §9, F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Reads through Store, does the arithmetic in Buckets. No screen, no output.
 */
final class Stats {

	const PAGE_LIMIT = 1000;

	/** Worst first. */
	const RATING_ORDER = array(
		'poor'              => 0,
		'needs-improvement' => 1,
		'good'              => 2,
		'none'              => 3,
	);

	/**
	 * Figures for the site, a template or a page: two queries.
	 *
	 * @param string $scope  site, template or page.
	 * @param string $value  Template name, or "<page_key>|<template>"; ignored for the site.
	 * @param int    $window 7 or 28 days.
	 * @param string $device all, phone or desktop.
	 * @return array{visits:int,overall:string,metrics:array<string,array<string,mixed>>}
	 * @throws InvalidArgumentException For an unknown scope, window or device.
	 */
	public static function figures( string $scope, string $value, int $window, string $device ): array {
		self::check( $window, $device );
		$group = 'site';
		$where = array();
		if ( 'template' === $scope ) {
			$where = array( 'template' => $value );
		} elseif ( 'page' === $scope ) {
			$cut   = (int) strrpos( $value, '|' );
			$where = array(
				'page_key' => substr( $value, 0, $cut ),
				'template' => substr( $value, $cut + 1 ),
			);
		} elseif ( 'site' !== $scope ) {
			throw new InvalidArgumentException( 'Unknown scope.' );
		}
		list( $now, $before ) = self::ranges( $window );
		$current              = Store::sums( $now[0], $now[1], $device, $group, $where )[0] ?? array();
		$previous             = Store::sums( $before[0], $before[1], $device, $group, $where )[0] ?? array();
		return self::row( $current, $previous );
	}

	/**
	 * One row per template with visits in the window, worst overall rating first.
	 *
	 * @param int    $window 7 or 28 days.
	 * @param string $device all, phone or desktop.
	 * @return array<int,array<string,mixed>>
	 */
	public static function templates( int $window, string $device ): array {
		self::check( $window, $device );
		list( $now, $before ) = self::ranges( $window );
		$current              = Store::sums( $now[0], $now[1], $device, 'template' );
		$previous             = array();
		foreach ( Store::sums( $before[0], $before[1], $device, 'template' ) as $row ) {
			$previous[ $row['template'] ] = $row;
		}
		$rows = array();
		foreach ( $current as $row ) {
			$rows[] = array( 'template' => $row['template'] ) + self::row( $row, $previous[ $row['template'] ] ?? array() );
		}
		return self::order( $rows, 'rating' );
	}

	/**
	 * The most viewed (page key, template) pairs in the window, in pick order.
	 *
	 * @param int         $window   7 or 28 days.
	 * @param string      $device   all, phone or desktop.
	 * @param string|null $template Only this template, applied before the pick.
	 * @return array<int,array<string,mixed>>
	 */
	public static function pages( int $window, string $device, ?string $template = null ): array {
		self::check( $window, $device );
		list( $now, $before ) = self::ranges( $window );
		$where                = null === $template ? array() : array( 'template' => $template );
		$current              = Store::sums( $now[0], $now[1], $device, 'page', $where, array(), self::PAGE_LIMIT );
		if ( array() === $current ) {
			return array();
		}
		$pairs    = array_map( static fn ( array $row ): array => array( $row['page_key'], $row['template'] ), $current );
		$previous = array();
		foreach ( Store::sums( $before[0], $before[1], $device, 'page', array(), $pairs ) as $row ) {
			$previous[ $row['page_key'] . "\x1f" . $row['template'] ] = $row;
		}
		$rows = array();
		foreach ( $current as $row ) {
			$old    = $previous[ $row['page_key'] . "\x1f" . $row['template'] ] ?? array();
			$rows[] = array(
				'page_key' => $row['page_key'],
				'template' => $row['template'],
			) + self::row( $row, $old );
		}
		return $rows;
	}

	/**
	 * Each metric's figure over a day range, for the site or one template: one query.
	 *
	 * @param string      $scope    site or template.
	 * @param string|null $template Template name for the template scope.
	 * @param string      $from_day First Y-m-d day.
	 * @param string      $to_day   Last Y-m-d day.
	 * @param string      $device   all, phone or desktop.
	 * @return array<string,array<string,mixed>> Metric to n, p75, rating and shares.
	 * @throws InvalidArgumentException For an unknown scope or device.
	 */
	public static function range_figures( string $scope, ?string $template, string $from_day, string $to_day, string $device ): array {
		self::check( 7, $device );
		if ( ! in_array( $scope, array( 'site', 'template' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown scope.' );
		}
		$where = 'template' === $scope ? array( 'template' => (string) $template ) : array();
		return self::metrics( Store::sums( $from_day, $to_day, $device, 'site', $where )[0] ?? array() );
	}

	/**
	 * Each template's figures over a day range: one query.
	 *
	 * @param string $from_day First Y-m-d day.
	 * @param string $to_day   Last Y-m-d day.
	 * @param string $device   all, phone or desktop.
	 * @return array<string,array<string,array<string,mixed>>> Template to metric to figure.
	 * @throws InvalidArgumentException For an unknown device.
	 */
	public static function range_templates( string $from_day, string $to_day, string $device ): array {
		self::check( 7, $device );
		$out = array();
		foreach ( Store::sums( $from_day, $to_day, $device, 'template' ) as $row ) {
			$out[ $row['template'] ] = self::metrics( $row );
		}
		return $out;
	}

	/**
	 * Daily sums for a span, for the site and per template: two queries, whatever the span.
	 *
	 * @param string $from_day First Y-m-d day.
	 * @param string $to_day   Last Y-m-d day.
	 * @param string $device   all, phone or desktop.
	 * @return array{site:array<string,array<string,mixed>>,templates:array<string,array<string,array<string,mixed>>>} Day to sums; day to template to sums.
	 * @throws InvalidArgumentException For an unknown device.
	 */
	public static function daily_sums( string $from_day, string $to_day, string $device ): array {
		self::check( 7, $device );
		$out = array(
			'site'      => array(),
			'templates' => array(),
		);
		foreach ( Store::sums( $from_day, $to_day, $device, 'day' ) as $row ) {
			$out['site'][ $row['day'] ] = $row;
		}
		foreach ( Store::sums( $from_day, $to_day, $device, 'day_template' ) as $row ) {
			$out['templates'][ $row['day'] ][ $row['template'] ] = $row;
		}
		return $out;
	}

	/**
	 * Add the counters of some sums rows together.
	 *
	 * @param array<int,array<string,mixed>> $rows Sums rows.
	 * @return array<string,int>
	 */
	public static function add_sums( array $rows ): array {
		$total = array_fill_keys( array_merge( array( 'views' ), Lifecycle::counter_columns() ), 0 );
		foreach ( $rows as $row ) {
			foreach ( $total as $column => $n ) {
				$total[ $column ] = $n + (int) ( $row[ $column ] ?? 0 );
			}
		}
		return $total;
	}

	/**
	 * Every metric's figure from one sums row.
	 *
	 * @param array<string,mixed> $sums Sums row, or empty.
	 * @return array<string,array<string,mixed>>
	 */
	public static function metrics( array $sums ): array {
		$metrics = array();
		foreach ( array_keys( Buckets::PREFIXES ) as $metric ) {
			$metrics[ $metric ] = self::figure( $metric, $sums );
		}
		return $metrics;
	}

	/**
	 * Sort rows by rating (worst first, then visits) or by visits; ties by page key, then template.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows from templates() or pages().
	 * @param string                         $by   rating or visits.
	 * @return array<int,array<string,mixed>>
	 */
	public static function order( array $rows, string $by ): array {
		usort(
			$rows,
			static function ( array $a, array $b ) use ( $by ): int {
				$rank = 'rating' === $by ? self::RATING_ORDER[ $a['overall'] ] <=> self::RATING_ORDER[ $b['overall'] ] : 0;
				if ( 0 === $rank ) {
					$rank = $b['visits'] <=> $a['visits'];
				}
				if ( 0 === $rank ) {
					$rank = strcmp( (string) ( $a['page_key'] ?? '' ), (string) ( $b['page_key'] ?? '' ) );
				}
				return 0 !== $rank ? $rank : strcmp( (string) $a['template'], (string) $b['template'] );
			}
		);
		return $rows;
	}

	/**
	 * Keep the rows with one overall rating (none is "Not enough visits").
	 *
	 * @param array<int,array<string,mixed>> $rows   Rows from templates() or pages().
	 * @param string                         $rating poor, needs-improvement, good or none.
	 * @return array<int,array<string,mixed>>
	 */
	public static function filter_rating( array $rows, string $rating ): array {
		return array_values( array_filter( $rows, static fn ( array $row ): bool => $row['overall'] === $rating ) );
	}

	/**
	 * Visits, metrics and overall rating from this window's sums and the previous window's.
	 *
	 * @param array<string,mixed> $current  Sums row, or empty.
	 * @param array<string,mixed> $previous Sums row, or empty.
	 * @return array{visits:int,overall:string,metrics:array<string,array<string,mixed>>}
	 */
	private static function row( array $current, array $previous ): array {
		$metrics = array();
		$overall = 'none';
		foreach ( array_keys( Buckets::PREFIXES ) as $metric ) {
			$now  = self::figure( $metric, $current );
			$old  = self::figure( $metric, $previous );
			$flag = self::flag( $now, $old );
			if ( in_array( $metric, Buckets::CORE_WEB_VITALS, true ) && self::RATING_ORDER[ $now['rating'] ] < self::RATING_ORDER[ $overall ] ) {
				$overall = $now['rating'];
			}
			$metrics[ $metric ] = $now + array(
				'previous' => $old,
				'flag'     => $flag,
			);
		}
		return array(
			'visits'  => (int) ( $current['views'] ?? 0 ),
			'overall' => $overall,
			'metrics' => $metrics,
		);
	}

	/**
	 * One metric of one window.
	 *
	 * @param string              $metric lcp, inp or cls.
	 * @param array<string,mixed> $sums   Sums row, or empty.
	 * @return array{n:int,p75:array<string,mixed>|null,rating:string,shares:array<string,int>|null}
	 */
	private static function figure( string $metric, array $sums ): array {
		$prefix = Buckets::PREFIXES[ $metric ];
		$counts = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$counts[ $i ] = (int) ( $sums[ $prefix . $i ] ?? 0 );
		}
		$p75 = Buckets::p75( $metric, $counts );
		return array(
			'n'      => array_sum( $counts ),
			'p75'    => $p75,
			'rating' => Buckets::rating( $metric, $p75 ),
			'shares' => Buckets::shares( $metric, $counts ),
		);
	}

	/**
	 * F4's flag table: unknown, worse, better or none.
	 *
	 * @param array<string,mixed> $now Figure of this window.
	 * @param array<string,mixed> $old Figure of the previous window.
	 */
	public static function flag( array $now, array $old ): string {
		if ( $now['n'] < Buckets::MIN_SAMPLES || $old['n'] < Buckets::MIN_SAMPLES ) {
			return 'unknown';
		}
		$change = self::RATING_ORDER[ $old['rating'] ] <=> self::RATING_ORDER[ $now['rating'] ];
		if ( $change > 0 ) {
			return 'worse';
		}
		return $change < 0 ? 'better' : 'none';
	}

	/**
	 * The two windows as [from, to] day pairs: this one, then the one before.
	 *
	 * @param int $window Days.
	 * @return array<int,string[]>
	 */
	private static function ranges( int $window ): array {
		$today = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		$day   = static fn ( int $back ): string => $today->modify( '-' . $back . ' days' )->format( 'Y-m-d' );
		return array(
			array( $day( $window - 1 ), $day( 0 ) ),
			array( $day( 2 * $window - 1 ), $day( $window ) ),
		);
	}

	/**
	 * Refuse a window or device we do not know.
	 *
	 * @param int    $window Days.
	 * @param string $device Device filter.
	 * @throws InvalidArgumentException When either is unknown.
	 */
	private static function check( int $window, string $device ): void {
		if ( ! in_array( $window, array( 7, 28 ), true ) ) {
			throw new InvalidArgumentException( 'Window must be 7 or 28.' );
		}
		if ( ! in_array( $device, array( 'all', 'phone', 'desktop' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown device.' );
		}
	}
}
