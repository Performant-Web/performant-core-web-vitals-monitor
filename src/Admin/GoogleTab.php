<?php
/**
 * The Google tab and a Pages row's Google line and action (SPEC F7).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Crux\Client;
use Performant\CoreWebVitalsMonitor\Crux\Routes;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Jobs\CruxWeekly;
use Performant\CoreWebVitalsMonitor\Lifecycle;

/**
 * Rendered by the server; assets/admin.js posts the buttons to Crux\Routes. Never reads the key
 * itself (SPEC §6.6): only Saved::connected().
 */
final class GoogleTab {

	const METRICS = array(
		'lcp' => 'LCP',
		'inp' => 'INP',
		'cls' => 'CLS',
	);

	/**
	 * The tab: no key, or connected.
	 */
	public static function html(): string {
		$out = '<div id="perfvitals-google-notice" aria-live="polite"></div>';
		return $out . ( Saved::connected() ? self::connected_html() : self::no_key_html() );
	}

	/**
	 * A page row's action, while connected.
	 *
	 * @param string $page_key Page key.
	 */
	public static function row_action( string $page_key ): string {
		if ( ! Saved::connected() ) {
			return '';
		}
		return '<span class="crux"> | <button type="button" class="button-link perfvitals-google-page" data-page-key="' . esc_attr( $page_key ) . '">' . esc_html__( 'Ask Google about this page', 'performant-core-web-vitals-monitor' ) . '</button></span>';
	}

	/**
	 * A page row's Google line after an ask, or ''.
	 *
	 * @param string $page_key Page key.
	 */
	public static function page_line( string $page_key ): string {
		$page = Saved::pages()[ $page_key ] ?? null;
		if ( ! Saved::connected() || ! is_array( $page ) ) {
			return '';
		}
		$parts = array();
		foreach ( self::form_factors() as $form_factor => $label ) {
			$figures = $page[ $form_factor ] ?? null;
			if ( null === $figures ) {
				/* translators: %s: phones or desktop. */
				$parts[] = esc_html( sprintf( __( '%s not fetched', 'performant-core-web-vitals-monitor' ), $label ) );
			} elseif ( ! is_array( $figures ) ) {
				/* translators: %s: phones or desktop. */
				$parts[] = esc_html( sprintf( __( '%s no figures', 'performant-core-web-vitals-monitor' ), $label ) );
			} else {
				$parts[] = esc_html( $label ) . ' ' . self::figures_inline( $figures );
			}
		}
		$end = isset( $page['end'] ) && '' !== $page['end'] ? self::date( (string) $page['end'] ) : '';
		/* translators: %s: the period's last date. */
		$head = '' === $end ? __( 'Google:', 'performant-core-web-vitals-monitor' ) : sprintf( __( 'Google, 28 days to %s:', 'performant-core-web-vitals-monitor' ), $end );
		return '<div class="perfvitals-google-line">' . esc_html( $head ) . ' ' . implode( '; ', $parts ) . '</div>';
	}

	/**
	 * Instructions, what is sent, the honesty lines and the key field.
	 */
	private static function no_key_html(): string {
		$steps = array(
			__( 'Open the Google Cloud console and pick or create a project.', 'performant-core-web-vitals-monitor' ),
			__( 'Go to APIs & Services → Library, find Chrome UX Report API and press Enable.', 'performant-core-web-vitals-monitor' ),
			__( 'Go to APIs & Services → Credentials → Create credentials → API key, and copy the key.', 'performant-core-web-vitals-monitor' ),
			__( 'Optional: press Edit API key; under API restrictions choose Restrict key and tick Chrome UX Report API; under Application restrictions choose IP addresses and add this server.', 'performant-core-web-vitals-monitor' ),
			__( 'Paste the key here and press Save key.', 'performant-core-web-vitals-monitor' ),
		);
		$out   = '<p>' . esc_html__( "Optional: add Google's figures for this site from the Chrome UX Report. You need a free API key from your own Google Cloud project with the Chrome UX Report API switched on.", 'performant-core-web-vitals-monitor' ) . '</p><ol class="perfvitals-google-steps">';
		foreach ( $steps as $step ) {
			$out .= '<li>' . esc_html( $step ) . '</li>';
		}
		$out .= '</ol><p>' . esc_html__( "What is sent to Google: the key, and this site's address or one page's URL. Nothing else.", 'performant-core-web-vitals-monitor' ) . '</p>' . self::honesty_html();
		return $out . '<p><label for="perfvitals-google-key">' . esc_html__( 'Google API key', 'performant-core-web-vitals-monitor' ) . '</label> '
			. '<input type="password" id="perfvitals-google-key" class="regular-text" autocomplete="off" spellcheck="false"> '
			. '<button type="button" class="button button-primary" id="perfvitals-google-save">' . esc_html__( 'Save key', 'performant-core-web-vitals-monitor' ) . '</button></p>';
	}

