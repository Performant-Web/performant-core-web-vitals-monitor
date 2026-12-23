<?php
/**
 * Tools → Core Web Vitals: the screen's shell, the switch and the Keep data box (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Buckets;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Rest;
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
		$current = self::current_tab();
		echo '<div class="wrap"><h1>' . esc_html__( 'Core Web Vitals', 'performant-core-web-vitals-monitor' ) . '</h1>';
		echo Status::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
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
		if ( in_array( $current, array( 'overview', 'pages', 'templates' ), true ) ) {
			echo Overview::filters_html( $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		if ( 'overview' === $current ) {
			echo self::switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
			echo Overview::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		if ( 'templates' === $current ) {
			echo self::templates_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		echo self::keep_data_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		echo '</div>';
	}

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
					'page' => self::SLUG,
					'tab'  => 'overview',
				),
				admin_url( 'tools.php' )
			);
			return '<p>' . esc_html( self::not_measured_text() ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Go to the Overview', 'performant-core-web-vitals-monitor' ) . '</a></p>';
		}
		$out  = $measuring ? '' : '<p>' . esc_html__( 'Measuring is off.', 'performant-core-web-vitals-monitor' ) . '</p>';
		$out .= '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Template', 'Visits', 'LCP', 'INP', 'CLS' ) as $head ) {
			$out .= '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		$rows = Stats::templates( Overview::window(), Overview::device() );
		if ( array() === $rows ) {
			$out .= '<tr><td colspan="5">' . esc_html__( 'Nothing was measured for this period, device and filter.', 'performant-core-web-vitals-monitor' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$out .= '<tr><td>' . self::template_cell( $row['template'] ) . '</td>' . self::figure_cells( $row ) . '</tr>';
		}
		return $out . '</tbody></table>';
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
				'page'     => self::SLUG,
				'tab'      => 'pages',
				'template' => $slug,
				'window'   => Overview::window(),
				'device'   => Overview::device(),
			),
			admin_url( 'tools.php' )
		);
		return '<a href="' . esc_url( $url ) . '">' . esc_html( self::template_label( $slug ) ) . '</a><br><code>' . esc_html( $slug ) . '</code>';
	}

	/**
	 * F1's "Shown as" for a template slug; the slug itself when its type is gone.
	 *
	 * @param string $slug The template slug.
	 */
	private static function template_label( string $slug ): string {
		$fixed = array(
			'home'   => __( 'Home page', 'performant-core-web-vitals-monitor' ),
			'blog'   => __( 'Posts page', 'performant-core-web-vitals-monitor' ),
			'author' => __( 'Author archive', 'performant-core-web-vitals-monitor' ),
			'date'   => __( 'Date archive', 'performant-core-web-vitals-monitor' ),
			'search' => __( 'Search results', 'performant-core-web-vitals-monitor' ),
		);
		if ( isset( $fixed[ $slug ] ) ) {
			return $fixed[ $slug ];
		}
		$parts = explode( ':', $slug, 2 );
		$name  = $parts[1] ?? '';
		$type  = in_array( $parts[0], array( 'single', 'archive' ), true ) ? get_post_type_object( $name ) : null;
		if ( $type && 'single' === $parts[0] ) {
			return (string) $type->labels->singular_name;
		}
		if ( $type ) {
			/* translators: %s: post type name, e.g. Products. */
			return sprintf( __( '%s archive', 'performant-core-web-vitals-monitor' ), $type->labels->name );
		}
		$tax = 'tax' === $parts[0] ? get_taxonomy( $name ) : false;
		if ( $tax ) {
			/* translators: %s: taxonomy name, e.g. Category. */
			return sprintf( __( '%s archive', 'performant-core-web-vitals-monitor' ), $tax->labels->singular_name );
		}
		return $slug;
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
		$out    = '<td>' . esc_html( number_format_i18n( $row['visits'] ) ) . '</td>';
		foreach ( $row['metrics'] as $metric => $figure ) {
			$out .= '<td>';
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
		</form>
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
	 * The Keep data box at the foot of every tab.
	 */
	public static function keep_data_html(): string {
		$keep = (bool) get_option( 'perfvitals_keep_data', false );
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
			</p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The switch without JavaScript.
	 */
	public static function post_measuring(): void {
		self::guard( 'perfvitals_measuring' );
		$on = ! empty( $_POST['on'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		Rest::set_measuring( $on );
		self::back( $on ? array( 'perfvitals_test' => 1 ) : array() );
	}

	/**
	 * The Keep data box without JavaScript.
	 */
	public static function post_settings(): void {
		self::guard( 'perfvitals_settings' );
		Rest::set_keep_data( ! empty( $_POST['keep_data'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		self::back( array() );
	}

	/**
	 * Check the capability and the nonce.
	 *
	 * @param string $action The nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'performant-core-web-vitals-monitor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Go back to the screen.
	 *
	 * @param array<string,mixed> $args Extra query arguments.
	 */
	private static function back( array $args ): void {
		$args['page'] = self::SLUG;
		wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
		exit;
	}
}
