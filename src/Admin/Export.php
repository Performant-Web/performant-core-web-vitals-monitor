<?php
/**
 * Download CSV: the Pages and Templates tabs' file (SPEC F10).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Stats;

/**
 * Sends the tab's rows as a CSV file, built and sent in the one request. Writes nothing, contacts nothing.
 */
final class Export {

	const ACTION = 'perfvitals_export';

	/** The 19 columns, shared with `wp performant-vitals list`. The Core Web Vitals keep their places; TTFB and FCP come last. */
	const COLUMNS = array(
		'key',
		'template',
		'url',
		'visits',
		'lcp_p75',
		'lcp_rating',
		'lcp_flag',
		'inp_p75',
		'inp_rating',
		'inp_flag',
		'cls_p75',
		'cls_rating',
		'cls_flag',
		'ttfb_p75',
		'ttfb_rating',
		'ttfb_flag',
		'fcp_p75',
		'fcp_rating',
		'fcp_flag',
	);

	/**
	 * Hook the download.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * The Download CSV link for the tab, or '' when it has no row.
	 *
	 * @param string $by   page or template.
	 * @param bool   $rows Whether the tab has rows.
	 */
	public static function button_html( string $by, bool $rows ): string {
		if ( ! $rows ) {
			return '';
		}
		$url = add_query_arg(
			array(
				'action'   => self::ACTION,
				'by'       => $by,
				'days'     => Overview::window(),
				'device'   => Overview::device(),
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
		return '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download CSV', 'performant-core-web-vitals-monitor' ) . '</a></p>';
	}

	/**
	 * The admin-post handler: check, then send the file and stop.
	 */
	public static function handle(): void {
		if ( ! current_user_can( Screen::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'performant-core-web-vitals-monitor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		// The nonce was checked just above.
		$by     = isset( $_GET['by'] ) ? sanitize_text_field( wp_unslash( $_GET['by'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days   = isset( $_GET['days'] ) ? sanitize_text_field( wp_unslash( $_GET['days'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$device = isset( $_GET['device'] ) ? sanitize_text_field( wp_unslash( $_GET['device'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $by, array( 'page', 'template' ), true ) || ! in_array( $days, array( '7', '28' ), true ) || ! in_array( $device, array( 'all', 'phone', 'desktop' ), true ) ) {
			wp_die( esc_html__( "That export isn't available.", 'performant-core-web-vitals-monitor' ), '', array( 'response' => 400 ) );
		}
		if ( ! Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) ) {
			wp_die( esc_html__( "The plugin's tables could not be created.", 'performant-core-web-vitals-monitor' ), '', array( 'response' => 500 ) );
		}
		$body = self::body( $by, (int) $days, $device );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="core-web-vitals-' . $by . '-' . $days . 'd-' . Sampling::today() . '.csv"' );
		header( 'Cache-Control: no-store' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A CSV file, not HTML.
		exit;
	}

	/**
	 * The file's text: the header line, then one line per row.
	 *
	 * @param string $by     page or template.
	 * @param int    $window 7 or 28.
	 * @param string $device all, phone or desktop.
	 */
	public static function body( string $by, int $window, string $device ): string {
		$rows = 'template' === $by ? Stats::templates( $window, $device ) : Stats::order( Stats::pages( $window, $device ), 'rating' );
		$out  = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- An in-memory stream, not a file.
		if ( false === $out ) {
			return '';
		}
		fputcsv( $out, self::COLUMNS, ',', '"', '' );
		foreach ( $rows as $row ) {
			fputcsv( $out, array_map( array( self::class, 'guard' ), array_values( self::item( $row ) ) ), ',', '"', '' );
		}
		rewind( $out );
		$text = (string) stream_get_contents( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Same stream.
		return $text;
	}

	/**
	 * Keep a spreadsheet from running a text cell as a formula.
	 *
	 * @param string|int $cell A cell.
	 * @return string|int
	 */
	private static function guard( $cell ) {
		if ( is_string( $cell ) && 1 === preg_match( '/^[=+\-@\t\r]/', $cell ) ) {
			return "'" . $cell;
		}
		return $cell;
	}

	/**
	 * One output row (also `wp performant-vitals list`'s).
	 *
	 * @param array<string,mixed> $row A row of Stats::pages() or Stats::templates().
	 * @return array<string,string|int>
	 */
	public static function item( array $row ): array {
		$template = (string) $row['template'];
		$key      = isset( $row['page_key'] ) ? (string) $row['page_key'] : $template;
		$url      = isset( $row['page_key'] ) ? Names::page_name( $key, $template )[1] : '';
		$item     = array(
			'key'      => $key,
			'template' => $template,
			'url'      => $url,
			'visits'   => (int) $row['visits'],
		);
		foreach ( array( 'lcp', 'inp', 'cls', 'ttfb', 'fcp' ) as $metric ) {
			$figure = $row['metrics'][ $metric ];
			$value  = $figure['p75']['value'] ?? null;
			if ( null === $value ) {
				$text = '';
			} else {
				$text = 'cls' === $metric ? number_format( (float) $value, 3, '.', '' ) : (string) (int) round( (float) $value );
			}
			$item[ $metric . '_p75' ]    = $text;
			$item[ $metric . '_rating' ] = $figure['rating'];
			$item[ $metric . '_flag' ]   = $figure['flag'];
		}
		return $item;
	}
}
