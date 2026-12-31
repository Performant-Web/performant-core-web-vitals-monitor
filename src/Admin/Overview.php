<?php
/**
 * The Window and Device filters, the Overview's site cards (SPEC F4) and the weekly summary boxes (F14).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Stats;
use Performant\CoreWebVitalsMonitor\Store;

/**
 * Server-rendered pieces of the figure tabs.
 */
final class Overview {

	const TITLES = array(
		'lcp'  => 'Largest Contentful Paint (LCP)',
		'inp'  => 'Interaction to Next Paint (INP)',
		'cls'  => 'Cumulative Layout Shift (CLS)',
		'ttfb' => 'Time to First Byte (TTFB)',
		'fcp'  => 'First Contentful Paint (FCP)',
	);

	/**
	 * The chosen window: 7 or 28.
	 */
	public static function window(): int {
		$window = isset( $_GET['window'] ) ? absint( wp_unslash( $_GET['window'] ) ) : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		return 7 === $window ? 7 : 28;
	}

	/**
	 * The chosen device: all, phone or desktop.
	 */
	public static function device(): string {
		$device = isset( $_GET['device'] ) ? sanitize_key( wp_unslash( $_GET['device'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		return in_array( $device, array( 'phone', 'desktop' ), true ) ? $device : 'all';
	}

	/**
	 * The filters as a GET form, for the three figure tabs.
	 *
	 * @param string $tab   The current tab.
	 * @param string $extra More form fields, already escaped (the Pages tab's).
	 * @param bool   $with_window Whether to show the Window filter (the Changes tab has none).
	 */
	public static function filters_html( string $tab, string $extra = '', bool $with_window = true ): string {
		$windows = array(
			7  => __( '7 days', 'performant-core-web-vitals-monitor' ),
			28 => __( '28 days', 'performant-core-web-vitals-monitor' ),
		);
		$devices = array(
			'all'     => __( 'All devices', 'performant-core-web-vitals-monitor' ),
			'phone'   => __( 'Phones', 'performant-core-web-vitals-monitor' ),
			'desktop' => __( 'Desktop', 'performant-core-web-vitals-monitor' ),
		);
		ob_start();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'tools.php' ) ); ?>" class="perfvitals-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( Screen::SLUG ); ?>">
			<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php if ( $with_window ) : ?>
				<label for="perfvitals-window"><?php esc_html_e( 'Window', 'performant-core-web-vitals-monitor' ); ?></label>
				<select name="window" id="perfvitals-window">
					<?php foreach ( $windows as $value => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( self::window(), $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<label for="perfvitals-device"><?php esc_html_e( 'Device', 'performant-core-web-vitals-monitor' ); ?></label>
			<select name="device" id="perfvitals-device">
				<?php foreach ( $devices as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( self::device(), $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller. ?>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'performant-core-web-vitals-monitor' ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The weekly summary boxes under "Wait for consent" (SPEC F14), saved by the settings form.
	 */
	public static function summary_html(): string {
		$on     = '1' === (string) get_option( 'perfvitals_summary', '0' );
		$failed = (int) ( Lifecycle::state()['summary_failed_at'] ?? 0 );
		ob_start();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="perfvitals-summary">
			<input type="hidden" name="action" value="perfvitals_settings">
			<input type="hidden" name="form" value="summary">
			<?php wp_nonce_field( 'perfvitals_settings' ); ?>
			<p>
				<label>
					<input type="checkbox" name="summary" value="1" <?php checked( $on ); ?>>
					<?php esc_html_e( 'Email me a weekly summary', 'performant-core-web-vitals-monitor' ); ?>
				</label>
				<br>
				<?php
				/* translators: %s: the site's admin email address. */
				echo esc_html( sprintf( __( 'Once a week, to %s: this site\'s figures for the week, what got worse or better, and the changes recorded. It holds no visitor data. It goes on the first day of the week set in Settings → General.', 'performant-core-web-vitals-monitor' ), (string) get_option( 'admin_email' ) ) );
				?>
			</p>
			<?php if ( $on ) : ?>
				<p>
					<label>
						<input type="checkbox" name="summary_worse_only" value="1" <?php checked( '1' === (string) get_option( 'perfvitals_summary_worse_only', '0' ) ); ?>>
						<?php esc_html_e( 'Only when a figure got worse', 'performant-core-web-vitals-monitor' ); ?>
					</label>
					<br>
					<?php esc_html_e( 'Skip the weeks where nothing got worse.', 'performant-core-web-vitals-monitor' ); ?>
				</p>
			<?php endif; ?>
			<?php if ( $on && $failed > 0 ) : ?>
				<p>
					<?php
					/* translators: %s: the date of the failed send. */
					echo esc_html( sprintf( __( 'The last summary could not be sent (%s). Check that this site can send email.', 'performant-core-web-vitals-monitor' ), wp_date( (string) get_option( 'date_format' ), $failed ) ) );
					?>
				</p>
			<?php endif; ?>
			<p><button type="submit" class="button"><?php esc_html_e( 'Save', 'performant-core-web-vitals-monitor' ); ?></button></p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The Overview: the cards, or an empty state.
	 */
	public static function html(): string {
		$measuring = '1' === (string) get_option( 'perfvitals_measuring', '0' );
		if ( ! Store::has_rows() ) {
			if ( ! $measuring ) {
				return '';
			}
			return '<p>' . esc_html__( "Waiting for the first visits. Visits by logged-in staff aren't measured. If you use a page cache, clear it once so your pages carry the tag.", 'performant-core-web-vitals-monitor' ) . '</p>';
		}
		$window  = self::window();
		$figures = Stats::figures( 'site', '', $window, self::device() );
		$out     = '<div class="perfvitals-cards">';
		foreach ( self::TITLES as $metric => $title ) {
			if ( 'ttfb' === $metric ) {
				$out .= '</div><p>' . esc_html__( 'Also measured: they help explain a slow LCP.', 'performant-core-web-vitals-monitor' ) . '</p><div class="perfvitals-cards">';
			}
			$out .= self::card( $metric, $title, $figures['metrics'][ $metric ], $window );
		}
		$out .= '</div>';
		if ( $measuring ) {
			/* translators: %d: percent of visits measured. */
			$out .= '<p>' . esc_html( sprintf( __( 'Measuring %d%% of visits.', 'performant-core-web-vitals-monitor' ), \Performant\CoreWebVitalsMonitor\Sampling::rate() ) ) . '</p>';
		}
		return $out . Timeline::render( self::device() );
	}

	/**
	 * One metric's card.
	 *
	 * @param string              $metric lcp, inp or cls.
	 * @param string              $title  English title.
	 * @param array<string,mixed> $figure One metric of Stats::figures().
	 * @param int                 $window 7 or 28.
	 */
	private static function card( string $metric, string $title, array $figure, int $window ): string {
		$out = '<div class="perfvitals-card"><h3>' . esc_html( $title ) . '</h3>';
		if ( null === $figure['p75'] ) {
			return $out . '<p>' . esc_html( Buckets::not_enough( $figure['n'] ) ) . '</p></div>';
		}
		$rating = $figure['rating'];
		$labels = array(
			'good'              => __( 'Good', 'performant-core-web-vitals-monitor' ),
			'needs-improvement' => __( 'Needs improvement', 'performant-core-web-vitals-monitor' ),
			'poor'              => __( 'Poor', 'performant-core-web-vitals-monitor' ),
		);
		$now    = Buckets::format( $metric, $figure['p75'] );
		$out   .= '<p class="perfvitals-figure">' . esc_html( $now ) . '</p>';
		$out   .= '<p><span class="perfvitals-rating perfvitals-rating-' . esc_attr( $rating ) . '">' . esc_html( $labels[ $rating ] ?? '' ) . '</span> ';
		/* translators: %s: number of visits. */
		$out .= esc_html( sprintf( __( 'from %s measured visits', 'performant-core-web-vitals-monitor' ), number_format_i18n( $figure['n'] ) ) ) . '</p>';
		if ( is_array( $figure['shares'] ) ) {
			$out .= self::bar( $figure['shares'], $labels );
		}
		return $out . self::previous( $metric, $figure, $now, $window ) . '</div>';
	}

	/**
	 * The shares bar and its text.
	 *
	 * @param array<string,int>    $shares Whole percents.
	 * @param array<string,string> $labels Rating words.
	 */
	private static function bar( array $shares, array $labels ): string {
		$out  = '<div class="perfvitals-bar" aria-hidden="true">';
		$text = array();
		foreach ( $labels as $key => $label ) {
			$out   .= '<span class="perfvitals-bar-' . esc_attr( $key ) . '" style="width:' . (int) $shares[ $key ] . '%"></span>';
			$text[] = $label . ' ' . (int) $shares[ $key ] . '%';
		}
		return $out . '</div><p>' . esc_html( implode( ', ', $text ) ) . '</p>';
	}

	/**
	 * The previous figure, the comparison and the flag.
	 *
	 * @param string              $metric lcp, inp or cls.
	 * @param array<string,mixed> $figure One metric of Stats::figures().
	 * @param string              $now    This window's figure as text.
	 * @param int                 $window 7 or 28.
	 */
	private static function previous( string $metric, array $figure, string $now, int $window ): string {
		$old  = $figure['previous'];
		$flag = $figure['flag'];
		$out  = '';
		if ( null !== $old['p75'] ) {
			$was = Buckets::format( $metric, $old['p75'] );
			/* translators: 1: 7 or 28, 2: a figure such as 2.1 s. */
			$out .= '<p>' . esc_html( sprintf( _n( 'Previous %1$d day: %2$s', 'Previous %1$d days: %2$s', $window, 'performant-core-web-vitals-monitor' ), $window, $was ) );
			$out .= '</p><p>' . esc_html( $was . ' → ' . $now ) . '</p>';
		}
		if ( 'worse' === $flag ) {
			$out .= '<p>' . esc_html__( 'Got worse', 'performant-core-web-vitals-monitor' ) . '</p>';
		} elseif ( 'better' === $flag ) {
			$out .= '<p>' . esc_html__( 'Improved', 'performant-core-web-vitals-monitor' ) . '</p>';
		} elseif ( 'unknown' === $flag ) {
			$out .= '<p>—</p>';
		}
		return $out;
	}
}
