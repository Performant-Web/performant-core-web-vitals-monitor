<?php
/**
 * The diagnostics block (CORE C8) and the Site Health section.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Core;

use Performant\CoreWebVitalsMonitor\Status;

/**
 * Plain text from an allow-list of facts; never the key, the secret, page keys, users or notes.
 */
final class Diagnostics {

	const SLUG = 'performant-core-web-vitals-monitor';

	/**
	 * Add the Site Health section (admin only).
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_filter( 'debug_information', array( self::class, 'site_health' ) );
		}
	}

	/**
	 * The Site Health → Info section.
	 *
	 * @param mixed $info Sections so far.
	 * @return mixed
	 */
	public static function site_health( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$fields = array();
		foreach ( Status::diagnostics() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info[ self::SLUG ] = array(
			'label'  => 'Core Web Vitals Monitor',
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The whole block as text.
	 */
	public static function block(): string {
		$lines = array();
		foreach ( self::general() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		foreach ( Status::diagnostics() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		$header = Status::header();
		if ( in_array( $header['colour'], array( 'red', 'amber' ), true ) ) {
			$lines[] = 'Problem: ' . $header['text'] . ( '' !== $header['fix'] ? ' Fix: ' . $header['fix'] : '' );
		}
		$lines[] = '';
		$lines[] = 'Latest log lines:';
		foreach ( Events::recent( 20 ) as $entry ) {
			$lines[] = gmdate( 'Y-m-d H:i:s', (int) $entry['time'] ) . ' UTC ' . self::clean( (string) $entry['kind'] ) . ' ' . self::clean( (string) $entry['type'] ) . ' ' . self::clean( (string) $entry['message'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * The facts every plugin's block holds.
	 *
	 * @return array<string,string>
	 */
	private static function general(): array {
		global $wpdb;
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown';
		$home   = wp_parse_url( home_url() );
		return array(
			'WordPress'      => get_bloginfo( 'version' ),
			'PHP'            => PHP_VERSION,
			'Database'       => self::clean( (string) $wpdb->db_server_info() ),
			'Web server'     => $server,
			'Plugin version' => defined( 'PERFVITALS_VERSION' ) ? PERFVITALS_VERSION : 'unknown',
			'Multisite'      => is_multisite() ? 'yes' : 'no',
			'Home'           => ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ),
			'Theme'          => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $parent ? ' (parent ' . $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) . ')' : '' ),
			'Active plugins' => self::plugins(),
		);
	}

	/**
	 * Active plugins, names and versions only.
	 */
	private static function plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		$out    = array();
		foreach ( $active as $file ) {
			if ( is_string( $file ) && isset( $all[ $file ] ) ) {
				$out[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		return implode( ', ', $out );
	}

	/**
	 * One line of plain text.
	 *
	 * @param string $text Any text.
	 */
	private static function clean( string $text ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
	}
}
