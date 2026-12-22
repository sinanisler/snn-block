<?php
/**
 * Automatic excerpts. WordPress cuts them from the saved HTML, and SNN blocks keep their text in attributes, so a page of
 * SNN blocks had an empty excerpt in lists, feeds and searches. Here they are made of what a visitor reads.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Excerpt {

	public static function init() {
		add_filter( 'get_the_excerpt', array( __CLASS__, 'fill' ), 9, 2 ); // Before WordPress makes its own.
	}

	/** The first words of a post of SNN blocks; '' for any other post. */
	public static function of( WP_Post $post, $words, $more = null ) {
		static $busy = array();
		// A page can show its own excerpt ({post_excerpt}): that text is not a part of it.
		if ( isset( $busy[ $post->ID ] ) || false === strpos( $post->post_content, '<!-- wp:snn/' ) ) {
			return '';
		}
		if ( ! class_exists( 'SNN_SEO_Text' ) ) {
			require_once SNN_PATH . 'includes/features/seo/text.php'; // The SEO feature may be off.
		}
		$busy[ $post->ID ] = true;
		$parts             = SNN_SEO_Text::parts( $post );
		unset( $busy[ $post->ID ] );
		$pick = function ( array $tags ) use ( $parts ) {
			$out = '';
			foreach ( $parts as $part ) {
				if ( in_array( $part[0], $tags, true ) ) {
					$out .= ( '' === $out ? '' : ' ' ) . $part[1];
				}
			}
			return $out;
		};
		$text = $pick( array( 'p' ) );
		$text = '' !== $text ? $text : $pick( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) );
		return wp_trim_words( $text, $words, $more );
	}

	public static function fill( $excerpt, $post = null ) {
		$post = get_post( $post );
		if ( '' !== trim( (string) $excerpt ) || ! $post || post_password_required( $post ) ) {
			return $excerpt;
		}
		// The same two filters WordPress's own excerpts have.
		$text = self::of( $post, (int) apply_filters( 'excerpt_length', (int) _x( '55', 'excerpt_length' ) ), apply_filters( 'excerpt_more', ' [&hellip;]' ) );
		return '' !== $text ? $text : $excerpt;
	}
}

SNN_Excerpt::init();
