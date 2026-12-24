<?php
/**
 * The privacy-policy text (CORE C13, SPEC §13).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Core;

use Performant\CoreWebVitalsMonitor\Lifecycle;
use ReflectionProperty;
use WP_UnitTestCase;

/**
 * Lifecycle::privacy_text() and what the Privacy Policy Guide suggests for the plugin.
 */
class PrivacyTest extends WP_UnitTestCase {

	const NAME = 'Performant Core Web Vitals Monitor';

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		Lifecycle::install();
		delete_option( 'perfvitals_crux_key' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		delete_option( 'perfvitals_crux_key' );
		parent::tear_down();
	}

	/**
	 * Fire admin_init, as WordPress does on an admin request, and return the entries the guide shows for this plugin.
	 * WordPress only accepts the text during admin_init. Its own admin_init callbacks (an update check that needs the
	 * network) are set aside for the firing, and the guide's static list is emptied first.
	 *
	 * @return string[] The policy text of each entry named after the plugin.
	 */
	private function plugin_entries(): array {
		$list = new ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' );
		$list->setAccessible( true ); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions -- Needed on PHP below 8.1.
		$list->setValue( null, array() );

		$saved = $GLOBALS['wp_filter']['admin_init'] ?? null;
		unset( $GLOBALS['wp_filter']['admin_init'] );
		add_action( 'admin_init', array( Lifecycle::class, 'privacy_text' ) );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own hook.
		unset( $GLOBALS['wp_filter']['admin_init'] );
		if ( null !== $saved ) {
			$GLOBALS['wp_filter']['admin_init'] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the hooks set aside above.
		}

		$texts = array();
		foreach ( \WP_Privacy_Policy_Content::get_suggested_policy_text() as $entry ) {
			if ( self::NAME === $entry['plugin_name'] ) {
				$texts[] = $entry['policy_text'];
			}
		}
		return $texts;
	}

	public function test_registers_one_entry_named_after_the_plugin(): void {
		$texts = $this->plugin_entries();
		$this->assertCount( 1, $texts );
		$this->assertStringContainsString( 'No cookie is set', $texts[0] );
	}

	public function test_without_a_key_names_no_google_service(): void {
		$this->assertStringNotContainsString( 'Chrome UX Report', implode( ' ', $this->plugin_entries() ) );
	}

	public function test_with_a_key_names_google_and_what_it_receives(): void {
		update_option( 'perfvitals_crux_key', 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12' );
		$text = implode( ' ', $this->plugin_entries() );
		$this->assertStringContainsString( 'Chrome UX Report', $text );
		$this->assertStringContainsString( 'never anything about its visitors', $text );
		$this->assertStringNotContainsString( 'AIzaSy', $text );
	}

	public function test_text_names_no_cause(): void {
		update_option( 'perfvitals_crux_key', 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12' );
		$this->assertSame( 0, preg_match( '/caused|because of|culprit|blame|responsible|slowed by/i', implode( ' ', $this->plugin_entries() ) ) );
	}

	public function test_hooked_to_admin_init(): void {
		$this->assertNotFalse( has_action( 'admin_init', array( Lifecycle::class, 'privacy_text' ) ) );
	}
}
