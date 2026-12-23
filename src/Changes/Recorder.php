<?php
/**
 * The change recorder: the four hooks' notes, the versions snapshot and the comparison (SPEC F5).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Changes;

use Performant\CoreWebVitalsMonitor\Core\Jobs;
use Performant\CoreWebVitalsMonitor\Lifecycle;

/**
 * The hooks only take notes and start the one-off `Record` job; the comparison runs there, never in a hook.
 */
final class Recorder {

	const SNAPSHOT  = 'perfvitals_versions';
	const MAX_NOTES = 200;
	const CORE_SLUG = 'wordpress'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText

	/**
	 * Add the four hooks. Adds actions only.
	 */
	public static function init(): void {
		add_action( 'upgrader_process_complete', array( self::class, 'on_upgrade' ), 10, 2 );
		add_action( 'activated_plugin', array( self::class, 'on_activated' ) );
		add_action( 'deactivated_plugin', array( self::class, 'on_deactivated' ) );
		add_action( 'switch_theme', array( self::class, 'on_switch' ), 10, 2 );
	}

	/**
	 * Something was updated.
	 *
	 * @param mixed $upgrader  The upgrader (unused).
	 * @param mixed $hook_extra What was upgraded.
	 */
	public static function on_upgrade( $upgrader, $hook_extra = array() ): void {
		unset( $upgrader );
		$extra = is_array( $hook_extra ) ? $hook_extra : array();
		$type  = (string) ( $extra['type'] ?? '' );
		$notes = array();
		if ( 'core' === $type ) {
			$notes[] = array( 'core', self::CORE_SLUG );
		} elseif ( 'plugin' === $type || 'theme' === $type ) {
			$list = $extra[ $type . 's' ] ?? ( isset( $extra[ $type ] ) ? array( $extra[ $type ] ) : array() );
			foreach ( (array) $list as $slug ) {
				$notes[] = array( $type, (string) $slug );
			}
		}
		self::take_notes( $notes );
	}

	/**
	 * A plugin was activated.
	 *
	 * @param mixed $plugin Its file.
	 */
	public static function on_activated( $plugin ): void {
		self::take_notes( array( array( 'plugin', (string) $plugin ) ) );
	}

	/**
	 * A plugin was deactivated.
	 *
	 * @param mixed $plugin Its file.
	 */
	public static function on_deactivated( $plugin ): void {
		self::take_notes( array( array( 'plugin', (string) $plugin ) ) );
	}

	/**
	 * The theme was switched.
	 *
	 * @param mixed $new_name  The new theme's name (unused).
	 * @param mixed $new_theme The new theme.
	 */
	public static function on_switch( $new_name, $new_theme = null ): void {
		unset( $new_name );
		$slug = $new_theme instanceof \WP_Theme ? $new_theme->get_stylesheet() : (string) get_stylesheet();
		self::take_notes( array( array( 'theme', $slug ) ) );
	}

	/**
	 * Append notes to the run state with one write, then start `Record`.
	 *
	 * @param array<int,array{0:string,1:string}> $subjects Subject and slug pairs.
	 */
	private static function take_notes( array $subjects ): void {
		$own      = plugin_basename( PERFVITALS_FILE );
		$subjects = array_values(
			array_filter(
				$subjects,
				static function ( array $s ) use ( $own ): bool {
					return '' !== $s[1] && ! ( 'plugin' === $s[0] && $s[1] === $own );
				}
			)
		);
		if ( ! $subjects || Lifecycle::dormant() ) {
			return;
		}
		Lifecycle::ensure_site( false ); // Costs no query on a site that is set up.
		if ( false === get_option( 'perfvitals_db_version', false ) ) {
			return; // The network was cleaned: the plugin is dormant.
		}
		$notes = (array) ( Lifecycle::state()['change_notes'] ?? array() );
		foreach ( $subjects as $s ) {
			$notes[] = array( $s[0], $s[1], time() );
		}
		Lifecycle::update_state( array( 'change_notes' => array_slice( $notes, -self::MAX_NOTES ) ) );
		Jobs::start( 'record' );
	}

	/**
	 * The versions now: WordPress, active plugins, the active theme and its parent.
	 *
	 * @return array<string,mixed>
	 */
	public static function current(): array {
		wp_clean_plugins_cache( false );
		wp_clean_themes_cache( false );
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$installed = get_plugins();
		$plugins   = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( isset( $installed[ $file ] ) ) {
				$plugins[ $file ] = array(
					'name'    => (string) $installed[ $file ]['Name'],
					'version' => (string) $installed[ $file ]['Version'],
				);
			}
		}
		ksort( $plugins );

