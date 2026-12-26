<?php
/**
 * The config tag and the deferred script on measured pages (SPEC F1).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Front;

use Performant\CoreWebVitalsMonitor\Sampling;
use Performant\CoreWebVitalsMonitor\Signature;

/**
 * Does nothing at all unless measuring is on (SPEC Must never 1): no query, no markup.
 */
final class Tag {

	/**
	 * The page's config, set when the page is measured.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $config = null;

	/**
	 * Hook the decision onto wp_enqueue_scripts.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'maybe_enqueue' ) );
	}

	/**
	 * Enqueue the script and queue the config tag when this page is measured.
	 */
	public static function maybe_enqueue(): void {
		self::$config = null;
		$config       = self::config();
		if ( null === $config ) {
			return;
		}
		self::$config = $config;

		wp_enqueue_script(
			'perfvitals',
			plugins_url( 'assets/vitals.js', PERFVITALS_FILE ),
			array(),
			PERFVITALS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		add_action( 'wp_footer', array( self::class, 'print_config' ), 5 );
	}

	/**
	 * Print the one config tag.
	 */
	public static function print_config(): void {
		if ( null === self::$config ) {
			return;
		}
		wp_print_inline_script_tag(
			(string) wp_json_encode( self::$config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ),
			array(
				'type' => 'application/json',
				'id'   => 'perfvitals-config',
			)
		);
	}

	/**
	 * The config for this request, or null when the page is not measured. Cheapest checks first.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function config(): ?array {
		if ( ! Sampling::is_measuring() ) {
			return null;
		}
		if ( is_preview() || is_customize_preview() || is_feed() || is_embed() || is_404() ) {
			return null;
		}
		if ( current_user_can( 'edit_posts' ) ) {
			return null;
		}
		$identity = PageIdentity::current();
		if ( null === $identity ) {
			return null;
		}
		$signature = Signature::sign( $identity['key'], $identity['template'] );
		if ( '' === $signature ) {
			return null;
		}

		/**
		 * Lets a site skip a page.
		 *
		 * @param bool   $measure  Whether to measure the page.
		 * @param string $key      Page key.
		 * @param string $template Template.
		 */
		if ( ! apply_filters( 'perfvitals_measure_page', true, $identity['key'], $identity['template'] ) ) {
			return null;
		}

		$config = array(
			'u' => rest_url( 'performant-vitals/v1/collect' ),
			'k' => $identity['key'],
			't' => $identity['template'],
			's' => $signature,
			'r' => Sampling::rate(),
		);
		if ( '1' === (string) get_option( 'perfvitals_wait_consent', '0' ) ) {
			$config['w'] = 1;
		}
		return $config;
	}
}
