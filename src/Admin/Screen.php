<?php
/**
 * Tools → Core Web Vitals: the screen's shell, the switch and the Keep data box (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Compare;
use Performant\CoreWebVitalsMonitor\Core\Diagnostics;
use Performant\CoreWebVitalsMonitor\Core\Events;
use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Rest;
use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Stats;
use Performant\CoreWebVitalsMonitor\Status;
use Performant\CoreWebVitalsMonitor\Store;

/**
 * One submenu, rendered by the server. Loads nothing on the front end.
 */
final class Screen {

	const SLUG = 'performant-core-web-vitals-monitor';

	/**
	 * Hook the menu and the no-JavaScript forms.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_perfvitals_measuring', array( self::class, 'post_measuring' ) );
		add_action( 'admin_post_perfvitals_settings', array( self::class, 'post_settings' ) );
		add_action( 'admin_post_perfvitals_clear', array( self::class, 'post_clear' ) );
		add_action( 'admin_post_perfvitals_note', array( ChangesTab::class, 'post_note' ) );
		add_action( 'admin_post_perfvitals_note_delete', array( ChangesTab::class, 'post_note_delete' ) );
		Export::init();
	}

	/**
	 * The capability for the screen and every admin route.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed for the screen and its routes.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'perfvitals_capability', 'manage_options' );
	}

	/**
	 * Add the one submenu.
	 */
	public static function menu(): void {
		$hook = add_management_page(
			__( 'Core Web Vitals', 'performant-core-web-vitals-monitor' ),
			__( 'Core Web Vitals', 'performant-core-web-vitals-monitor' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'prepare' ) );
			add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		}
	}

	/**
	 * Before rendering: set the site up when it never was, and try the tables again after an error.
	 */
	public static function prepare(): void {
		Lifecycle::ensure_site();
		if ( ! empty( Lifecycle::state()['table_error'] ) ) {
			Lifecycle::install();
		}
	}

	/**
	 * The tabs shown now: slug => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs(): array {
		return array(
			'overview'  => __( 'Overview', 'performant-core-web-vitals-monitor' ),
			'pages'     => __( 'Pages', 'performant-core-web-vitals-monitor' ),
			'templates' => __( 'Templates', 'performant-core-web-vitals-monitor' ),
			'changes'   => __( 'Changes', 'performant-core-web-vitals-monitor' ),
			'google'    => __( 'Google', 'performant-core-web-vitals-monitor' ),
		);
	}

	/**
	 * Load the script, on our screen only.
	 *
	 * @param string $hook_suffix The admin page.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( 'tools_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'perfvitals-admin', plugins_url( 'assets/admin.css', PERFVITALS_FILE ), array(), PERFVITALS_VERSION );
		wp_enqueue_script( 'perfvitals-admin', plugins_url( 'assets/admin.js', PERFVITALS_FILE ), array( 'wp-api-fetch' ), PERFVITALS_VERSION, true );
		wp_localize_script(
			'perfvitals-admin',
			'perfvitalsAdmin',
			array(
				'collect'  => rest_url( 'performant-vitals/v1/collect' ),
				'autorun'  => isset( $_GET['perfvitals_test'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only starts a harmless test.
				'okText'   => __( 'The measurement address answers.', 'performant-core-web-vitals-monitor' ),
				/* translators: %s: HTTP status or error. */
				'failText' => __( "Visitors' browsers can't reach the measurement address (%s)", 'performant-core-web-vitals-monitor' ),
				/* translators: %s: the measurement address. */
				'fixText'  => sprintf( __( 'A security plugin or firewall may be blocking the REST API for logged-out visitors. Allow POST requests to %s.', 'performant-core-web-vitals-monitor' ), rest_url( 'performant-vitals/v1/collect' ) ),
			)
		);
	}

	/**
	 * The current tab.
	 */
	public static function current_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		return isset( self::tabs()[ $tab ] ) ? $tab : 'overview';
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-core-web-vitals-monitor' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Core Web Vitals', 'performant-core-web-vitals-monitor' ) . '</h1>';
		if ( Lifecycle::dormant() ) {
			echo '<p>' . esc_html( Lifecycle::dormant_message() ) . '</p></div>';
			return;
		}
		$current = self::current_tab();
		echo Status::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		echo self::clear_notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		echo '<nav class="nav-tab-wrapper">';
		foreach ( self::tabs() as $slug => $label ) {
			$url = add_query_arg(
				array(
					'page'   => self::SLUG,
					'tab'    => $slug,
					'window' => Overview::window(),
					'device' => Overview::device(),
				),
				admin_url( 'tools.php' )
			);
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( $url ), $slug === $current ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';
		echo self::clear_confirm_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		if ( in_array( $current, array( 'overview', 'pages', 'templates', 'changes' ), true ) ) {
			echo Overview::filters_html( $current, 'pages' === $current ? Report::pages_filters_html() : '', 'changes' !== $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		$tabs = array(
			'overview'  => static fn(): string => self::switch_html() . Overview::html(),
			'pages'     => array( Report::class, 'pages_html' ),
			'templates' => array( Report::class, 'templates_html' ),
			'changes'   => array( ChangesTab::class, 'html' ),
			'google'    => array( GoogleTab::class, 'html' ),
		);
		echo call_user_func( $tabs[ $current ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		if ( isset( $_GET['view'] ) && 'diagnostics' === $_GET['view'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Display only, compared to a constant.
			echo self::diagnostics_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		echo self::keep_data_html( self::clear_button_html() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		echo '</div>';
	}

	/**
	 * The switch, its text and the Test.
	 */
	public static function switch_html(): string {
		$on = '1' === (string) get_option( 'perfvitals_measuring', '0' );
		if ( $on ) {
			$note = '';
		} elseif ( 0 === Store::count_rows() ) {
			$note = __( "Nothing is measured yet. Switch on measuring and this screen fills in from your visitors' own browsers. It adds one small script (under 4 KB) to your public pages. It sets no cookie and keeps nothing that identifies a visitor, and the measurements stay in this site's database.", 'performant-core-web-vitals-monitor' );
		} else {
			$note = __( 'Measuring is off.', 'performant-core-web-vitals-monitor' );
		}
		ob_start();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="perfvitals_measuring">
			<?php wp_nonce_field( 'perfvitals_measuring' ); ?>
			<p>
				<label>
					<input type="checkbox" name="on" value="1" <?php checked( $on ); ?>>
					<?php esc_html_e( 'Measure real visitors', 'performant-core-web-vitals-monitor' ); ?>
				</label>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'performant-core-web-vitals-monitor' ); ?></button>
			</p>
			<p>
				<label>
					<input type="checkbox" name="wait_consent" value="1" <?php checked( '1' === (string) get_option( 'perfvitals_wait_consent', '0' ) ); ?>>
					<?php esc_html_e( "Wait for the visitor's consent before sending", 'performant-core-web-vitals-monitor' ); ?>
				</label>
				<br>
				<?php esc_html_e( 'Turn this on if your site asks visitors before measuring them. Your consent tool, or a line of code in your theme, must then set `window.perfvitalsConsent = true` on each page whose visitor agreed. Pages where it is not set send nothing, so the figures here count only visitors who agreed.', 'performant-core-web-vitals-monitor' ); ?>
			</p>
			<?php if ( Status::consent_silent() ) : ?>
				<p><?php esc_html_e( 'Nothing has been measured since you switched on Wait for consent. Check that your consent tool sets `window.perfvitalsConsent = true`.', 'performant-core-web-vitals-monitor' ); ?></p>
			<?php endif; ?>
		</form>
		<?php echo Overview::summary_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
		<?php if ( '' !== $note ) : ?>
			<p><?php echo esc_html( $note ); ?></p>
		<?php endif; ?>
		<?php if ( $on ) : ?>
			<p><button type="button" class="button" id="perfvitals-test"><?php esc_html_e( 'Test', 'performant-core-web-vitals-monitor' ); ?></button></p>
		<?php endif; ?>
		<p id="perfvitals-test-result" aria-live="polite"></p>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The Copy diagnostics view: the block in a read-only textarea, built only here.
	 */
	public static function diagnostics_html(): string {
		ob_start();
		?>
		<div class="perfvitals-diagnostics">
			<h2><label for="perfvitals-diagnostics"><?php esc_html_e( 'Diagnostics', 'performant-core-web-vitals-monitor' ); ?></label></h2>
			<p id="perfvitals-diagnostics-help"><?php esc_html_e( 'Paste this into your support request. It holds no key, password or visitor data.', 'performant-core-web-vitals-monitor' ); ?></p>
			<textarea id="perfvitals-diagnostics" class="large-text code" rows="20" readonly aria-describedby="perfvitals-diagnostics-help"><?php echo esc_textarea( Diagnostics::block() ); ?></textarea>
			<p>
				<button type="button" class="button" id="perfvitals-copy" hidden><?php esc_html_e( 'Copy', 'performant-core-web-vitals-monitor' ); ?></button>
				<span id="perfvitals-copied" aria-live="polite"></span>
			</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The Keep data box at the foot of every tab, with the Copy diagnostics link.
	 *
	 * @param string $beside HTML shown beside the box, such as the Clear measurements button.
	 */
	public static function keep_data_html( string $beside = '' ): string {
		$keep        = (bool) get_option( 'perfvitals_keep_data', false );
		$diagnostics = admin_url( 'tools.php?page=' . self::SLUG . '&tab=' . self::current_tab() . '&view=diagnostics' );
		ob_start();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="perfvitals_settings">
			<?php wp_nonce_field( 'perfvitals_settings' ); ?>
			<p>
				<label>
					<input type="checkbox" name="keep_data" id="perfvitals-keep-data" value="1" <?php checked( $keep ); ?>>
					<?php esc_html_e( 'Keep data when the plugin is deleted', 'performant-core-web-vitals-monitor' ); ?>
				</label>
				<noscript><button type="submit" class="button"><?php esc_html_e( 'Save', 'performant-core-web-vitals-monitor' ); ?></button></noscript>
				<?php echo wp_kses_post( $beside ); ?>
				<a href="<?php echo esc_url( $diagnostics ); ?>"><?php esc_html_e( 'Copy diagnostics', 'performant-core-web-vitals-monitor' ); ?></a>
			</p>
		</form>
		<?php
		return (string) ob_get_clean();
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
				'page'          => self::SLUG,
				'tab'           => self::current_tab(),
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
				'page' => self::SLUG,
				'tab'  => self::current_tab(),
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
		self::guard( 'perfvitals_clear' );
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
		self::back(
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

	/**
	 * The switch without JavaScript.
	 */
	public static function post_measuring(): void {
		self::guard( 'perfvitals_measuring' );
		$on = ! empty( $_POST['on'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		Rest::set_measuring( $on );
		Rest::set_wait_consent( ! empty( $_POST['wait_consent'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		self::back( $on ? array( 'perfvitals_test' => 1 ) : array() );
	}

	/**
	 * The Keep data box, the weekly summary boxes or the weekly Google refresh box, without JavaScript. Each
	 * form saves only its own boxes.
	 */
	public static function post_settings(): void {
		self::guard( 'perfvitals_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		if ( isset( $_POST['form'] ) && 'summary' === $_POST['form'] ) {
			$on = ! empty( $_POST['summary'] );
			Rest::set_summary( $on );
			if ( $on ) { // The second box is shown only while the first is on: keep its answer otherwise.
				Rest::set_summary_worse_only( ! empty( $_POST['summary_worse_only'] ) );
			}
		} elseif ( isset( $_POST['form'] ) && 'crux_weekly' === $_POST['form'] ) {
			Rest::set_crux_weekly( ! empty( $_POST['crux_weekly'] ) && Saved::connected() );
		} else {
			Rest::set_keep_data( ! empty( $_POST['keep_data'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::back( array() );
	}

	/**
	 * Check the capability and the nonce. On a cleaned network nothing may be stored (SPEC §14): 409.
	 *
	 * @param string $action The nonce action.
	 */
	public static function guard( string $action ): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'performant-core-web-vitals-monitor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
		if ( Lifecycle::dormant() ) {
			wp_die( esc_html( Lifecycle::dormant_message() ), '', array( 'response' => 409 ) );
		}
	}

	/**
	 * Go back to the screen.
	 *
	 * @param array<string,mixed> $args Extra query arguments.
	 */
	public static function back( array $args ): void {
		$args['page'] = self::SLUG;
		wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
		exit;
	}
}