		$themes = array();
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $slug ) {
			$theme = wp_get_theme( $slug );
			if ( $theme->exists() ) {
				$themes[ $slug ] = array(
					'name'    => (string) $theme->get( 'Name' ),
					'version' => (string) $theme->get( 'Version' ),
				);
			}
		}
		return array(
			'core'       => (string) get_bloginfo( 'version' ),
			'plugins'    => $plugins,
			'themes'     => $themes,
			'stylesheet' => get_stylesheet(),
		);
	}

	/**
	 * Take the snapshot when none is stored.
	 */
	public static function snapshot_if_missing(): void {
		if ( ! is_array( get_option( self::SNAPSHOT, false ) ) ) {
			update_option( self::SNAPSHOT, self::current(), false );
		}
	}

	/**
	 * The comparison: one row per difference, then the new snapshot, then the notes are cleared.
	 *
	 * @return int Rows written.
	 * @throws \RuntimeException When a row cannot be written; the snapshot and notes are then left as they were.
	 */
	public static function compare(): int {
		$now      = self::current();
		$snapshot = get_option( self::SNAPSHOT, false );
		if ( ! is_array( $snapshot ) ) {
			update_option( self::SNAPSHOT, $now, false );
			return 0;
		}
		$notes = (array) ( Lifecycle::state()['change_notes'] ?? array() );
		$time  = time();
		$count = 0;
		foreach ( self::differences( $snapshot, $now ) as $diff ) {
			$at = $time;
			foreach ( $notes as $note ) {
				if ( $note[0] === $diff['subject'] && $note[1] === $diff['slug'] ) {
					$at            = (int) $note[2];
					$diff['found'] = 0;
					break;
				}
			}
			$diff['found']    = $diff['found'] ?? 1;
			$diff['happened'] = gmdate( 'Y-m-d H:i:s', $at );
			$diff['day']      = wp_date( 'Y-m-d', $at );
			if ( 0 === Log::add( $diff ) ) {
				throw new \RuntimeException( 'A change could not be written to the change log.' );
			}
			++$count;
		}
		update_option( self::SNAPSHOT, $now, false );
		if ( $notes ) {
			Lifecycle::update_state( array( 'change_notes' => null ) );
		}
		return $count;
	}

	/**
	 * The differences in the F5 order: core, plugins by file, themes.
	 *
	 * @param array<string,mixed> $old The snapshot.
	 * @param array<string,mixed> $now The versions now.
	 * @return array<int,array<string,mixed>>
	 */
	private static function differences( array $old, array $now ): array {
		$own  = plugin_basename( PERFVITALS_FILE );
		$rows = array();
		if ( '' !== (string) ( $old['core'] ?? '' ) && $old['core'] !== $now['core'] ) {
			$rows[] = self::row( 'updated', 'core', self::CORE_SLUG, 'WordPress', $old['core'], $now['core'] );
		}

		$old_plugins = (array) ( $old['plugins'] ?? array() );
		$files       = array_unique( array_merge( array_keys( $old_plugins ), array_keys( $now['plugins'] ) ) );
		sort( $files );
		foreach ( $files as $file ) {
			$was = $old_plugins[ $file ] ?? null;
			$is  = $now['plugins'][ $file ] ?? null;
			if ( $was && $is && $was['version'] !== $is['version'] ) {
				$rows[] = self::row( 'updated', 'plugin', $file, $is['name'], $was['version'], $is['version'] );
			} elseif ( ! $was && $is && $file !== $own ) {
				$rows[] = self::row( 'activated', 'plugin', $file, $is['name'], '', $is['version'] );
			} elseif ( $was && ! $is && $file !== $own ) {
				$rows[] = self::row( 'deactivated', 'plugin', $file, $was['name'], $was['version'], '' );
			}
		}

		$old_themes = (array) ( $old['themes'] ?? array() );
		foreach ( $now['themes'] as $slug => $theme ) {
			if ( isset( $old_themes[ $slug ] ) && $old_themes[ $slug ]['version'] !== $theme['version'] ) {
				$rows[] = self::row( 'updated', 'theme', (string) $slug, $theme['name'], $old_themes[ $slug ]['version'], $theme['version'] );
			}
		}
		$was_sheet = (string) ( $old['stylesheet'] ?? '' );
		if ( '' !== $was_sheet && $was_sheet !== $now['stylesheet'] ) {
			$from   = $old_themes[ $was_sheet ]['name'] ?? $was_sheet;
			$to     = $now['themes'][ $now['stylesheet'] ] ?? array(
				'name'    => $now['stylesheet'],
				'version' => '',
			);
			$rows[] = self::row( 'switched', 'theme', $now['stylesheet'], $to['name'], $from, $to['version'] );
		}
		return $rows;
	}

	/**
	 * One row's fields, text cut to the column size.
	 *
	 * @param string $kind    Kind.
	 * @param string $subject Subject.
	 * @param string $slug    Slug.
	 * @param string $name    Display name.
	 * @param string $from    From text.
	 * @param string $to      To text.
	 * @return array<string,mixed>
	 */
	private static function row( string $kind, string $subject, string $slug, string $name, string $from, string $to ): array {
		return array(
			'kind'      => $kind,
			'subject'   => $subject,
			'slug'      => mb_substr( $slug, 0, 191 ),
			'name'      => mb_substr( $name, 0, 191 ),
			'from_text' => '' === $from ? null : mb_substr( $from, 0, 191 ),
			'to_text'   => '' === $to ? null : mb_substr( $to, 0, 191 ),
		);
	}
}
