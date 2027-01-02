<?php
/**
 * The privacy-policy text (CORE C13, SPEC §13).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Core;

use Performant\CoreWebVitalsMonitor\Crux\Saved;
use Performant\CoreWebVitalsMonitor\Lifecycle;
use ReflectionProperty;
use WP_UnitTestCase;

/**
 * Lifecycle::privacy_text() and what the Privacy Policy Guide suggests for the plugin.
 */
class PrivacyTest extends WP_UnitTestCase {

	const NAME = 'Performant Core Web Vitals Monitor';

	/**
	 * Queries made while admin_init ran, in the last plugin_entries() call.
	 *
	 * @var int
	 */
	private int $admin_init_queries = -1;

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		Lifecycle::install();
		Saved::disconnect();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		Saved::disconnect();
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
		$list = perfvitals_accessible( new ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' ) );
		$list->setValue( null, array() );

		$saved = $GLOBALS['wp_filter']['admin_init'] ?? null;
		unset( $GLOBALS['wp_filter']['admin_init'] );
		add_action( 'admin_init', array( Lifecycle::class, 'privacy_text' ) );
		$before = $GLOBALS['wpdb']->num_queries;
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own hook.
		$this->admin_init_queries = $GLOBALS['wpdb']->num_queries - $before;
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
		Saved::store_key( 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12' );
		$text = implode( ' ', $this->plugin_entries() );
		$this->assertStringContainsString( 'Chrome UX Report', $text );
		$this->assertStringContainsString( 'never anything about its visitors', $text );
		$this->assertStringNotContainsString( 'AIzaSy', $text );
	}

	public function test_consent_sentence_follows_the_option(): void {
		$sentence = 'only from pages where the visitor has agreed to be measured';
		update_option( 'perfvitals_wait_consent', '1', true );
		$this->assertStringContainsString( $sentence, implode( ' ', $this->plugin_entries() ) );
		update_option( 'perfvitals_wait_consent', '0', true );
		$this->assertStringNotContainsString( $sentence, implode( ' ', $this->plugin_entries() ) );
	}

	public function test_text_names_no_cause(): void {
		Saved::store_key( 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12' );
		$this->assertSame( 0, preg_match( '/caused|because of|culprit|blame|responsible|slowed by/i', implode( ' ', $this->plugin_entries() ) ) );
	}

	/**
	 * SPEC §10: an admin screen other than ours adds no query. The key option is not autoloaded, so the text
	 * asks the autoloaded flag instead. Covers the four cases: key absent or saved, consent option off or on.
	 * The option-on cases also check the consent sentence, so the loop proves that path ran.
	 *
	 * Counted while admin_init runs, which is what every admin screen pays for the text. Reading the guide
	 * afterwards is what core's Privacy Policy Guide screen does: when the site has a policy page, core
	 * reads and rewrites that page's post meta (5 queries on a fresh WordPress 7.2 site). That depends on
	 * the test site's policy page, which differs between WordPress test suites, and is not the plugin's.
	 */
	public function test_text_costs_no_query_in_any_case(): void {
		$sentence = 'Loading times are sent only from pages where the visitor has agreed to be measured.';
		foreach ( array( false, true ) as $connected ) {
			foreach ( array( '0', '1' ) as $consent ) {
				if ( $connected ) {
					Saved::store_key( 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12' );
				}
				update_option( 'perfvitals_wait_consent', $consent, true );
				wp_cache_flush(); // A new request: only the autoloaded options are cached.
				wp_load_alloptions( true );
				$text  = implode( ' ', $this->plugin_entries() );
				$label = ( $connected ? 'with a key' : 'without a key' ) . ", consent option '$consent'";
				$this->assertSame( 0, $this->admin_init_queries, $label );
				if ( '1' === $consent ) {
					$this->assertStringContainsString( $sentence, $text, $label );
				}
			}
		}
	}

	public function test_a_site_without_the_flag_gets_it_from_the_key(): void {
		update_option( 'perfvitals_crux_key', 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12', false );
		delete_option( 'perfvitals_crux_connected' );
		$this->assertStringContainsString( 'Chrome UX Report', implode( ' ', $this->plugin_entries() ) );
		$this->assertSame( '1', get_option( 'perfvitals_crux_connected' ) );
	}

	public function test_disconnect_takes_the_paragraph_away(): void {
		Saved::store_key( 'AIzaSyDUMMYKEYDUMMYKEYDUMMYKEYDUMMYKEY12' );
		Saved::disconnect();
		$this->assertStringNotContainsString( 'Chrome UX Report', implode( ' ', $this->plugin_entries() ) );
	}

	public function test_hooked_to_admin_init(): void {
		$this->assertNotFalse( has_action( 'admin_init', array( Lifecycle::class, 'privacy_text' ) ) );
	}
}
