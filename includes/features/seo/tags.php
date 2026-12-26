<?php
/**
 * Dynamic tags in titles and descriptions: the same tags as in the blocks ({the_title}, {site_title}, {get_post_meta:x}).
 * Here they read the page's own object (a term, an author, an archive), and the names of the older SEO module work on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Tags {

	/**
	 * @param string $template Text with tags.
	 * @param array  $ctx      post (WP_Post), term (WP_Term), author (WP_User), archive, archive_desc, search, date.
	 */
	public static function render( $template, array $ctx ) {
		$out = preg_replace_callback(
			'/\{([a-zA-Z][a-zA-Z0-9_\-]*)(?::[^{}]*?|\s[^{}@]*?)?((?:\s+@[a-z_-]+(?::(?:\'[^\']*\'|"[^"]*"|[^\s{}]*))?)*)\s*\}/',
			function ( $m ) use ( $ctx ) {
				$value = self::value( strtolower( $m[1] ), $m[1], $ctx );
				if ( null === $value ) {
					$value = SNN_Dynamic_Data::render( $m[0], array( 'post_id' => isset( $ctx['post'] ) ? $ctx['post']->ID : 0, 'term' => $ctx['term'] ?? null ), 'plain' );
					$value = $value === $m[0] ? '' : $value;
				} elseif ( '' !== trim( $m[2] ?? '' ) ) {
					$value = SNN_Dynamic_Data::with_options( SNN_SEO_Text::plain( $value ), $m[2], array( 'post_id' => isset( $ctx['post'] ) ? $ctx['post']->ID : 0, 'term' => $ctx['term'] ?? null ) );
				}
				return SNN_SEO_Text::plain( $value );
			},
			(string) $template
		);
		$out = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $out ) ) );
		// A tag without a value leaves its separator behind: "- Site" or "Site -".
		return trim( preg_replace( '/^(?:[\-–—|·•:]\s+)+|(?:\s+[\-–—|·•:])+$/u', '', $out ) );
	}

	private static function meta( $type, $id, $key ) {
		$value = SNN_Dynamic_Data::meta_allowed( $key, $type ) ? get_metadata( $type, $id, $key, true ) : '';
		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function first_term( WP_Post $post, $taxonomy ) {
		$terms = get_the_terms( $post, $taxonomy );
		return is_array( $terms ) && $terms ? reset( $terms )->name : '';
	}

	/** The value of a tag here; null: the blocks' dynamic data knows it. */
	private static function value( $tag, $typed, array $ctx ) {
		$post   = $ctx['post'] ?? null;
		$term   = $ctx['term'] ?? null;
		$author = $ctx['author'] ?? ( $post ? get_userdata( $post->post_author ) : null );
		switch ( $tag ) {
			case 'site_title':
				return get_bloginfo( 'name' );
			case 'site_tagline':
				return get_bloginfo( 'description' );
			case 'post_title':
			case 'the_title':
				return $post ? get_the_title( $post ) : ( $ctx['archive'] ?? '' );
			case 'post_excerpt':
			case 'the_excerpt':
				return $post ? SNN_SEO_Text::excerpt( $post ) : '';
			case 'post_author':
			case 'author_name':
			case 'the_author':
				return $author ? $author->display_name : '';
			case 'author_bio':
				return $author ? SNN_SEO_Text::cut( SNN_SEO_Text::plain( $author->description ) ) : '';
			case 'post_cat':
			case 'the_category':
				return $post ? self::first_term( $post, 'product' === $post->post_type ? 'product_cat' : 'category' ) : '';
			case 'post_tag':
			case 'the_tags':
				return $post ? self::first_term( $post, 'post_tag' ) : '';
			case 'archive_title':
			case 'the_archive_title':
			case 'term_name':
			case 'single_term_title':
				return $term ? $term->name : ( $ctx['archive'] ?? '' );
			case 'archive_description':
			case 'the_archive_description':
			case 'term_description':
			case 'term_desc':
				return $term ? SNN_SEO_Text::cut( SNN_SEO_Text::plain( $term->description ) ) : ( $ctx['archive_desc'] ?? '' );
			case 'search_query':
			case 'search_term':
			case 'the_search_query':
			case 'get_search_query':
				return esc_html( $ctx['search'] ?? '' );
			case 'date':
				return $ctx['date'] ?? '';
		}
		if ( preg_match( '/^(post|author|term)_customfield_(.+)$/i', $typed, $m ) ) {
			$object = array( 'post' => $post, 'author' => $author, 'term' => $term )[ strtolower( $m[1] ) ];
			$id     = $object ? ( $object->term_id ?? $object->ID ) : 0;
			return $id ? self::meta( 'author' === strtolower( $m[1] ) ? 'user' : strtolower( $m[1] ), $id, $m[2] ) : '';
		}
		if ( $post && 0 === strpos( $tag, 'post_' ) && taxonomy_exists( substr( $tag, 5 ) ) ) {
			return self::first_term( $post, substr( $tag, 5 ) );
		}
		return null;
	}
}