	/**
	 * The two lines that keep Google's figures honest.
	 */
	private static function honesty_html(): string {
		/* translators: %s: the origin, e.g. https://example.org */
		$origin = sprintf( __( "Google's figures cover everything on %s, not only this WordPress site when it lives in a subdirectory.", 'performant-core-web-vitals-monitor' ), Client::origin() );
		return '<p>' . esc_html__( 'Google counts Chrome users only, and needs enough of them: a small site may have no figures.', 'performant-core-web-vitals-monitor' ) . '</p><p>' . esc_html( $origin ) . '</p>';
	}

	/**
	 * Connected: the figures per form factor, the saved periods, Refresh and Disconnect.
	 */
	private static function connected_html(): string {
		$saved = Saved::origin();
		$out   = '<p><strong>' . esc_html__( 'Connected', 'performant-core-web-vitals-monitor' ) . '</strong>. ' . esc_html__( 'A Google key is saved.', 'performant-core-web-vitals-monitor' ) . '</p>';
		if ( array() === $saved ) {
			$out .= '<p>' . esc_html__( 'Connected. No figures saved yet.', 'performant-core-web-vitals-monitor' ) . ' ' . esc_html( self::last_answer_text() ) . '</p>';
		} elseif ( ! empty( $saved['phone']['empty'] ) && ! empty( $saved['desktop']['empty'] ) ) {
			/* translators: %s: the origin. */
			$out .= '<p>' . esc_html( sprintf( __( "Google has no figures for %s: not enough Chrome visitors. Your own measurements don't need Google.", 'performant-core-web-vitals-monitor' ), Client::origin() ) ) . '</p>';
		} else {
			$days = self::change_days( $saved );
			foreach ( self::form_factors() as $form_factor => $label ) {
				$out .= self::form_factor_html( $form_factor, $saved[ $form_factor ] ?? null, $days );
			}
		}
		$out .= self::honesty_html() . '<p>' . esc_html__( 'Google counts Chrome users over 28 days. This site counts every browser that can report a figure.', 'performant-core-web-vitals-monitor' ) . '</p>';
		return $out . '<p><button type="button" class="button button-primary" id="perfvitals-google-refresh">' . esc_html__( "Refresh Google's figures", 'performant-core-web-vitals-monitor' ) . '</button> '
			. '<button type="button" class="button" id="perfvitals-google-disconnect">' . esc_html__( 'Disconnect', 'performant-core-web-vitals-monitor' ) . '</button></p>'
			. self::weekly_html();
	}

