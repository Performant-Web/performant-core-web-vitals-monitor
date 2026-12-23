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

	/** Google's PageSpeed Insights report for a URL (a link only; SPEC §15 question 6). */
	const PSI_URL = 'https://pagespeed.web.dev/analysis?url=';

	const PER_PAGE = 50;

	const DAYS_PER_PAGE = 20;

	/**
	 * Hook the menu and the no-JavaScript forms.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_perfvitals_measuring', array( self::class, 'post_measuring' ) );
		add_action( 'admin_post_perfvitals_settings', array( self::class, 'post_settings' ) );
		add_action( 'admin_post_perfvitals_note', array( self::class, 'post_note' ) );
		add_action( 'admin_post_perfvitals_note_delete', array( self::class, 'post_note_delete' ) );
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
		if ( in_array( $current, array( 'overview', 'pages', 'templates', 'changes' ), true ) ) {
			echo Overview::filters_html( $current, 'pages' === $current ? self::pages_filters_html() : '', 'changes' !== $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		if ( 'changes' === $current ) {
			echo self::changes_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		if ( 'pages' === $current ) {
			echo self::pages_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		if ( 'overview' === $current ) {
			echo self::switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
			echo Overview::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		if ( 'templates' === $current ) {
			echo self::templates_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		if ( isset( $_GET['view'] ) && 'diagnostics' === $_GET['view'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Display only, compared to a constant.
			echo self::diagnostics_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		}
		echo self::keep_data_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		echo '</div>';
	}

	/**
	 * The Changes tab: the note form, then change days with their rows and comparison (SPEC F5, F6).
	 */
	public static function changes_html(): string {
		$out   = self::message_html() . self::note_form_html();
		$total = Log::count_days();
		if ( 0 === $total ) {
			$setup = (int) ( Lifecycle::state()['setup_at'] ?? time() );
			/* translators: %s: date. */
			return $out . '<p>' . esc_html( sprintf( __( 'No changes recorded yet. Updates, activations, deactivations and theme switches are listed here from %s on.', 'performant-core-web-vitals-monitor' ), wp_date( (string) get_option( 'date_format' ), $setup ) ) ) . '</p>';
		}
		$pages   = (int) ceil( $total / self::DAYS_PER_PAGE );
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$paged   = min( $paged, $pages ); // A page past the end shows the last one.
		$days    = Log::days( $paged, self::DAYS_PER_PAGE );
		$results = Compare::for_days( array_column( $days, 'day' ), Overview::device() );
		foreach ( $days as $day ) {
			$out .= self::change_day_html( $day, $results[ $day['day'] ] );
		}
		if ( $total > self::DAYS_PER_PAGE ) {
			$out .= '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes it.
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => __( 'Previous', 'performant-core-web-vitals-monitor' ),
					'next_text' => __( 'Next', 'performant-core-web-vitals-monitor' ),
				)
			) . '</div></div>';
		}
		return $out;
	}

	/**
	 * One change day: heading, rows, comparison.
	 *
	 * @param array<string,mixed> $day    A day of Log::days().
	 * @param array<string,mixed> $result Its Compare result.
	 */
	private static function change_day_html( array $day, array $result ): string {
		$date = (string) wp_date( (string) get_option( 'date_format' ), ( new \DateTimeImmutable( $day['day'], wp_timezone() ) )->getTimestamp() );
		$out  = '<h2>' . esc_html( $date ) . '</h2><ul class="perfvitals-change-rows">';
		foreach ( $day['rows'] as $row ) {
			$time = Log::time( $row );
			$out .= '<li>' . ( '' === $time ? '' : esc_html( $time ) . ' ' ) . esc_html( Log::text( $row ) );
			if ( 'note' === $row['kind'] ) {
				$out .= ' <form method="post" class="perfvitals-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perfvitals_note_delete"><input type="hidden" name="id" value="' . esc_attr( (string) $row['id'] ) . '">'
					. wp_nonce_field( 'perfvitals_note_delete_' . $row['id'], '_wpnonce', true, false )
					. '<button type="submit" class="button-link">' . esc_html__( 'Delete', 'performant-core-web-vitals-monitor' ) . '</button></form>';
			}
			$out .= '</li>';
		}
		$out .= '</ul><p><strong>' . esc_html( $result['text'] ) . '</strong></p>';
		if ( 'too-soon' === $result['result'] ) {
			return $out;
		}
		$out .= '<p>' . esc_html( $result['measured'] ) . ' ' . esc_html( $result['note'] ) . '</p>';
		if ( '' !== $result['others_text'] ) {
			$out .= '<p>' . esc_html( $result['others_text'] ) . '</p>';
		}
		$out .= '<details><summary>' . esc_html__( 'By template', 'performant-core-web-vitals-monitor' ) . '</summary><ul>';
		foreach ( $result['templates'] as $line ) {
			$out .= '<li>' . esc_html( $line ) . '</li>';
		}
		return $out . '</ul></details>';
	}

	/**
	 * The notice for the last note action.
	 */
	private static function message_html(): string {
		$code  = isset( $_GET['perfvitals_msg'] ) ? sanitize_key( wp_unslash( $_GET['perfvitals_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$texts = array(
			'added'                  => __( 'Note added.', 'performant-core-web-vitals-monitor' ),
			'deleted'                => __( 'Note deleted.', 'performant-core-web-vitals-monitor' ),
			'perfvitals_note_length' => __( 'A note is 1 to 200 characters.', 'performant-core-web-vitals-monitor' ),
			'perfvitals_bad_date'    => __( 'Pick today or a day up to 90 days back.', 'performant-core-web-vitals-monitor' ),
			'perfvitals_not_a_note'  => __( 'That note no longer exists.', 'performant-core-web-vitals-monitor' ),
			'perfvitals_no_table'    => __( 'The note could not be saved.', 'performant-core-web-vitals-monitor' ),
		);
		if ( ! isset( $texts[ $code ] ) ) {
			return '';
		}
		$class = in_array( $code, array( 'added', 'deleted' ), true ) ? 'notice-success' : 'notice-error';
		return '<div class="notice ' . $class . ' inline"><p>' . esc_html( $texts[ $code ] ) . '</p></div>';
	}

	/**
	 * The add-a-note form.
	 */
	private static function note_form_html(): string {
		$today = new \DateTimeImmutable( Sampling::today(), wp_timezone() );
		ob_start();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="perfvitals-note-form">
			<input type="hidden" name="action" value="perfvitals_note">
			<?php wp_nonce_field( 'perfvitals_note' ); ?>
			<label for="perfvitals-note-date"><?php esc_html_e( 'Date', 'performant-core-web-vitals-monitor' ); ?></label>
			<input type="date" name="date" id="perfvitals-note-date" value="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>" min="<?php echo esc_attr( $today->modify( '-' . Log::NOTE_DAYS . ' days' )->format( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>">
			<label for="perfvitals-note-text"><?php esc_html_e( 'Note', 'performant-core-web-vitals-monitor' ); ?></label>
			<input type="text" name="text" id="perfvitals-note-text" maxlength="200" required class="regular-text">
			<button type="submit" class="button"><?php esc_html_e( 'Add note', 'performant-core-web-vitals-monitor' ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Add a note, then back to the Changes tab.
	 */
	public static function post_note(): void {
		self::guard( 'perfvitals_note' );
		$date   = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		$text   = isset( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Log::add_note() sanitizes.
		$result = Log::add_note( $date, (string) $text );
		self::back(
			array(
				'tab'            => 'changes',
				'perfvitals_msg' => is_wp_error( $result ) ? $result->get_error_code() : 'added',
			)
		);
	}

	/**
	 * Delete a note, then back to the Changes tab.
	 */
	public static function post_note_delete(): void {
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checks the nonce for this id.
		self::guard( 'perfvitals_note_delete_' . $id );
		$result = Log::delete_note( $id );
		self::back(
			array(
				'tab'            => 'changes',
				'perfvitals_msg' => is_wp_error( $result ) ? $result->get_error_code() : 'deleted',
			)
		);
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
	private static function pages_filters_html(): string {
		$templates = array( '' => __( 'All templates', 'performant-core-web-vitals-monitor' ) );
		foreach ( Stats::templates( Overview::window(), Overview::device() ) as $row ) {
			$templates[ $row['template'] ] = self::template_label( $row['template'] );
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
		if ( ! Store::has_rows() ) {
			return self::templates_html();
		}
		$measuring = '1' === (string) get_option( 'perfvitals_measuring', '0' );
		$template  = self::template_arg();
		$rows      = Stats::pages( Overview::window(), Overview::device(), '' === $template ? null : $template );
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
		$out .= self::order_links_html();
		$out .= '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Page', 'Visits', 'LCP', 'INP', 'CLS' ) as $head ) {
			$out .= '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		if ( array() === $rows ) {
			$out .= '<tr><td colspan="5">' . esc_html__( 'Nothing was measured for this period, device and filter.', 'performant-core-web-vitals-monitor' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$out .= '<tr><td>' . self::page_cell( $row ) . '</td>' . self::figure_cells( $row ) . '</tr>';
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
				'page'     => self::SLUG,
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
		list( $name, $link ) = self::page_name( (string) $row['page_key'], (string) $row['template'] );
		if ( '' === $link ) {
			return esc_html( $name );
		}
		$out  = '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>';
		$out .= '<div class="row-actions"><span class="view"><a href="' . esc_url( $link ) . '">' . esc_html__( 'View page', 'performant-core-web-vitals-monitor' ) . '</a> | </span>';
		return $out . '<span class="psi"><a href="' . esc_url( self::PSI_URL . rawurlencode( $link ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Test in PageSpeed Insights', 'performant-core-web-vitals-monitor' ) . '</a></span></div>';
	}

	/**
	 * A page key's name and link ('' when it has none).
	 *
	 * @param string $key      The page key.
	 * @param string $template The row's template.
	 * @return array{0:string,1:string}
	 */
	public static function page_name( string $key, string $template ): array {
		$parts = explode( ':', $key, 2 );
		$id    = isset( $parts[1] ) && ctype_digit( $parts[1] ) ? (int) $parts[1] : 0;
		/* translators: %s: page key such as post:77. */
		$gone = array( sprintf( __( '(deleted) %s', 'performant-core-web-vitals-monitor' ), $key ), '' );
		switch ( $parts[0] ) {
			case 'home':
				return array( __( 'Home page', 'performant-core-web-vitals-monitor' ), home_url( '/' ) );
			case 'date':
				return array( __( 'Date archives', 'performant-core-web-vitals-monitor' ), '' );
			case 'search':
				return array( __( 'Search results', 'performant-core-web-vitals-monitor' ), '' );
			case 'other':
				/* translators: %s: template as shown, e.g. Post. */
				return array( sprintf( __( 'Other pages (%s)', 'performant-core-web-vitals-monitor' ), self::template_label( $template ) ), '' );
			case 'post':
				$post = $id ? get_post( $id ) : null;
				if ( ! $post ) {
					return $gone;
				}
				$title = get_the_title( $post );
				if ( ! is_post_publicly_viewable( $post ) ) {
					/* translators: %s: post title. */
					return array( sprintf( __( '(unpublished) %s', 'performant-core-web-vitals-monitor' ), $title ), '' );
				}
				return array( $title, (string) get_permalink( $post ) );
			case 'term':
				$term = $id ? get_term( $id ) : null;
				$link = $term instanceof \WP_Term ? get_term_link( $term ) : null;
				return is_string( $link ) ? array( $term->name, $link ) : $gone;
			case 'author':
				$user = $id ? get_userdata( $id ) : false;
				return $user ? array( $user->display_name, get_author_posts_url( $id ) ) : $gone;
			case 'archive':
				$type = isset( $parts[1] ) ? get_post_type_object( $parts[1] ) : null;
				$link = $type ? get_post_type_archive_link( $type->name ) : false;
				return $type && $link ? array( (string) $type->labels->name, $link ) : array( self::template_label( $template ), '' );
		}
		return array( $key, '' );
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
	 */
	public static function keep_data_html(): string {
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
				<a href="<?php echo esc_url( $diagnostics ); ?>"><?php esc_html_e( 'Copy diagnostics', 'performant-core-web-vitals-monitor' ); ?></a>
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
	 * Check the capability and the nonce. On a cleaned network nothing may be stored (SPEC §14): 409.
	 *
	 * @param string $action The nonce action.
	 */
	private static function guard( string $action ): void {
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
	private static function back( array $args ): void {
		$args['page'] = self::SLUG;
		wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
		exit;
	}
}
