<?php
/**
 * The config tag and script on measured pages (SPEC F1).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Front;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hooks, fired to render a page.

use WP_UnitTestCase;

/**
 * Covers Front\Tag.
 */
class TagTest extends WP_UnitTestCase {

	/**
	 * Pretty permalinks, a secret, measuring on.
	 */
	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		$this->home_before = (string) get_option( 'home' );
		$this->site_before = (string) get_option( 'siteurl' );
		update_option( 'perfvitals_secret', 'test-secret' );
		update_option( 'perfvitals_measuring', '1' );
		update_option( 'perfvitals_paused_day', '' );
		update_option( 'perfvitals_rate', 100 );
		// Part 2 (#146) creates this autoloaded option on activation; until then the test creates it so a read costs no query.
		update_option( 'perfvitals_wait_consent', '0' );
		wp_set_current_user( 0 );
		wp_scripts()->queue = array();
		wp_scripts()->done  = array();
		remove_all_actions( 'wp_footer' );
		remove_all_actions( 'wp_enqueue_scripts' );
		\Performant\CoreWebVitalsMonitor\Front\Tag::init();
		add_action( 'wp_footer', 'wp_print_footer_scripts', 20 );
	}

	/**
	 * Site URLs as the test site had them, restored after each test.
	 *
	 * @var string
	 */
	private string $home_before = '';

	/**
	 * Site URL as the test site had it.
	 *
	 * @var string
	 */
	private string $site_before = '';

	public function tear_down() {
		update_option( 'home', $this->home_before );
		update_option( 'siteurl', $this->site_before );
		parent::tear_down();
	}

	/**
	 * Set both site URLs.
	 *
	 * @param string $url Site URL.
	 */
	private function set_site_url( string $url ): void {
		update_option( 'home', $url );
		update_option( 'siteurl', $url );
	}

	/**
	 * Render the footer of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function footer( string $url ): string {
		$this->go_to( $url );
		ob_start();
		do_action( 'wp_enqueue_scripts' );
		do_action( 'wp_footer' );
		return (string) ob_get_clean();
	}

	/**
	 * Decoded config of a footer.
	 *
	 * @param string $html Footer.
	 * @return array
	 */
	private function config( string $html ): array {
		// WordPress 6.8 prints the attributes in the order given (type, id); 7.2 prints id first. Either order is fine.
		$this->assertSame( 1, preg_match( '#<script(?=[^>]*\sid="perfvitals-config")(?=[^>]*\stype="application/json")[^>]*>(.*?)</script>#s', $html, $m ) );
		return json_decode( $m[1], true );
	}

	/**
	 * Queries WordPress itself makes while printing the footer, none of them ours. Before 7.2, the footer's
	 * script_concat_settings() reads the can_compress_scripts option once, which the test site does not have,
	 * so that is one query; 7.2 no longer concatenates scripts and reads nothing.
	 *
	 * @return int
	 */
	private function core_footer_queries(): int {
		return version_compare( get_bloginfo( 'version' ), '7.2', '<' ) ? 1 : 0;
	}

	/**
	 * Measuring off: nothing, no queries.
	 */
	public function test_off_prints_nothing_and_queries_nothing(): void {
		update_option( 'perfvitals_measuring', '0' );
		$id = self::factory()->post->create();
		$this->go_to( get_permalink( $id ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		do_action( 'wp_enqueue_scripts' );
		do_action( 'wp_footer' );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'perfvitals', $html );
		$this->assertSame( $before + $this->core_footer_queries(), $wpdb->num_queries );
	}

	/**
	 * Measuring on: one config tag, one deferred script, no queries of ours.
	 */
	public function test_measured_post(): void {
		$id = self::factory()->post->create();
		$this->go_to( get_permalink( $id ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		do_action( 'wp_enqueue_scripts' );
		do_action( 'wp_footer' );
		$html = (string) ob_get_clean();
		$this->assertSame( $before + $this->core_footer_queries(), $wpdb->num_queries );

		$config = $this->config( $html );
		$this->assertSame( array( 'u', 'k', 't', 's', 'r' ), array_keys( $config ) );
		$this->assertSame( 'post:' . $id, $config['k'] );
		$this->assertSame( 'single:post', $config['t'] );
		$this->assertSame( 100, $config['r'] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', $config['s'] );
		$this->assertSame( 1, substr_count( $html, 'id="perfvitals-config"' ) );
		$this->assertSame( 1, preg_match_all( '#<script[^>]*defer[^>]*id=[\'"]perfvitals-js[\'"]|<script[^>]*id=[\'"]perfvitals-js[\'"][^>]*defer#', $html ) );
		$this->assertLessThanOrEqual( 300, strlen( preg_match( '#<script[^>]*perfvitals-config.*?</script>#s', $html, $m ) ? $m[0] : '' ) );
	}

	/**
	 * The consent option adds "w":1 as the last key, six bytes, and nothing else.
	 */
	public function test_wait_consent_adds_w_only(): void {
		$id  = self::factory()->post->create();
		$url = get_permalink( $id );
		$off = $this->footer( $url );
		$this->assertArrayNotHasKey( 'w', $this->config( $off ) );

		update_option( 'perfvitals_wait_consent', '1' );
		wp_scripts()->done = array();

		$on     = $this->footer( $url );
		$config = $this->config( $on );
		$this->assertSame( 1, $config['w'] );
		$this->assertSame( 'w', array_key_last( $config ) );
		$tag = static fn( string $html ): string => preg_match( '#<script[^>]*perfvitals-config.*?</script>#s', $html, $m ) ? $m[0] : '';
		$this->assertLessThanOrEqual( 300, strlen( $tag( $on ) ) );
		$this->assertSame( $tag( $off ), str_replace( ',"w":1', '', $tag( $on ) ) );
		$this->assertSame( 6, strlen( $tag( $on ) ) - strlen( $tag( $off ) ) );
	}

	/**
	 * Option on, measuring off: no tag.
	 */
	public function test_wait_consent_with_measuring_off_prints_nothing(): void {
		update_option( 'perfvitals_wait_consent', '1' );
		update_option( 'perfvitals_measuring', '0' );
		$id = self::factory()->post->create();
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( get_permalink( $id ) ) );
	}

	/**
	 * Preview, 404, feed, embed.
	 */
	public function test_unmeasured_requests(): void {
		$id = self::factory()->post->create();
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( home_url( '/nothing-here/' ) ) );
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( get_feed_link() ) );
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( get_permalink( $id ) . '?preview=true' ) );
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( get_post_embed_url( $id ) ) );
	}

	/**
	 * Staff are never measured; subscribers are.
	 */
	public function test_staff_and_subscribers(): void {
		$id = self::factory()->post->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( get_permalink( $id ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertStringContainsString( 'perfvitals-config', $this->footer( get_permalink( $id ) ) );
	}

	/**
	 * The filter skips a template.
	 */
	public function test_filter_skips_pages(): void {
		$post = self::factory()->post->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$skip = static fn( $measure, $key, $template ) => 'single:page' === $template ? false : $measure;
		add_filter( 'perfvitals_measure_page', $skip, 10, 3 );
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( get_permalink( $page ) ) );
		$this->assertStringContainsString( 'perfvitals-config', $this->footer( get_permalink( $post ) ) );
		remove_filter( 'perfvitals_measure_page', $skip, 10 );
	}

	/**
	 * Paused today: nothing.
	 */
	public function test_paused(): void {
		update_option( 'perfvitals_paused_day', \Performant\CoreWebVitalsMonitor\Sampling::today() );
		$id = self::factory()->post->create();
		$this->assertStringNotContainsString( 'perfvitals', $this->footer( get_permalink( $id ) ) );
	}

	/**
	 * The rate and the escaping.
	 */
	public function test_rate_and_escaping(): void {
		update_option( 'perfvitals_rate', 48 );
		$id   = self::factory()->post->create();
		$html = $this->footer( get_permalink( $id ) );
		$this->assertStringContainsString( '"r":48', $html );
		$this->assertStringContainsString( 'perfvitals-config', $html );

		add_filter( 'rest_url', static fn( $url ) => $url . '?a=1&b=<2>' );
		$html = $this->footer( get_permalink( $id ) );
		$this->assertStringContainsString( 'b=' . chr( 92 ) . 'u003C2' . chr( 92 ) . 'u003E', $html );
		$this->assertStringNotContainsString( 'b=<2>', $html );
	}

	/**
	 * A site in a subdirectory: the collect address includes the path, the page key is still the post.
	 */
	public function test_subdirectory_install(): void {
		$this->set_site_url( 'http://example.org/blog' );
		$id     = self::factory()->post->create();
		$config = $this->config( $this->footer( get_permalink( $id ) ) );
		$this->assertSame( rest_url( 'performant-vitals/v1/collect' ), $config['u'] );
		$this->assertStringContainsString( '/blog/', $config['u'] );
		$this->assertSame( 'post:' . $id, $config['k'] );
	}

	/**
	 * An http:// home: a measured post prints the tag, and its collect address stays http://.
	 */
	public function test_http_home(): void {
		$this->set_site_url( 'http://plain.example.org' );
		$id     = self::factory()->post->create();
		$config = $this->config( $this->footer( get_permalink( $id ) ) );
		$this->assertStringStartsWith( 'http://plain.example.org/', $config['u'] );
		$this->assertSame( 'post:' . $id, $config['k'] );
	}
}
