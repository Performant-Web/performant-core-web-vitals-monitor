<?php
/**
 * The page key and template of the current request (SPEC F1).
 *
 * Reads only what WordPress has already loaded: no query of ours, no output, no hooks.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Front;

/**
 * First matching line of SPEC F1's identity table.
 */
final class PageIdentity {

	/** What a page key and a template may look like (Collect\Route reuses it). */
	const PATTERN = '/^[a-z0-9_:-]{1,40}$/';

	/**
	 * Page key and template of the main query, or null when the page is not identified.
	 *
	 * Keys are built from IDs, never from the URL, so /page/2/ shares the first page's key.
	 *
	 * @return array{key: string, template: string}|null
	 */
	public static function current(): ?array {
		$identity = self::lookup();
		if ( null === $identity ) {
			return null;
		}
		foreach ( $identity as $value ) {
			if ( 1 !== preg_match( self::PATTERN, $value ) ) {
				return null;
			}
		}
		return $identity;
	}

	/**
	 * The words the screens show for a template.
	 *
	 * @param string $template A template from current().
	 * @return string
	 */
	public static function label( string $template ): string {
		switch ( $template ) {
			case 'home':
				return __( 'Home page', 'performant-core-web-vitals-monitor' );
			case 'blog':
				return __( 'Posts page', 'performant-core-web-vitals-monitor' );
			case 'author':
				return __( 'Author archive', 'performant-core-web-vitals-monitor' );
			case 'date':
				return __( 'Date archive', 'performant-core-web-vitals-monitor' );
			case 'search':
				return __( 'Search results', 'performant-core-web-vitals-monitor' );
		}

		$parts = explode( ':', $template, 2 );
		$slug  = $parts[1] ?? $template;

		if ( 'single' === $parts[0] ) {
			$type = get_post_type_object( $slug );
			return $type ? $type->labels->singular_name : $slug;
		}
		if ( 'tax' === $parts[0] ) {
			$taxonomy = get_taxonomy( $slug );
			return $taxonomy
				/* translators: %s: the taxonomy's singular name, e.g. "Category". */
				? sprintf( __( '%s archive', 'performant-core-web-vitals-monitor' ), $taxonomy->labels->singular_name )
				: $slug;
		}
		if ( 'archive' === $parts[0] ) {
			$type = get_post_type_object( $slug );
			return $type
				/* translators: %s: the post type's plural name, e.g. "Products". */
				? sprintf( __( '%s archive', 'performant-core-web-vitals-monitor' ), $type->labels->name )
				: $slug;
		}
		return $slug;
	}

	/**
	 * The table, before the pattern check.
	 *
	 * @return array{key: string, template: string}|null
	 */
	private static function lookup(): ?array {
		if ( is_front_page() ) {
			return self::pair( 'home', 'home' );
		}
		if ( is_home() ) {
			return self::pair( 'post:' . (int) get_option( 'page_for_posts' ), 'blog' );
		}
		if ( is_singular() ) {
			return self::pair( 'post:' . (int) get_queried_object_id(), 'single:' . (string) get_post_type() );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( ! $term instanceof \WP_Term ) {
				return null;
			}
			return self::pair( 'term:' . (int) $term->term_id, 'tax:' . $term->taxonomy );
		}
		if ( is_post_type_archive() ) {
			$type = get_query_var( 'post_type' );
			$type = is_array( $type ) ? (string) reset( $type ) : (string) $type;
			return self::pair( 'archive:' . $type, 'archive:' . $type );
		}
		if ( is_author() ) {
			return self::pair( 'author:' . (int) get_queried_object_id(), 'author' );
		}
		if ( is_date() ) {
			return self::pair( 'date', 'date' );
		}
		if ( is_search() ) {
			return self::pair( 'search', 'search' );
		}
		return null;
	}

	/**
	 * Build the result array.
	 *
	 * @param string $key      Page key.
	 * @param string $template Template.
	 * @return array{key: string, template: string}
	 */
	private static function pair( string $key, string $template ): array {
		return array(
			'key'      => $key,
			'template' => $template,
		);
	}
}
