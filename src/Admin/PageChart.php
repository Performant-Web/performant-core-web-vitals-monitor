<?php
/**
 * One page's 90-day chart page (SPEC F9, §9 v0.2).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Front\PageIdentity;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Store;

/**
 * The name, the way back, the Device filter, the note and the three charts, or an empty state.
 */
final class PageChart {

	/**
	 * The chart page for a page key.
	 *
	 * @param string $page_key The page key.
	 * @param string $template The page's template.
	 * @param string $device   all, phone or desktop.
	 */
	public static function html( string $page_key, string $template, string $device ): string {
		$back = '<p><a href="' . esc_url( self::back_url( $device ) ) . '">' . esc_html__( 'Back to the Pages list', 'performant-core-web-vitals-monitor' ) . '</a></p>';
		if ( 1 !== preg_match( PageIdentity::PATTERN, $page_key ) ) {
			return self::empty_state( $back );
		}
		$today = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		$first = $today->modify( '-' . ( Timeline::DAYS - 1 ) . ' days' )->format( 'Y-m-d' );
		$from  = $today->modify( '-96 days' )->format( 'Y-m-d' );
		$to    = $today->format( 'Y-m-d' );

		$all = Store::page_days( $page_key, $template, 'all', $from, $to );
		$any = array_filter(
			$all,
			static fn ( string $day ): bool => $day >= $first,
			ARRAY_FILTER_USE_KEY
		);
		if ( array() === $any ) {
			return self::empty_state( $back );
		}
		$sums = 'all' === $device ? $all : Store::page_days( $page_key, $template, $device, $from, $to );

		list( $name ) = Names::page_name( $page_key, $template );
		$out          = '<h2>' . esc_html( $name ) . '</h2>' . $back;
		$out         .= Overview::filters_html( 'pages', '<input type="hidden" name="chart" value="' . esc_attr( $page_key ) . '"><input type="hidden" name="template" value="' . esc_attr( $template ) . '">', false );
		$out         .= '<p>' . esc_html__( "Changes marked here are the site's, not only this page's.", 'performant-core-web-vitals-monitor' ) . '</p>';
		return $out . Timeline::series_html( $sums, $device );
	}

	/**
	 * The page when there is nothing to draw.
	 *
	 * @param string $back The link back, escaped.
	 */
	private static function empty_state( string $back ): string {
		return '<p>' . esc_html__( 'Nothing was measured for this page in the last 90 days.', 'performant-core-web-vitals-monitor' ) . '</p>' . $back;
	}

	/**
	 * The Pages list, keeping the device.
	 *
	 * @param string $device all, phone or desktop.
	 */
	private static function back_url( string $device ): string {
		return add_query_arg(
			array(
				'page'   => Screen::SLUG,
				'tab'    => 'pages',
				'device' => $device,
			),
			admin_url( 'tools.php' )
		);
	}
}
