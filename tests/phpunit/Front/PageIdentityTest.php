<?php
/**
 * Every line of SPEC F1's identity table.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests\Front;

use Performant\CoreWebVitalsMonitor\Front\PageIdentity;
use WP_UnitTestCase;

/**
 * Covers Front\PageIdentity.
 */
class PageIdentityTest extends WP_UnitTestCase {

	/**
	 * Pretty permalinks, so go_to() works on real URLs.
	 */
	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * Visit a URL and read the identity.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	private function identity( string $url ): ?array {
		$this->go_to( $url );
		return PageIdentity::current();
	}

	/**
	 * Line 1.
	 */
	public function test_static_front_page(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $id );
		$this->assertSame(
			array(
				'key'      => 'home',
				'template' => 'home',
			),
			$this->identity( home_url( '/' ) )
		);
	}

	/**
	 * Line 2, and pagination.
	 */
	public function test_posts_page_and_its_second_page(): void {
		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$blog  = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'journal',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $blog );
		update_option( 'posts_per_page', 1 );
		self::factory()->post->create_many( 2 );
		$expected = array(
			'key'      => 'post:' . $blog,
			'template' => 'blog',
		);
		$this->assertSame( $expected, $this->identity( get_permalink( $blog ) ) );
		$this->assertSame( $expected, $this->identity( get_permalink( $blog ) . 'page/2/' ) );
	}

	/**
	 * Line 3.
	 */
	public function test_post_and_page(): void {
		$post = self::factory()->post->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame(
			array(
				'key'      => 'post:' . $post,
				'template' => 'single:post',
			),
			$this->identity( get_permalink( $post ) )
		);
		$this->assertSame(
			array(
				'key'      => 'post:' . $page,
				'template' => 'single:page',
			),
			$this->identity( get_permalink( $page ) )
		);
	}

	/**
	 * Line 4, and pagination.
	 */
	public function test_category_tag_and_custom_taxonomy(): void {
		create_initial_taxonomies();
		register_taxonomy( 'genre', 'post', array( 'public' => true ) );
		update_option( 'posts_per_page', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		$cat   = self::factory()->category->create( array( 'slug' => 'news' ) );
		$tag   = self::factory()->tag->create( array( 'slug' => 'fresh' ) );
		$genre = self::factory()->term->create(
			array(
				'taxonomy' => 'genre',
				'slug'     => 'jazz',
			)
		);
		self::factory()->post->create_many(
			2,
			array(
				'post_category' => array( $cat ),
				'tags_input'    => array( $tag ),
			)
		);
		wp_set_object_terms( self::factory()->post->create(), array( $genre ), 'genre' );
		$this->assertSame(
			array(
				'key'      => 'term:' . $cat,
				'template' => 'tax:category',
			),
			$this->identity( get_term_link( $cat ) )
		);
		$page2 = $this->identity( get_term_link( $cat ) . 'page/2/' );
		$this->assertSame( 'term:' . $cat, $page2['key'] );
		$this->assertSame( 'tax:post_tag', $this->identity( get_term_link( $tag ) )['template'] );
		$this->assertSame(
			array(
				'key'      => 'term:' . $genre,
				'template' => 'tax:genre',
			),
			$this->identity( get_term_link( $genre ) )
		);
	}

	/**
	 * Line 5.
	 */
	public function test_post_type_archive(): void {
		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);
		flush_rewrite_rules();
		self::factory()->post->create( array( 'post_type' => 'book' ) );
		$this->assertSame(
			array(
				'key'      => 'archive:book',
				'template' => 'archive:book',
			),
			$this->identity( get_post_type_archive_link( 'book' ) )
		);
	}

	/**
	 * Line 6.
	 */
	public function test_author(): void {
		$user = self::factory()->user->create( array( 'user_nicename' => 'ann' ) );
		self::factory()->post->create( array( 'post_author' => $user ) );
		$this->assertSame(
			array(
				'key'      => 'author:' . $user,
				'template' => 'author',
			),
			$this->identity( get_author_posts_url( $user ) )
		);
	}

	/**
	 * Lines 7 and 8.
	 */
	public function test_date_and_search(): void {
		self::factory()->post->create( array( 'post_date' => '2020-05-10 10:00:00' ) );
		$this->assertSame(
			array(
				'key'      => 'date',
				'template' => 'date',
			),
			$this->identity( home_url( '/2020/05/' ) )
		);
		$this->assertSame(
			array(
				'key'      => 'search',
				'template' => 'search',
			),
			$this->identity( home_url( '/?s=hello' ) )
		);
	}

	/**
	 * Line 9.
	 */
	public function test_404_is_null(): void {
		$this->assertNull( $this->identity( home_url( '/no-such-page-here/' ) ) );
	}

	/**
	 * The pattern rule.
	 */
	public function test_values_failing_the_pattern_give_null(): void {
		register_taxonomy( 'Genre_X', 'post', array( 'public' => true ) );
		$term = self::factory()->term->create( array( 'taxonomy' => 'Genre_X' ) );
		$this->assertNull( $this->identity( get_term_link( $term, 'Genre_X' ) ) );
	}

	/**
	 * A post type slug of 41 characters is refused. (WordPress itself caps slugs at 20, so the
	 * conditionals are forced.)
	 */
	public function test_long_post_type_gives_null(): void {
		$id = self::factory()->post->create();
		$this->go_to( get_permalink( $id ) );
		$GLOBALS['post']->post_type = str_repeat( 'a', 41 ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$this->assertNull( PageIdentity::current() );
	}

	/**
	 * WooCommerce lines.
	 */
	public function test_woocommerce(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not present.' );
		}
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->assertSame( 'single:product', $this->identity( get_permalink( $product ) )['template'] );
		$this->assertSame( 'archive:product', $this->identity( get_post_type_archive_link( 'product' ) )['template'] );
		$cat = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$this->assertSame( 'tax:product_cat', $this->identity( get_term_link( $cat, 'product_cat' ) )['template'] );
	}

	/**
	 * Labels.
	 */
	public function test_labels(): void {
		register_post_type(
			'book',
			array(
				'public' => true,
				'labels' => array(
					'name'          => 'Books',
					'singular_name' => 'Book',
				),
			)
		);
		$this->assertSame( 'Home page', PageIdentity::label( 'home' ) );
		$this->assertSame( 'Posts page', PageIdentity::label( 'blog' ) );
		$this->assertSame( 'Post', PageIdentity::label( 'single:post' ) );
		$this->assertSame( 'Book', PageIdentity::label( 'single:book' ) );
		$this->assertSame( 'Category archive', PageIdentity::label( 'tax:category' ) );
		$this->assertSame( 'Books archive', PageIdentity::label( 'archive:book' ) );
		$this->assertSame( 'Author archive', PageIdentity::label( 'author' ) );
		$this->assertSame( 'Date archive', PageIdentity::label( 'date' ) );
		$this->assertSame( 'Search results', PageIdentity::label( 'search' ) );
		$this->assertSame( 'gone', PageIdentity::label( 'single:gone' ) );
		$this->assertSame( 'gone', PageIdentity::label( 'tax:gone' ) );
		$this->assertSame( 'gone', PageIdentity::label( 'archive:gone' ) );
	}
}
