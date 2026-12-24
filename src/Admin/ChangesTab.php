<?php
/**
 * The Changes tab: the note form and the change days (SPEC F5, F6).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Compare;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use Performant\CoreWebVitalsMonitor\Sampling;

/**
 * The Changes tab, rendered by the server.
 */
final class ChangesTab {

	const DAYS_PER_PAGE = 20;


	/**
	 * The Changes tab: the note form, then change days with their rows and comparison (SPEC F5, F6).
	 */
	public static function html(): string {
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
		Screen::guard( 'perfvitals_note' );
		$date   = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		$text   = isset( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Log::add_note() sanitizes.
		$result = Log::add_note( $date, (string) $text );
		Screen::back(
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
		Screen::guard( 'perfvitals_note_delete_' . $id );
		$result = Log::delete_note( $id );
		Screen::back(
			array(
				'tab'            => 'changes',
				'perfvitals_msg' => is_wp_error( $result ) ? $result->get_error_code() : 'deleted',
			)
		);
	}
}