	/**
	 * The weekly refresh box under Refresh (SPEC F15), saved by the settings form. Shown only while connected.
	 */
	private static function weekly_html(): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="perfvitals-crux-weekly">'
			. '<input type="hidden" name="action" value="perfvitals_settings"><input type="hidden" name="form" value="crux_weekly">'
			. wp_nonce_field( 'perfvitals_settings', '_wpnonce', true, false )
			. '<p><label><input type="checkbox" name="crux_weekly" value="1"' . checked( CruxWeekly::on(), true, false ) . '> '
			. esc_html__( "Refresh the site's figures once a week", 'performant-core-web-vitals-monitor' ) . '</label><br>'
			. esc_html__( "Once a week this site sends Google the key and this site's address, as Refresh does. Single pages are asked only when you press Ask Google about this page.", 'performant-core-web-vitals-monitor' ) . '</p>'
			. '<p><button type="submit" class="button">' . esc_html__( 'Save', 'performant-core-web-vitals-monitor' ) . '</button></p></form>';
	}

	/**
	 * One form factor: the latest period's figures and the table of saved periods.
	 *
	 * @param string                   $form_factor phone or desktop.
	 * @param array<string,mixed>|null $figures     Saved figures, or null when never saved.
	 * @param string[]                 $days        Change days (Y-m-d) around the saved periods.
	 */
	private static function form_factor_html( string $form_factor, ?array $figures, array $days ): string {
		$heading = 'phone' === $form_factor ? __( 'Phones', 'performant-core-web-vitals-monitor' ) : __( 'Desktop', 'performant-core-web-vitals-monitor' );
		$out     = '<h2>' . esc_html( $heading ) . '</h2>';
		if ( null === $figures ) {
			return $out . '<p>' . esc_html__( 'No figures saved yet.', 'performant-core-web-vitals-monitor' ) . '</p>';
		}
		$ends = isset( $figures['ends'] ) && is_array( $figures['ends'] ) ? $figures['ends'] : array();
		if ( ! empty( $figures['empty'] ) || array() === $ends ) {
			$text = 'phone' === $form_factor ? __( 'Google has no figures for this site on phones', 'performant-core-web-vitals-monitor' ) : __( 'Google has no figures for this site on desktop', 'performant-core-web-vitals-monitor' );
			return $out . '<p>' . esc_html( $text ) . '</p>';
		}
		$last = array_key_last( $ends );
		$out .= '<p>' . esc_html( self::period( (string) $ends[ $last ] ) ) . '</p><div class="perfvitals-cards">';
		foreach ( self::METRICS as $metric => $name ) {
			$value  = self::value( $figures, $metric, $last );
			$rating = Buckets::rate_value( $metric, $value );
			$out   .= '<div class="perfvitals-card"><h3>' . esc_html( $name ) . '</h3><p class="perfvitals-figure perfvitals-rating-' . esc_attr( $rating ) . '">' . esc_html( Buckets::format_value( $metric, $value ) ) . '</p>'
				. self::shares_html( $figures['shares'][ $metric ] ?? null ) . '</div>';
		}
		$out  .= '</div><table class="wp-list-table widefat fixed striped perfvitals-stack perfvitals-google-periods"><thead><tr>';
		$heads = array( __( 'Period end', 'performant-core-web-vitals-monitor' ), 'LCP', 'INP', 'CLS', __( 'Changes in its last 7 days', 'performant-core-web-vitals-monitor' ) );
		foreach ( $heads as $head ) {
			$out .= '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		foreach ( array_reverse( $ends, true ) as $i => $end ) {
			$out .= '<tr><td data-colname="' . esc_attr( $heads[0] ) . '">' . esc_html( self::date( (string) $end ) ) . '</td>';
			foreach ( array_keys( self::METRICS ) as $metric ) {
				$value = self::value( $figures, $metric, $i );
				$out  .= '<td data-colname="' . esc_attr( strtoupper( (string) $metric ) ) . '" class="perfvitals-rating-' . esc_attr( Buckets::rate_value( $metric, $value ) ) . '">' . esc_html( Buckets::format_value( $metric, $value ) ) . '</td>';
			}
			$out .= '<td data-colname="' . esc_attr( $heads[4] ) . '">' . esc_html( implode( ', ', array_map( array( self::class, 'date' ), self::days_before( $days, (string) $end ) ) ) ) . '</td></tr>';
		}
		return $out . '</tbody></table>';
	}

	/**
	 * Good, needs-improvement and poor shares as a bar, or nothing.
	 *
	 * @param mixed $shares Three shares (0–1), or null.
	 */
	private static function shares_html( $shares ): string {
		if ( ! is_array( $shares ) || 3 !== count( $shares ) ) {
			return '';
		}
		$labels = array(
			'good'              => __( 'good', 'performant-core-web-vitals-monitor' ),
			'needs-improvement' => __( 'needs improvement', 'performant-core-web-vitals-monitor' ),
			'poor'              => __( 'poor', 'performant-core-web-vitals-monitor' ),
		);
		$bar    = '<div class="perfvitals-bar" aria-hidden="true">';
		$text   = array();
		foreach ( array_combine( array_keys( $labels ), array_values( $shares ) ) as $slug => $share ) {
			$percent = (int) round( 100 * (float) $share );
			$bar    .= '<span class="perfvitals-bar-' . esc_attr( $slug ) . '" style="width:' . esc_attr( (string) $percent ) . '%"></span>';
			$text[]  = $percent . '% ' . $labels[ $slug ];
		}
		return $bar . '</div><p>' . esc_html( implode( ', ', $text ) ) . '</p>';
	}

	/**
	 * Three p75s in one line, rated, for a page row.
	 *
	 * @param array<string,mixed> $p75 The three p75s.
	 */
	private static function figures_inline( array $p75 ): string {
		$parts = array();
		foreach ( self::METRICS as $metric => $name ) {
			$value   = isset( $p75[ $metric ] ) && is_numeric( $p75[ $metric ] ) ? (float) $p75[ $metric ] : null;
			$parts[] = esc_html( $name ) . ' <span class="perfvitals-rating-' . esc_attr( Buckets::rate_value( $metric, $value ) ) . '">' . esc_html( Buckets::format_value( $metric, $value ) ) . '</span>';
		}
		return implode( ', ', $parts );
	}

	/**
	 * The change days for every saved period's last 7 days: one query.
	 *
	 * @param array<string,array<string,mixed>> $saved Saved::origin().
	 * @return string[]
	 */
	private static function change_days( array $saved ): array {
		$ends = array();
		foreach ( $saved as $figures ) {
			$ends = array_merge( $ends, is_array( $figures['ends'] ?? null ) ? array_filter( $figures['ends'] ) : array() );
		}
		if ( array() === $ends ) {
			return array();
		}
		$from = gmdate( 'Y-m-d', (int) strtotime( min( $ends ) . ' -6 days' ) );
		return array_column( Log::between( $from, (string) max( $ends ) ), 'day' );
	}

	/**
	 * The change days within the 7 days that end on a period's last date, oldest first.
	 *
	 * @param string[] $days All change days.
	 * @param string   $end  Y-m-d.
	 * @return string[]
	 */
	private static function days_before( array $days, string $end ): array {
		$from = gmdate( 'Y-m-d', (int) strtotime( $end . ' -6 days' ) );
		$in   = array_filter( $days, static fn( $day ): bool => $day >= $from && $day <= $end );
		sort( $in );
		return $in;
	}

	/**
	 * One p75 of a saved series, or null.
	 *
	 * @param array<string,mixed> $figures Saved figures.
	 * @param string              $metric  lcp, inp or cls.
	 * @param int                 $index   Period index.
	 */
	private static function value( array $figures, string $metric, int $index ): ?float {
		$value = $figures[ $metric ][ $index ] ?? null;
		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * "28 days, <from> to <to>" for a period that ends on a date.
	 *
	 * @param string $end Y-m-d.
	 */
	private static function period( string $end ): string {
		$from = gmdate( 'Y-m-d', (int) strtotime( $end . ' -27 days' ) );
		/* translators: 1: first day, 2: last day. */
		return sprintf( __( '28 days, %1$s to %2$s', 'performant-core-web-vitals-monitor' ), self::date( $from ), self::date( $end ) );
	}

	/**
	 * A Y-m-d date as the site formats dates.
	 *
	 * @param string $day Y-m-d.
	 */
	private static function date( string $day ): string {
		$time = strtotime( $day . ' 12:00:00 UTC' );
		return false === $time ? $day : (string) wp_date( (string) get_option( 'date_format' ), $time, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * The text for Google's last answer when nothing is saved.
	 */
	private static function last_answer_text(): string {
		$state  = Lifecycle::state();
		$status = $state['google_status'] ?? null;
		if ( null === $status || 200 === $status || 404 === $status ) {
			return '';
		}
		if ( 429 === $status ) {
			return Routes::message( 'google_busy', '' );
		}
		if ( in_array( $status, array( 400, 401, 403 ), true ) ) {
			return Routes::message( 'key_refused', (string) ( $state['google_error'] ?? $status ) );
		}
		$error = $state['google_error'] ?? null;
		return Routes::message( 'google_unreachable', 'error' === $status && is_string( $error ) && '' !== $error ? $error : (string) $status );
	}

	/**
	 * Form factors and their words.
	 *
	 * @return array<string,string>
	 */
	private static function form_factors(): array {
		return array(
			'phone'   => __( 'phones', 'performant-core-web-vitals-monitor' ),
			'desktop' => __( 'desktop', 'performant-core-web-vitals-monitor' ),
		);
	}
}
