<?php
/**
 * The Templates and Pages tables (SPEC F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Stats;
use Performant\CoreWebVitalsMonitor\Store;

/**
 * The two tables of figures, rendered by the server.
 */
final class Report {

	/** Google's PageSpeed Insights report for a URL (a link only; SPEC §15 question 6). */
	const PSI_URL = 'https://pagespeed.web.dev/analysis?url=';

	const PER_PAGE = 50;


	/**
	 * The Templates tab: one row per template, or an empty state (SPEC F4).
	 */
	public static function templates_html(): string {
		$measuring = '1' === (string) get_option( 'perfvitals_measuring', '0' );
		if ( ! Store::has_rows() ) {
			if ( $measuring ) {
				return '<p>' . esc_html__( "Waiting for the first visits. Visits by logged-in staff aren't measured. If you use a page cache, clear it once so your pages carry the tag.", 'performant-core-web-vitals-monitor' ) . '</p>';
			}
			$url = add_query_arg(
				array(
					'page' => Screen::SLUG,
					'tab'  => 'overview',
				),
				admin_url( 'tools.php' )
			);
			return '<p>' . esc_html( self::not_measured_text() ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Go to the Overview', 'performant-core-web-vitals-monitor' ) . '</a></p>';
		}
		$out  = $measuring ? '' : '<p>' . esc_html__( 'Measuring is off.', 'performant-core-web-vitals-monitor' ) . '</p>';
		$rows = Stats::templates( Overview::window(), Overview::device() );
		$out .= Export::button_html( 'template', array() !== $rows );
		$out .= '<table class="wp-list-table widefat fixed striped perfvitals-stack"><thead><tr>';
		foreach ( array( 'Template', 'Visits', 'LCP', 'INP', 'CLS', 'TTFB', 'FCP' ) as $head ) {
			$out .= '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		if ( array() === $rows ) {
			$out .= '<tr><td colspan="7">' . esc_html__( 'Nothing was measured for this period, device and filter.', 'performant-core-web-vitals-monitor' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$out .= '<tr><td data-colname="Template">' . self::template_cell( $row['template'] ) . '</td>' . self::figure_cells( $row ) . '</tr>';
		}
		return $out . '</tbody></table>';
	}

	/**
	 * The chosen template filter, or ''.
	 */
	private static function template_arg(): string {
		$value = isset( $_GET['template'] ) ? sanitize_text_field( wp_unslash( $_GET['template'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		return 1 === preg_match( '/^[a-z0-9_:-]{1,40}$/', $value ) ? $value : '';
	}

	/**
	 * The chosen rating filter, or '' for all.
	 */
	private static function rating_arg(): string {
		$value = isset( $_GET['rating'] ) ? sanitize_key( wp_unslash( $_GET['rating'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		return in_array( $value, array( 'poor', 'needs-improvement', 'good', 'none' ), true ) ? $value : '';
	}

	/**
	 * The chosen order: rating or visits.
	 */
	private static function orderby_arg(): string {
		return isset( $_GET['orderby'] ) && 'visits' === sanitize_key( wp_unslash( $_GET['orderby'] ) ) ? 'visits' : 'rating'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
	}

	/**
	 * The template and rating selects for the Pages tab's filter form.
	 */
	public static function pages_filters_html(): string {
		$templates = array( '' => __( 'All templates', 'performant-core-web-vitals-monitor' ) );
		foreach ( Stats::templates( Overview::window(), Overview::device() ) as $row ) {
			$templates[ $row['template'] ] = Names::template_label( $row['template'] );
		}
		$ratings = array(
			''                  => __( 'All ratings', 'performant-core-web-vitals-monitor' ),
			'poor'              => __( 'Poor', 'performant-core-web-vitals-monitor' ),
			'needs-improvement' => __( 'Needs improvement', 'performant-core-web-vitals-monitor' ),
			'good'              => __( 'Good', 'performant-core-web-vitals-monitor' ),
			'none'              => __( 'Not enough visits', 'performant-core-web-vitals-monitor' ),
		);
		$hidden  = '<input type="hidden" name="orderby" value="' . esc_attr( self::orderby_arg() ) . '">';
		return $hidden . self::select( 'template', __( 'Template', 'performant-core-web-vitals-monitor' ), $templates, self::template_arg() )
			. self::select( 'rating', __( 'Rating', 'performant-core-web-vitals-monitor' ), $ratings, self::rating_arg() );
	}

	/**
	 * A labelled select, escaped.
	 *
	 * @param string               $name     Field name.
	 * @param string               $label    Label text.
	 * @param array<string,string> $options  value => text.
	 * @param string               $selected The chosen value.
	 */
	private static function select( string $name, string $label, array $options, string $selected ): string {
		$out = '<label for="perfvitals-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label><select name="' . esc_attr( $name ) . '" id="perfvitals-' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $text ) {
			$out .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $selected, false ) . '>' . esc_html( $text ) . '</option>';
		}
		return $out . '</select>';
	}

	/**
	 * The Pages tab: the 1,000 most visited pages, 50 a page, or an empty state (SPEC F4).
	 */
	public static function pages_html(): string {
		$chart = isset( $_GET['chart'] ) ? sanitize_text_field( wp_unslash( $_GET['chart'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( '' !== $chart ) {
			return PageChart::html( $chart, self::template_arg(), Overview::device() );
		}
		if ( ! Store::has_rows() ) {
			return self::templates_html();
		}
		$measuring = '1' === (string) get_option( 'perfvitals_measuring', '0' );
		$template  = self::template_arg();
		$rows      = Stats::pages( Overview::window(), Overview::device(), '' === $template ? null : $template );
		// The file ignores the template and rating filters, so ask again only when one hid every row.
		$any = array() !== $rows || ( '' !== $template && array() !== Stats::pages( Overview::window(), Overview::device() ) );
		if ( '' !== self::rating_arg() ) {
			$rows = Stats::filter_rating( $rows, self::rating_arg() );
		}
		$rows  = Stats::order( $rows, self::orderby_arg() );
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$paged = min( max( 1, $paged ), $pages );
		$rows  = array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );
		self::prime_caches( $rows );

		$out  = $measuring ? '' : '<p>' . esc_html__( 'Measuring is off.', 'performant-core-web-vitals-monitor' ) . '</p>';
		$out .= Export::button_html( 'page', $any );
		$out .= self::order_links_html();
		$out .= '<table class="wp-list-table widefat fixed striped perfvitals-stack"><thead><tr>';
		foreach ( array( 'Page', 'Visits', 'LCP', 'INP', 'CLS', 'TTFB', 'FCP' ) as $head ) {
			$out .= '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		if ( array() === $rows ) {
			$out .= '<tr><td colspan="7">' . esc_html__( 'Nothing was measured for this period, device and filter.', 'performant-core-web-vitals-monitor' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$out .= '<tr><td data-colname="Page">' . self::page_cell( $row ) . '</td>' . self::figure_cells( $row ) . '</tr>';
		}
		return $out . '</tbody></table>' . self::paging_html( $paged, $pages, $total );
	}

	/**
	 * The URL of the Pages tab with the current filters and these changes.
	 *
	 * @param array<string,mixed> $args Arguments to set.
	 */
	private static function pages_url( array $args ): string {
		return add_query_arg(
			$args + array(
				'page'     => Screen::SLUG,
				'tab'      => 'pages',
				'window'   => Overview::window(),
				'device'   => Overview::device(),
				'template' => self::template_arg(),
				'rating'   => self::rating_arg(),
				'orderby'  => self::orderby_arg(),
			),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * The two order links above the list.
	 */
	private static function order_links_html(): string {
		$out = '<p class="perfvitals-order">';
		foreach ( array(
			'rating' => __( 'Worst first', 'performant-core-web-vitals-monitor' ),
			'visits' => __( 'Most visited', 'performant-core-web-vitals-monitor' ),
		) as $by => $label ) {
			$out .= self::orderby_arg() === $by
				? '<strong>' . esc_html( $label ) . '</strong> '
				: '<a href="' . esc_url( self::pages_url( array( 'orderby' => $by ) ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		return $out . '</p>';
	}

	/**
	 * Previous and next links with the count.
	 *
	 * @param int $paged Current page.
	 * @param int $pages Last page.
	 * @param int $total Rows in all.
	 */
	private static function paging_html( int $paged, int $pages, int $total ): string {
		/* translators: 1: page number, 2: number of pages, 3: number of rows. */
		$out = '<p class="perfvitals-paging">' . esc_html( sprintf( __( 'Page %1$d of %2$d (%3$s pages in all)', 'performant-core-web-vitals-monitor' ), $paged, $pages, number_format_i18n( $total ) ) ) . ' ';
		if ( $paged > 1 ) {
			$out .= '<a href="' . esc_url( self::pages_url( array( 'paged' => $paged - 1 ) ) ) . '">' . esc_html__( 'Previous', 'performant-core-web-vitals-monitor' ) . '</a> ';
		}
		if ( $paged < $pages ) {
			$out .= '<a href="' . esc_url( self::pages_url( array( 'paged' => $paged + 1 ) ) ) . '">' . esc_html__( 'Next', 'performant-core-web-vitals-monitor' ) . '</a>';
		}
		return $out . '</p>';
	}

	/**
	 * Load the posts and terms of the rows shown in two queries, so naming them costs no more.
	 *
	 * @param array<int,array<string,mixed>> $rows The rows of this page.
	 */
	private static function prime_caches( array $rows ): void {
		$posts = array();
		$terms = array();
		foreach ( $rows as $row ) {
			if ( 1 === preg_match( '/^post:(\d+)$/', $row['page_key'], $m ) ) {
				$posts[] = (int) $m[1];
			} elseif ( 1 === preg_match( '/^term:(\d+)$/', $row['page_key'], $m ) ) {
				$terms[] = (int) $m[1];
			}
		}
		_prime_post_caches( $posts, false, false );
		_prime_term_caches( $terms, false );
	}

	/**
	 * The first cell: the page's name, and its row actions when it has a link.
	 *
	 * @param array<string,mixed> $row A row of Stats::pages().
	 */
	private static function page_cell( array $row ): string {
		list( $name, $link ) = Names::page_name( (string) $row['page_key'], (string) $row['template'] );
		$chart               = '<span class="chart"><a href="' . esc_url( self::chart_url( (string) $row['page_key'], (string) $row['template'] ) ) . '">' . esc_html__( 'Chart', 'performant-core-web-vitals-monitor' ) . '</a></span>';
		if ( '' === $link ) {
			return esc_html( $name ) . '<div class="row-actions">' . $chart . '</div>';
		}
		$out  = '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>';
		$out .= '<div class="row-actions"><span class="view"><a href="' . esc_url( $link ) . '">' . esc_html__( 'View page', 'performant-core-web-vitals-monitor' ) . '</a> | </span>';
		$out .= '<span class="psi"><a href="' . esc_url( self::PSI_URL . rawurlencode( $link ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Test in PageSpeed Insights', 'performant-core-web-vitals-monitor' ) . '</a> | </span>' . $chart;
		return $out . GoogleTab::row_action( (string) $row['page_key'] ) . '</div>' . GoogleTab::page_line( (string) $row['page_key'] );
	}

	/**
	 * The link to one page's chart (SPEC F9).
	 *
	 * @param string $page_key The page key.
	 * @param string $template The page's template.
	 */
	private static function chart_url( string $page_key, string $template ): string {
		return add_query_arg(
			array(
				'page'     => Screen::SLUG,
				'tab'      => 'pages',
				'chart'    => rawurlencode( $page_key ),
				'template' => rawurlencode( $template ),
				'device'   => Overview::device(),
			),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * F8's first-run text.
	 */
	private static function not_measured_text(): string {
		return __( "Nothing is measured yet. Switch on measuring and this screen fills in from your visitors' own browsers. It adds one small script (under 4 KB) to your public pages. It sets no cookie and keeps nothing that identifies a visitor, and the measurements stay in this site's database.", 'performant-core-web-vitals-monitor' );
	}

	/**
	 * The template's label, its slug and the link to the Pages tab.
	 *
	 * @param string $slug The template slug.
	 */
	private static function template_cell( string $slug ): string {
		$url = add_query_arg(
			array(
				'page'     => Screen::SLUG,
				'tab'      => 'pages',
				'template' => $slug,
				'window'   => Overview::window(),
				'device'   => Overview::device(),
			),
			admin_url( 'tools.php' )
		);
		return '<a href="' . esc_url( $url ) . '">' . esc_html( Names::template_label( $slug ) ) . '</a><br><code>' . esc_html( $slug ) . '</code>';
	}

	/**
	 * The visits cell and the three metric cells of a row (the Pages tab reuses it).
	 *
	 * @param array<string,mixed> $row A row of Stats::templates() or Stats::pages().
	 */
	private static function figure_cells( array $row ): string {
		$labels = array(
			'good'              => __( 'Good', 'performant-core-web-vitals-monitor' ),
			'needs-improvement' => __( 'Needs improvement', 'performant-core-web-vitals-monitor' ),
			'poor'              => __( 'Poor', 'performant-core-web-vitals-monitor' ),
		);
		$flags  = array(
			'worse'   => __( 'Got worse', 'performant-core-web-vitals-monitor' ),
			'better'  => __( 'Improved', 'performant-core-web-vitals-monitor' ),
			'unknown' => '—',
		);
		$out    = '<td data-colname="Visits">' . esc_html( number_format_i18n( $row['visits'] ) ) . '</td>';
		foreach ( $row['metrics'] as $metric => $figure ) {
			$out .= '<td data-colname="' . esc_attr( strtoupper( (string) $metric ) ) . '">';
			if ( null === $figure['p75'] ) {
				$out .= esc_html( Buckets::not_enough( $figure['n'] ) );
			} else {
				$text = Buckets::format( $metric, $figure['p75'] );
				if ( null !== $figure['previous']['p75'] ) {
					$text = Buckets::format( $metric, $figure['previous']['p75'] ) . ' → ' . $text;
				}
				$out .= esc_html( $text ) . '<br><span class="perfvitals-rating perfvitals-rating-' . esc_attr( $figure['rating'] ) . '">' . esc_html( $labels[ $figure['rating'] ] ?? '' ) . '</span>';
			}
			if ( isset( $flags[ $figure['flag'] ] ) ) {
				$out .= '<br>' . esc_html( $flags[ $figure['flag'] ] );
			}
			$out .= '</td>';
		}
		return $out;
	}
}
