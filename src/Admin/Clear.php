<?php
/**
 * Clear measurements: the button, the confirm step, the handler and the clear itself (SPEC F13).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Store;

/**
 * Empties the measurements on the owner's confirmed request; everything else stays.
 */
final class Clear {

	/**
	 * Hook the no-JavaScript form.
	 */
	public static function init(): void {
		add_action( 'admin_post_perfvitals_clear', array( self::class, 'post_clear' ) );
	}

	/**
	 * Clear measurements… beside the Keep data box, only while the table has rows (SPEC F13).
	 */
	public static function clear_button_html(): string {
		if ( ! Store::has_rows() ) {
			return '';
		}
		$url = add_query_arg(
			array(
				'page'          => Screen::SLUG,
				'tab'           => Screen::current_tab(),
				'confirm_clear' => 1,
			),
			admin_url( 'tools.php' )
		);
		return sprintf( '<a href="%s" class="button">%s</a>', esc_url( $url ), esc_html__( 'Clear measurements…', 'performant-core-web-vitals-monitor' ) );
	}

	/**
	 * The confirm step above the tab, rendered by the server with no script.
	 */
	public static function clear_confirm_html(): string {
		if ( empty( $_GET['confirm_clear'] ) || ! Store::has_rows() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only; the POST checks the nonce.
			return '';
		}
		$rows   = Store::count_rows();
		$cancel = add_query_arg(
			array(
				'page' => Screen::SLUG,
				'tab'  => Screen::current_tab(),
			),
			admin_url( 'tools.php' )
		);
		ob_start();
		?>
		<div class="notice notice-warning inline perfvitals-clear-confirm">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="perfvitals_clear">
				<input type="hidden" name="confirm" value="1">
				<?php wp_nonce_field( 'perfvitals_clear' ); ?>
				<p>
					<?php
					/* translators: %s: number of rows. */
					echo esc_html( sprintf( __( "Delete all %s measurement rows? The change log, your notes, Google's figures and the settings stay. This can't be undone.", 'performant-core-web-vitals-monitor' ), number_format_i18n( $rows ) ) );
					?>
				</p>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Yes, clear measurements', 'performant-core-web-vitals-monitor' ); ?></button>
					<a href="<?php echo esc_url( $cancel ); ?>" class="button"><?php esc_html_e( 'Cancel', 'performant-core-web-vitals-monitor' ); ?></a>
				</p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * What the last clear did, shown on the way back.
	 */
	public static function clear_notice_html(): string {
		$result = isset( $_GET['perfvitals_clear'] ) ? sanitize_key( wp_unslash( $_GET['perfvitals_clear'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$texts  = array(
			'done' => __( 'Measurements cleared.', 'performant-core-web-vitals-monitor' ),
			'none' => __( 'Nothing to clear.', 'performant-core-web-vitals-monitor' ),
		);
		if ( 'failed' === $result ) {
			$key   = 'perfvitals_clear_error_' . get_current_user_id();
			$error = (string) get_transient( $key );
			delete_transient( $key );
			return '<div class="notice notice-error inline"><p>' . esc_html( '' !== $error ? $error : __( 'The measurements could not be cleared.', 'performant-core-web-vitals-monitor' ) ) . '</p></div>';
		}
		return isset( $texts[ $result ] ) ? '<div class="notice notice-success inline"><p>' . esc_html( $texts[ $result ] ) . '</p></div>' : '';
	}

	/**
	 * Clear measurements: capability, nonce and confirm=1, then one TRUNCATE (SPEC F13).
	 */
	public static function post_clear(): void {
		Screen::guard( 'perfvitals_clear' );
		if ( empty( $_POST['confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
			wp_die( esc_html__( 'Confirm the clear first.', 'performant-core-web-vitals-monitor' ), '', array( 'response' => 400 ) );
		}
		if ( ! Lifecycle::table_exists( Lifecycle::table( 'daily' ) ) ) {
			wp_die( esc_html__( "The plugin's tables could not be created.", 'performant-core-web-vitals-monitor' ), '', array( 'response' => 500 ) );
		}
		try {
			$result = self::clear_measurements() > 0 ? 'done' : 'none';
		} catch ( \RuntimeException $e ) {
			set_transient( 'perfvitals_clear_error_' . get_current_user_id(), $e->getMessage(), MINUTE_IN_SECONDS );
			$result = 'failed';
		}
		Screen::back(
			array(
				'tab'              => 'overview',
				'perfvitals_clear' => $result,
			)
		);
	}

	/**
	 * Empty the measurements and note it: one event, cleared_at, no row-cap flag. Shared with WP-CLI.
	 *
	 * @return int The rows deleted.
	 * @throws \RuntimeException When the table is missing or TRUNCATE fails; logged as a failure first.
	 */
	public static function clear_measurements(): int {
		try {
			$rows = Store::clear();
		} catch ( \RuntimeException $e ) {
			Events::failure( 'clear', $e->getMessage() );
			throw $e;
		}
		if ( $rows > 0 ) {
			Events::record( 'measurements_cleared', array( 'rows' => $rows ) );
			Lifecycle::update_state(
				array(
					'cleared_at'     => time(),
					'rowcap_deleted' => null,
				)
			);
		}
		return $rows;
	}
}
