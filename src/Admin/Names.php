<?php
/**
 * Names for page keys and template slugs (SPEC F1, F4).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Admin;

/**
 * Turns a page key or a template slug into the words and the link the tables show.
 */
final class Names {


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
	 * F1's "Shown as" for a template slug; the slug itself when its type is gone.
	 *
	 * @param string $slug The template slug.
	 */
	public static function template_label( string $slug ): string {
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
}
